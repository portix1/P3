<?php
PortixSecurity::requireRole($user, 'admin');
$themeInventory = (new \Portix\Theme\ThemeCatalog(dirname(__DIR__), trim((string) file_get_contents(dirname(__DIR__) . '/VERSION'))))->all();
$themeById = array_column($themeInventory, null, 'id');
$updateStatus = '';
$root = dirname(__DIR__);
$installedVersion = trim((string) file_get_contents($root . '/VERSION'));
$coreVersion = \Portix\Maintenance\ExtensionUpdates::core($installedVersion, $root);
$coreFailed = \Portix\Maintenance\ExtensionUpdates::coreCheckFailed($root);
$coreMessage = '';

// Core updates are explicitly requested by an administrator: never on page load.
if (isset($_POST['install_core_update'])) {
    try {
        PortixSecurity::requirePostWithCsrf();
        if (($_POST['confirm_core_update'] ?? '') !== '1') {
            throw new RuntimeException('Confirmez la sauvegarde et la mise à jour avant de continuer.');
        }
        $requested = $_POST['core_target_version'] ?? '';
        if (!is_string($requested) || $requested === '' || $requested !== $coreVersion) {
            throw new RuntimeException('La version annoncée a changé : rechargez la page.');
        }
        $report = [];
        $rollback = \Portix\Maintenance\CoreUpdater::installLatest($root, $requested, $report);
        $_SESSION['p3_core_update_result'] = [
            'version' => $requested,
            'rollback' => $rollback,
            'report' => $report,
        ];
        (new \Portix\Maintenance\ExtensionCatalogue($root))->forgetCoreVersion();
        header('Location: Admin-config-updates.html?installed=1', true, 303);
        exit;
    } catch (\Throwable $error) {
        error_log('P3 core update: ' . (string)$error);
        $coreFailed = true;
        $coreMessage = $error instanceof RuntimeException
            ? $error->getMessage()
            : 'La mise à jour n’a pas abouti. Les fichiers précédents ont été conservés ou restaurés.';
    }
}
if (($_GET['installed'] ?? '') === '1' && isset($_SESSION['p3_core_update_result'])) {
    $completed = $_SESSION['p3_core_update_result'];
    unset($_SESSION['p3_core_update_result']);
    if (is_array($completed)) {
        $coreMessage = 'P3 ' . (string)($completed['version'] ?? '')
            . ' a été mis à jour. Point de restauration : '
            . (string)($completed['rollback'] ?? 'inconnu') . '.';
        if (($completed['report']['kept_modules'] ?? []) !== []) {
            $coreMessage .= ' ' . $translator->text('core_update_kept_modules') . ' '
                . implode(', ', $completed['report']['kept_modules']) . '.';
        }
        if (!empty($completed['report']['shared_kept'])) {
            $coreMessage .= ' ' . $translator->text('core_update_shared_kept');
        }
    }
}
$template->set('core_update_target', $coreVersion);
$template->set('core_update_installed', $installedVersion);
$template->set('core_update_message', $coreMessage);
$template->set('core_update_failed', $coreFailed ? '1' : '0');
foreach (['heading', 'action', 'confirm', 'help', 'current', 'available', 'none', 'unavailable'] as $name) {
    $template->set('core_update_' . $name, $translator->text('core_update_' . $name));
}
if (isset($_POST['check_extension_updates'])) {
    try {
        PortixSecurity::requirePostWithCsrf();
        $read = \Portix\Maintenance\ExtensionUpdates::catalogue($root, true);
        if (!$read['fresh']) {
            $updateStatus = $read['error'] !== '' ? $read['error'] : 'extension_updates_failed';
        } else {
            $updates = \Portix\Maintenance\ExtensionUpdates::available(
                $read['catalogue']['packages'],
                \Portix\Maintenance\ExtensionUpdates::installed($root, $repositories->modules()->allOrdered(), $themeInventory),
                $installedVersion
            );
            foreach ($updates as $update) {
                if (!$update['blocked']) {
                    $template->addRow('extensionupdate', $update);
                }
            }
            $updateStatus = $updates === [] ? 'extension_updates_none' : 'extension_updates_found';
        }
    } catch (RuntimeException) {
        $updateStatus = 'extension_updates_failed';
    }
}
$template->set('extension_updates_status', $updateStatus === '' ? '' : $translator->text($updateStatus));
foreach (['heading', 'check', 'download'] as $label) {
    $key = 'extension_updates_' . $label;
    $template->set($key, $translator->text($key));
}

$template->setSlot('main', './var/admin/templates/updates.tpl');
