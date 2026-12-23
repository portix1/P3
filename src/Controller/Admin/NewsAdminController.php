<?php
declare(strict_types=1);

namespace Portix\Controller\Admin;

use Portix\Domain\UserAccount;
use Portix\Domain\NewsPermissions;
use Portix\Repository\NewsRepository;
use Portix\Repository\ContentSafetyRepository;
use Portix\Support\Slugger;
use Portix\Support\Translator;
use RuntimeException;
use Throwable;

final class NewsAdminController
{
    /** @param list<string> $reservedSlugs */
    public function __construct(
        private readonly NewsRepository $news,
        private readonly string $root,
        private readonly array $reservedSlugs,
        private readonly Translator $translator,
        private readonly ContentSafetyRepository $safety,
        private readonly bool $trashVisible = true,
        private readonly ?\Portix\Mail\EditorialNotifier $notifier = null
    ) {
    }

    /** @param list<string> $arguments */
    public function handle(\Portix\View\Template $template, array $arguments, UserAccount $user): void
    {
        require_once $this->root . '/includes/class/html_sanitizer.class.php';
        require_once $this->root . '/includes/class/image_storage.class.php';

        if (!$user->isAdmin() && !$user->isRedactor()) { $this->deny($template); return; }
        $action = (string) ($arguments[2] ?? 'list');
        if ($action === 'delete' && !NewsPermissions::allows($user, 'delete')) { $this->deny($template); return; }
        if ($action === 'status') {
            $this->changeStatus($template, $arguments, $user);
            return;
        }
        if (in_array($action, ['new', 'edit', 'preview', 'versions'], true)) {
            $id = $action === 'new' || !isset($arguments[3]) ? null : $this->numericId($arguments[3]);
            $target = $id === null ? null : $this->news->find($id);
            if (($id !== null && $target === null) || (($action === 'edit' || $action === 'versions') && $id === null) || !NewsPermissions::allows($user, 'edit', $target)) {
                $this->deny($template); return;
            }
        }
        if ($action === 'upload' && ($arguments[3] ?? '') === 'image') {
            $this->uploadImage($user);
        }

        if ($action === 'delete') {
            $this->delete($arguments, $user);
        }
        if ($action === 'preview') {
            $this->preview($arguments, $user);
        }
        if ($action === 'versions') {
            $this->versions($template, $arguments, $user);
            return;
        }

        if ($action === 'new' || $action === 'edit') {
            $this->edit($template, $arguments, $user, $action === 'new');
            return;
        }

        $this->listing($template, $user);
    }

    private function listing(\Portix\View\Template $template, UserAccount $user): void
    {
        $template->setSlot('main', './var/admin/templates/news-list.tpl');
        $rows = array_values(array_filter($this->news->allForAdministration(), static fn(array $row): bool => NewsPermissions::allows($user, 'edit', $row)));
        $template->set('news_total', (string) count($rows));
        if ($this->trashVisible) {
            $template->set('news_admin_delete_description', $this->translator->text('news_admin_delete_description'));
            $template->set('news_admin_delete_confirm', $this->translator->text('news_admin_delete_confirm'));
        } else {
            $template->set('news_admin_delete_description', $this->translator->text('news_admin_delete_description_forever'));
            $template->set('news_admin_delete_confirm', $this->translator->text('news_admin_delete_confirm_forever'));
        }
        $template->set('news_published', (string) count(array_filter($rows, static fn(array $row): bool => $row['status'] === 'published')));
        $template->set('news_can_create', NewsPermissions::allows($user, 'edit') ? '1' : '0');
        foreach ($rows as $row) {
            $published = (string) $row['status'] === 'published';
            $scheduled = !$published && (string) ($row['publish_at'] ?? '') !== '';
            $inReview = !$published && (string) ($row['review_requested_at'] ?? '') !== '';
            $template->addRow('newsrow', [
                'id' => (string) $row['id'],
                'title' => (string) $row['title'],
                'slug' => (string) $row['slug'],
                'created_by' => (string) $row['created_by'],
                'status' => match (true) {
                    $published => $this->translator->text('news_admin_published'),
                    $scheduled => sprintf($this->translator->text('content_scheduled_on'), \Portix\Support\HumanDate::format((string) $row['publish_at'], $this->translator)),
                    $inReview => $this->translator->text('news_admin_in_review'),
                    default => $this->translator->text('news_admin_draft'),
                },
                'status_class' => $published ? 'state-enabled' : ($inReview || $scheduled ? 'state-pending' : 'state-draft'),
                'review_note' => $published ? '' : (string) ($row['review_note'] ?? ''),
                'can_review' => $inReview && $user->isAdmin() ? '1' : '0',
                'version' => $inReview && $user->isAdmin() ? $this->version((int) $row['id']) : '',
                'date' => \Portix\Support\HumanDate::format((string) ($row['published_at'] ?: $row['updated_at']), $this->translator),
                'public_url' => $published ? (string) $row['slug'] . '.html' : '',
                'is_pinned' => !empty($row['is_pinned']) ? '1' : '0',
                'pin_label' => !empty($row['is_pinned'])
                    ? $this->translator->text('news_admin_pinned')
                    : '',
                'can_delete' => $user->isAdmin() ? '1' : '0',
            ]);
        }
    }

    /** @param list<string> $arguments */
    private function edit(\Portix\View\Template $template, array $arguments, UserAccount $user, bool $isNew): void
    {
        $id = $isNew ? null : $this->numericId($arguments[3] ?? null);
        $existing = $id === null ? null : $this->news->find($id);
        if (!$isNew && $existing === null) {
            throw new RuntimeException($this->translator->text('news_admin_not_found'));
        }

        $draft = $existing ?? [
            'title' => '', 'slug' => '', 'intro' => '', 'body' => '',
            'status' => 'draft', 'published_at' => null, 'is_pinned' => 0, 'featured_image' => '',
        ];
        $message = '';

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            try {
                \PortixSecurity::requirePostWithCsrf();
                $title = trim(strip_tags((string) ($_POST['title'] ?? '')));
                $titleLength = function_exists('mb_strlen')
                    ? mb_strlen($title, 'UTF-8')
                    : strlen($title);
                if ($title === '' || $titleLength > 250) {
                    throw new RuntimeException($this->translator->text('news_admin_invalid_title'));
                }
                // 1.5.9 : programmée, l'actualité reste un brouillon qui porte une date de parution.
                $schedule = ($_POST['status'] ?? '') === 'scheduled';
                $status = ($_POST['status'] ?? '') === 'published' ? 'published' : 'draft';
                if (($schedule || $status === 'published' || ($existing['status'] ?? '') === 'published') && !NewsPermissions::allows($user, 'publish', $existing)) {
                    throw new RuntimeException($this->translator->text('news_admin_access_denied'));
                }
                $publishAt = null;
                if ($schedule) {
                    if (($existing['status'] ?? '') === 'published') {
                        throw new RuntimeException('news_schedule_published');
                    }
                    $publishAt = \Portix\Support\SiteTime::fromLocalInput((string) ($_POST['publish_at'] ?? ''));
                    if ($publishAt === null) {
                        throw new RuntimeException('content_schedule_invalid');
                    }
                    if ($publishAt <= gmdate('Y-m-d H:i:s')) {
                        throw new RuntimeException('content_schedule_past');
                    }
                }
                $requestReview = isset($_POST['submit_review']) && $status === 'draft' && !$schedule
                    && !NewsPermissions::allows($user, 'publish', $existing);
                $slugSource = trim((string) ($_POST['slug'] ?? ''));
                $slugBase = Slugger::editorial($slugSource !== '' ? $slugSource : $title, 'actualite', isset($existing['slug']) ? (string) $existing['slug'] : null);
                $slug = $this->news->uniqueSlug($slugBase, $this->reservedSlugs, $id);
                $intro = \PortixHtmlSanitizer::clean($_POST['intro'] ?? '');
                $body = \PortixHtmlSanitizer::clean($_POST['content'] ?? '');
                $intro = \PortixImageStorage::optimiseReferencedFilenames($intro, $this->root . '/var/uploads/images');
                $body = \PortixImageStorage::optimiseReferencedFilenames($body, $this->root . '/var/uploads/images');
                $featuredImage = trim((string) ($_POST['featured_image'] ?? ''));
                if (strlen($featuredImage) > 500
                    || !\Portix\Media\LocalImage::allowedChange($featuredImage, (string) ($existing['featured_image'] ?? ''))) {
                    throw new RuntimeException('news_invalid_featured_image');
                }
                $pinned = NewsPermissions::allows($user, 'pin') ? isset($_POST['is_pinned']) : !empty($existing['is_pinned']);
                $now = gmdate('Y-m-d H:i:s');
                $publishedAt = $status === 'published'
                    ? ((string) ($existing['published_at'] ?? '') ?: $now)
                    : null;

                if ($id === null) {
                    $savedId = $this->news->create(
                        $title, $slug, $user->pseudo(), $intro, $body, $status, $publishedAt, $now, $featuredImage
                    );
                    if (NewsPermissions::allows($user, 'pin')) { $this->news->setPinned($savedId, $pinned); }
                    $this->news->setEditorial($savedId, $publishAt, $requestReview ? $now : null, null);
                } else {
                    $this->safety->captureRevision('news', $id, $existing, $user->pseudo());
                    $this->news->update($id, $title, $slug, $intro, $body, $status, $publishedAt, $now, $featuredImage);
                    if (NewsPermissions::allows($user, 'pin')) { $this->news->setPinned($id, $pinned); }
                    $this->news->setEditorial($id, $publishAt, $requestReview ? $now : null, null);
                }
                $author = (string) ($existing['created_by'] ?? $user->pseudo());
                if ($requestReview && ($existing['review_requested_at'] ?? '') === '') {
                    $this->notifier?->reviewRequested('news', (int) ($id ?? $savedId), $title, $user->pseudo());
                } elseif ($publishAt !== null && $publishAt !== ($existing['publish_at'] ?? null)) {
                    $this->notifier?->published('news', $title, 'Admin-news.html', $author, $user->pseudo(), $publishAt);
                } elseif ($status === 'published' && ($existing['status'] ?? '') !== 'published') {
                    $this->notifier?->published('news', $title, $slug . '.html', $author, $user->pseudo());
                }
                \Portix\Support\Flash::set($publishAt !== null
                    ? sprintf($this->translator->text('news_flash_scheduled'), \Portix\Support\HumanDate::format($publishAt, $this->translator))
                    : $this->translator->text($requestReview ? 'news_flash_review'
                        : ($status === 'published' ? 'news_flash_published' : 'news_flash_draft_saved')));
                header('Location: Admin-news.html');
                exit;
            } catch (RuntimeException $error) {
                $message = $this->translator->exception($error);
                $draft = [
                    'title' => (string) ($_POST['title'] ?? ''),
                    'slug' => (string) ($_POST['slug'] ?? ''),
                    'intro' => \PortixHtmlSanitizer::clean($_POST['intro'] ?? ''),
                    'body' => \PortixHtmlSanitizer::clean($_POST['content'] ?? ''),
                    'featured_image' => trim((string) ($_POST['featured_image'] ?? '')),
                    'status' => ($existing['status'] ?? '') === 'published' ? 'published' : 'draft',
                    'publish_at' => \Portix\Support\SiteTime::fromLocalInput((string) ($_POST['publish_at'] ?? '')) ?? ($existing['publish_at'] ?? null),
                    'published_at' => $existing['published_at'] ?? null,
                    'is_pinned' => isset($_POST['is_pinned']) ? 1 : 0,
                ];
            }
        }

        $template->setSlot('main', './var/admin/templates/news-form.tpl');
        $template->set(
            'news_form_title',
            $this->translator->text($isNew ? 'news_admin_form_new' : 'news_admin_form_edit')
        );
        $template->set('news_form_action', $isNew
            ? 'Admin-news-new.html'
            : 'Admin-news-edit-' . $id . '.html');
        $template->set('news_versions_url', !$isNew && $this->trashVisible ? 'Admin-news-versions-' . $id . '.html' : '');
        $template->set('news_message', $message);
        $template->set('news_title', (string) $draft['title']);
        $template->set('news_slug', (string) $draft['slug']);
        $template->set('news_intro', (string) $draft['intro']);
        $template->set('news_content', (string) $draft['body']);
        $template->set('news_featured_image', (string) ($draft['featured_image'] ?? ''));
        $template->set('news_preview_action', $id === null
            ? 'Admin-news-preview.html'
            : 'Admin-news-preview-' . $id . '.html');
        $template->set('news_can_publish', NewsPermissions::allows($user, 'publish', $existing) ? '1' : '0');
        $template->set('news_can_pin', NewsPermissions::allows($user, 'pin') ? '1' : '0');
        // 1.5.9 : mêmes boutons que pour un article ; la touche Entrée déclenche le premier.
        $scheduledAt = (string) ($existing['publish_at'] ?? '');
        $canPublish = NewsPermissions::allows($user, 'publish', $existing);
        $template->set('news_mode', ($existing['status'] ?? '') === 'published' ? 'published' : ($scheduledAt !== '' ? 'scheduled' : 'draft'));
        $template->set('news_review_required', $canPublish ? '0' : '1');
        $template->set('news_publish_at_value', \Portix\Support\SiteTime::toLocalInput((string) ($draft['publish_at'] ?? '')));
        $template->set('news_publish_min', \Portix\Support\SiteTime::toLocalInput(gmdate('Y-m-d H:i:s')));
        $template->set('news_schedule_zone_text', sprintf($this->translator->text('content_schedule_zone'), str_replace('_', ' ', \Portix\Support\SiteTime::zone()->getName())));
        $template->set('news_scheduled_notice', $scheduledAt !== ''
            ? sprintf($this->translator->text('content_scheduled_on'), \Portix\Support\HumanDate::format($scheduledAt, $this->translator)) : '');
        $template->set('news_review_pending', ($existing['review_requested_at'] ?? '') !== '' && ($existing['status'] ?? '') === 'draft' ? '1' : '0');
        $template->set('news_review_note', (string) ($existing['review_note'] ?? ''));
        $template->set('news_pinned_checked', !empty($draft['is_pinned']) ? 'checked' : '');
    }

    private function version(int $id): string
    {
        $row = $this->news->find($id) ?? [];
        unset($row['is_pinned']);
        ksort($row);
        return hash('sha256', json_encode($row, JSON_THROW_ON_ERROR));
    }

    /**
     * Relecture depuis la liste : accepter et publier, ou renvoyer avec une explication.
     *
     * @param list<string> $arguments
     */
    private function changeStatus(\Portix\View\Template $template, array $arguments, UserAccount $user): void
    {
        if (!$user->isAdmin()) {
            $this->deny($template);
            return;
        }
        \PortixSecurity::requirePostWithCsrf();
        $id = $this->numericId($arguments[3] ?? null);
        $existing = $this->news->find($id);
        $status = (string) ($_POST['status'] ?? '');
        if ($existing === null || !in_array($status, ['published', 'draft'], true)) {
            throw new RuntimeException('news_admin_invalid_request');
        }
        try {
            if (($existing['status'] ?? '') !== 'draft' || (string) ($existing['review_requested_at'] ?? '') === ''
                || !hash_equals($this->version($id), is_string($_POST['news_version'] ?? null) ? $_POST['news_version'] : '')) {
                throw new RuntimeException('news_review_changed');
            }
            if ($status === 'published') {
                $this->safety->captureRevision('news', $id, $existing, $user->pseudo());
                $this->news->approve($id, gmdate('Y-m-d H:i:s'));
                $this->notifier?->published('news', (string) $existing['title'], $existing['slug'] . '.html', (string) $existing['created_by'], $user->pseudo());
                $message = $this->translator->text('news_flash_published');
            } else {
                $note = trim(strip_tags((string) ($_POST['review_note'] ?? '')));
                if ($note === '' || mb_strlen($note, 'UTF-8') > 2000) {
                    throw new RuntimeException('content_review_note_required');
                }
                $this->news->setEditorial($id, null, null, $note);
                $this->notifier?->returned('news', $id, (string) $existing['title'], (string) $existing['created_by'], $user->pseudo(), $note);
                $message = $this->translator->text('content_flash_back_to_draft');
            }
        } catch (RuntimeException $error) {
            $message = $this->translator->exception($error);
        }
        \Portix\Support\Flash::set($message);
        header('Location: Admin-news.html');
        exit;
    }

    /** @param list<string> $arguments */
    private function preview(array $arguments, UserAccount $user): never
    {
        \PortixSecurity::requirePostWithCsrf();
        $id = isset($arguments[3]) ? $this->numericId($arguments[3]) : null;
        $existing = $id === null ? null : $this->news->find($id);
        if ($id !== null && $existing === null) {
            throw new RuntimeException($this->translator->text('news_admin_not_found'));
        }

        if (array_key_exists('title', $_POST)) {
            $title = trim(strip_tags((string) ($_POST['title'] ?? '')));
            $slug = trim((string) ($_POST['slug'] ?? ''));
            $intro = \PortixHtmlSanitizer::clean($_POST['intro'] ?? '');
            $body = \PortixHtmlSanitizer::clean($_POST['content'] ?? '');
            $featuredImage = trim((string) ($_POST['featured_image'] ?? ''));
        } elseif ($existing !== null) {
            $title = (string) $existing['title'];
            $slug = (string) $existing['slug'];
            $intro = (string) $existing['intro'];
            $body = (string) $existing['body'];
            $featuredImage = (string) ($existing['featured_image'] ?? '');
        } else {
            $title = '';
            $slug = '';
            $intro = '';
            $body = '';
            $featuredImage = '';
        }
        if ($title === '') {
            $title = $this->translator->text('content_preview_untitled');
        }
        $now = gmdate('Y-m-d H:i:s');
        $token = (new \Portix\Preview\SessionPreviewStore())->create('news', [
            'title' => $title,
            'slug' => $slug,
            'intro' => $intro,
            'body' => $body,
            'featured_image' => $featuredImage,
            'created_by' => (string) ($existing['created_by'] ?? $user->pseudo()),
            'published_at' => (string) ($existing['published_at'] ?? $now),
            'updated_at' => $now,
            'is_pinned' => NewsPermissions::allows($user, 'pin') && isset($_POST['is_pinned'])
                ? 1
                : (int) ($existing['is_pinned'] ?? 0),
        ]);
        header('Location: news-preview-' . $token . '.html');
        exit;
    }

    /** @param list<string> $arguments */
    private function versions(\Portix\View\Template $template, array $arguments, UserAccount $user): void
    {
        $id = $this->numericId($arguments[3] ?? null);
        $news = $this->news->find($id);
        if ($news === null || !$this->trashVisible) {
            http_response_code(404);
            $template->setSlot('main', './var/admin/templates/not-found.tpl');
            return;
        }
        $message = '';
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            try {
                \PortixSecurity::requirePostWithCsrf();
                $revision = $this->safety->revisionOf('news', $id, $this->numericId($_POST['version'] ?? null));
                if ($revision === null) {
                    throw new RuntimeException('safety_revision_not_found');
                }
                $action = (string) ($_POST['version_action'] ?? '');
                if ($action === 'read') {
                    $old = $revision['snapshot'];
                    $token = (new \Portix\Preview\SessionPreviewStore())->create('news', [
                        'title' => (string) ($old['title'] ?? ''), 'slug' => (string) $news['slug'],
                        'intro' => \PortixHtmlSanitizer::clean((string) ($old['intro'] ?? '')),
                        'body' => \PortixHtmlSanitizer::clean((string) ($old['body'] ?? '')),
                        'featured_image' => (string) ($old['featured_image'] ?? ''),
                        'created_by' => (string) $news['created_by'],
                        'published_at' => (string) ($news['published_at'] ?? gmdate('Y-m-d H:i:s')),
                        'updated_at' => (string) $revision['created_at'],
                        'is_pinned' => (int) ($news['is_pinned'] ?? 0),
                    ]);
                    header('Location: news-preview-' . $token . '.html');
                    exit;
                }
                if ($action !== 'restore') {
                    throw new RuntimeException('news_admin_invalid_request');
                }
                if (($news['status'] ?? '') === 'published' && !NewsPermissions::allows($user, 'publish', $news)) {
                    throw new RuntimeException($this->translator->text('news_admin_access_denied'));
                }
                if (!hash_equals((string) $news['updated_at'], is_string($_POST['base_updated_at'] ?? null) ? $_POST['base_updated_at'] : '')) {
                    throw new RuntimeException('versions_content_changed');
                }
                $this->safety->restoreRevision((int) $revision['id'], $user->pseudo());
                \Portix\Support\Flash::set($this->translator->text('versions_flash_restored'));
                header('Location: Admin-news-edit-' . $id . '.html', true, 303);
                exit;
            } catch (RuntimeException $error) {
                $message = $this->translator->exception($error);
            }
        }
        VersionsPage::render($template, $this->translator, $this->safety->revisionsFor('news', $id), [
            'title' => (string) $news['title'],
            'action' => 'Admin-news-versions-' . $id . '.html',
            'back' => 'Admin-news-edit-' . $id . '.html',
            'guard_name' => 'base_updated_at',
            'guard_value' => (string) $news['updated_at'],
            'message' => $message,
        ]);
    }

    /** @param list<string> $arguments */
    private function delete(array $arguments, UserAccount $user): never
    {
        if (!$user->isAdmin()) {
            throw new RuntimeException($this->translator->text('news_admin_delete_forbidden'));
        }
        \PortixSecurity::requirePostWithCsrf();
        $id = $this->numericId($arguments[3] ?? null);
        $existing = $this->news->find($id);
        if ($existing === null) {
            throw new RuntimeException($this->translator->text('news_admin_not_found'));
        }
        $trashId = $this->safety->trashContent('news', $id, $user->pseudo(), fn () => $this->news->delete($id));
        \Portix\Support\Flash::set(
            $this->translator->text($this->trashVisible ? 'news_flash_trashed' : 'news_flash_deleted'),
            $this->trashVisible ? \Portix\Support\Flash::undo($trashId, 'news', $this->translator->text('flash_undo')) : null
        );
        header('Location: Admin-news.html');
        exit;
    }

    private function uploadImage(UserAccount $user): never
    {
        if (!$user->isAdmin() && !$user->isRedactor()) {
            $this->json(403, ['ok' => false, 'error' => $this->translator->text('news_admin_access_denied')]);
        }
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' || !\PortixSecurity::csrfIsValid()) {
            $this->json(403, ['ok' => false, 'error' => $this->translator->text('news_admin_invalid_request')]);
        }
        try {
            $name = \PortixImageStorage::storeUploadedFile(
                $_FILES['image'] ?? [],
                $this->root . '/var/uploads/images'
            );
            $this->json(201, ['ok' => true, 'url' => 'var/uploads/images/' . $name]);
        } catch (Throwable $error) {
            error_log((string) $error);
            $this->json(422, ['ok' => false, 'error' => $this->translator->text('editor_upload_failed')]);
        }
    }

    /** @param array<string, mixed> $payload */
    private function json(int $status, array $payload): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=UTF-8');
        header('Cache-Control: no-store');
        echo json_encode(
            $payload,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
        );
        exit;
    }

    private function deny(\Portix\View\Template $template): void
    {
        http_response_code(403);
        $template->setSlot('main', './var/admin/templates/access-denied.tpl');
    }

    private function numericId(mixed $value): int
    {
        if (!is_scalar($value) || !ctype_digit((string) $value) || (int) $value < 1) {
            throw new RuntimeException($this->translator->text('news_admin_invalid_id'));
        }
        return (int) $value;
    }
}
