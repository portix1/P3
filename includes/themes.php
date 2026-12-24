<?php
PortixSecurity::requireRole($user, 'admin');
// 1.7.0 : éditeur de thème (Admin-config-themes-editeur-<id>.html) et ses envois.
if (($argument[3] ?? '') === 'editeur' || in_array($_POST['themes_action'] ?? '', ['draft', 'discard_draft', 'try_draft', 'publish_version', 'revert_previous', 'revert_origin'], true)) {
    require __DIR__ . '/theme-editor.php';
    if (($argument[3] ?? '') === 'editeur' || $themeEditorDone) { return; }
}
$originalThemeArguments = $argument ?? [];
$argument[2] = 'appearance';
require __DIR__ . '/config.php';
$argument = $originalThemeArguments;
$appearanceMessage = $configurationMessage;
$themeCatalog = new \Portix\Theme\ThemeCatalog(dirname(__DIR__), trim((string) file_get_contents(dirname(__DIR__) . '/VERSION')));
$themeInventory = $themeCatalog->all();
$configurationMessage = (string) ($_SESSION['themes_flash'] ?? $appearanceMessage);
unset($_SESSION['themes_flash']);
$themeZipError = false;
$themePackages = null;
try { $themePackages = new \Portix\Theme\ThemePackageManager(dirname(__DIR__), trim((string) file_get_contents(dirname(__DIR__) . '/VERSION'))); } catch (Throwable $error) { $configurationMessage = $translator->exception($error); }
if (isset($_POST['themes_action'])) {
    try {
        PortixSecurity::requirePostWithCsrf();
        if ($themePackages === null) { throw new RuntimeException($translator->text('themes_upload_invalid')); }
        $action = (string) $_POST['themes_action'];
        // 1.5.9 : essai d'un thème, sans effet sur le site (hors file des tâches).
        if ($action === 'try' || $action === 'stop_try') {
            if ($action === 'stop_try') {
                unset($_SESSION[\Portix\Theme\ThemePreview::KEY], $_SESSION[\Portix\Theme\ThemePreview::DRAFT_KEY]);
                $configurationMessage = $translator->text('theme_preview_stopped');
                if (PHP_SAPI !== 'cli') { $_SESSION['themes_flash'] = $configurationMessage; header('Location: Admin-config-themes.html', true, 303); exit; }
            } else {
                $tried = (string) ($_POST['theme_id'] ?? '');
                if (!\Portix\Theme\ThemePreview::accepts(dirname(__DIR__), trim((string) file_get_contents(dirname(__DIR__) . '/VERSION')), $tried)) {
                    throw new RuntimeException($translator->text('theme_preview_refused'));
                }
                $_SESSION[\Portix\Theme\ThemePreview::KEY] = $tried;
                unset($_SESSION[\Portix\Theme\ThemePreview::DRAFT_KEY]);
                $configurationMessage = '';
                if (PHP_SAPI !== 'cli') { header('Location: ./', true, 303); exit; }
            }
        } else {
        // Le mot de passe est exigé par le moteur pour tout envoi vers cette page (1.5.0) ; « install » le reçoit de l'analyse.
        if ($action === 'analyse') {
            $upload = $_FILES['theme_archive'] ?? null;
            if (!is_array($upload) || ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !\Portix\Configuration\PendingTasks::isUpload((string) ($upload['tmp_name'] ?? ''))) { throw new RuntimeException($translator->text('themes_upload_invalid')); }
            if (isset($_SESSION['theme_package_token'])) { $themePackages->cancel((string) $_SESSION['theme_package_token']); unset($_SESSION['theme_package_token']); }
            $catalogueVerified = \Portix\Maintenance\ExtensionUpdates::verifyUploadedArchive(
                'theme', (string) $upload['name'], (string) $upload['tmp_name']
            );
            $plan = $themePackages->stage((string) $upload['tmp_name']);
            $_SESSION['theme_package_token'] = $plan['token'];
            $_SESSION['theme_catalogue_verified'] = $catalogueVerified;
            if ($plan['conflicts'] === []) {
                $themePackages->install($plan['token']);
                unset($_SESSION['theme_package_token']);
                $configurationMessage = $translator->text('themes_install_done') . ' '
                    . $translator->text($catalogueVerified
                        ? 'extension_updates_verified' : 'extension_updates_manual_unverified');
                unset($_SESSION['theme_catalogue_verified']);
            } else {
                PortixSecurity::grantFollowUp($user, 'Admin-config-themes', 'themes_action', 'install');
                $configurationMessage = $translator->text('themes_analysis_done') . ' '
                    . $translator->text($catalogueVerified
                        ? 'extension_updates_verified' : 'extension_updates_manual_unverified');
            }
        } elseif (in_array($action, ['install', 'cancel'], true)) {
            $token = (string) ($_POST['theme_token'] ?? '');
            if (!isset($_SESSION['theme_package_token']) || !hash_equals((string) $_SESSION['theme_package_token'], $token)) { throw new RuntimeException($translator->text('themes_plan_invalid')); }
            if ($action === 'install') {
                if (($_POST['themes_confirm'] ?? '') !== 'yes') { throw new RuntimeException($translator->text('themes_confirmation_required')); }
                $themePackages->install($token);
                $configurationMessage = $translator->text('themes_install_done') . ' '
                    . $translator->text(!empty($_SESSION['theme_catalogue_verified'])
                        ? 'extension_updates_verified' : 'extension_updates_manual_unverified');
            } else { $themePackages->cancel($token); $configurationMessage = $translator->text('themes_cancel_done'); }
            unset($_SESSION['theme_package_token'], $_SESSION['theme_catalogue_verified']);
        } elseif ($action === 'delete') {
            $deleted = $themePackages->delete((string) ($_POST['theme_id'] ?? ''), (string) $CONFIG['template']);
            $configurationMessage = sprintf($translator->text('themes_delete_done'), $deleted['id']);
        } elseif ($action === 'restore') {
            if (($_POST['themes_confirm'] ?? '') !== 'yes') { throw new RuntimeException($translator->text('themes_confirmation_required')); }
            $themePackages->restore((string) ($_POST['backup_token'] ?? ''));
            $configurationMessage = $translator->text('themes_restore_done');
        } else { throw new RuntimeException($translator->text('themes_plan_invalid')); }
        if (PHP_SAPI !== 'cli') { $_SESSION['themes_flash'] = $configurationMessage; $_SESSION['themes_webmaster_open'] = true; header('Location: Admin-config-themes.html#theme-inventory-title', true, 303); exit; }
        }
    } catch (Throwable $error) { $configurationMessage = $translator->exception($error); $themeZipError = !in_array($_POST['themes_action'] ?? '', ['try', 'stop_try'], true); }
}

$template->setSlot('main', './var/admin/templates/themes.tpl');
$template->set('extension_updates_download', $translator->text('extension_updates_download'));
$template->set('confmessage', $configurationMessage);
$updates = \Portix\Maintenance\ExtensionUpdates::dashboard(dirname(__DIR__), [], $themeInventory);
$catalogueError = \Portix\Maintenance\ExtensionUpdates::catalogueError(dirname(__DIR__));
$template->set('extension_updates_warning', $catalogueError !== '' ? $translator->text($catalogueError) : '');
$read = \Portix\Maintenance\ExtensionUpdates::catalogue(dirname(__DIR__));
if ($read['fresh']) {
    foreach (\Portix\Maintenance\ExtensionUpdates::offers($read['catalogue']['packages'], [],
        array_column($themeInventory, 'id'), trim((string) file_get_contents(dirname(__DIR__) . '/VERSION'))) as $offer) {
        if ($offer['kind'] === 'theme') {
            $image = \Portix\Maintenance\ExtensionCatalogue::preview($offer);
            $template->addRow('themeoffer', ['image' => $image, 'no_image' => $image === '' ? '1' : '0'] + $offer + ['notes' => '']);
        }
    }
}
foreach (['catalogue_update', 'catalogue_install_action', 'catalogue_offers_themes'] as $key) {
    $template->set($key, $translator->text($key));
}
// 1.5.9 : galerie. Le thème actif en tête, puis les thèmes par nom, chaque variante sous son thème d'origine.
$themeCards = array_values(array_filter($themeInventory, static fn (array $e): bool => $e['kind'] === 'theme'));
$themeByIdForCards = array_column($themeCards, null, 'id');
$themeFamily = static function (array $e) use ($themeByIdForCards): string {
    $seen = [];
    while ($e['variant_of'] !== '' && isset($themeByIdForCards[$e['variant_of']]) && !isset($seen[$e['variant_of']])) {
        $seen[$e['variant_of']] = true;
        $e = $themeByIdForCards[$e['variant_of']];
    }
    return $e['id'];
};
$activeFamily = isset($themeByIdForCards[(string) $CONFIG['template']]) ? $themeFamily($themeByIdForCards[(string) $CONFIG['template']]) : '';
usort($themeCards, static function (array $a, array $b) use ($themeFamily, $themeByIdForCards, $activeFamily, $CONFIG): int {
    $fa = $themeFamily($a); $fb = $themeFamily($b);
    if ($fa !== $fb) {
        if ($fa === $activeFamily || $fb === $activeFamily) { return $fa === $activeFamily ? -1 : 1; }
        return strnatcasecmp($themeByIdForCards[$fa]['name'], $themeByIdForCards[$fb]['name']);
    }
    $rank = static fn (array $e): int => $e['id'] === (string) $CONFIG['template'] ? 0 : ($e['id'] === $fa ? 1 : 2);
    return ($rank($a) <=> $rank($b)) ?: strnatcasecmp($a['name'], $b['name']);
});
$triedTheme = (string) ($_SESSION[\Portix\Theme\ThemePreview::KEY] ?? '');
$themeEditorService = new \Portix\Theme\ThemeEditorService(dirname(__DIR__), $database->connection());
$themeVersionState = static function (string $id) use ($themeEditorService, $translator): string {
    $schema = \Portix\Theme\ThemeEditorSchema::forTheme(dirname(__DIR__), $id);
    if ($schema === null) { return ''; }
    $published = $themeEditorService->versions()->published($id);
    $parts = [];
    if ($published !== null) { $parts[] = $translator->text('theme_editor_has_version'); }
    if ($themeEditorService->versions()->draft($id) !== null) { $parts[] = $translator->text('theme_editor_has_draft'); }
    if ($published !== null && \Portix\Theme\ThemeEditorService::conflicts($schema, $published) !== []) { $parts[] = $translator->text('theme_editor_has_conflicts'); }
    return implode(' · ', $parts);
};
foreach ($themeCards as $entry) {
    $active = $entry['id'] === (string) $CONFIG['template'];
    $usable = $entry['compatible'] !== false;
    $image = \Portix\Theme\ThemePreview::image(dirname(__DIR__), $entry['id']);
    $parent = $entry['variant_of'] !== '' ? ($themeByIdForCards[$entry['variant_of']]['name'] ?? '') : '';
    $template->addRow('themecard', [
        'id' => $entry['id'], 'name' => $entry['name'], 'image' => $image, 'no_image' => $image === '' ? '1' : '0',
        'active' => $active ? '1' : '0',
        'variant' => $parent !== '' ? $translator->text('themes_variant_of') . ' ' . $parent : '',
        'incompatible' => $usable ? '0' : '1',
        'pending' => !$active && ($pendingDraft['templ'] ?? null) === $entry['id'] ? '1' : '0',
        'trying' => $triedTheme === $entry['id'] ? '1' : '0',
        'can_edit' => $usable && \Portix\Theme\ThemeEditorSchema::forTheme(dirname(__DIR__), $entry['id']) !== null ? '1' : '0',
        'version_state' => $themeVersionState($entry['id']),
        'can_delete' => !$active && ($pendingDraft['templ'] ?? null) !== $entry['id'] && $triedTheme !== $entry['id']
            && preg_match('/^[a-z0-9][a-z0-9-]{0,62}$/D', $entry['id']) === 1 ? '1' : '0',
        'can_use' => !$active && $usable ? '1' : '0',
        'can_try' => !$active && $usable && is_file(dirname(__DIR__) . '/var/templates/' . $entry['id'] . '/index.tpl') ? '1' : '0',
        'update_url' => $updates['theme'][$entry['id']]['url'] ?? '',
        'update_version' => $updates['theme'][$entry['id']]['version'] ?? '',
        'update_sha256' => $updates['theme'][$entry['id']]['sha256'] ?? '',
    ]);
}
$template->set('themes_trying', $triedTheme !== '' && isset($themeByIdForCards[$triedTheme]) ? '1' : '0');
$template->set('themes_trying_text', isset($themeByIdForCards[$triedTheme]) ? sprintf($translator->text('theme_preview_ongoing'), $themeByIdForCards[$triedTheme]['name']) : '');

foreach ($themeInventory as $entry) {
    $fileStatus = $translator->text('themes_not_measured');
    if ($entry['versioned']) {
        $fileStatus = $entry['changed'] === [] && $entry['missing'] === [] && $entry['errors'] === [] ? $translator->text('themes_files_match') : $translator->text('themes_files_changed');
    }
    $details = $entry['requirements'];
    if ($entry['variant_of'] !== '') { $details .= ' ; ' . $translator->text('themes_variant_of') . ' ' . $entry['variant_of']; }
    foreach (['changed', 'missing', 'extra', 'errors'] as $state) {
        if ($entry[$state] !== []) { $details .= ' ; ' . $translator->text('themes_' . $state) . ' : ' . implode(', ', $entry[$state]); }
    }
    if ($entry['kind'] === 'shared') { $details .= ' ; ' . $translator->text('themes_shared_help'); }
    $template->addRow('themerow', [
        'id' => $entry['id'], 'name' => $entry['name'],
        'update_url' => $updates['theme'][$entry['id']]['url'] ?? '',
        'update_version' => $updates['theme'][$entry['id']]['version'] ?? '',
        'update_sha256' => $updates['theme'][$entry['id']]['sha256'] ?? '',
        'version' => $entry['version'] !== '' ? $entry['version'] : $translator->text('themes_not_versioned'),
        'type' => $translator->text($entry['kind'] === 'shared' ? 'themes_shared' : ($entry['variant_of'] !== '' ? 'themes_variant' : 'themes_theme')),
        'compatibility' => $translator->text($entry['compatible'] === null ? 'themes_not_declared' : ($entry['compatible'] ? 'themes_compatible' : 'themes_incompatible')),
        'files' => $fileStatus, 'details' => trim($details, ' ;'),
        'active' => $entry['kind'] === 'theme' && $entry['id'] === (string) $CONFIG['template'] ? $translator->text('themes_active') : '',
    ]);
}

$template->set('themes_webmaster_open', !empty($_SESSION['themes_webmaster_open']) || $themeZipError || isset($_SESSION['theme_package_token']) ? '1' : '0');
unset($_SESSION['themes_webmaster_open']);
$template->set('themes_have_plan', '0');
$template->set('themes_plan_ready', '0');
if ($themePackages !== null && isset($_SESSION['theme_package_token'])) {
    try {
        $plan = $themePackages->plan((string) $_SESSION['theme_package_token']);
        $template->set('themes_have_plan', '1');
        $template->set('themes_plan_ready', $plan['conflicts'] === [] ? '1' : '0');
        foreach (['token', 'name', 'version', 'previous'] as $key) { $template->set('themes_plan_' . $key, (string) $plan[$key]); }
        $template->set('themes_plan_conflicts', implode(', ', $plan['conflicts']));
    } catch (Throwable) { unset($_SESSION['theme_package_token']); }
}
foreach ($themePackages?->backups() ?? [] as $backup) {
    $template->addRow('themebackup', ['token' => $backup['token'], 'id' => $backup['id'], 'version' => $backup['version'],
        'label' => $translator->text(($backup['operation'] ?? '') === 'delete' ? 'themes_deleted_version' : 'themes_before_version'), 'date' => gmdate('Y-m-d H:i:s', $backup['created']) . ' UTC']);
}
