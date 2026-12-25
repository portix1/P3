<?php
require_once __DIR__ . '/src/FooterMenuRepository.php';

use PortixModule\FooterMenu\FooterMenuRepository;

PortixSecurity::requireRole($user, 'admin');

$footerRepository = new FooterMenuRepository($database->connection());
$footerRepository->ensureDefaults();
$footerMessage = '';

$normaliseFooterUrl = static function (string $value) use ($translator): string {
    $value = trim($value);
    if ($value === '' || preg_match('/[\x00-\x1F\x7F]/', $value)) {
        throw new InvalidArgumentException($translator->text('footer_invalid_url'));
    }

    $scheme = parse_url($value, PHP_URL_SCHEME);
    if (is_string($scheme) && $scheme !== '') {
        if (!in_array(strtolower($scheme), ['http', 'https'], true)
            || !is_string(parse_url($value, PHP_URL_HOST))
            || parse_url($value, PHP_URL_HOST) === '') {
            throw new InvalidArgumentException($translator->text('footer_invalid_url'));
        }
        return $value;
    }

    if (str_starts_with($value, '//')
        || str_starts_with($value, '/')
        || preg_match('!^[A-Za-z0-9][A-Za-z0-9._~%/?#=&+\-]*$!', $value) !== 1) {
        throw new InvalidArgumentException($translator->text('footer_invalid_url'));
    }

    return $value;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST'
    && (string) ($_POST['footer_action'] ?? '') === 'save') {
    try {
        PortixSecurity::requirePostWithCsrf();

        $columnCount = (int) ($_POST['column_count'] ?? 3);
        if (!in_array($columnCount, [2, 3], true)) {
            throw new InvalidArgumentException($translator->text('footer_invalid_column_count'));
        }

        $columnIds = isset($_POST['column_id']) && is_array($_POST['column_id'])
            ? array_map('intval', $_POST['column_id'])
            : [];
        $columnTitles = isset($_POST['column_title']) && is_array($_POST['column_title'])
            ? $_POST['column_title']
            : [];
        $postedLinks = isset($_POST['links']) && is_array($_POST['links'])
            ? $_POST['links']
            : [];
        $allowedColumns = $footerRepository->columnIdMap();
        $allowedLinks = $footerRepository->linkIdMap();

        $database->transaction(function () use (
            $footerRepository,
            $normaliseFooterUrl,
            $columnCount,
            $columnIds,
            $columnTitles,
            $postedLinks,
            $allowedColumns,
            $allowedLinks
        ): void {
            $footerRepository->setColumnCount($columnCount);

            foreach ($columnIds as $index => $columnId) {
                if (!isset($allowedColumns[$columnId])) {
                    continue;
                }
                $title = trim((string) ($columnTitles[$index] ?? ''));
                if (mb_strlen($title) > 100) {
                    throw new InvalidArgumentException('footer_invalid_title');
                }
                $footerRepository->updateColumn($columnId, $title);
            }

            foreach ($postedLinks as $postedLink) {
                if (!is_array($postedLink)) {
                    continue;
                }

                $id = max(0, (int) ($postedLink['id'] ?? 0));
                $delete = (string) ($postedLink['delete'] ?? '0') === '1';

                if ($delete) {
                    if ($id > 0 && isset($allowedLinks[$id])) {
                        $footerRepository->deleteLink($id);
                    }
                    continue;
                }

                $label = trim((string) ($postedLink['label'] ?? ''));
                $rawUrl = trim((string) ($postedLink['url'] ?? ''));

                // Une ligne neuve restée vide est simplement ignorée.
                if ($id === 0 && $label === '' && $rawUrl === '') {
                    continue;
                }

                $columnId = (int) ($postedLink['column_id'] ?? 0);
                $position = max(0, min(9999, (int) ($postedLink['position'] ?? 0)));
                if ($label === '' || mb_strlen($label) > 140 || !isset($allowedColumns[$columnId])) {
                    throw new InvalidArgumentException('footer_invalid_link');
                }

                $values = [
                    'column_id' => $columnId,
                    'label' => $label,
                    'url' => $normaliseFooterUrl($rawUrl),
                    'position' => $position,
                    'target_blank' => (string) ($postedLink['target_blank'] ?? '0') === '1' ? 1 : 0,
                    'enabled' => (string) ($postedLink['enabled'] ?? '0') === '1' ? 1 : 0,
                ];

                if ($id > 0) {
                    if (!isset($allowedLinks[$id])) {
                        throw new InvalidArgumentException('footer_invalid_link');
                    }
                    $footerRepository->updateLink($id, $values);
                } else {
                    $footerRepository->createLink($values);
                }
            }
        });

        $footerMessage = $translator->text('footer_saved');
    } catch (Throwable $error) {
        $footerMessage = $translator->exception($error);
    }
}

$footerTextDefaults = [
    'footer_admin_eyebrow' => 'Navigation publique',
    'footer_admin_title' => 'Pied de page',
    'footer_admin_help' => 'Choisissez les liens affichés en bas de chaque page du site, répartis sur deux ou trois colonnes.',
    'footer_layout_title' => 'Disposition',
    'footer_column_count_label' => 'Nombre de colonnes',
    'footer_column_count_help' => 'Avec deux colonnes, la troisième est masquée sur le site ; ses liens sont conservés.',
    'footer_column_label' => 'Colonne',
    'footer_column_title_label' => 'Titre',
    'footer_links_title' => 'Liens',
    'footer_drag_help' => 'Ajoutez un lien avec « + Ajouter un lien », puis changez son ordre avec les flèches (ou en le faisant glisser) et sa colonne avec la liste « Colonne ».',
    'footer_drag_handle' => 'Déplacer ce lien',
    'footer_move_up' => 'Monter',
    'footer_move_down' => 'Descendre',
    'footer_move_to_column' => 'Déplacer vers la colonne',
    'footer_label' => 'Nom',
    'footer_url' => 'Page',
    'footer_visible' => 'Visible',
    'footer_new_tab' => 'Nouvel onglet',
    'footer_add_link' => 'Ajouter un lien',
    'footer_save' => 'Enregistrer le pied de page',
];
foreach ($footerTextDefaults as $footerTextKey => $footerTextFallback) {
    $template->set($footerTextKey, $translator->text($footerTextKey, $footerTextFallback));
}

$template->setSlot('main', __DIR__ . '/templates/admin.tpl');
$template->set('footer_message', $footerMessage);
// 1.5.3 : si un envoi attend la validation, l'écran montre cette version ; un nouvel envoi la remplace.
$pendingFooter = null;
if (isset($user)) {
    $pendingStore = ($p3TaskStore ?? null) instanceof \Portix\Configuration\PendingTasks
        ? $p3TaskStore
        : new \Portix\Configuration\PendingTasks($database->connection(), (string) realpath('.'));
    $pendingFooter = $pendingStore->latestForRoute($user->pseudo(), 'Admin-footer');
}
$template->set('footer_pending', $pendingFooter !== null ? '1' : '');
$template->set('footer_pending_notice', $translator->text('footer_pending_notice', 'Cette version du pied de page attend votre validation : elle n\'est pas encore visible sur le site. Un nouvel envoi la remplace ; pour l\'abandonner, ouvrez le récapitulatif des tâches.'));

$displayCount = $footerRepository->columnCount();
$columns = $footerRepository->columns();
$linksByColumn = [];
foreach ($columns as $column) {
    $linksByColumn[(int) $column['id']] = [];
}

if ($pendingFooter !== null) {
    $fields = (array) $pendingFooter['fields'];
    $pendingCount = (int) ($fields['column_count'] ?? $displayCount);
    $displayCount = in_array($pendingCount, [2, 3], true) ? $pendingCount : $displayCount;
    $pendingTitles = [];
    foreach ((array) ($fields['column_id'] ?? []) as $i => $pendingColumnId) {
        $pendingTitles[(int) $pendingColumnId] = (string) (((array) ($fields['column_title'] ?? []))[$i] ?? '');
    }
    foreach ($columns as $i => $column) {
        if (isset($pendingTitles[(int) $column['id']])) {
            $columns[$i]['title'] = $pendingTitles[(int) $column['id']];
        }
    }
    $pendingLinks = [];
    foreach ((array) ($fields['links'] ?? []) as $key => $postedLink) {
        if (!is_array($postedLink)) {
            continue;
        }
        $columnId = (int) ($postedLink['column_id'] ?? 0);
        if (!isset($linksByColumn[$columnId])) {
            continue;
        }
        $deleted = (string) ($postedLink['delete'] ?? '0') === '1';
        $id = max(0, (int) ($postedLink['id'] ?? 0));
        if ($deleted && $id === 0) {
            continue;
        }
        $pendingLinks[] = [
            'column' => $columnId,
            'position' => (int) ($postedLink['position'] ?? 0),
            'row' => [
                'key' => 'link_' . preg_replace('/[^A-Za-z0-9_]/', '', (string) $key),
                'id' => (string) $id,
                'label' => (string) ($postedLink['label'] ?? ''),
                'url' => (string) ($postedLink['url'] ?? ''),
                'position' => (string) (int) ($postedLink['position'] ?? 0),
                'enabled_checked' => (string) ($postedLink['enabled'] ?? '0') === '1' ? 'checked' : '',
                'target_blank_checked' => (string) ($postedLink['target_blank'] ?? '0') === '1' ? 'checked' : '',
                'delete_value' => $deleted ? '1' : '0',
                'row_class' => $deleted ? 'is-deleted' : '',
            ],
        ];
    }
    usort($pendingLinks, static fn (array $a, array $b): int => $a['position'] <=> $b['position']);
    foreach ($pendingLinks as $pendingLink) {
        $linksByColumn[$pendingLink['column']][] = $pendingLink['row'];
    }
} else {
    foreach ($footerRepository->links() as $link) {
        $columnId = (int) $link['column_id'];
        if (!isset($linksByColumn[$columnId])) {
            continue;
        }
        $linksByColumn[$columnId][] = [
            'key' => 'link_' . (string) $link['id'],
            'id' => (string) $link['id'],
            'label' => (string) $link['label'],
            'url' => (string) $link['url'],
            'position' => (string) $link['position'],
            'enabled_checked' => !empty($link['enabled']) ? 'checked' : '',
            'target_blank_checked' => !empty($link['target_blank']) ? 'checked' : '',
            'delete_value' => '0',
            'row_class' => '',
        ];
    }
}

$footerPrefixes = [];
foreach ((array) $modules as $footerModule) {
    if (!empty($footerModule['enabled'])) {
        $footerPrefixes[(string) ($footerModule['prefix'] ?? '')] = true;
    }
}
$footerModuleEnabled = static fn (string $prefix): bool => isset($footerPrefixes[$prefix]);
$footerHiddenPages = \Portix\Navigation\PageCatalog::unpublishedPages($database->connection());
foreach ($linksByColumn as $footerColumnId => $footerColumnLinks) {
    foreach ($footerColumnLinks as $footerLinkIndex => $footerLink) {
        $waiting = isset($footerHiddenPages[strtolower((string) $footerLink['url'])]);
        $linksByColumn[$footerColumnId][$footerLinkIndex]['waiting'] = $waiting ? $translator->text('pp_waiting') : '';
        $linksByColumn[$footerColumnId][$footerLinkIndex]['missing'] = ($footerLink['delete_value'] ?? '0') !== '1' && !$waiting
            && \Portix\Navigation\PageCatalog::isMissing($database->connection(), $footerModuleEnabled, (string) $footerLink['url'])
            ? $translator->text('pp_missing') : '';
    }
}

$template->set('footer_column_count', (string) $displayCount);
$template->set('footer_columns_2_selected', $displayCount === 2 ? 'selected' : '');
$template->set('footer_columns_3_selected', $displayCount === 3 ? 'selected' : '');
$columnCount = $displayCount;

foreach ($columns as $column) {
    $columnId = (int) $column['id'];
    $template->addRow('footer_admin_columns', [
        'id' => (string) $column['id'],
        'position' => (string) $column['position'],
        'title' => (string) $column['title'],
        'hidden' => (int) $column['position'] > $columnCount ? '1' : '0',
        'links' => $linksByColumn[$columnId] ?? [],
    ]);
}
