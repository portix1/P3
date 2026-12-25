<?php
declare(strict_types=1);

namespace PortixModule\Articles;

use Portix\Domain\UserAccount;
use Portix\Support\Slugger;
use Portix\Support\Translator;
use Portix\Repository\ContentSafetyRepository;
use RuntimeException;
use Throwable;

require_once __DIR__ . '/SeriesAdminController.php';
require_once __DIR__ . '/ArticleReviewPolicy.php';

final class ArticleAdminController
{
    /** Vrai quand l'écran demandé concerne une page (1.7.2) plutôt qu'un article. */
    private bool $pageMode = false;

    private ?array $permissionCategories = null;

    /** @param list<string> $reservedSlugs */
    public function __construct(
        private readonly ArticleRepository $articles,
        private readonly string $root,
        private readonly Translator $translator,
        private readonly array $reservedSlugs = [],
        private readonly ?ContentSafetyRepository $safety = null
    ) {
    }

    private ?\Portix\Configuration\SettingsPage $settingsPage = null;

    /** @var list<\Portix\Module\ArticleEditorSection> */
    private array $editorSections = [];

    /**
     * 1.5.1 : sections ajoutées au formulaire d'article par d'autres modules (Affiliation, par exemple).
     *
     * @param list<\Portix\Module\ArticleEditorSection> $sections
     */
    public function usingEditorSections(array $sections): self
    {
        $this->editorSections = array_values(array_filter(
            $sections,
            static fn (mixed $section): bool => $section instanceof \Portix\Module\ArticleEditorSection
        ));
        return $this;
    }

    private bool $trashVisible = true;

    private ?\Portix\Mail\EditorialNotifier $notifier = null;

    /** 1.5.9 : e-mails de relecture, envoyés après la transaction. */
    public function usingNotifier(\Portix\Mail\EditorialNotifier $notifier): self
    {
        $this->notifier = $notifier;
        return $this;
    }

    /** 1.5.9 : module « Protection des contenus » actif (corbeille, « Annuler », versions précédentes). */
    public function usingTrash(bool $visible): self
    {
        $this->trashVisible = $visible;
        return $this;
    }

    /** 1.5.0 : la page du menu et de l'affichage met ses réglages en attente au lieu de les écrire. */
    public function usingSettingsPage(\Portix\Configuration\SettingsPage $page): self
    {
        $this->settingsPage = $page;
        return $this;
    }

    /** @param list<string> $arguments */
    public function handle(\Portix\View\Template $template, array $arguments, UserAccount $user): void
    {
        $this->permissionCategories = null;
        require_once $this->root . '/includes/class/html_sanitizer.class.php';
        require_once $this->root . '/includes/class/image_storage.class.php';

        $template->set('articles_asset_version', trim((string)file_get_contents($this->root . '/var/modules/articles/MODULE-VERSION')));
        $action = (string) ($arguments[2] ?? 'list');
        if (!$user->isAdmin() && !$user->isRedactor()) { $this->deny($template); return; }
        // Admin-articles-pages(-new|-edit|-autosave…) : mêmes actions, appliquées aux pages.
        $this->pageMode = $action === 'pages';
        if ($this->pageMode) {
            $action = (string) ($arguments[3] ?? 'list');
            $arguments = array_values(array_merge(array_slice($arguments, 0, 2), [$action], array_slice($arguments, 4)));
            if (!in_array($action, ['list', 'new', 'edit', 'autosave', 'preview'], true)) { $this->deny($template); return; }
            if (($action === 'list' || $action === 'new') && !$this->categoryAllowed($user, null)) { $this->deny($template); return; }
        }
        if (!$user->isAdmin() && in_array($action, ['order', 'category', 'categories', 'menu', 'series'], true)) { $this->deny($template); return; }
        $targetArticle = isset($arguments[3]) && ctype_digit((string)$arguments[3]) ? $this->articles->find((int)$arguments[3]) : null;
        if ($targetArticle !== null) {
            if ($action === 'edit' && ArticleRepository::isPage($targetArticle) !== $this->pageMode
                && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
                header('Location: ' . $this->editUrl($targetArticle));
                exit;
            }
            $this->pageMode = ArticleRepository::isPage($targetArticle);
        }
        if ($action === 'autosave') {
            $this->autosaveArticle($arguments, $user);
        }
        if (in_array($action, ['edit','preview','status','delete','new','versions','convert'], true)) {
            $targetCategory = $targetArticle === null || $targetArticle['category_id'] === null ? null : (int)$targetArticle['category_id'];
            if ($targetArticle === null && in_array($action, ['new','preview'], true) && !$user->isAdmin()) {
                $hasCategory = $user->articlePermissions()['all_categories'];
                foreach ($this->articles->flattenedCategories() as $category) {
                    $hasCategory = $hasCategory || $this->categoryAllowed($user, (int)$category['id']);
                }
                if (!$user->articlePermissions()['create'] || !$hasCategory) { $this->deny($template); return; }
            } elseif (!$this->allowed($user, $action === 'delete' ? 'delete' : 'edit', $targetArticle, $targetCategory)) {
                $this->deny($template); return;
            }
        }

        $template->set('articles_is_page', $this->pageMode ? '1' : '0');
        $template->set('articles_list_url', $this->listUrl());
        if ($this->pageMode) {
            $this->usePageLabels($template);
        }
        $template->set('articles_can_configure_menu', $user->isAdmin() ? '1' : '0');
        if ($action === 'upload' && ($arguments[3] ?? '') === 'image') {
            $this->uploadImage($user);
        }
        if ($action === 'delete') {
            $this->deleteArticle($arguments, $user);
        }
        if ($action === 'convert') {
            $this->convertArticle($template, $arguments, $user);
            return;
        }
        if ($action === 'status') {
            $this->changeArticleStatus($template, $arguments, $user);
            return;
        }
        if ($action === 'preview') {
            $this->previewArticle($arguments, $user);
        }
        if ($action === 'versions') {
            $this->versions($template, $arguments, $user, $targetArticle);
            return;
        }
        if ($action === 'new' || $action === 'edit') {
            $this->editArticle($template, $arguments, $user, $action === 'new', $targetArticle);
            return;
        }
        if ($action === 'series') {
            (new SeriesAdminController($this->articles, $this->translator, $this->safety, $this->trashVisible, $user->pseudo()))->handle($template, $arguments);
            return;
        }
        if ($action === 'menu') {
            if (!$user->isAdmin()) {
                http_response_code(403);
                $template->setSlot('main', './var/admin/templates/access-denied.tpl');
                return;
            }
            $this->menuSettings($template);
            return;
        }
        if ($action === 'order') {
            $this->ordering($template);
            return;
        }
        if ($action === 'category') {
            $this->handleCategory($template, $arguments, $user);
            return;
        }
        if ($action === 'categories') {
            $this->categoryListing($template, $user);
            return;
        }
        $this->listing($template, $user);
    }

    private function listUrl(): string
    {
        return $this->pageMode ? 'Admin-articles-pages.html' : 'Admin-articles.html';
    }

    /** @param array<string,mixed> $article */
    private function editUrl(array $article): string
    {
        return (ArticleRepository::isPage($article) ? 'Admin-articles-pages-edit-' : 'Admin-articles-edit-') . (int) $article['id'] . '.html';
    }

    /** Libellé « page » quand il existe, sinon celui des articles. */
    private function text(string $key): string
    {
        return $this->translator->text($this->pageMode ? $key . '_page' : $key, $this->translator->text($key));
    }

    private function usePageLabels(\Portix\View\Template $template): void
    {
        foreach (['articles_admin_title', 'articles_admin_introduction', 'articles_admin_summary', 'articles_admin_total', 'articles_admin_published_total', 'articles_new',
            'articles_filter_heading', 'articles_filter_status', 'articles_filter_placeholder', 'articles_filter_result_label',
            'articles_filter_no_matches_label', 'articles_page_navigation', 'articles_page_items', 'articles_delete_title',
            'articles_delete_description', 'articles_delete_confirm', 'articles_review_pending_edit_notice', 'articles_form_help',
            'articles_field_featured_image_help', 'articles_field_share_media_help', 'articles_review_next_step',
            'articles_field_summary_help'] as $key) {
            $template->set($key, $this->text($key));
        }
    }

    private function listing(\Portix\View\Template $template, UserAccount $user): void
    {
        $template->setSlot('main', './var/modules/articles/templates/admin-list.tpl');
        $visibleRows = array_values(array_filter(
            $this->articles->allForAdministration(),
            fn (array $row): bool => ArticleRepository::isPage($row) === $this->pageMode
                && $this->allowed($user, 'edit', $row, $row['category_id'] === null ? null : (int)$row['category_id'])
        ));
        $template->set('articles_total', (string) count($visibleRows));
        if ($this->safety !== null && $this->trashVisible) {
            // Avec la protection des contenus, supprimer met l'article à la corbeille : le dire.
            $template->set('articles_delete_description', $this->text('articles_delete_description_trash'));
            $template->set('articles_delete_confirm', $this->text('articles_delete_confirm_trash'));
        }
        $template->set('articles_published', (string) count(array_filter($visibleRows, static fn (array $row): bool => $row['status'] === 'published')));
        $pendingCount = count(array_filter($visibleRows, static fn (array $row): bool => $row['status'] === 'pending'));
        $template->set('review_pending_count', (string) $pendingCount);
        $template->set('articles_review_admin_shortcut', $user->isAdmin() && $pendingCount > 0 ? '1' : '0');
        $template->set('review_has_rows', $visibleRows === [] ? '0' : '1');
        $template->set('review_empty_help', $this->text($user->isAdmin() ? 'articles_empty_admin' : 'articles_empty_redactor'));
        $template->set('articles_can_create', $user->isAdmin() || $user->articlePermissions()['create'] ? '1' : '0');

        // Search acts only on articles already visible to this account.
        $rawState = $_GET['state'] ?? '';
        $state = is_string($rawState) && in_array($rawState, ['draft', 'pending', 'published'], true) ? $rawState : '';
        $rawQuery = $_GET['q'] ?? '';
        $query = is_string($rawQuery) ? trim(mb_substr($rawQuery, 0, 120, 'UTF-8')) : '';
        require_once __DIR__ . '/ArticleListFilter.php';
        $visibleRows = ArticleListFilter::apply($visibleRows, $state, $query);
        $template->set('articles_filter_query', $query);
        $template->set('articles_filter_all_selected', $state === '' ? 'selected' : '');
        foreach (['draft', 'pending', 'published'] as $choice) {
            $template->set('articles_filter_' . $choice . '_selected', $state === $choice ? 'selected' : '');
        }
        $template->set('articles_filter_count', (string) count($visibleRows));
        $template->set('articles_filter_no_matches', $visibleRows === [] ? '1' : '0');
        $template->set('articles_filter_active', $state !== '' || $query !== '' ? '1' : '0');

        require_once __DIR__ . '/ArticleListPagination.php';
        $rawPage = $_GET['page'] ?? '1';
        $requestedPage = is_string($rawPage) && ctype_digit($rawPage)
            ? (int) min((float) $rawPage, 1000000000)
            : 1;
        $pagination = ArticleListPagination::paginate($visibleRows, $requestedPage);
        $visibleRows = $pagination['rows'];
        $template->set('articles_page_current', (string) $pagination['page']);
        $template->set('articles_page_total', (string) $pagination['pages']);
        $template->set('articles_page_from', (string) $pagination['from']);
        $template->set('articles_page_to', (string) $pagination['to']);
        $template->set('articles_pages_visible', $pagination['pages'] > 1 ? '1' : '0');
        $template->set('articles_page_previous_visible', $pagination['page'] > 1 ? '1' : '0');
        $template->set('articles_page_next_visible', $pagination['page'] < $pagination['pages'] ? '1' : '0');
        $template->set('articles_page_previous_url', ArticleListPagination::pageUrl(max(1, $pagination['page'] - 1), $state, $query, $this->pageMode));
        $template->set('articles_page_next_url', ArticleListPagination::pageUrl(min($pagination['pages'], $pagination['page'] + 1), $state, $query, $this->pageMode));
        $template->set('articles_new_url', ArticleListPagination::editorUrl(null, $pagination['page'], $state, $query, $this->pageMode));


        // « Ajouter au menu » : pour l'administrateur, sur une page publiée que le menu n'a pas encore.
        $inMenu = $this->pageMode && $user->isAdmin() ? $this->articles->menuUrls() : [];
        foreach ($visibleRows as $row) {
            // Fetch only this page's articles so content and action version agree.
            $current = $this->articles->find((int) $row['id']);
            if ($current === null || !$this->allowed($user, 'edit', $current,
                $current['category_id'] === null ? null : (int) $current['category_id'])) {
                continue;
            }
            $row = array_replace($row, $current);
            $version = ArticleReviewPolicy::version($current);
            $status = (string) $row['status'];
            $published = $status === 'published';
            $pending = $status === 'pending';
            $categoryId = $row['category_id'] === null ? null : (int) $row['category_id'];
            $canPublish = $this->allowed($user, 'publish', $row, $categoryId);
            $canEdit = $this->allowed($user, 'edit', $row, $categoryId);
            $canAct = false;
            $next = '';
            $action = '';
            if ($published && $canPublish) {
                $canAct = true; $next = 'draft'; $action = 'articles_make_draft';
            } elseif ($pending && $canPublish && $user->isAdmin()) {
                $canAct = true; $next = 'published'; $action = 'articles_review_approve';
            } elseif (!$pending && !$published && $canPublish) {
                $canAct = true; $next = 'published'; $action = 'articles_publish';
            } elseif (!$pending && !$published && $canEdit) {
                $canAct = true; $next = 'pending'; $action = 'articles_review_request';
            }
            $template->addRow('articlerow', [
                'id' => (string) $row['id'],
                'version' => $version,
                'edit_url' => ArticleListPagination::editorUrl((int)$row['id'], $pagination['page'], $state, $query, $this->pageMode),
                'title' => (string) $row['title'],
                'slug' => (string) $row['slug'],
                'category' => (string) ($row['category_name'] ?: $this->translator->text('articles_uncategorized')),
                'status' => $status === 'draft' && (string) ($row['publish_at'] ?? '') !== ''
                    ? sprintf($this->translator->text('articles_scheduled_on'), \Portix\Support\HumanDate::format((string) $row['publish_at'], $this->translator))
                    : $this->translator->text('articles_status_' . $status, $status),
                'status_class' => $pending || (string) ($row['publish_at'] ?? '') !== '' ? 'state-pending' : ($published ? 'state-enabled' : 'state-draft'),
                'row_class' => $pending ? 'article-row-pending' : '',
                'date' => \Portix\Support\HumanDate::format((string) $row['updated_at'], $this->translator),
                'public_url' => $published ? (string) $row['slug'] . '.html' : '',
                'menu_add_url' => $this->pageMode && $user->isAdmin() && $published && !isset($inMenu[strtolower((string) $row['slug']) . '.html'])
                    ? 'Admin-menu.html?' . http_build_query(['add' => $row['slug'] . '.html', 'label' => mb_substr((string) $row['title'], 0, 100)], '', '&', PHP_QUERY_RFC3986) : '',
                'can_delete' => $this->allowed($user, 'delete', $row, $categoryId) ? '1' : '0',
                'can_publish' => $canAct ? '1' : '0',
                'next_status' => $next,
                'status_action' => $action !== '' ? $this->translator->text($action) : '',
                'status_action_class' => $next === 'draft' ? 'button-make-draft' : 'button-publish',
                'can_send_back' => $pending && $user->isAdmin() ? '1' : '0',
                'review_note' => (string) ($row['review_note'] ?? ''),
            ]);
        }
    }

    private function menuSettings(\Portix\View\Template $template): void
    {
        $message = '';
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            try {
                \PortixSecurity::requirePostWithCsrf();
                if ($this->settingsPage === null || $this->settingsPage->record($_POST) !== []) {
                    throw new RuntimeException('articles_menu_invalid');
                }
                $message = $this->translator->text('config_pending_saved');
            } catch (RuntimeException $error) {
                if ($error->getMessage() === 'security_access_denied') { http_response_code(403); }
                $message = $this->translator->exception($error);
            }
        }
        $settings = $this->articles->menuSettings();
        $display = $this->articles->displaySettings();
        if ($this->settingsPage !== null) {
            $shown = $this->settingsPage->overlay($settings + $display);
            $settings = array_intersect_key($shown, $settings) + $settings;
            $display = array_intersect_key($shown, $display) + $display;
        }
        $template->setSlot('main', './var/modules/articles/templates/admin-menu.tpl');
        $template->set('articles_menu_message', $message);
        $template->set('articles_menu_header_checked', $settings['header_enabled'] ? 'checked' : '');
        $template->set('articles_menu_articles_checked', $settings['show_articles'] ? 'checked' : '');
        foreach (['show_author', 'show_published', 'show_updated'] as $key) {
            $template->set('articles_display_' . $key . '_checked', $display[$key] ? 'checked' : '');
        }
        foreach (['off', 'category', 'book'] as $mode) {
            $template->set(
                'articles_menu_navigation_' . $mode . '_selected',
                $settings['navigation_mode'] === $mode ? 'selected' : ''
            );
        }
    }

    private function ordering(\Portix\View\Template $template): void
    {
        $message = '';
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            try {
                \PortixSecurity::requirePostWithCsrf();
                $this->articles->reorderContent(
                    $this->postedMixedOrderGroups($_POST['content_order'] ?? [])
                );
                $message = $this->translator->text('articles_order_saved');
            } catch (RuntimeException $error) {
                $message = $this->translator->exception($error);
            }
        }

        $organizer = new ArticleOrganizer($this->articles, $this->translator);
        $template->setSlot('main', './var/modules/articles/templates/admin-order.tpl');
        $template->set('articles_order_message', $message);
        $template->set('articles_order_tree', \Portix\View\Html::trusted($organizer->render()));
    }

    /** @param list<string> $arguments */
    private function editArticle(\Portix\View\Template $template, array $arguments, UserAccount $user, bool $isNew, ?array $targetArticle): void
    {
        $id = $isNew ? null : $this->numericId($arguments[3] ?? null);
        require_once __DIR__ . '/ArticleListPagination.php';
        $returnContext = ArticleListPagination::context(
            ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' ? $_POST : $_GET
        );
        $returnUrl = ArticleListPagination::pageUrl(
            $returnContext['page'], $returnContext['state'], $returnContext['query'], $this->pageMode
        );
        require_once __DIR__ . '/PageTemplates.php';
        $language = $this->translator->text('articles_templates_language');
        $pageTemplate = null;
        if ($isNew && $this->pageMode && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
            $choice = is_string($_GET['template'] ?? null) ? $_GET['template'] : '';
            $pageTemplate = PageTemplates::find($language, $choice);
            if ($choice !== 'empty' && $pageTemplate === null) {
                $template->setSlot('main', './var/modules/articles/templates/page-new.tpl');
                foreach (PageTemplates::all($language) as $row) {
                    $template->addRow('pagetemplate', ['id' => $row['id'], 'name' => $row['name'], 'description' => $row['description']]);
                }
                return;
            }
        }
        $existing = $isNew ? null : $targetArticle;
        if (!$isNew && $existing === null) {
            throw new RuntimeException('articles_not_found');
        }
        $draft = $existing ?? [
            'category_id' => null,
            'title' => '',
            'slug' => '',
            'body' => '',
            'status' => 'draft',
            'published_at' => null,
            'author_name' => '',
            'featured_image' => '',
            'share_media' => '',
            'summary' => '',
        ];
        if ($pageTemplate !== null) {
            $draft['title'] = $pageTemplate['title'];
            $draft['body'] = $pageTemplate['body'];
        }
        $incomplete = [];
        $reading = $id === null ? ['toc_enabled'=>false,'related'=>[]] : $this->articles->editorial()->reading($id);
        $tocEnabled = $reading['toc_enabled'];
        $relatedIds = array_map(static fn(array $a): int=>(int)$a['id'], $reading['related']);
        $eligible = null;
        $message = '';

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            try {
                \PortixSecurity::requirePostWithCsrf();
                $title = trim(strip_tags((string) ($_POST['title'] ?? '')));
                $length = function_exists('mb_strlen') ? mb_strlen($title, 'UTF-8') : strlen($title);
                if ($title === '' || $length > 250) {
                    throw new RuntimeException('articles_invalid_title');
                }
                $categoryId = $this->optionalNumericId($_POST['category_id'] ?? null);
                $requestedStatus = is_scalar($_POST['status'] ?? null) ? (string) $_POST['status'] : '';
                // « Publier quand même » : la personne a vu la liste des passages à compléter.
                $anyway = in_array($requestedStatus, ['published_anyway', 'scheduled_anyway'], true);
                if ($anyway) { $requestedStatus = substr($requestedStatus, 0, -strlen('_anyway')); }
                if (isset($_POST['status_anyway']) && is_string($_POST['status_anyway'])) {
                    $anyway = true;
                    $requestedStatus = $_POST['status_anyway'] === 'scheduled' ? 'scheduled' : 'published';
                }
                if (!in_array($requestedStatus, ['draft', 'published', 'scheduled'], true)) {
                    throw new RuntimeException('articles_invalid_status');
                }
                // 1.5.9 : un article programmé reste un brouillon qui porte une date de parution.
                $schedule = $requestedStatus === 'scheduled';
                if ($schedule) { $requestedStatus = 'draft'; }
                // Editors requiring review may submit the saved article directly.
                // An ordinary save of a pending article still returns it to draft.
                $requestReview = isset($_POST['submit_review']) && !$user->isAdmin()
                    && !$user->articlePermissions()['publish'];
                // Modifier un article en relecture annule la demande ; l'administrateur, lui, peut l'accepter ici.
                $approves = $user->isAdmin() && ($schedule || $requestedStatus === 'published');
                $status = $requestReview ? 'pending'
                    : (($existing['status'] ?? '') === 'pending' && !$approves ? 'draft' : $requestedStatus);
                if (!$this->allowed($user, 'edit', $existing, $categoryId)
                    || (($schedule || $status === 'published' || ($existing['status'] ?? '') === 'published') && !$this->allowed($user, 'publish', $existing, $categoryId))) {
                    throw new RuntimeException('security_access_denied');
                }
                $publishAt = null;
                if ($schedule) {
                    if (($existing['status'] ?? '') === 'published') {
                        throw new RuntimeException('articles_schedule_published');
                    }
                    $publishAt = \Portix\Support\SiteTime::fromLocalInput((string) ($_POST['publish_at'] ?? ''));
                    if ($publishAt === null) {
                        throw new RuntimeException('articles_schedule_invalid');
                    }
                    if ($publishAt <= gmdate('Y-m-d H:i:s')) {
                        throw new RuntimeException('articles_schedule_past');
                    }
                }
                $slugSource = trim((string) ($_POST['slug'] ?? ''));
                $slug = $this->articles->uniqueArticleSlug(
                    Slugger::editorial($slugSource !== '' ? $slugSource : $title, 'article', isset($existing['slug']) ? (string) $existing['slug'] : null),
                    $this->reservedSlugs,
                    $id
                );
                $body = \PortixHtmlSanitizer::clean($_POST['content'] ?? '');
                $body = \PortixImageStorage::optimiseReferencedFilenames(
                    $body,
                    $this->root . '/var/uploads/images'
                );
                $authorName = $this->pageMode ? '' : trim(strip_tags((string) ($_POST['author_name'] ?? '')));
                $featuredImage = trim((string) ($_POST['featured_image'] ?? ''));
                $shareMedia = trim((string) ($_POST['share_media'] ?? ''));
                $summary = trim(strip_tags((string) ($_POST['summary'] ?? '')));
                $summaryLength = function_exists('mb_strlen') ? mb_strlen($summary, 'UTF-8') : strlen($summary);
                if ($summaryLength > 170) {
                    throw new RuntimeException('articles_invalid_summary');
                }
                if ((function_exists('mb_strlen') ? mb_strlen($authorName, 'UTF-8') : strlen($authorName)) > 160
                    || strlen($featuredImage) > 500) {
                    throw new RuntimeException('articles_invalid_seo_fields');
                }
                if (!\Portix\Media\LocalImage::allowedChange($featuredImage, (string) ($existing['featured_image'] ?? ''))) {
                    throw new RuntimeException('articles_invalid_featured_image');
                }
                if ($this->pageMode) {
                    $categoryId = null;
                    if (!$anyway && ($status === 'published' || $publishAt !== null)) {
                        $incomplete = PageTemplates::placeholders($body);
                        if ($incomplete !== []) {
                            $template->set('articles_incomplete_status', $publishAt === null ? 'published' : 'scheduled');
                            throw new RuntimeException('articles_page_incomplete');
                        }
                    }
                }
                $now = gmdate('Y-m-d H:i:s');
                $publishedAt = $status === 'published'
                    ? ((string) ($existing['published_at'] ?? '') ?: $now)
                    : null;

                $saveReading = isset($_POST['reading_settings_present']);
                if($saveReading){
                    $eligible = $this->eligibleRelatedArticles($user, $id);
                    $tocEnabled=isset($_POST['toc_enabled']);
                    $raw=$_POST['related']??[];$positions=$_POST['related_positions']??[];
                    if(!is_array($raw)||!is_array($positions))throw new RuntimeException('articles_related_invalid');
                    $submitted=[];
                    foreach($raw as $value){
                        if(!is_scalar($value)||!ctype_digit((string)$value)||!isset($eligible[(int)$value]))throw new RuntimeException('articles_related_invalid');
                        $position=$positions[(int)$value]??0;if(!is_scalar($position)||!ctype_digit((string)$position))throw new RuntimeException('articles_invalid_order');
                        $submitted[]=(int)$value;
                    }
                    usort($submitted,static fn(int $a,int $b): int=>(int)($positions[$a]??0)<=>(int)($positions[$b]??0));
                    $relatedIds=array_merge($submitted,array_values(array_filter($relatedIds,static fn(int $target):bool=>!isset($eligible[$target]))));
                }
                foreach ($this->editorSections as $section) {
                    try {
                        $section->validate($_POST, $id, $user);
                    } catch (RuntimeException $sectionError) {
                        throw new RuntimeException($section->message($sectionError->getMessage()));
                    }
                }
                $savedId = $id;
                $this->articles->transaction(function () use (&$savedId,$id,$categoryId,$title,$slug,$body,$status,$user,$publishedAt,$now,$authorName,$featuredImage,$summary,$shareMedia,$existing,$saveReading,$tocEnabled,$relatedIds,$publishAt): void {
                if ($id === null) {
                    $id = $savedId = $this->articles->createArticle(
                        $categoryId,
                        $title,
                        $slug,
                        $body,
                        $status,
                        $user->pseudo(),
                        $publishedAt,
                        $now,
                        $authorName,
                        $featuredImage,
                        $summary,
                        $shareMedia,
                        $this->pageMode ? 'page' : 'article'
                    );
                } else {
                    if ($this->safety !== null && $existing !== null) {
                        $this->safety->captureRevision('article', $id, $existing, $user->pseudo());
                    }
                    $this->articles->updateArticle(
                        $id,
                        $categoryId,
                        $title,
                        $slug,
                        $body,
                        $status,
                        $publishedAt,
                        $now,
                        $authorName,
                        $featuredImage,
                        $summary,
                        $shareMedia
                    );
                }
                if ($existing !== null) {
                    $this->articles->saveReviewNote($id, null);
                }
                // Toujours écrite : un enregistrement sans « Programmer » retire la programmation.
                $this->articles->setPublishAt($id, $publishAt);
                // Readers see "Mis à jour le" only when the editor signals it on an
                // article that was already published before this save.
                if ($existing !== null && $status === 'published' && ($existing['status'] ?? '') === 'published'
                    && (string) ($existing['published_at'] ?? '') !== '' && isset($_POST['signal_update'])) {
                    $this->articles->markContentUpdated($id, $now);
                }
                if($saveReading)$this->articles->editorial()->saveReading($id,$tocEnabled,$relatedIds);
                foreach ($this->editorSections as $section) {
                    try {
                        $section->save($id, $_POST, $user);
                    } catch (RuntimeException $sectionError) {
                        throw new RuntimeException($section->message($sectionError->getMessage()));
                    }
                }
                });
                $author = (string) ($existing['created_by'] ?? $user->pseudo());
                if ($requestReview && ($existing['status'] ?? '') !== 'pending') {
                    $this->notifier?->reviewRequested($this->pageMode ? 'page' : 'article', (int) $savedId, $title, $user->pseudo());
                } elseif ($publishAt !== null && $publishAt !== ($existing['publish_at'] ?? null)) {
                    $this->notifier?->published('article', $title, $this->listUrl(), $author, $user->pseudo(), $publishAt);
                } elseif ($status === 'published' && ($existing['status'] ?? '') !== 'published') {
                    $this->notifier?->published('article', $title, $slug . '.html', $author, $user->pseudo());
                }
                // Saving the article replaces its private recovery copy.
                $this->articles->autosaves()->delete($this->autosaveAccount($user, $id), $id ?? 0);
                \Portix\Support\Flash::set($publishAt !== null
                    ? sprintf($this->text('articles_flash_scheduled'), \Portix\Support\HumanDate::format($publishAt, $this->translator))
                    : $this->text(match (true) {
                        $requestReview => 'articles_flash_review',
                        $status === 'published' => 'articles_flash_published',
                        default => 'articles_flash_draft_saved',
                    }));
                header('Location: ' . ($requestReview ? $this->listUrl() . '?state=pending' : $returnUrl), true, 303);
                exit;
            } catch (RuntimeException $error) {
                $message = $this->translator->exception($error);
                $draft = [
                    'category_id' => $this->optionalNumericId($_POST['category_id'] ?? null),
                    'title' => (string) ($_POST['title'] ?? ''),
                    'slug' => (string) ($_POST['slug'] ?? ''),
                    'body' => \PortixHtmlSanitizer::clean($_POST['content'] ?? ''),
                    'status' => ($existing['status'] ?? '') === 'published' ? 'published' : 'draft',
                    'publish_at' => \Portix\Support\SiteTime::fromLocalInput((string) ($_POST['publish_at'] ?? '')) ?? ($existing['publish_at'] ?? null),
                    'published_at' => $existing['published_at'] ?? null,
                    'author_name' => trim(strip_tags((string) ($_POST['author_name'] ?? ''))),
                    'featured_image' => trim((string) ($_POST['featured_image'] ?? '')),
                    'share_media' => trim((string) ($_POST['share_media'] ?? '')),
                    'summary' => trim(strip_tags((string) ($_POST['summary'] ?? ''))),
                ];
            }
        }

        $autosaved = $this->articles->autosaves()->load($this->autosaveAccount($user, $id), $id ?? 0);
        // Do not offer a recovery copy based on an older saved revision.
        if ($autosaved !== null && $existing !== null
            && !hash_equals((string) $existing['updated_at'], $autosaved['base_updated_at'])) {
            $autosaved = null;
        }
        $template->set('articles_autosave_url', ($this->pageMode ? 'Admin-articles-pages-autosave' : 'Admin-articles-autosave')
            . ($id === null ? '' : '-' . $id) . '.html');
        $template->set('articles_autosave_base', (string) ($existing['updated_at'] ?? ''));
        $template->set('articles_autosave_snapshot', $autosaved === null ? ''
            : json_encode($autosaved, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
        $sectionsHtml = '';
        $submitted = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' ? $_POST : null;
        foreach ($this->editorSections as $section) {
            try {
                $sectionsHtml .= $section->render($id, $submitted, $user);
            } catch (Throwable $sectionError) {
                error_log('ArticleEditorSection : ' . $sectionError->getMessage());
            }
        }
        $template->set('articles_editor_sections', \Portix\View\Html::trusted($sectionsHtml));
        $template->set('articles_return_url', $returnUrl);
        $template->set('articles_return_page', (string)$returnContext['page']);
        $template->set('articles_return_state', $returnContext['state']);
        $template->set('articles_return_q', $returnContext['query']);
        $template->setSlot('main', './var/modules/articles/templates/admin-form.tpl');
        $template->set('articles_can_publish', $user->isAdmin() || $user->articlePermissions()['publish'] ? '1' : '0');
        $template->set('review_required', !$user->isAdmin() && !$user->articlePermissions()['publish'] ? '1' : '0');
        // 1.5.4 : une personne qui ne peut pas publier ne lit pas « ou publiez l'article ».
        if (!$user->isAdmin() && !$user->articlePermissions()['publish']) {
            $template->set('articles_form_help', $this->translator->text('articles_form_help_review'));
        }
        $template->set('review_is_pending', ($existing['status'] ?? '') === 'pending' ? '1' : '0');
        $template->set('review_note_value', (string) ($existing['review_note'] ?? ''));
        $template->set('articles_form_title', $this->text(
            $isNew ? 'articles_form_new' : 'articles_form_edit'
        ));
        $formBase = $this->pageMode ? 'Admin-articles-pages-' : 'Admin-articles-';
        $template->set('articles_form_action', $isNew ? $formBase . 'new.html' : $formBase . 'edit-' . $id . '.html');
        foreach ($incomplete as $value) {
            $template->addRow('placeholder', ['text' => $value]);
        }
        $template->set('articles_incomplete', $incomplete === [] ? '0' : '1');
        $template->set('articles_legal_warning', $this->pageMode
            && (PageTemplates::isLegal((string) ($draft['slug'] ?? '')) || in_array($pageTemplate['id'] ?? '', ['legal', 'privacy'], true)) ? '1' : '0');
        // Conversion : proposée sur un contenu enregistré, à qui a le droit sur les contenus sans rubrique.
        $template->set('articles_convert_url', !$isNew && $this->categoryAllowed($user, null)
            && (($existing['status'] ?? '') !== 'published' || $this->allowed($user, 'publish', $existing, $categoryId = ($existing['category_id'] === null ? null : (int) $existing['category_id'])))
            ? 'Admin-articles-convert-' . $id . '.html' : '');
        $template->set('articles_convert_version', $isNew ? '' : ArticleReviewPolicy::version($existing));
        $template->set('articles_versions_url', !$isNew && $this->trashVisible && $this->safety !== null
            ? 'Admin-articles-versions-' . $id . '.html' : '');
        $template->set('articles_message', $message);
        $template->set('articles_title_value', (string) $draft['title']);
        $template->set('articles_slug_value', (string) $draft['slug']);
        $template->set('articles_body_value', (string) $draft['body']);
        $template->set('article_toc_checked', $tocEnabled ? 'checked' : '');
        $categoryId = $draft['category_id'] === null ? null : (int)$draft['category_id'];
        $selectedPositions = array_flip($relatedIds);
        $eligible ??= $this->eligibleRelatedArticles($user, $id);
        usort($eligible, static function (array $a, array $b) use ($selectedPositions, $categoryId): int {
            $aSelected = isset($selectedPositions[(int)$a['id']]);
            $bSelected = isset($selectedPositions[(int)$b['id']]);
            if ($aSelected !== $bSelected) { return $aSelected ? -1 : 1; }
            if ($aSelected) { return $selectedPositions[(int)$a['id']] <=> $selectedPositions[(int)$b['id']]; }
            $aSame = $categoryId !== null && (int)($a['category_id'] ?? 0) === $categoryId;
            $bSame = $categoryId !== null && (int)($b['category_id'] ?? 0) === $categoryId;
            if ($aSame !== $bSame) { return $aSame ? -1 : 1; }
            return strnatcasecmp((string)$a['title'], (string)$b['title']) ?: ((int)$a['id'] <=> (int)$b['id']);
        });
        foreach($eligible as $i=>$target)$template->addRow('relationoption',[
            'id'=>(string)$target['id'], 'title'=>(string)$target['title'],
            'category_id'=>(string)($target['category_id'] ?? ''), 'category'=>(string)($target['category_name'] ?: $this->translator->text('articles_uncategorized')),
            'status'=>$this->translator->text('articles_status_'.$target['status']),
            'checked'=>isset($selectedPositions[(int)$target['id']])?'checked':'', 'position'=>(string)$i,
        ]);
        $template->set('articles_author_value', (string) ($draft['author_name'] ?? ''));
        $template->set('articles_signal_update_visible', (($existing['status'] ?? '') === 'published') ? '1' : '0');
        $template->set('articles_featured_image_value', (string) ($draft['featured_image'] ?? ''));
        $template->set('articles_share_media_value', (string) ($draft['share_media'] ?? ''));
        $template->set('articles_summary_value', (string) ($draft['summary'] ?? ''));
        $template->set('articles_field_summary', $this->translator->text('articles_field_summary'));
        $template->set('articles_field_summary_help', $this->translator->text('articles_field_summary_help'));
        $template->set('articles_preview_action', $id === null
            ? $formBase . 'preview.html'
            : 'Admin-articles-preview-' . $id . '.html');
        // 1.5.9 : les boutons dépendent de l'état enregistré ; la touche Entrée déclenche le premier,
        // qui ne retire jamais du site et ne perd jamais une programmation.
        $scheduledAt = (string) ($existing['publish_at'] ?? '');
        $template->set('articles_mode', ($existing['status'] ?? '') === 'published' ? 'published'
            : ($scheduledAt !== '' ? 'scheduled' : 'draft'));
        $template->set('articles_publish_at_value', \Portix\Support\SiteTime::toLocalInput((string) ($draft['publish_at'] ?? '')));
        $template->set('articles_publish_min', \Portix\Support\SiteTime::toLocalInput(gmdate('Y-m-d H:i:s')));
        $template->set('articles_schedule_zone_text', sprintf($this->translator->text('articles_schedule_zone'), str_replace('_', ' ', \Portix\Support\SiteTime::zone()->getName())));
        $template->set('articles_scheduled_notice', $scheduledAt !== ''
            ? sprintf($this->translator->text('articles_scheduled_on'), \Portix\Support\HumanDate::format($scheduledAt, $this->translator)) : '');
        $template->set('articles_options_open', $message !== '' ? '1' : '0');
        $template->set('articles_save_first', $this->translator->text('articles_save_published'));
        if ($this->categoryAllowed($user, null)) {
        $template->addRow('categoryoption', [
            'id' => '',
            'name' => $this->translator->text('articles_uncategorized'),
            'selected' => $draft['category_id'] === null ? 'selected' : '',
        ]);
        }
        foreach ($this->articles->flattenedCategories() as $category) {
            if (!$this->categoryAllowed($user, (int)$category['id'])) { continue; }
            $template->addRow('categoryoption', [
                'id' => (string) $category['id'],
                'name' => (string) $category['indented_name'],
                'selected' => (int) ($draft['category_id'] ?? 0) === (int) $category['id'] ? 'selected' : '',
            ]);
        }
    }

    /** @param list<string> $arguments */
    private function previewArticle(array $arguments, UserAccount $user): never
    {
        \PortixSecurity::requirePostWithCsrf();
        $id = isset($arguments[3]) ? $this->numericId($arguments[3]) : null;
        $existing = $id === null ? null : $this->articles->find($id);
        if ($id !== null && $existing === null) {
            throw new RuntimeException('articles_not_found');
        }

        if (array_key_exists('title', $_POST)) {
            $title = trim(strip_tags((string) ($_POST['title'] ?? '')));
            $categoryId = $this->optionalNumericId($_POST['category_id'] ?? null);
            $body = \PortixHtmlSanitizer::clean($_POST['content'] ?? '');
            $authorName = trim(strip_tags((string) ($_POST['author_name'] ?? '')));
            $featuredImage = trim((string) ($_POST['featured_image'] ?? ''));
            $shareMedia = trim((string) ($_POST['share_media'] ?? ''));
            $summary = trim(strip_tags((string) ($_POST['summary'] ?? '')));
            $slug = trim((string) ($_POST['slug'] ?? ''));
        } elseif ($existing !== null) {
            $title = (string) $existing['title'];
            $categoryId = $existing['category_id'] === null ? null : (int) $existing['category_id'];
            $body = (string) $existing['body'];
            $authorName = (string) ($existing['author_name'] ?? '');
            $featuredImage = (string) ($existing['featured_image'] ?? '');
            $shareMedia = (string) ($existing['share_media'] ?? '');
            $summary = (string) ($existing['summary'] ?? '');
            $slug = (string) $existing['slug'];
        } else {
            $title = '';
            $categoryId = null;
            $body = '';
            $authorName = '';
            $featuredImage = '';
            $shareMedia = '';
            $summary = '';
            $slug = '';
        }
        if (!$this->allowed($user, 'edit', $existing, $categoryId)) { http_response_code(403); throw new RuntimeException('security_access_denied'); }
        if ($title === '') {
            $title = $this->translator->text('content_preview_untitled');
        }
        $now = gmdate('Y-m-d H:i:s');
        $token = (new \Portix\Preview\SessionPreviewStore())->create('article', [
            'title' => $title,
            'slug' => $slug,
            'category_id' => $categoryId,
            'body' => $body,
            'toc_enabled' => array_key_exists('reading_settings_present', $_POST) ? isset($_POST['toc_enabled']) : ($id === null ? false : $this->articles->editorial()->reading($id)['toc_enabled']),
            'summary' => $summary,
            'author_name' => $authorName,
            'featured_image' => $featuredImage,
            'share_media' => $shareMedia,
            'created_by' => (string) ($existing['created_by'] ?? $user->pseudo()),
            'published_at' => (string) ($existing['published_at'] ?? $now),
            'updated_at' => $now,
            'kind' => $this->pageMode ? 'page' : 'article',
        ]);
        header('Location: articles-preview-' . $token . '.html');
        exit;
    }

    /**
     * Versions précédentes d'un article (1.5.9) : les lire, ou en restaurer le contenu.
     *
     * @param list<string> $arguments
     */
    private function versions(\Portix\View\Template $template, array $arguments, UserAccount $user, ?array $article): void
    {
        if ($this->safety === null || !$this->trashVisible || $article === null) {
            http_response_code(404);
            $template->setSlot('main', './var/admin/templates/not-found.tpl');
            return;
        }
        $id = (int) $article['id'];
        $categoryId = $article['category_id'] === null ? null : (int) $article['category_id'];
        $message = '';
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            try {
                \PortixSecurity::requirePostWithCsrf();
                $revision = $this->safety->revisionOf('article', $id, $this->numericId($_POST['version'] ?? null));
                if ($revision === null) {
                    throw new RuntimeException('safety_revision_not_found');
                }
                $action = (string) ($_POST['version_action'] ?? '');
                if ($action === 'read') {
                    $old = $revision['snapshot'];
                    $token = (new \Portix\Preview\SessionPreviewStore())->create('article', [
                        'title' => (string) ($old['title'] ?? ''), 'slug' => (string) $article['slug'],
                        'category_id' => $categoryId, 'body' => \PortixHtmlSanitizer::clean((string) ($old['body'] ?? '')),
                        'toc_enabled' => $this->articles->editorial()->reading($id)['toc_enabled'],
                        'summary' => (string) ($old['summary'] ?? ''), 'author_name' => (string) ($article['author_name'] ?? ''),
                        'featured_image' => (string) ($old['featured_image'] ?? ''), 'share_media' => (string) ($old['share_media'] ?? ''),
                        'created_by' => (string) $article['created_by'],
                        'published_at' => (string) ($article['published_at'] ?? gmdate('Y-m-d H:i:s')),
                        'updated_at' => (string) $revision['created_at'],
                        'kind' => (string) ($article['kind'] ?? 'article'),
                    ]);
                    header('Location: articles-preview-' . $token . '.html');
                    exit;
                }
                if ($action !== 'restore') {
                    throw new RuntimeException('articles_invalid_status');
                }
                if (($article['status'] ?? '') === 'published' && !$this->allowed($user, 'publish', $article, $categoryId)) {
                    throw new RuntimeException('security_access_denied');
                }
                ArticleReviewPolicy::assertVersion($article, $_POST['article_version'] ?? null);
                $this->safety->restoreRevision((int) $revision['id'], $user->pseudo());
                $this->articles->autosaves()->delete($user->pseudo(), $id);
                \Portix\Support\Flash::set($this->translator->text('versions_flash_restored'));
                header('Location: Admin-articles-edit-' . $id . '.html', true, 303);
                exit;
            } catch (RuntimeException $error) {
                $message = $this->translator->exception($error);
            }
        }
        \Portix\Controller\Admin\VersionsPage::render($template, $this->translator, $this->safety->revisionsFor('article', $id), [
            'title' => (string) $article['title'],
            'action' => 'Admin-articles-versions-' . $id . '.html',
            'back' => 'Admin-articles-edit-' . $id . '.html',
            'guard_name' => 'article_version',
            'guard_value' => ArticleReviewPolicy::version($article),
            'message' => $message,
        ]);
    }

    /** @param list<string> $arguments */
    private function deleteArticle(array $arguments, UserAccount $user): never
    {
        \PortixSecurity::requirePostWithCsrf();
        $id = $this->numericId($arguments[3] ?? null);
        $existing = $this->articles->find($id);
        if ($existing === null) {
            throw new RuntimeException('articles_not_found');
        }
        if (!$this->allowed($user, 'delete', $existing, $existing['category_id'] === null ? null : (int)$existing['category_id'])) { throw new RuntimeException('security_access_denied'); }
        if ($this->safety !== null) {
            $trashId = $this->safety->trashContent('article', $id, $user->pseudo(), fn () => $this->articles->deleteArticle($id));
        } else {
            $trashId = 0;
            $this->articles->deleteArticle($id);
        }
        $undoable = $trashId > 0 && $this->trashVisible;
        \Portix\Support\Flash::set(
            $this->text($undoable ? 'articles_flash_trashed' : 'articles_flash_deleted'),
            $undoable ? \Portix\Support\Flash::undo($trashId, $this->pageMode ? 'pages' : 'articles', $this->translator->text('flash_undo')) : null
        );
        header('Location: ' . $this->listUrl());
        exit;
    }

    /** @param list<string> $arguments */
    private function changeArticleStatus(\Portix\View\Template $template, array $arguments, UserAccount $user): void
    {
        \PortixSecurity::requirePostWithCsrf();
        $status = is_scalar($_POST['status'] ?? null) ? (string) $_POST['status'] : '';
        $id = $this->numericId($arguments[3] ?? null);

        // Publier depuis la liste une page encore à compléter : la liste des passages d'abord.
        $target = $this->articles->find($id);
        if ($status === 'published' && $target !== null && ArticleRepository::isPage($target) && !isset($_POST['publish_incomplete'])
            && $this->allowed($user, 'publish', $target, null)) {
            require_once __DIR__ . '/PageTemplates.php';
            $incomplete = PageTemplates::placeholders((string) $target['body']);
            if ($incomplete !== []) {
                $template->setSlot('main', './var/modules/articles/templates/page-incomplete.tpl');
                $template->set('incomplete_title', (string) $target['title']);
                $template->set('incomplete_action', 'Admin-articles-status-' . $id . '.html');
                $template->set('incomplete_edit_url', $this->editUrl($target));
                $template->set('incomplete_version', is_string($_POST['article_version'] ?? null) ? $_POST['article_version'] : '');
                foreach ($incomplete as $value) {
                    $template->addRow('placeholder', ['text' => $value]);
                }
                return;
            }
        }

        try {
            $notice = null;
            $this->articles->transaction(function () use ($id, $user, $status, &$notice): void {
                // Read, compare, check permissions and write in the same transaction.
                $existing = $this->articles->find($id);
                if ($existing === null) {
                    throw new RuntimeException('articles_review_changed');
                }
                $categoryId = $existing['category_id'] === null ? null : (int) $existing['category_id'];
                $canPublish = $this->allowed($user, 'publish', $existing, $categoryId);
                $canEdit = $this->allowed($user, 'edit', $existing, $categoryId);
                ArticleReviewPolicy::assertVersion($existing, $_POST['article_version'] ?? null);
                $note = ArticleReviewPolicy::transition(
                    (string) $existing['status'], $status, $user->isAdmin(), $canEdit, $canPublish,
                    (string) ($_POST['review_note'] ?? '')
                );
                if ($this->safety !== null) {
                    $this->safety->captureRevision('article', $id, $existing, $user->pseudo());
                }
                $this->articles->updateArticleStatus($id, $status, gmdate('Y-m-d H:i:s'));
                $this->articles->saveReviewNote($id, $note);
                $notice = ['was' => (string) $existing['status'], 'title' => (string) $existing['title'],
                    'slug' => (string) $existing['slug'], 'author' => (string) $existing['created_by'], 'note' => (string) $note];
            });
        } catch (RuntimeException $error) {
            $locked = $error instanceof \PDOException && in_array(
                (int) ($error->errorInfo[1] ?? 0), [5, 6], true
            );
            if ($error->getMessage() !== 'articles_review_changed' && !$locked) {
                throw $error;
            }
            http_response_code(409);
            $template->setSlot('main', './var/modules/articles/templates/review-conflict.tpl');
            return;
        }
        if ($notice !== null && $status === 'pending' && $notice['was'] !== 'pending') {
            $this->notifier?->reviewRequested($this->pageMode ? 'page' : 'article', $id, $notice['title'], $user->pseudo());
        } elseif ($notice !== null && $status === 'published' && $notice['was'] !== 'published') {
            $this->notifier?->published('article', $notice['title'], $notice['slug'] . '.html', $notice['author'], $user->pseudo());
        } elseif ($notice !== null && $status === 'draft' && $notice['was'] === 'pending' && $notice['note'] !== '') {
            $this->notifier?->returned('article', $id, $notice['title'], $notice['author'], $user->pseudo(), $notice['note']);
        }
        \Portix\Support\Flash::set($this->text(match ($status) {
            'published' => 'articles_flash_published',
            'pending' => 'articles_flash_review',
            default => 'articles_flash_back_to_draft',
        }));
        header('Location: ' . $this->listUrl());
        exit;
    }

    /** « En faire une page » / « En faire un article » : une version est gardée avant le changement. */
    private function convertArticle(\Portix\View\Template $template, array $arguments, UserAccount $user): void
    {
        \PortixSecurity::requirePostWithCsrf();
        $id = $this->numericId($arguments[3] ?? null);
        try {
            $converted = $this->articles->transaction(function () use ($id, $user): array {
                $existing = $this->articles->find($id);
                if ($existing === null) {
                    throw new RuntimeException('articles_review_changed');
                }
                ArticleReviewPolicy::assertVersion($existing, $_POST['article_version'] ?? null);
                $categoryId = $existing['category_id'] === null ? null : (int) $existing['category_id'];
                if (!$this->allowed($user, 'edit', $existing, $categoryId) || !$this->categoryAllowed($user, null)
                    || (($existing['status'] ?? '') === 'published' && !$this->allowed($user, 'publish', $existing, $categoryId))) {
                    throw new RuntimeException('security_access_denied');
                }
                if ($this->safety !== null) {
                    $this->safety->captureRevision('article', $id, $existing, $user->pseudo());
                }
                $this->articles->convertKind($id, ArticleRepository::isPage($existing) ? 'article' : 'page', gmdate('Y-m-d H:i:s'));
                return (array) $this->articles->find($id);
            });
        } catch (RuntimeException $error) {
            if ($error->getMessage() !== 'articles_review_changed') {
                throw $error;
            }
            http_response_code(409);
            $template->setSlot('main', './var/modules/articles/templates/review-conflict.tpl');
            return;
        }
        $this->pageMode = ArticleRepository::isPage($converted);
        $this->articles->autosaves()->delete($user->pseudo(), $id);
        \Portix\Support\Flash::set($this->translator->text($this->pageMode ? 'articles_flash_to_page' : 'articles_flash_to_article'));
        header('Location: ' . $this->editUrl($converted), true, 303);
        exit;
    }

    /** @param list<string> $arguments */
    private function handleCategory(\Portix\View\Template $template, array $arguments, UserAccount $user): void
    {
        $categoryAction = (string) ($arguments[3] ?? 'list');
        if ($categoryAction === 'delete') {
            if (!$user->isAdmin()) {
                throw new RuntimeException('articles_delete_forbidden');
            }
            \PortixSecurity::requirePostWithCsrf();
            $id = $this->numericId($arguments[4] ?? null);
            $existing = $this->articles->findCategory($id);
            if ($existing === null) { throw new RuntimeException('articles_category_not_found'); }
            if ($this->safety !== null) {
                $trashId = $this->safety->trashContent('article_category', $id, $user->pseudo(), fn () => $this->articles->deleteCategory($id));
            } else {
                $trashId = 0;
                $this->articles->deleteCategory($id);
            }
            $undoable = $trashId > 0 && $this->trashVisible;
            \Portix\Support\Flash::set(
                $this->translator->text($undoable ? 'articles_flash_category_trashed' : 'articles_flash_category_deleted'),
                $undoable ? \Portix\Support\Flash::undo($trashId, 'categories', $this->translator->text('flash_undo')) : null
            );
            header('Location: Admin-articles-categories.html');
            exit;
        }
        if ($categoryAction === 'new' || $categoryAction === 'edit') {
            $this->editCategory($template, $arguments, $categoryAction === 'new');
            return;
        }
        $this->categoryListing($template, $user);
    }

    private function categoryListing(\Portix\View\Template $template, UserAccount $user): void
    {
        $template->setSlot('main', './var/modules/articles/templates/admin-categories.tpl');
        if ($this->safety !== null && $this->trashVisible) {
            $template->set('articles_category_delete_description', $this->translator->text('articles_category_delete_description_trash'));
            $template->set('articles_delete_confirm', $this->translator->text('articles_delete_confirm_trash'));
        }
        foreach ($this->articles->flattenedCategories() as $category) {
            $visible = $this->articles->isCategoryVisibleOnSite((int) $category['id']);
            $template->addRow('categoryrow', [
                'id' => (string) $category['id'],
                'name' => (string) $category['indented_name'],
                'slug' => (string) $category['slug'],
                'count' => (string) $category['article_count'],
                'can_delete' => $user->isAdmin() ? '1' : '0',
                'is_visible' => $visible ? '1' : '0',
                'visibility' => $this->translator->text(
                    $visible ? 'articles_category_shown' : 'articles_category_hidden'
                ),
                'visibility_class' => $visible ? 'state-enabled' : 'state-draft',
            ]);
        }
    }

    /** @param list<string> $arguments */
    private function editCategory(\Portix\View\Template $template, array $arguments, bool $isNew): void
    {
        $id = $isNew ? null : $this->numericId($arguments[4] ?? null);
        $existing = $id === null ? null : $this->articles->findCategory($id);
        if (!$isNew && $existing === null) {
            throw new RuntimeException('articles_category_not_found');
        }
        $draft = $existing ?? ['name' => '', 'slug' => '', 'parent_id' => null, 'is_visible' => 1, 'description' => ''];
        $message = '';

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            try {
                \PortixSecurity::requirePostWithCsrf();
                $name = trim(strip_tags((string) ($_POST['name'] ?? '')));
                $length = function_exists('mb_strlen') ? mb_strlen($name, 'UTF-8') : strlen($name);
                if ($name === '' || $length > 150) {
                    throw new RuntimeException('articles_category_invalid_name');
                }
                $slugSource = trim((string) ($_POST['slug'] ?? ''));
                $slug = $this->articles->uniqueCategorySlug(
                    Slugger::editorial($slugSource !== '' ? $slugSource : $name, 'categorie', isset($existing['slug']) ? (string) $existing['slug'] : null),
                    $id
                );
                $parentId = $this->optionalNumericId($_POST['parent_id'] ?? null);
                $isVisible = isset($_POST['is_visible']);
                $description = trim(strip_tags((string) ($_POST['description'] ?? '')));
                $descriptionLength = function_exists('mb_strlen')
                    ? mb_strlen($description, 'UTF-8')
                    : strlen($description);
                $shareImage = trim(strip_tags((string) ($_POST['share_image'] ?? '')));
                if (strlen($shareImage) > 500
                    || !\Portix\Media\LocalImage::allowedChange($shareImage, (string) ($existing['share_image'] ?? ''))) {
                    throw new RuntimeException('articles_category_invalid_share_image');
                }
                if ($descriptionLength > 170) {
                    throw new RuntimeException('articles_category_invalid_description');
                }
                if ($id === null) {
                    $newCategoryId = $this->articles->createCategory($name, $slug, $parentId, $isVisible, $description);
                    $this->articles->setCategoryShareImage($newCategoryId, $shareImage);
                } else {
                    $this->articles->updateCategory($id, $name, $slug, $parentId, $isVisible, $description);
                    $this->articles->setCategoryShareImage($id, $shareImage);
                }
                header('Location: Admin-articles-categories.html');
                exit;
            } catch (RuntimeException $error) {
                $message = $this->translator->exception($error);
                $draft = [
                    'name' => (string) ($_POST['name'] ?? ''),
                    'slug' => (string) ($_POST['slug'] ?? ''),
                    'parent_id' => $this->optionalNumericId($_POST['parent_id'] ?? null),
                    'is_visible' => isset($_POST['is_visible']) ? 1 : 0,
                    'description' => trim(strip_tags((string) ($_POST['description'] ?? ''))),
                    'share_image' => trim(strip_tags((string) ($_POST['share_image'] ?? ''))),
                ];
            }
        }

        $template->setSlot('main', './var/modules/articles/templates/admin-category-form.tpl');
        $template->set('articles_category_form_title', $this->translator->text(
            $isNew ? 'articles_category_new' : 'articles_category_edit'
        ));
        $template->set('articles_category_form_action', $isNew
            ? 'Admin-articles-category-new.html'
            : 'Admin-articles-category-edit-' . $id . '.html');
        $template->set('articles_message', $message);
        $template->set('articles_category_name_value', (string) $draft['name']);
        $template->set('articles_category_slug_value', (string) $draft['slug']);
        $template->set('articles_category_visible_checked', !empty($draft['is_visible']) ? 'checked' : '');
        $template->set('articles_category_description', $this->translator->text('articles_category_description'));
        $template->set(
            'articles_category_description_help',
            $this->translator->text('articles_category_description_help')
        );
        $template->set('articles_category_description_value', (string) ($draft['description'] ?? ''));
        $template->set('articles_category_share_image', $this->translator->text('articles_category_share_image'));
        $template->set('articles_category_share_image_help', $this->translator->text('articles_category_share_image_help'));
        $template->set('articles_category_share_image_value', (string) ($draft['share_image'] ?? ''));
        $template->addRow('parentoption', [
            'id' => '',
            'name' => $this->translator->text('articles_category_no_parent'),
            'selected' => $draft['parent_id'] === null ? 'selected' : '',
        ]);
        foreach ($this->articles->flattenedCategories($id) as $category) {
            $template->addRow('parentoption', [
                'id' => (string) $category['id'],
                'name' => (string) $category['indented_name'],
                'selected' => (int) ($draft['parent_id'] ?? 0) === (int) $category['id'] ? 'selected' : '',
            ]);
        }
    }

    /**
     * Stores a private recovery snapshot. It never creates, edits or publishes an article.
     * The manual save remains the only way to update public content.
     * @param list<string> $arguments
     */
    private function autosaveArticle(array $arguments, UserAccount $user): never
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !\PortixSecurity::csrfIsValid()) {
            $this->json(403, ['ok' => false, 'error' => 'Requête refusée.']);
        }
        $rawId = (string) ($arguments[3] ?? '');
        if ($rawId !== '' && (!ctype_digit($rawId) || (int) $rawId < 1)) {
            $this->json(400, ['ok' => false, 'error' => 'Article invalide.']);
        }
        $id = $rawId === '' ? 0 : (int) $rawId;
        $article = $id > 0 ? $this->articles->find($id) : null;
        if ($id > 0 && $article === null) {
            $this->json(404, ['ok' => false, 'error' => 'Article introuvable.']);
        }
        $category = $_POST['category_id'] ?? '';
        if (!is_scalar($category) || ($category !== '' && (!ctype_digit((string)$category) || (int)$category < 1))) {
            $this->json(400, ['ok' => false, 'error' => 'Catégorie invalide.']);
        }
        $categoryId = $category === '' ? null : (int) $category;
        if ($article !== null) {
            if (!$this->allowed($user, 'edit', $article, $categoryId)) {
                $this->json(403, ['ok' => false, 'error' => 'Accès refusé.']);
            }
        } elseif (!$user->isAdmin() && (!$user->articlePermissions()['create']
                || !$this->categoryAllowed($user, $categoryId))) {
            $this->json(403, ['ok' => false, 'error' => 'Accès refusé.']);
        }
        $base = $_POST['base_updated_at'] ?? '';
        if (!is_string($base)) {
            $this->json(400, ['ok' => false, 'error' => 'Version invalide.']);
        }
        if ($article !== null && !hash_equals((string)$article['updated_at'], $base)) {
            $this->json(409, ['ok' => false, 'error' => 'Cet article a été modifié ailleurs.']);
        }
        $fields = [];
        foreach (['title', 'slug', 'category_id', 'content', 'summary', 'author_name', 'featured_image', 'share_media'] as $key) {
            $value = $_POST[$key] ?? '';
            if (!is_string($value)) {
                $this->json(400, ['ok' => false, 'error' => 'Données invalides.']);
            }
            $fields[$key] = $value;
        }
        $fields['toc_enabled'] = isset($_POST['toc_enabled']) ? '1' : '0';
        $related = $_POST['related'] ?? [];
        $positions = $_POST['related_positions'] ?? [];
        if (!is_array($related) || !is_array($positions) || count($related) > 2000 || count($positions) > 2000) {
            $this->json(400, ['ok' => false, 'error' => 'Liste de liens invalide.']);
        }
        $fields['related'] = [];
        foreach ($related as $value) {
            if (!is_scalar($value) || !ctype_digit((string)$value)) {
                $this->json(400, ['ok' => false, 'error' => 'Lien invalide.']);
            }
            $fields['related'][] = (string)$value;
        }
        $fields['related_positions'] = [];
        foreach ($positions as $key => $value) {
            if (!ctype_digit((string)$key) || !is_scalar($value) || !ctype_digit((string)$value)) {
                $this->json(400, ['ok' => false, 'error' => 'Ordre invalide.']);
            }
            $fields['related_positions'][(string)$key] = (string)$value;
        }
        try {
            $this->articles->autosaves()->save($this->autosaveAccount($user, $id === 0 ? null : $id), $id, $fields, $base);
            $this->json(200, ['ok' => true, 'saved_at' => gmdate('H:i')]);
        } catch (\Throwable $error) {
            error_log((string)$error);
            $this->json(500, ['ok' => false, 'error' => 'Sauvegarde automatique impossible.']);
        }
    }

    /** Un article et une page pas encore enregistrés gardent chacun leur copie de récupération. */
    private function autosaveAccount(UserAccount $user, ?int $id): string
    {
        return $user->pseudo() . ($id === null && $this->pageMode ? "\npage" : '');
    }

    private function uploadImage(UserAccount $user): never
    {
        if (!$user->isAdmin() && !$user->isRedactor()) {
            $this->json(403, ['ok' => false, 'error' => $this->translator->text('security_access_denied')]);
        }
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' || !\PortixSecurity::csrfIsValid()) {
            $this->json(403, ['ok' => false, 'error' => $this->translator->text('security_invalid_csrf')]);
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
    private function eligibleRelatedArticles(UserAccount $user, ?int $id): array
    {
        $eligible = [];
        foreach ($this->articles->relatedArticleCandidates() as $candidate) {
            $candidateId = (int) $candidate['id'];
            $categoryId = $candidate['category_id'] === null ? null : (int) $candidate['category_id'];
            if ($candidateId !== $id && ($candidate['status'] === 'published'
                || $this->allowed($user, 'edit', $candidate, $categoryId))) {
                $eligible[$candidateId] = $candidate;
            }
        }
        return $eligible;
    }

    private function categoryAllowed(UserAccount $user, ?int $id): bool
    {
        return $user->isAdmin() || \Portix\Domain\ArticlePermissions::category($user->articlePermissions(), $id,
            $this->permissionCategories ??= $this->articles->flattenedCategories());
    }
    private function allowed(UserAccount $user, string $action, ?array $article, ?int $target): bool
    {
        return $user->isAdmin() || \Portix\Domain\ArticlePermissions::allows($user, $action, $article, $target,
            $this->permissionCategories ??= $this->articles->flattenedCategories());
    }
    private function numericId(mixed $value): int
    {
        if (!is_scalar($value) || ctype_digit((string) $value) !== true || (int) $value < 1) {
            throw new RuntimeException('articles_invalid_id');
        }
        return (int) $value;
    }

    private function optionalNumericId(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        return $this->numericId($value);
    }

    /** @return array<string, list<string>> */
    private function postedMixedOrderGroups(mixed $value): array
    {
        if (!is_array($value)) {
            throw new RuntimeException('articles_invalid_order');
        }
        $groups = [];
        foreach ($value as $group => $tokens) {
            $group = (string) $group;
            if (($group !== 'root' && !ctype_digit($group)) || !is_array($tokens)) {
                throw new RuntimeException('articles_invalid_order');
            }
            $groups[$group] = [];
            foreach ($tokens as $token) {
                if (!is_scalar($token)
                    || !preg_match('/^(article|category):[1-9][0-9]*$/D', (string) $token)) {
                    throw new RuntimeException('articles_invalid_order');
                }
                $groups[$group][] = (string) $token;
            }
        }
        return $groups;
    }

}
