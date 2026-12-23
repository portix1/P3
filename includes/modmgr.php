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
$message = '';
$uninstallView = null;
$purgeView = null;
$removedName = null;
$removedErased = false;
$removedBackup = '';
$renderTyped = '';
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

// Vue demandée par l'URL : aperçu, fiche d'un module, ou données conservées d'un module retiré.
$routePrefix = (string) ($argument[3] ?? '');
$routeSub = (string) ($argument[4] ?? '');
if ($routePrefix === '') {
    $renderView = 'overview';
    $renderPrefix = '';
} elseif ($routePrefix === 'retained') {
    $renderView = $routeSub === '' ? 'retained' : 'retained-module';
    $renderPrefix = $routeSub;
} else {
    $renderView = 'module';
    $renderPrefix = $routePrefix;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Un POST agit toujours depuis l'adresse de base : la vue affichée ensuite dépend de
    // l'action réalisée, pas de la page d'où vient le formulaire (comme Composer l'accueil).
    $renderView = 'overview';
    $renderPrefix = '';
    try {
        PortixSecurity::requirePostWithCsrf();

        $action = (string) ($_POST['module_action'] ?? '');
        // Removing or adding code, or erasing a module's data, needs the password: the engine asks it for every
        // POST to this page (1.5.0), except the screen that only shows the removal confirmation.
        if (in_array($action, array('enable', 'disable'), true)) {
            $prefix = trim((string) ($_POST['prefix'] ?? ''));
            if (!preg_match('/^[A-Za-z0-9_]+$/', $prefix)) {
                throw new RuntimeException($translator->text('modules_invalid_prefix'));
            }
            $renderView = 'module';
            $renderPrefix = $prefix;
            if (ModuleManifest::isAlwaysEnabled($prefix) && $action === 'disable') {
                // Les modules du moteur restent actifs : ce contrôle empêche aussi un POST direct
                // de les désactiver. 1.4.3 : un module du moteur trouvé désactivé (site ancien,
                // copie de données) peut être réactivé, sinon il restait bloqué sans bouton.
                throw new RuntimeException($translator->text('modules_bundled_locked'));
            }
            // 1.5.0 : activer ou désactiver un module tiers est pré-enregistré (sans effet avant la validation) ;
            // un module du moteur ou de la zone de connexion garde le mot de passe pour cet envoi.
            $toggleName = 'module_' . strtolower($prefix);
            $toggleContext = \Portix\Configuration\ConfigurationContext::build(dirname(__DIR__), $modules, $configuration,
                $database->connection(), $modulesDatabase, (string) ($CONFIG['lang'] ?? 'fr'), $_LANG ?? []);
            $togglePanel = $toggleContext->panel('modules');
            if ($togglePanel !== null && isset($toggleContext->toggleable[$toggleName])) {
                $toggleResult = (new \Portix\Configuration\PendingSettings($database->connection()))->record(
                    $user->pseudo(), $togglePanel, $toggleContext->form, [$toggleName => $action === 'enable' ? '1' : '0'], $toggleContext->current($togglePanel));
                if ($toggleResult['errors'] !== []) {
                    throw new RuntimeException($translator->text('modules_invalid_prefix'));
                }
                $message = $translator->text('config_pending_saved');
            } else {
                try {
                    PortixSecurity::requireConfirmation($user, 'config.post');
                } catch (RuntimeException $confirmationError) {
                    http_response_code(403);
                    throw $confirmationError;
                }
                $modulesDatabase->setEnabled($prefix, $action === 'enable');
                $message = $translator->text('modules_state_updated');
            }
        } elseif ($action === 'uninstall' || $action === 'uninstall_confirm') {
            $prefix = trim((string) ($_POST['prefix'] ?? ''));
            if (!preg_match('/^[A-Za-z0-9_]+$/', $prefix)) {
                throw new RuntimeException($translator->text('modules_invalid_prefix'));
            }
            $renderView = 'module';
            $renderPrefix = $prefix;
            if ($action === 'uninstall') {
                // Étape 1 : un seul écran de confirmation, avec le choix du sort des données.
                $uninstallView = ['prefix' => $prefix] + $lifecycle->dataPlan($prefix, false);
            } else {
                $erase = ($_POST['data'] ?? '') === 'erase';
                $beforePlan = $lifecycle->dataPlan($prefix, false);
                $lifecycle->uninstall($prefix);
                $renderView = 'module-removed';
                $removedName = $beforePlan['name'];
                $message = $translator->text('modules_uninstalled_data_kept');
                if ($erase) {
                    try {
                        $plan = $lifecycle->dataPlan($prefix);
                        if ($plan['tables'] !== [] || $plan['settings'] !== []) {
                            $report = $lifecycle->purgeData($prefix, $plan['name']);
                            $message = $translator->text('modules_data_deleted') . ' ' . $report['backup'];
                            $removedErased = true;
                            $removedBackup = $report['backup'];
                        }
                    } catch (RuntimeException $dataError) {
                        $message = $translator->text('modules_uninstalled_data_not_deleted') . ' ' . $translator->exception($dataError);
                    }
                }
            }
        } elseif ($action === 'purge') {
            $prefix = trim((string) ($_POST['prefix'] ?? ''));
            if (!preg_match('/^[A-Za-z0-9_]+$/', $prefix)) {
                throw new RuntimeException($translator->text('modules_invalid_prefix'));
            }
            $confirmation = (string) ($_POST['confirmation'] ?? '');
            $renderView = 'retained-module';
            $renderPrefix = $prefix;
            $renderTyped = $confirmation;
            $purgeView = ['prefix' => $prefix] + $lifecycle->dataPlan($prefix);
            $report = $lifecycle->purgeData($prefix, $confirmation);
            $message = $translator->text('modules_data_deleted') . ' ' . $report['backup'];
            $renderView = 'retained-purged';
            $removedName = $purgeView['name'];
            $removedBackup = $report['backup'];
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
            if (!\Portix\Configuration\PendingTasks::moveUpload((string) $_FILES['userfile']['tmp_name'], $temporaryArchive)) {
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

$template->setSlot('main', match ($renderView) {
    'module', 'module-removed' => './var/admin/templates/modmgr-module.tpl',
    'retained' => './var/admin/templates/modmgr-retained.tpl',
    'retained-module', 'retained-purged' => './var/admin/templates/modmgr-retained-module.tpl',
    default => './var/admin/templates/modmgr.tpl',
});
$template->set('modmgr_message', $message);
$template->set('extension_updates_download', $translator->text('extension_updates_download'));

if ($renderView === 'overview') {
    $installedModules = $modulesDatabase->allOrdered();
    $updates = \Portix\Maintenance\ExtensionUpdates::dashboard(dirname(__DIR__), $installedModules, []);
    $catalogueError = \Portix\Maintenance\ExtensionUpdates::catalogueError();
    $template->set('extension_updates_warning', $catalogueError !== '' ? $translator->text($catalogueError) : '');
    foreach ($installedModules as $description) {
        $modulePath = basename((string) $description['path']);
        $moduleDirectory = './var/modules/' . $modulePath;
        if (!is_dir($moduleDirectory) || is_file($moduleDirectory . '/AUTH')) {
            continue;
        }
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
        $function = \Portix\Module\FunctionDescription::of(dirname(__DIR__), $description, (string) ($CONFIG['lang'] ?? 'fr'), $_LANG ?? []);
        $row = array(
            'name' => $function['name'],
            'about' => $function['about'],
            'off' => !empty($description['enabled']) ? $function['off'] : '',
            'settings_url' => $function['settings_url'],
            'prefix' => $description['prefix'],
            'update_url' => $updates['module'][$description['prefix']]['url'] ?? '',
            'update_version' => $updates['module'][$description['prefix']]['version'] ?? '',
            'version' => $moduleVersion !== '' ? $moduleVersion : $translator->text('modules_version_missing'),
            'enabled' => !empty($description['enabled']) ? '1' : '0',
        );
        if (ModuleManifest::isAlwaysEnabled((string) $description['prefix'])) {
            $template->addRow('engine_module', $row);
        } else {
            $template->addRow('other_module', $row);
        }
    }
    foreach ($lifecycle->retainedData() as $retained) {
        $template->addRow('retained_item', array(
            'prefix' => $retained['prefix'],
            'name' => $retained['name'],
            'summary' => sprintf($translator->text('modules_retained_summary'), $retained['tables'], $retained['settings']),
        ));
    }
} elseif ($renderView === 'module' || $renderView === 'module-removed') {
    if ($renderView === 'module') {
        $moduleRow = $modulesDatabase->findByPrefix($renderPrefix);
        $moduleDirectory = $moduleRow !== null ? './var/modules/' . basename((string) $moduleRow['path']) : '';
        if ($moduleRow === null || !is_dir($moduleDirectory) || is_file($moduleDirectory . '/AUTH')) {
            http_response_code(404);
            $template->setSlot('main', './var/admin/templates/not-found.tpl');
            return;
        }
        $moduleVersion = '';
        $manifestFile = $moduleDirectory . '/desc.xml';
        if (is_file($manifestFile)) {
            try {
                $manifest = ModuleManifest::fromXml($manifestFile, basename($moduleDirectory));
                $moduleVersion = (string) ($manifest['version'] ?? '');
            } catch (Throwable) {
                // Keep the page available if an older manifest cannot be parsed.
            }
        }
        $updates = \Portix\Maintenance\ExtensionUpdates::dashboard(dirname(__DIR__), [$moduleRow], []);
        $bundled = ModuleManifest::isAlwaysEnabled($renderPrefix);
        $function = \Portix\Module\FunctionDescription::of(dirname(__DIR__), $moduleRow, (string) ($CONFIG['lang'] ?? 'fr'), $_LANG ?? []);
        $template->set('module_name', $function['name']);
        $template->set('module_about', $function['about']);
        $template->set('module_off', !empty($moduleRow['enabled']) ? $function['off'] : '');
        $template->set('module_settings_url', $function['settings_url']);
        $template->set('module_prefix', $renderPrefix);
        $template->set('module_version', $moduleVersion !== '' ? $moduleVersion : $translator->text('modules_version_missing'));
        $template->set('module_update_url', $updates['module'][$renderPrefix]['url'] ?? '');
        $template->set('module_update_version', $updates['module'][$renderPrefix]['version'] ?? '');
        $template->set('module_enabled', !empty($moduleRow['enabled']) ? '1' : '0');
        $template->set('module_bundled', $bundled ? '1' : '0');
        $template->set('module_toggle_draft', $bundled ? '' : 'data-p3-draft');
        $template->set('module_action', !empty($moduleRow['enabled']) ? 'disable' : 'enable');
        $template->set('module_action_label', $translator->text(!empty($moduleRow['enabled']) ? 'modules_disable' : 'modules_enable'));
        $template->set('module_action_class', !empty($moduleRow['enabled']) ? 'button-disable' : 'button-enable');
        $template->set('module_uninstallable', $lifecycle->canUninstall($moduleRow) ? '1' : '0');
        if ($uninstallView !== null) {
            $template->set('uninstall_view', '1');
            $template->set('uninstall_has_data', ($uninstallView['tables'] !== [] || $uninstallView['settings'] !== []) ? '1' : '0');
            $template->set('uninstall_summary', sprintf($translator->text('modules_retained_summary'), count($uninstallView['tables']), count($uninstallView['settings'])));
        } else {
            $template->set('uninstall_view', '0');
        }
        $template->set('module_removed', '0');
    } else {
        $template->set('module_removed', '1');
        $template->set('module_prefix', $renderPrefix);
        $template->set('removed_name', $removedName ?? $renderPrefix);
        $template->set('removed_erased', $removedErased ? '1' : '0');
        $template->set('removed_backup', $removedBackup);
    }
} elseif ($renderView === 'retained') {
    foreach ($lifecycle->retainedData() as $retained) {
        $template->addRow('retained_item', array(
            'prefix' => $retained['prefix'],
            'name' => $retained['name'],
            'summary' => sprintf($translator->text('modules_retained_summary'), $retained['tables'], $retained['settings']),
        ));
    }
} elseif ($renderView === 'retained-module' || $renderView === 'retained-purged') {
    if ($renderView === 'retained-purged') {
        $template->set('purge_done', '1');
        $template->set('purge_prefix', $renderPrefix);
        $template->set('removed_name', $removedName ?? $renderPrefix);
        $template->set('removed_backup', $removedBackup);
    } else {
        $template->set('purge_done', '0');
        if ($purgeView === null) {
            $retainedRow = null;
            foreach ($lifecycle->retainedData() as $candidate) {
                if ($candidate['prefix'] === $renderPrefix) {
                    $retainedRow = $candidate;
                    break;
                }
            }
            if ($retainedRow === null) {
                http_response_code(404);
                $template->setSlot('main', './var/admin/templates/not-found.tpl');
                return;
            }
            $purgeView = ['prefix' => $renderPrefix] + $lifecycle->dataPlan($renderPrefix);
        }
        $template->set('purge_name', $purgeView['name']);
        $template->set('purge_prefix', $renderPrefix);
        $template->set('purge_has_data', ($purgeView['tables'] !== [] || $purgeView['settings'] !== []) ? '1' : '0');
        $template->set('purge_typed', $renderTyped);
        foreach ($purgeView['tables'] as $table) {
            $template->addRow('purge_table', array(
                'display' => sprintf($translator->text('modules_data_table_row_count'), $table['name'], $table['rows']),
            ));
        }
        foreach ($purgeView['settings'] as $file) {
            $template->addRow('purge_setting', array('name' => $file));
        }
    }
}
