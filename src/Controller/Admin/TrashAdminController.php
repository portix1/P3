<?php
declare(strict_types=1);

namespace Portix\Controller\Admin;

use Portix\Domain\ArticlePermissions;
use Portix\Domain\UserAccount;
use Portix\Observability\EventLogger;
use Portix\Repository\ContentSafetyRepository;
use Portix\Support\Flash;
use Portix\Support\HumanDate;
use Portix\Support\Translator;
use Portix\View\Template;
use RuntimeException;
use Throwable;

/**
 * « Récupérer un contenu supprimé » (Admin-trash.html, P3 1.5.9). L'administrateur voit et efface tout ;
 * un rédacteur qui peut supprimer ses articles récupère seulement ceux qu'il a lui-même supprimés.
 */
final class TrashAdminController
{
    private const BACK = [
        'articles' => 'Admin-articles.html',
        'pages' => 'Admin-articles-pages.html',
        'news' => 'Admin-news.html',
        'categories' => 'Admin-articles-categories.html',
        'series' => 'Admin-articles-series.html',
    ];

    /** @param list<array<string, mixed>> $categories catégories d'articles (droits du rédacteur) */
    public function __construct(
        private readonly ContentSafetyRepository $safety,
        private readonly Translator $translator,
        private readonly array $categories,
        private readonly EventLogger $logger,
        private readonly string $requestId = ''
    ) {
    }

    /** Un rédacteur n'a la corbeille que s'il peut supprimer ses articles. */
    public static function mayOpen(UserAccount $user): bool
    {
        return $user->isAdmin() || ($user->isRedactor() && $user->articlePermissions()['delete_own']);
    }

    public function handle(Template $template, UserAccount $user): void
    {
        if (!self::mayOpen($user)) {
            $this->deny($template);
            return;
        }
        $message = '';
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            try {
                \PortixSecurity::requirePostWithCsrf();
                $action = is_string($_POST['trash_action'] ?? null) ? $_POST['trash_action'] : '';
                if ($action === 'restore') {
                    $this->restore($user);
                }
                if ($action !== 'delete' && $action !== 'empty') {
                    throw new RuntimeException('safety_invalid_type');
                }
                if (!$user->isAdmin()) {
                    $this->deny($template);
                    return;
                }
                // La page est hors de la Configuration : elle demande elle-même le mot de passe (mise en file).
                \PortixSecurity::requireConfirmation($user, 'trash.' . $action);
                $action === 'delete' ? $this->delete($user) : $this->emptyAll($user);
            } catch (Throwable $error) {
                $message = $this->translator->exception($error);
            }
        }
        $this->listing($template, $user, $message);
    }

    private function restore(UserAccount $user): never
    {
        $entry = $this->entry((int) ($_POST['id'] ?? 0));
        if (!$this->mayRestore($user, $entry)) {
            throw new RuntimeException('security_access_denied');
        }
        $mayPublish = $this->mayPublish($user, $entry);
        $result = $this->safety->restoreTrash((int) $entry['id'], $mayPublish);
        $this->log($user, 'trash.restore', $result['type'], $result['title'], $result['id']);
        $message = sprintf($this->translator->text($result['status'] === 'draft' ? 'trash_restored_draft' : 'trash_restored'), $result['title']);
        if ($result['slugChanged']) {
            $message .= ' ' . sprintf($this->translator->text('trash_restored_slug'), $result['slug']);
        }
        $back = is_string($_POST['back'] ?? null) ? $_POST['back'] : '';
        if (isset(self::BACK[$back])) {
            $message = $this->translator->text('trash_undone') . ' ' . $message;
        }
        Flash::set($message);
        header('Location: ' . (self::BACK[$back] ?? 'Admin-trash.html'), true, 303);
        exit;
    }

    private function delete(UserAccount $user): never
    {
        $entry = $this->entry((int) ($_POST['id'] ?? 0));
        $this->safety->deleteTrashPermanently((int) $entry['id']);
        $this->log($user, 'trash.delete', (string) $entry['content_type'], (string) $entry['title'], (int) $entry['original_id']);
        Flash::set(sprintf($this->translator->text('trash_deleted'), (string) $entry['title']));
        header('Location: Admin-trash.html', true, 303);
        exit;
    }

    private function emptyAll(UserAccount $user): never
    {
        $count = $this->safety->emptyTrash((int) ($_POST['max_id'] ?? 0));
        $this->logger->audit($user->pseudo(), 'trash.empty', 'trash', ['count' => $count], $this->requestId);
        Flash::set(sprintf($this->translator->text('trash_emptied'), $count));
        header('Location: Admin-trash.html', true, 303);
        exit;
    }

    private function listing(Template $template, UserAccount $user, string $message): void
    {
        $template->setSlot('main', './var/admin/templates/trash.tpl');
        $rows = array_values(array_filter($this->safety->trash(), fn (array $e): bool => $this->mayRestore($user, $e)));
        $types = ContentSafetyRepository::TRASH_TYPES;
        $filter = is_string($_GET['type'] ?? null) && in_array($_GET['type'], $types, true) && $user->isAdmin() ? $_GET['type'] : '';
        $template->set('trash_message', $message);
        $template->set('trash_is_admin', $user->isAdmin() ? '1' : '0');
        $template->set('trash_count', (string) count($rows));
        $template->set('trash_max_id', (string) ($rows === [] ? 0 : max(array_map(static fn (array $r): int => (int) $r['id'], $rows))));
        $template->set('trash_all_selected', $filter === '' ? 'selected' : '');
        foreach ($types as $type) {
            $template->addRow('trashfilter', ['value' => $type, 'label' => $this->translator->text('safety_' . $type), 'selected' => $filter === $type ? 'selected' : '']);
        }
        $settings = $this->safety->settings();
        $shown = 0;
        foreach ($rows as $row) {
            if ($filter !== '' && $row['content_type'] !== $filter) {
                continue;
            }
            $shown++;
            $type = (string) $row['content_type'];
            $effect = 'trash_effect_back';
            if ($type === 'article' || $type === 'news') {
                try {
                    $state = $this->safety->restoredState($type, $this->safety->snapshotOf($row), $this->mayPublish($user, $row));
                    $effect = ($state['status'] ?? '') === 'published' ? 'trash_effect_online' : 'trash_effect_draft';
                } catch (Throwable) {
                    $effect = 'trash_effect_draft';
                }
            }
            $expires = $settings['trash_never_auto']
                ? $this->translator->text('trash_kept_forever')
                : sprintf($this->translator->text('trash_expires'), HumanDate::format(
                    gmdate('Y-m-d H:i:s', strtotime((string) $row['deleted_at'] . ' UTC +' . $settings['trash_retention_days'] . ' days')),
                    $this->translator
                ));
            $template->addRow('trashrow', [
                'id' => (string) $row['id'],
                'title' => (string) $row['title'],
                'type' => $this->translator->text($type === 'article' && ($this->safety->snapshotOf($row)['kind'] ?? '') === 'page'
                    ? 'safety_page' : 'safety_' . $type),
                'deleted' => sprintf($this->translator->text('trash_deleted_by'), HumanDate::format((string) $row['deleted_at'], $this->translator), (string) $row['deleted_by']),
                'expires' => $expires,
                'effect' => $this->translator->text($effect),
                'is_admin' => $user->isAdmin() ? '1' : '0',
            ]);
        }
        $template->set('trash_any', $shown > 0 ? '1' : '0');
    }

    /** @return array<string, mixed> */
    private function entry(int $id): array
    {
        $entry = $this->safety->trashEntry($id);
        if ($entry === null) {
            throw new RuntimeException('safety_trash_not_found');
        }
        return $entry;
    }

    /** @param array<string, mixed> $entry */
    private function mayRestore(UserAccount $user, array $entry): bool
    {
        if ($user->isAdmin()) {
            return true;
        }
        if ($entry['content_type'] !== 'article' || $entry['deleted_by'] !== $user->pseudo()) {
            return false;
        }
        $snapshot = $this->safety->snapshotOf($entry);
        return ($snapshot['created_by'] ?? '') === $user->pseudo()
            && ArticlePermissions::category($user->articlePermissions(), $this->categoryOf($snapshot), $this->categories);
    }

    /** @param array<string, mixed> $entry */
    private function mayPublish(UserAccount $user, array $entry): bool
    {
        if ($user->isAdmin()) {
            return true;
        }
        return $user->articlePermissions()['publish']
            && ArticlePermissions::category($user->articlePermissions(), $this->categoryOf($this->safety->snapshotOf($entry)), $this->categories);
    }

    /** @param array<string, mixed> $snapshot */
    private function categoryOf(array $snapshot): ?int
    {
        return ($snapshot['category_id'] ?? null) === null ? null : (int) $snapshot['category_id'];
    }

    private function log(UserAccount $user, string $event, string $type, string $title, int $id): void
    {
        $this->logger->audit($user->pseudo(), $event, 'trash', ['type' => $type, 'title' => $title, 'id' => $id], $this->requestId);
    }

    private function deny(Template $template): void
    {
        http_response_code(403);
        $template->setSlot('main', './var/admin/templates/access-denied.tpl');
    }
}
