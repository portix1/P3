<?php
use Portix\Module\ModuleConformity;
use Portix\Module\ModuleConformityError;
use Portix\Module\ModuleInstaller;
use Portix\Module\ModuleLifecycle;
use Portix\Module\ModuleManifest;

if (!$isAdmin) {
    return;
}

$modulesDatabase = $repositories->modules();
$lifecycle = new ModuleLifecycle($database, $modulesDatabase, dirname(__DIR__));
$dataPlanView = null;
$message = '';
$removeModuleTree = static function (string $directory): void {
    if (is_link($directory)) {
        if (!unlink($directory)) {
            throw new RuntimeException('modules_cleanup_failed');
        }
        return;
    }
    if (!is_dir($directory)) {
        return;
    }
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($iterator as $entry) {
        if ($entry->isLink() || $entry->isFile()) {
            if (!unlink($entry->getPathname())) {
                throw new RuntimeException('modules_cleanup_failed');
            }
        } elseif (!rmdir($entry->getPathname())) {
            throw new RuntimeException('modules_cleanup_failed');
        }
    }
    if (!rmdir($directory)) {
        throw new RuntimeException('modules_cleanup_failed');
    }
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        PortixSecurity::requirePostWithCsrf();

        $action = (string) ($_POST['module_action'] ?? '');
        if (in_array($action, array('enable', 'disable'), true)) {
            $prefix = trim((string) ($_POST['prefix'] ?? ''));
            if (!preg_match('/^[A-Za-z0-9_]+$/', $prefix)) {
                throw new RuntimeException($translator->text('modules_invalid_prefix'));
            }
            $modulesDatabase->setEnabled($prefix, $action === 'enable');
            $message = $translator->text('modules_state_updated');
        } elseif ($action === 'uninstall') {
            $prefix = trim((string) ($_POST['prefix'] ?? ''));
            if (!preg_match('/^[A-Za-z0-9_]+$/', $prefix)) {
                throw new RuntimeException($translator->text('modules_invalid_prefix'));
            }
            $lifecycle->uninstall($prefix);
            $message = $translator->text('modules_uninstalled_data_kept');
        } elseif ($action === 'data_plan' || $action === 'data_delete') {
            $prefix = trim((string) ($_POST['prefix'] ?? ''));
            if (!preg_match('/^[A-Za-z0-9_]+$/', $prefix)) {
                throw new RuntimeException($translator->text('modules_invalid_prefix'));
            }
            if ($action === 'data_plan') {
                $dataPlanView = ['prefix' => $prefix] + $lifecycle->dataPlan($prefix);
            } else {
                try {
                    $report = $lifecycle->purgeData($prefix, (string) ($_POST['confirmation'] ?? ''));
                    $message = $translator->text('modules_data_deleted') . ' ' . $report['backup'];
                } catch (RuntimeException $dataError) {
                    $message = $translator->exception($dataError);
                    if ($dataError->getMessage() === 'modules_data_confirmation') {
                        $dataPlanView = ['prefix' => $prefix] + $lifecycle->dataPlan($prefix);
                    }
                }
            }
        } elseif ($action === 'upload') {
            if (!isset($_FILES['userfile']) || $_FILES['userfile']['error'] !== UPLOAD_ERR_OK) {
                throw new RuntimeException($translator->text('modules_upload_failed'));
            }
            if ((int) $_FILES['userfile']['size'] > 5 * 1024 * 1024
                || strtolower((string) pathinfo($_FILES['userfile']['name'], PATHINFO_EXTENSION)) !== 'zip') {
                throw new RuntimeException($translator->text('modules_zip_required'));
            }

            if (!is_dir('./tmp') && !mkdir('./tmp', 0775, true) && !is_dir('./tmp')) {
                throw new RuntimeException($translator->text('modules_temp_failed'));
            }
            $temporaryArchive = './tmp/module-' . bin2hex(random_bytes(12)) . '.zip';
            if (!move_uploaded_file($_FILES['userfile']['tmp_name'], $temporaryArchive)) {
                throw new RuntimeException($translator->text('modules_move_failed'));
            }

            $catalogueVerified = false;
            $conformityWarnings = [];
            $stagingDirectory = './tmp/module-stage-' . bin2hex(random_bytes(12));
            $backupDirectory = '';
            $moduleDirectory = '';
            try {
                $catalogueVerified = \Portix\Maintenance\ExtensionUpdates::verifyUploadedArchive(
                    'module', (string) $_FILES['userfile']['name'], $temporaryArchive
                );
                if (!mkdir($stagingDirectory, 0770, true)) {
                    throw new RuntimeException('modules_temp_failed');
                }
                $rootFolder = PortixZip::extractSingleRoot($temporaryArchive, $stagingDirectory);
                $stagedModule = $stagingDirectory . '/' . $rootFolder;
                $descriptionFile = $stagedModule . '/desc.xml';
                if (!is_file($descriptionFile)) {
                    throw new RuntimeException('modules_manifest_missing');
                }
                $stagedManifest = ModuleManifest::fromXml($descriptionFile, $rootFolder);
                ModuleManifest::assertCompatible($stagedManifest, trim((string) file_get_contents('./VERSION')));
                // Same rule for catalogue and manual archives: refused here, before anything is replaced.
                $conformityWarnings = (new ModuleInstaller($database, $modulesDatabase))->conformity($stagedModule);
                $moduleDirectory = './var/modules/' . $rootFolder;
                if (is_link($moduleDirectory)) {
                    throw new RuntimeException('modules_unsafe_target');
                }
                if (is_dir($moduleDirectory)) {
                    $currentManifestFile = $moduleDirectory . '/desc.xml';
                    if (!is_file($currentManifestFile)) {
                        throw new RuntimeException('modules_installed_manifest_missing');
                    }
                    $currentManifest = ModuleManifest::fromXml($currentManifestFile, $rootFolder);
                    ModuleManifest::assertUpgrade($stagedManifest, $currentManifest);
                    $backupDirectory = './tmp/module-backup-' . bin2hex(random_bytes(12));
                    if (!rename($moduleDirectory, $backupDirectory)) {
                        throw new RuntimeException('modules_backup_failed');
                    }
                }

                if (!rename($stagedModule, $moduleDirectory)) {
                    if ($backupDirectory !== '') {
                        rename($backupDirectory, $moduleDirectory);
                    }
                    throw new RuntimeException('modules_activate_failed');
                }
                try {
                    (new ModuleInstaller($database, $modulesDatabase))->installDirectory($moduleDirectory);
                } catch (Throwable $installationError) {
                    $removeModuleTree($moduleDirectory);
                    if ($backupDirectory !== '' && !rename($backupDirectory, $moduleDirectory)) {
                        throw new RuntimeException('modules_restore_failed', 0, $installationError);
                    }
                    throw $installationError;
                }
                if ($backupDirectory !== '') {
                    $removeModuleTree($backupDirectory);
                    $backupDirectory = '';
                }
                $message = $translator->text('modules_installed_success') . ' '
                    . $translator->text($catalogueVerified
                        ? 'extension_updates_verified' : 'extension_updates_manual_unverified');
                if ($conformityWarnings !== []) {
                    $message .= ' ' . $translator->text('conformity_warnings_title') . ' '
                        . implode(' ', array_map(
                            static fn (array $finding): string => ModuleConformity::message($finding, $translator),
                            $conformityWarnings
                        ));
                }
            } finally {
                if (is_file($temporaryArchive)) {
                    unlink($temporaryArchive);
                }
                if (is_dir($stagingDirectory)) {
                    $removeModuleTree($stagingDirectory);
                }
            }
        }
    } catch (ModuleConformityError $error) {
        $message = $translator->text('conformity_refused_title') . ' '
            . implode(' ', array_map(
                static fn (array $finding): string => ModuleConformity::message($finding, $translator),
                array_values(array_filter($error->findings, static fn (array $f): bool => $f['level'] === ModuleConformity::REFUSE))
            ));
    } catch (Throwable $error) {
        $message = $translator->exception($error);
    }
}

$template->setSlot('main', './var/admin/templates/modmgr.tpl');
$template->set('extension_updates_download', $translator->text('extension_updates_download'));
$template->set('modmgr_message', $message);
if ($dataPlanView !== null) {
    $template->set('data_plan', '1');
    $template->set('data_plan_name', $dataPlanView['name']);
    $template->set('data_plan_prefix', $dataPlanView['prefix']);
    foreach ($dataPlanView['tables'] as $table) {
        $template->addRow('data_plan_tables', ['name' => $table['name'], 'rows' => (string) $table['rows']]);
    }
    foreach ($dataPlanView['settings'] as $file) {
        $template->addRow('data_plan_settings', ['name' => $file . '.json']);
    }
    $template->set('data_plan_empty', $dataPlanView['tables'] === [] && $dataPlanView['settings'] === [] ? '1' : '0');
}
foreach ($lifecycle->retainedData() as $retained) {
    $template->addRow('retained_modules', [
        'prefix' => $retained['prefix'],
        'name' => $retained['name'],
        'tables' => (string) $retained['tables'],
        'settings' => (string) $retained['settings'],
        'summary' => sprintf($translator->text('modules_retained_summary'), $retained['tables'], $retained['settings']),
    ]);
}

$installedModules = $modulesDatabase->allOrdered();
$updates = \Portix\Maintenance\ExtensionUpdates::dashboard(dirname(__DIR__), $installedModules, []);
$catalogueError = \Portix\Maintenance\ExtensionUpdates::catalogueError();
$template->set('extension_updates_warning', $catalogueError !== '' ? $translator->text($catalogueError) : '');
foreach ($installedModules as $description) {
    $modulePath = basename((string) $description['path']);
    $moduleDirectory = './var/modules/' . $modulePath;
    if (is_dir($moduleDirectory) && !is_file($moduleDirectory . '/AUTH')) {
        $moduleVersion = '';
        $manifestFile = $moduleDirectory . '/desc.xml';
        if (is_file($manifestFile)) {
            try {
                $installedManifest = ModuleManifest::fromXml($manifestFile, $modulePath);
                $moduleVersion = (string) ($installedManifest['version'] ?? '');
            } catch (Throwable) {
                // Keep the module list available if an older manifest cannot be parsed.
            }
        }
        $isConfigurable = !empty($description['enabled']) && is_file($moduleDirectory . '/config.php');
        $template->addRow('checkmod', array(
            'name' => $description['name'],
            'update_url' => $updates['module'][$description['prefix']]['url'] ?? '',
            'update_version' => $updates['module'][$description['prefix']]['version'] ?? '',
            'version' => $moduleVersion !== '' ? $moduleVersion : $translator->text('modules_version_missing'),
            'enabled' => $description['enabled'],
            'prefix' => $description['prefix'],
            'configurable' => $isConfigurable ? '1' : '0',
            'action' => !empty($description['enabled']) ? 'disable' : 'enable',
            'action_label' => $translator->text(
                !empty($description['enabled']) ? 'modules_disable' : 'modules_enable'
            ),
            'action_class' => !empty($description['enabled']) ? 'button-disable' : 'button-enable',
            'uninstallable' => $lifecycle->canUninstall($description) ? '1' : '0',
            'data_deletable' => ($lifecycle->canUninstall($description) && empty($description['enabled'])) ? '1' : '0',
        ));
    }
}
