<?php
PortixSecurity::requireRole($user, 'admin');
$themeInventory = (new \Portix\Theme\ThemeCatalog(dirname(__DIR__), trim((string) file_get_contents(dirname(__DIR__) . '/VERSION'))))->all();
$themeById = array_column($themeInventory, null, 'id');
$root = dirname(__DIR__);
$installedVersion = trim((string) file_get_contents($root . '/VERSION'));
// "Look for updates" asks for the P3 version too, not only the list.
if (isset($_POST['check_extension_updates'])) {
    try {
        PortixSecurity::requirePostWithCsrf();
        (new \Portix\Maintenance\ExtensionCatalogue($root))->coreVersion(true);
    } catch (RuntimeException) {
        // Reported further down, with the list.
    }
}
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
$updateStatus = '';
$catalogueMessage = '';
// Reached only with the password validated: when a task is replayed.
if (isset($_POST['catalogue_install']) || isset($_POST['catalogue_update_all'])) {
    try {
        PortixSecurity::requirePostWithCsrf();
        $installer = new \Portix\Maintenance\CatalogueInstaller($database, $repositories->modules(), $root);
        $wanted = [$_POST];
        if (isset($_POST['catalogue_update_all'])) {
            $wanted = array_filter(\Portix\Maintenance\ExtensionUpdates::available(
                \Portix\Maintenance\ExtensionUpdates::catalogue($root)['catalogue']['packages'] ?? [],
                \Portix\Maintenance\ExtensionUpdates::installed($root, $repositories->modules()->allOrdered(), $themeInventory),
                $installedVersion
            ), static fn (array $update): bool => !$update['blocked']);
        }
        foreach ($wanted as $wantedPackage) {
            $done = $installer->install((string) ($wantedPackage['kind'] ?? ''), (string) ($wantedPackage['id'] ?? ''),
                (string) ($wantedPackage['version'] ?? ''), (string) ($wantedPackage['sha256'] ?? ''));
            $catalogueMessage .= ($catalogueMessage === '' ? '' : ' ')
                . sprintf($translator->text('catalogue_installed'), $done['name'], $done['version']);
        }
    } catch (\Portix\Maintenance\CatalogueConflict $conflict) {
        http_response_code(422);
        $catalogueMessage = sprintf($translator->text('catalogue_theme_conflict'), implode(', ', $conflict->files));
    } catch (\Portix\Module\ModuleConformityError $error) {
        http_response_code(422);
        $catalogueMessage = $translator->text('conformity_refused_title');
    } catch (\Throwable $error) {
        http_response_code(422);
        $catalogueMessage = $translator->exception($error);
    }
    \Portix\Support\Flash::set($catalogueMessage);
}
$force = false;
if (isset($_POST['check_extension_updates'])) {
    try {
        PortixSecurity::requirePostWithCsrf();
        $force = true;
    } catch (RuntimeException $error) {
        $updateStatus = $translator->exception($error);
    }
}
$read = \Portix\Maintenance\ExtensionUpdates::catalogue($root, $force);
$installed = \Portix\Maintenance\ExtensionUpdates::installed($root, $repositories->modules()->allOrdered(), $themeInventory);
$packages = $read['catalogue']['packages'] ?? [];
// An older copy may still be shown, with its date; it never says "up to date" and offers no button.
$updates = \Portix\Maintenance\ExtensionUpdates::available($packages, $installed, $installedVersion);
$installable = 0;
foreach ($updates as $update) {
    $offered = $read['fresh'] && !$update['blocked'];
    $installable += $offered ? 1 : 0;
    $template->addRow('extensionupdate', $update + [
        'offered' => $offered ? '1' : '0',
        'needs' => $update['needs_p3'] !== '' ? sprintf($translator->text('catalogue_needs_p3'), $update['needs_p3']) : '',
    ]);
}
if (!$read['fresh']) {
    $updateStatus = $translator->text($read['error'] !== '' ? $read['error'] : 'extension_updates_failed');
    if ($read['fetched_at'] > 0) {
        $updateStatus .= ' ' . sprintf($translator->text('catalogue_last_checked'),
            \Portix\Support\HumanDate::format(date('Y-m-d H:i:s', $read['fetched_at']), $translator));
    }
} elseif ($updates === []) {
    $updateStatus = $translator->text('extension_updates_none');
}
$notReady = $coreVersion === '' ? [] : \Portix\Maintenance\ExtensionUpdates::notReadyFor($coreVersion, $installed, $packages);
$template->set('core_update_warning', $notReady === [] ? '' : sprintf($translator->text('core_update_not_ready'), $coreVersion, implode(', ', $notReady)));
$template->set('extension_updates_status', $updateStatus);
$template->set('catalogue_message', $catalogueMessage);
$template->set('catalogue_update_all', $installable > 1 ? '1' : '0');
foreach (['heading', 'check'] as $label) {
    $key = 'extension_updates_' . $label;
    $template->set($key, $translator->text($key));
}
foreach (['catalogue_update', 'catalogue_update_all_action'] as $key) {
    $template->set($key, $translator->text($key));
}

$template->setSlot('main', './var/admin/templates/updates.tpl');
