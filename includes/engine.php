<?php
$argument = isset($requestedArguments) && is_array($requestedArguments) ? $requestedArguments : [];
$route = isset($argument[0]) ? (string) $argument[0] : (string) $CONFIG['defaultpage'];
$user = new \Portix\Domain\AnonymousUser();
$Isadmin = false;

$globalLanguage = basename((string) $CONFIG['lang']);
$globalLanguageFile = './var/lang/' . $globalLanguage . '.php';
$globalFallbackFile = './var/lang/fr.php';
if (is_file($globalLanguageFile)) {
    include $globalLanguageFile;
} elseif (is_file($globalFallbackFile)) {
    include $globalFallbackFile;
}
$translator = new \Portix\Support\Translator($_LANG);
$breadcrumbTrail = new \Portix\Navigation\BreadcrumbTrail($translator->text('ui_home'));
$moduleAdminAccess = static function (array $module): string {
    $modulePath = basename((string) ($module['path'] ?? ''));
    $manifestFile = './var/modules/' . $modulePath . '/desc.xml';
    if (!is_file($manifestFile)) {
        return 'admin';
    }
    try {
        $manifest = \Portix\Module\ModuleManifest::fromXml($manifestFile, $modulePath);
        return (string) $manifest['admin_access'];
    } catch (Throwable $error) {
        error_log((string) $error);
        return 'admin';
    }
};

$MODULES = array();
// Application transmet la liste ordonnee deja chargee pour cette requete.
foreach ($modules as $record) {
    $template->addRow('module', $record);
    if (!empty($record['enabled'])) {
        $MODULES[] = $record['name'];
    }
}

// Les plugins établissent le contexte transversal (utilisateur, menu,
// métadonnées...) avant l'exécution du module correspondant à la route.
// Leur ordre relatif reste celui configuré dans l'administration.
foreach ($modules as $currentModule) {
    if (empty($currentModule['enabled'])) {
        continue;
    }

    $modulePath = basename((string) $currentModule['path']);
    $language = basename((string) $CONFIG['lang']);
    $defaultLanguage = basename((string) $currentModule['default_language']);

    if ($currentModule['type'] === 'plugin') {
        $languageFile = './var/modules/' . $modulePath . '/lang/' . $language . '.php';
        $fallbackFile = './var/modules/' . $modulePath . '/lang/' . $defaultLanguage . '.php';
        if (is_file($languageFile)) {
            include $languageFile;
        } elseif (is_file($fallbackFile)) {
            include $fallbackFile;
        }
        $translator = new \Portix\Support\Translator($_LANG);
        $entryFile = './var/modules/' . $modulePath . '/index.php';
        if (!is_file($entryFile) || is_link($entryFile)) {
            error_log('Module actif ignoré car son point d’entrée est absent : ' . $modulePath);
            continue;
        }
        require $entryFile;
    }

}

// Un module peut contribuer au menu public par un fichier explicitement
// déclaré dans son manifeste. Le noyau fournit uniquement le point
// d’extension et ne connaît pas la structure du menu produit.
if ($route !== 'Admin') {
    foreach ($modules as $currentModule) {
        if (empty($currentModule['enabled'])) {
            continue;
        }
        $modulePath = basename((string) $currentModule['path']);
        $manifestFile = './var/modules/' . $modulePath . '/desc.xml';
        if (!is_file($manifestFile)) {
            continue;
        }
        try {
            $manifest = \Portix\Module\ModuleManifest::fromXml($manifestFile, $modulePath);
            $navigationName = (string) $manifest['public_navigation'];
            if ($navigationName === '') {
                continue;
            }
            $language = basename((string) $CONFIG['lang']);
            $defaultLanguage = basename((string) $currentModule['default_language']);
            $languageFile = './var/modules/' . $modulePath . '/lang/' . $language . '.php';
            $fallbackFile = './var/modules/' . $modulePath . '/lang/' . $defaultLanguage . '.php';
            if (is_file($languageFile)) {
                include $languageFile;
            } elseif (is_file($fallbackFile)) {
                include $fallbackFile;
            }
            $translator = new \Portix\Support\Translator($_LANG);
            $navigationFile = './var/modules/' . $modulePath . '/' . $navigationName;
            if (is_file($navigationFile) && !is_link($navigationFile)) {
                include $navigationFile;
            }
        } catch (Throwable $error) {
            error_log((string) $error);
        }
    }
}

foreach ($modules as $currentModule) {
    if (empty($currentModule['enabled'])
        || $currentModule['type'] !== 'module'
        || (string) $currentModule['prefix'] !== $route) {
        continue;
    }

    $modulePath = basename((string) $currentModule['path']);
    $language = basename((string) $CONFIG['lang']);
    $defaultLanguage = basename((string) $currentModule['default_language']);
    $languageFile = './var/modules/' . $modulePath . '/lang/' . $language . '.php';
    $fallbackFile = './var/modules/' . $modulePath . '/lang/' . $defaultLanguage . '.php';
    if (is_file($languageFile)) {
        include $languageFile;
    } elseif (is_file($fallbackFile)) {
        include $fallbackFile;
    }
    $translator = new \Portix\Support\Translator($_LANG);
    $entryFile = './var/modules/' . $modulePath . '/index.php';
    if (!is_file($entryFile) || is_link($entryFile)) {
        error_log('Module actif ignoré car son point d’entrée est absent : ' . $modulePath);
        continue;
    }
    require $entryFile;
    break;
}

// The SimpleMenu plugin supplies the site navigation when it is enabled.
// Fall back to the enabled page modules for installations without that plugin.
if ($template->rows('navigation') === []) {
    foreach ($modules as $currentModule) {
        if (!empty($currentModule['enabled']) && (string) $currentModule['type'] === 'module') {
            $prefix = trim((string) $currentModule['prefix']);
            $template->addRow('navigation', array(
                'name' => trim((string) $currentModule['name']),
                'link' => $prefix . '.html',
                'current' => $prefix === $route ? 'is-current' : '',
                'item_class' => '',
                'has_submenu' => '0',
                'submenu_id' => '',
                'toggle_label' => '',
                'submenu' => '',
            ));
        }
    }
}

$isAdmin = isset($user) && is_object($user) && method_exists($user, 'isAdmin') && (bool) $user->isAdmin();
$isRedactor = isset($user) && is_object($user) && method_exists($user, 'isRedactor') && (bool) $user->isRedactor();
$canAccessAdmin = $isAdmin || $isRedactor;
$template->set('is_admin', $isAdmin ? '1' : '0');
$template->set('is_redactor', $isRedactor ? '1' : '0');
$template->set('can_access_admin', $canAccessAdmin ? '1' : '0');
$flashMessage = !empty($isAdministrationRequest) ? \Portix\Support\Flash::pull() : '';
$template->set('flash_on', $flashMessage !== '' ? '1' : '0');
$template->set('flash_message', $flashMessage);
// 1.5.9 : « Annuler » dans le message ; un petit formulaire, jamais de HTML libre.
$flashAction = !empty($isAdministrationRequest) ? \Portix\Support\Flash::pullAction() : null;
$template->set('flash_action_url', $flashMessage !== '' && $flashAction !== null ? (string) $flashAction['url'] : '');
$template->set('flash_action_label', (string) ($flashAction['label'] ?? ''));
foreach ((array) ($flashAction['fields'] ?? []) as $flashField => $flashValue) {
    $template->addRow('flashfield', ['name' => (string) $flashField, 'value' => (string) $flashValue]);
}

// P3 1.5.1 : file des tâches en attente de validation (demande de Marc du 15 décembre 2026). Une action
// protégée n'est plus exécutée au moment du geste : elle est gardée, avec une description, jusqu'à ce que
// l'administrateur valide ses tâches depuis le récapitulatif (mot de passe saisi une seule fois).
$p3TaskStore = null;
$p3TaskReplay = null;
$p3ReplayState = new \ArrayObject(['answered' => false]);
if ($isAdmin && $route === 'Admin' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $p3TaskStore = new \Portix\Configuration\PendingTasks($database->connection(), dirname(__DIR__));
    $p3TaskAnswer = static function (bool $ok, string $message) use ($p3ReplayState): void {
        $p3ReplayState['answered'] = true;
        if (!headers_sent()) {
            header_remove('Location');
            http_response_code($ok ? 200 : 422);
            header('Content-Type: application/json; charset=UTF-8');
            header('Cache-Control: no-store');
        }
        echo json_encode(['ok' => $ok, 'message' => trim(html_entity_decode(strip_tags($message), ENT_QUOTES, 'UTF-8'))], JSON_UNESCAPED_UNICODE);
    };
    if (isset($_POST['p3_task'])) {
        // Rejeu d'une tâche validée : seulement pour le lot autorisé par le mot de passe saisi au récapitulatif.
        try {
            PortixSecurity::requirePostWithCsrf();
            $p3TaskId = (int) $_POST['p3_task'];
            $p3Batch = $_SESSION['p3_task_replay'] ?? null;
            if (!is_array($p3Batch) || ($p3Batch['pseudo'] ?? '') !== $user->pseudo()
                || (int) ($p3Batch['auth_version'] ?? -1) !== $user->authVersion()
                || (int) ($p3Batch['until'] ?? 0) < time() || !in_array($p3TaskId, (array) ($p3Batch['ids'] ?? []), true)) {
                throw new RuntimeException('tasks_replay_expired');
            }
            $p3TaskRow = $p3TaskStore->find($user->pseudo(), $p3TaskId);
            if ($p3TaskRow === null || (string) $p3TaskRow['route'] !== implode('-', $argument)) {
                throw new RuntimeException('tasks_replay_missing');
            }
            $_SESSION['p3_task_replay']['ids'] = array_values(array_diff((array) $p3Batch['ids'], [$p3TaskId]));
            $p3TaskReplay = $p3TaskStore->takeForReplay($user->pseudo(), $p3TaskId);
            if ($p3TaskReplay === null) {
                throw new RuntimeException('tasks_replay_missing');
            }
            $_POST = $p3TaskReplay['post'] + ['csrf_token' => PortixSecurity::csrfToken()];
            $_FILES = $p3TaskReplay['files'];
            PortixSecurity::beginReplay();
            \Portix\Support\Translator::resetError();
            (new \Portix\Observability\EventLogger($database->connection()))->audit($user->pseudo(), 'task.applied',
                $p3TaskReplay['route'], ['action' => $p3TaskReplay['action'], 'description' => $p3TaskReplay['description']], $requestId);
            // La page qui rejoue la tâche peut rediriger (fin de requête) : la réponse reste un compte rendu JSON.
            register_shutdown_function(static function () use ($p3ReplayState, $p3TaskAnswer): void {
                if ($p3ReplayState['answered']) {
                    return;
                }
                $fatal = error_get_last();
                if (is_array($fatal) && in_array($fatal['type'] ?? 0, [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
                    $p3TaskAnswer(false, '');
                    return;
                }
                $message = \Portix\Support\Flash::pull();
                if ($message === '' && is_string($_SESSION['themes_flash'] ?? null)) {
                    $message = (string) $_SESSION['themes_flash'];
                    unset($_SESSION['themes_flash']);
                }
                $p3TaskAnswer(!\Portix\Support\Translator::errorShown() && ((int) http_response_code() < 400
                    || in_array(true, array_map(static fn (string $h): bool => stripos($h, 'Location:') === 0, headers_list()), true)), $message);
            });
        } catch (Throwable $p3TaskError) {
            $p3TaskAnswer(false, $translator->exception($p3TaskError));
            exit;
        }
    } else {
        // Toute action protégée qui n'a pas été validée entre dans la file, sans effet sur le site.
        PortixSecurity::setTaskQueue(static function (string $action) use ($p3TaskStore, $user, $argument, $translator, $database, $requestId, $modules, $isAdmin, $isRedactor, $CONFIG): void {
            PortixSecurity::requirePostWithCsrf();
            $routeId = implode('-', $argument);
            $requestUri = (string) ($_SERVER['REQUEST_URI'] ?? ($routeId . '.html'));
            $url = basename((string) parse_url($requestUri, PHP_URL_PATH));
            $query = (string) parse_url($requestUri, PHP_URL_QUERY);
            $url .= $query !== '' ? '?' . $query : '';
            $pageLabel = '';
            try {
                $sections = \Portix\Navigation\AdminNavigation::sections(dirname(__DIR__), $modules, $isAdmin, $isRedactor, $argument, $translator, (string) $CONFIG['lang']);
                $best = 0;
                foreach (['configuration', 'management', 'writing'] as $area) {
                    foreach ($sections[$area] ?? [] as $entry) {
                        $match = (string) $entry['match'];
                        if (($routeId === $match || str_starts_with($routeId, $match . '-')) && strlen($match) > $best) {
                            $best = strlen($match);
                            $pageLabel = (string) $entry['name'];
                        }
                    }
                }
            } catch (Throwable) {
                $pageLabel = '';
            }
            // 1.6.0 : mise à jour ou installation depuis la liste officielle : une tâche par fonction ou thème.
            $isCatalogueRequest = $routeId === 'Admin-config-updates' && (isset($_POST['catalogue_install']) || isset($_POST['catalogue_update_all']));
            $catalogueError = '';
            $catalogueDescriptions = [];
            if ($isCatalogueRequest) {
                try {
                    $catalogueDescriptions = \Portix\Maintenance\CatalogueTasks::queue($p3TaskStore, $user->pseudo(), $routeId, $url, $action, $translator,
                        dirname(__DIR__), new \Portix\Repository\ModuleRepository($database->connection()), $_POST);
                } catch (RuntimeException $catalogueFailure) {
                    $catalogueError = $translator->exception($catalogueFailure);
                }
            }
            $description = $isCatalogueRequest ? implode(' ; ', $catalogueDescriptions)
                : \Portix\Configuration\TaskDescriber::describe($translator, $routeId, $action, $_POST, $_FILES, $pageLabel);
            // 1.5.3 : un écran de structure (menu, pied de page, accueil) n'a qu'une version en attente : le nouvel envoi remplace le précédent.
            // 1.7.0 : une seule publication en attente par thème.
            if ($routeId === 'Admin-config-themes' && in_array((string) ($_POST['themes_action'] ?? ''), ['publish_version', 'revert_previous', 'revert_origin'], true)) {
                $p3ThemeId = (string) ($_POST['theme_id'] ?? '');
                $p3TaskStore->removeForRouteWhere($user->pseudo(), $routeId, static fn (array $fields): bool => ($fields['theme_id'] ?? '') === $p3ThemeId
                    && in_array((string) ($fields['themes_action'] ?? ''), ['publish_version', 'revert_previous', 'revert_origin'], true));
            }
            if (\Portix\Configuration\PendingTasks::isSingleVersionRoute($routeId)) {
                $p3TaskStore->removeForRoute($user->pseudo(), $routeId);
            }
            // Composer l'accueil : le classement et les activations (reorder, publish) n'ont aussi qu'une version en attente ; l'enregistrement d'une zone reste une tâche à part.
            if ($routeId === 'Admin-home' && in_array((string) ($_POST['home_action'] ?? ''), ['reorder', 'publish'], true)) {
                $p3TaskStore->removeForRouteWhere($user->pseudo(), $routeId, static fn (array $fields): bool => in_array((string) ($fields['home_action'] ?? ''), ['reorder', 'publish'], true));
            }
            if (!$isCatalogueRequest) {
                $p3TaskStore->capture($user->pseudo(), $routeId, $url, $action, $description, $_POST, $_FILES);
            }
            (new \Portix\Observability\EventLogger($database->connection()))->audit($user->pseudo(), 'task.queued', $routeId,
                ['action' => $action, 'description' => $description], $requestId);
            if (PHP_SAPI === 'cli') {
                return;
            }
            $message = $catalogueError !== '' ? $catalogueError
                : ($isCatalogueRequest && $catalogueDescriptions === [] ? $translator->text('extension_updates_none')
                : sprintf($translator->text('tasks_queued'), $description));
            if (str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json')) {
                header('Content-Type: application/json; charset=UTF-8');
                header('Cache-Control: no-store');
                echo json_encode(['ok' => false, 'queued' => true, 'message' => $message], JSON_UNESCAPED_UNICODE);
                exit;
            }
            \Portix\Support\Flash::set($message);
            // Retour à la page du formulaire (même site seulement), sinon à l'adresse du geste.
            $back = $url;
            $referer = (string) ($_SERVER['HTTP_REFERER'] ?? '');
            if ($referer !== '' && strcasecmp((string) parse_url($referer, PHP_URL_HOST), explode(':', (string) ($_SERVER['HTTP_HOST'] ?? ''))[0]) === 0) {
                $refererPath = basename((string) parse_url($referer, PHP_URL_PATH));
                $refererQuery = (string) parse_url($referer, PHP_URL_QUERY);
                if (str_starts_with($refererPath, 'Admin')) {
                    $back = $refererPath . ($refererQuery !== '' ? '?' . $refererQuery : '');
                }
            }
            header('Location: ' . $back, true, 303);
            exit;
        });
    }
}
// 1.7.4 : la galerie est ouverte au rédacteur en « Publication directe ».
$p3RedactorPublishes = $isRedactor && !$isAdmin && $user->articlePermissions()['publish'];
// 1.5.9 : un rédacteur ne voit la corbeille que s'il peut supprimer ses articles.
$p3RedactorTrash = $isRedactor && !$isAdmin && $user->articlePermissions()['delete_own'];
// 1.7.2 : une page n'a pas de catégorie, seul un rédacteur autorisé partout peut en écrire.
$p3RedactorPages = $isRedactor && !$isAdmin && $user->articlePermissions()['create'] && $user->articlePermissions()['all_categories'];
$isAuthenticated = !($user instanceof \Portix\Domain\AnonymousUser);
$template->set('is_authenticated', $isAuthenticated ? '1' : '0');
$template->set('has_auxiliary_sidebar', ($template->rows('menu1') !== [] || $template->rows('menu2') !== []) ? '1' : '0');
if ($isAdmin) {
    $template->addRow('adminonly', ['visible' => '1']);
}
$adminRoute = $route === 'Admin' && isset($argument[1]) ? (string) $argument[1] : '';
$adminAreaClass = 'admin-area-dashboard';
if ($route === 'Admin' && $adminRoute !== '') {
    if ($adminRoute === 'trash') {
        $adminAreaClass = $isAdmin ? 'admin-area-config' : 'admin-area-content';
    } elseif ($adminRoute === 'news' || $adminRoute === 'help') {
        $adminAreaClass = 'admin-area-content';
    } elseif (in_array($adminRoute, ['config', 'users', 'modmgr', 'diagnostics', 'assistant', 'starter'], true)) {
        $adminAreaClass = 'admin-area-config';
    } else {
        $adminAreaModule = $repositories->modules()->findByPrefix($adminRoute);
        if (is_array($adminAreaModule)) {
            $adminAreaAccess = $moduleAdminAccess($adminAreaModule);
            $adminSubRoute = (string) ($argument[2] ?? '');
            $isConfigurationSubRoute = ($adminRoute === 'articles' && $adminSubRoute === 'menu')
                || ($adminRoute === 'contact' && $adminSubRoute === 'settings')
                || ($adminRoute === 'galerie' && $adminSubRoute === 'settings');
            $adminAreaClass = !$isConfigurationSubRoute
                && ($adminAreaAccess === 'editor' || $adminRoute === 'dwl')
                ? 'admin-area-content'
                : 'admin-area-config';
            // 1.6.4 : un module qui déclare sa navigation prend la couleur de l'espace déclaré pour la page
            // ouverte (à défaut, celui de sa page principale).
            try {
                $adminAreaPath = basename((string) $adminAreaModule['path']);
                $adminAreaItems = array_column(\Portix\Module\ModuleManifest::fromXml('./var/modules/' . $adminAreaPath . '/desc.xml', $adminAreaPath)['admin_navigation'], 'area', 'action');
                $adminAreaDeclared = $adminAreaItems[$adminSubRoute] ?? $adminAreaItems[''] ?? '';
                if ($adminAreaDeclared === 'writing') { $adminAreaClass = 'admin-area-content'; }
            } catch (Throwable) {
            }
        }
    }
}
$template->set('admin_area_class', $adminAreaClass);

// ActualitesAdminFix 1: follow the module enabled state.
$adminNewsModule = $repositories->modules()->findByPrefix('news');
$adminNewsEnabled = is_array($adminNewsModule) && !empty($adminNewsModule['enabled']);
$template->set('admin_news_enabled', $adminNewsEnabled ? '1' : '0');

if ($route === 'Admin') {
    $template->set('admin_home_current', $adminRoute === '' ? 'is-current' : '');
    $template->set('admin_news_current', $adminRoute === 'news' ? 'is-current' : '');
    $template->set('admin_users_current', $adminRoute === 'users' ? 'is-current' : '');
    $template->set('admin_config_current', $adminRoute === 'config' ? 'is-current' : '');
    $template->set('admin_modules_current', $adminRoute === 'modmgr' ? 'is-current' : '');
$template->set('admin_diagnostics_current', $adminRoute === 'diagnostics' ? 'is-current' : '');
}

if (!$canAccessAdmin && $route === 'Admin') {
    http_response_code(403);
    $template->setSlot('main', './var/admin/templates/login-required.tpl');
}

// P3 1.5.0 : consulter la Configuration est libre ; tout envoi (POST) vers une de ses pages est une action
// sensible, confirmée par le mot de passe saisi pour cette action. La liste des pages vient du même
// inventaire que les menus : les pages ajoutées par un module sont couvertes sans rien changer.
// P3 1.5.0 (G4) : nombre de messages non lus, affiché à côté de « Messages reçus » (administrateur, module Contact actif).
$p3UnreadMessages = 0;
if ($isAdmin && $route === 'Admin') {
    $p3ContactModule = $repositories->modules()->findByPrefix('contact');
    if (is_array($p3ContactModule) && !empty($p3ContactModule['enabled'])) {
        $p3UnreadMessages = (new \Portix\Repository\ContactRepository($database->connection()))->countUnread();
    }
}
$p3NavBadges = $p3UnreadMessages > 0 ? ['Admin-contact.html' => $p3UnreadMessages] : [];
$adminSectionsEarly = null;
$confirmationDenied = '';
$template->set('p3_protected', '0');
// 1.5.3 : le sélecteur de pages (menu, pied de page, page d'accueil du site) lit ce catalogue.
$template->set('p3_page_catalog', '');
if ($isAdmin && $route === 'Admin' && in_array((string) ($argument[1] ?? ''), ['menu', 'footer', 'config', 'assistant'], true)) {
    try {
        $p3EnabledPrefixes = [];
        foreach ((array) $modules as $p3Module) {
            if (!empty($p3Module['enabled'])) {
                $p3EnabledPrefixes[(string) ($p3Module['prefix'] ?? '')] = true;
            }
        }
        $template->set('p3_page_catalog', \Portix\Navigation\PageCatalog::json(\Portix\Navigation\PageCatalog::build(
            $database->connection(),
            static fn (string $prefix): bool => isset($p3EnabledPrefixes[$prefix]),
            static fn (string $key): string => $translator->text($key),
            \Portix\Module\PublicPages::groups(dirname(__DIR__), (array) $modules, $database->connection(), (string) $CONFIG['lang'])
        )));
    } catch (Throwable) {
        $template->set('p3_page_catalog', '');
    }
}
// 1.7.3 : repère du site (en-tête et onglet), pour ne pas confondre deux sites administrés.
if ($route === 'Admin') {
    $p3Mark = \Portix\Support\SiteMark::describe(dirname(__DIR__), (string) ($CONFIG['site_icon'] ?? ''), (string) $CONFIG['title'], (string) ($CONFIG['site_url'] ?? ''));
    foreach ($p3Mark as $p3MarkKey => $p3MarkValue) {
        $template->set('site_mark_' . $p3MarkKey, $p3MarkValue);
    }
}
foreach (['title', 'intro', 'password', 'ok', 'cancel'] as $confirmLabel) {
    $template->set('confirm_' . $confirmLabel, $translator->text('confirm_' . $confirmLabel));
}
if ($isAdmin && $route === 'Admin' && $adminRoute !== '') {
    $adminSectionsEarly = \Portix\Navigation\AdminNavigation::sections(
        dirname(__DIR__), $modules, $isAdmin, $isRedactor, $argument, $translator, (string) $CONFIG['lang'], $p3NavBadges, $p3RedactorTrash ?? false, $p3RedactorPages ?? false, $p3RedactorPublishes ?? false
    );
    $draftPages = [];
    foreach (\Portix\Configuration\SettingsCatalog::modulePanels(dirname(__DIR__), $modules) as $draftPanel) {
        if (str_contains($draftPanel->draft, '=') && $draftPanel->action !== '') {
            [$draftField, $draftValue] = explode('=', $draftPanel->draft, 2);
            $draftPages[] = [substr($draftPanel->action, 0, -5), $draftField, $draftValue];
        }
    }
    if (\Portix\Navigation\AdminNavigation::requiresConfirmation($adminSectionsEarly['configuration'], $argument, (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'), $_POST, $draftPages)) {
        try {
            PortixSecurity::requireGate($user, implode('-', $argument));
        } catch (RuntimeException $confirmationError) {
            http_response_code(403);
            $confirmationDenied = $translator->exception($confirmationError);
        }
    }
    // Le script de confirmation intercepte les formulaires des pages de la Configuration.
    $template->set('p3_protected', \Portix\Navigation\AdminNavigation::isConfigurationPage($adminSectionsEarly['configuration'], $argument) ? '1' : '0');
}

$template->set('pending_banner', '');
$template->set('pending_banner_text', '');
$template->set('pending_banner_link', '');

// 1.4.3 : l'état technique (version, modules, thème, mises à jour) est préparé pour « Santé du site » ;
// l'accueil n'en garde qu'une alerte quand une action est attendue (règle d'AGENTS.md).
$p3SiteStatus = static function () use ($template, $translator, $modules, $isAdmin, $CONFIG): void {
    $visibleModuleCount = 0;
    $enabledModuleCount = 0;
    foreach ($modules as $currentModule) {
        $modulePath = basename((string) $currentModule['path']);
        if (is_file('./var/modules/' . $modulePath . '/AUTH')) {
            continue;
        }
        $visibleModuleCount++;
        if (!empty($currentModule['enabled'])) {
            $enabledModuleCount++;
        }
    }
    $updates = [];
    $coreUpdate = '';
    if ($isAdmin) {
        $root = dirname(__DIR__);
        $version = trim((string) file_get_contents($root . '/VERSION'));
        $themes = (new \Portix\Theme\ThemeCatalog($root, $version))->all(verifyFiles: false);
        $updates = \Portix\Maintenance\ExtensionUpdates::dashboard($root, $modules, $themes);
        $coreUpdate = \Portix\Maintenance\ExtensionUpdates::core($version);
    }
    foreach (['module', 'theme'] as $kind) {
        $count = count($updates[$kind] ?? []);
        $template->set('admin_' . $kind . '_has_updates', $count > 0 ? '1' : '0');
        $template->set('admin_' . $kind . '_updates', $count > 0
            ? sprintf($translator->text($count === 1 ? 'dashboard_update_one' : 'dashboard_update_many'), $count)
            : ($isAdmin ? $translator->text(\Portix\Maintenance\ExtensionUpdates::catalogueKnown(dirname(__DIR__))
                ? 'dashboard_updates_none' : 'dashboard_updates_unavailable') : ''));
    }
    $template->set('admin_core_status', $isAdmin && $coreUpdate === ''
        ? $translator->text(!\Portix\Maintenance\ExtensionUpdates::coreCheckFailed(dirname(__DIR__))
            ? 'dashboard_updates_none' : 'dashboard_updates_unavailable')
        : '');
    $template->set('extension_updates_download', $translator->text('extension_updates_download'));
    $template->set('core_update_action', $translator->text('core_update_action'));
    $template->set('admin_core_update', $coreUpdate);
    $template->set('admin_module_count', (string) $visibleModuleCount);
    $template->set('admin_enabled_module_count', (string) $enabledModuleCount);
    $themeInfo = (new \Portix\Theme\ThemeCatalog(dirname(__DIR__), trim((string) file_get_contents(dirname(__DIR__) . '/VERSION'))))->inspect(basename((string) $CONFIG['template']));
    $template->set('admin_public_theme', $themeInfo['name']);
    // 1.4.3 (demande de Marc du 11 décembre 2026) : bande « État du site » de l'accueil, pour voir
    // d'un coup d'œil si une mise à jour attend. Trois états : à jour, mise à jour, vérification impossible.
    $catalogueKnown = \Portix\Maintenance\ExtensionUpdates::catalogueKnown(dirname(__DIR__));
    $coreKnown = !\Portix\Maintenance\ExtensionUpdates::coreCheckFailed(dirname(__DIR__));
    $state = static function (int $count, bool $known, string $updateText) use ($translator): array {
        if ($count > 0) {
            return ['update', $updateText];
        }
        return $known ? ['ok', $translator->text('home_status_ok')] : ['unknown', $translator->text('home_todo_update_check_failed')];
    };
    $countText = static fn (int $count): string => $count === 1
        ? $translator->text('home_status_update_one')
        : sprintf($translator->text('home_status_update_many'), $count);
    $moduleCount = count($updates['module'] ?? []);
    $themeCount = count($updates['theme'] ?? []);
    $rows = [
        ['home_status_core', trim((string) file_get_contents(dirname(__DIR__) . '/VERSION')),
            $state($coreUpdate !== '' ? 1 : 0, $coreKnown, sprintf($translator->text('home_status_core_update'), $coreUpdate)),
            'Admin-config-updates.html#core-update'],
        ['home_status_modules', (string) $enabledModuleCount, $state($moduleCount, $catalogueKnown, $countText($moduleCount)),
            'Admin-config-modules.html#module-list'],
        ['home_status_theme', (string) $themeInfo['name'], $state($themeCount, $catalogueKnown, $countText($themeCount)),
            'Admin-config-themes.html#theme-inventory-title'],
    ];
    foreach ($rows as [$label, $value, [$stateName, $stateText], $url]) {
        $template->addRow('home_status_items', [
            'label' => $translator->text($label), 'value' => $value, 'state' => $stateName,
            'text' => $stateText, 'url' => $stateName === 'update' ? $url : '',
        ]);
    }
    // Une vérification qui n'a pas abouti n'est jamais présentée comme « à jour » (état « unknown »).
};

if ($confirmationDenied !== '') {
    $template->set('confirmation_message', $confirmationDenied);
    $template->set('confirm_required_title', $translator->text('confirm_required_title'));
    $template->set('confirm_required_help', $translator->text('confirm_required_help'));
    $template->setSlot('main', './var/admin/templates/confirmation-required.tpl');
} elseif ($canAccessAdmin && $route === 'Admin') {
    switch ($adminRoute) {
        case '':
            // 1.4.3 (lot 2) : « Que voulez-vous faire ? », précédé de ce qui demande une action.
            $adminSectionsEarly = \Portix\Navigation\AdminNavigation::sections(
                dirname(__DIR__), $modules, $isAdmin, $isRedactor, $argument, $translator, (string) $CONFIG['lang'], $p3NavBadges, $p3RedactorTrash ?? false, $p3RedactorPages ?? false, $p3RedactorPublishes ?? false
            );
            $homeTasks = \Portix\Navigation\AdminNavigation::tasks($adminSectionsEarly, $isAdmin, $translator);
            foreach ($homeTasks as $index => $task) {
                $template->addRow($index < 7 ? 'home_tasks' : 'home_extra_tasks', $task);
            }
            $template->set('home_has_more_tasks', count($homeTasks) > 7 ? '1' : '0');
            $todo = 0;
            // 1.7.2 : un site neuf propose d'abord son contenu de départ, une fois par session.
            $starterPending = $isAdmin && ($CONFIG['starter'] ?? '') === 'pending';
            if ($starterPending && empty($_SESSION['p3_starter_seen'])) {
                $_SESSION['p3_starter_seen'] = true;
                header('Location: Admin-starter.html', true, 303);
                exit;
            }
            $template->set('home_starter_visible', $starterPending ? '1' : '0');
            if ($starterPending) {
                $todo++;
            }
            $template->set('home_pages_visible', '0');
            $template->set('home_pages_message', '');
            // La bande « État du site » montre les mises à jour ; l'encart « À faire » ne les répète pas.
            $template->set('home_status_visible', $isAdmin ? '1' : '0');
            if ($isAdmin) {
                // La première visite après une connexion redemande tout de suite ; ensuite, au quart d'heure.
                \Portix\Maintenance\ExtensionUpdates::refresh(dirname(__DIR__), empty($_SESSION['p3_updates_asked']));
                $_SESSION['p3_updates_asked'] = true;
                $p3SiteStatus();
            }
            // The alert is only prepared for administrators and for an enabled Articles module.
            // Read the current database state on each dashboard request: no stale badge cache.
            $template->set('dashboard_review_heading', $translator->text('dashboard_review_heading'));
            $template->set('dashboard_review_action', $translator->text('dashboard_review_action'));
            $template->set('dashboard_review_visible', '0');
            $template->set('home_fix_visible', '0');
            $template->set('home_drafts_visible', '0');
            $articlesModule = $repositories->modules()->findByPrefix('articles');
            if (is_array($articlesModule) && !empty($articlesModule['enabled'])) {
                require_once dirname(__DIR__) . '/var/modules/articles/src/ArticleRepository.php';
                $articleRepository = new \PortixModule\Articles\ArticleRepository($database->connection());
                if ($isAdmin) {
                    require_once dirname(__DIR__) . '/var/modules/articles/src/PageTemplates.php';
                    $incompletePages = 0;
                    foreach ($articleRepository->draftPageBodies() as $body) {
                        $incompletePages += \PortixModule\Articles\PageTemplates::placeholders($body) === [] ? 0 : 1;
                    }
                    if ($incompletePages > 0) {
                        $todo++;
                        $template->set('home_pages_visible', '1');
                        $template->set('home_pages_message', sprintf($translator->text($incompletePages === 1 ? 'home_todo_page_one' : 'home_todo_page_many'), $incompletePages));
                    }
                    $pendingReview = $articleRepository->countPendingReview();
                    if ($pendingReview > 0) {
                        $todo++;
                        $template->set('dashboard_review_visible', '1');
                        $template->set('dashboard_review_count', (string) $pendingReview);
                        $template->set('dashboard_review_message', sprintf(
                            $translator->text($pendingReview === 1 ? 'dashboard_review_one' : 'dashboard_review_many'),
                            $pendingReview
                        ));
                    }
                } else {
                    // Le rédacteur retrouve d'abord ses articles renvoyés, puis ses brouillons.
                    $drafts = $articleRepository->draftsBy($user->pseudo(), 5);
                    $returned = $articleRepository->countReturnedTo($user->pseudo());
                    if ($returned > 0) {
                        $todo++;
                        $template->set('home_fix_visible', '1');
                        $template->set('home_fix_message', sprintf(
                            $translator->text($returned === 1 ? 'home_todo_fix_one' : 'home_todo_fix_many'), $returned
                        ));
                    }
                    foreach ($drafts as $draft) {
                        $template->addRow('home_drafts', [
                            'title' => (string) $draft['title'],
                            'url' => 'Admin-articles-edit-' . (int) $draft['id'] . '.html',
                            'note' => (string) $draft['review_note'],
                        ]);
                    }
                    $template->set('home_drafts_visible', $drafts !== [] ? '1' : '0');
                }
            }
            // 1.5.9 : le rédacteur voit ce qui attend une relecture et ce qui est programmé.
            foreach (['review' => false, 'scheduled' => true] as $block => $scheduledBlock) {
                $waiting = [];
                if (!$isAdmin) {
                    if (isset($articleRepository)) {
                        foreach ($scheduledBlock ? $articleRepository->scheduledBy($user->pseudo()) : $articleRepository->inReviewBy($user->pseudo()) as $row) {
                            $waiting[] = $row + ['url' => 'Admin-articles-edit-' . (int) $row['id'] . '.html'];
                        }
                    }
                    if ($adminNewsEnabled) {
                        foreach ($repositories->news()->ownWaiting($user->pseudo(), $scheduledBlock) as $row) {
                            $waiting[] = $row + ['url' => 'Admin-news-edit-' . (int) $row['id'] . '.html'];
                        }
                    }
                }
                foreach ($waiting as $row) {
                    $template->addRow('home_my_' . $block, [
                        'title' => (string) $row['title'], 'url' => $row['url'],
                        'date' => $scheduledBlock ? \Portix\Support\HumanDate::format((string) $row['publish_at'], $translator) : '',
                    ]);
                }
                $template->set('home_my_' . $block . '_visible', $waiting !== [] ? '1' : '0');
                $template->set('home_my_' . $block . '_heading', $translator->text('home_heading_' . $block));
            }
            // 1.5.9 : audience de la semaine, seulement quand les statistiques sont actives et mesurent.
            $template->set('home_audience_visible', '0');
            $insightsModule = $isAdmin ? $repositories->modules()->findByPrefix('insights') : null;
            if (is_array($insightsModule) && !empty($insightsModule['enabled'])) {
                try {
                    $insights = new \Portix\Repository\InsightRepository($database->connection());
                    $week = $insights->weekVisits();
                    if ($week !== null) {
                        $best = '';
                        if (isset($articleRepository)) {
                            $titles = $articleRepository->publishedTitlesBySlug();
                            foreach ($insights->topPages(7, 200) as $page) {
                                $slug = preg_replace('/^articles-page-|\.html$/', '', (string) $page['route']);
                                if (isset($titles[$slug])) { $best = (string) $titles[$slug]; break; }
                            }
                        }
                        $change = $week['previous'] > 0 ? (int) round(100 * ($week['visits'] - $week['previous']) / $week['previous']) : null;
                        $template->set('home_audience_visible', '1');
                        $template->set('home_audience_heading', $translator->text('home_audience'));
                        $template->set('home_audience_visits', sprintf($translator->text($week['visits'] === 1 ? 'home_audience_visit' : 'home_audience_visits'), $week['visits']));
                        $template->set('home_audience_change', $change === null ? '' : sprintf($translator->text('home_audience_change'), ($change > 0 ? '+' : '') . $change));
                        $template->set('home_audience_best', $best === '' ? '' : sprintf($translator->text('home_audience_best'), $best));
                        $template->set('home_audience_link', $translator->text('home_audience_link'));
                    }
                } catch (\Throwable $error) {
                    error_log('P3 home audience: ' . $error->getMessage());
                }
            }
            // 1.5.9 : un envoi d'e-mail refusé, ou impossible faute d'expéditeur.
            $mailProblem = $isAdmin ? (new \Portix\Mail\MailStatus())->problem(trim((string) ($CONFIG['mail_sender_email'] ?? ''))) : 'ok';
            $template->set('home_mail_visible', '0');
            if ($mailProblem !== 'ok') {
                $todo++;
                $template->set('home_mail_visible', '1');
                $template->set('home_mail_message', $translator->text('home_todo_mail_' . $mailProblem));
                $template->set('home_mail_action', $translator->text('home_todo_mail_action'));
            }
            // 1.5.9 : actualités en relecture (administrateur) ou renvoyées (rédacteur).
            $template->set('home_news_visible', '0');
            $template->set('home_news_message', '');
            $template->set('home_news_action', $translator->text('dashboard_news_action'));
            if ($adminNewsEnabled) {
                $newsCount = $isAdmin ? $repositories->news()->countPendingReview() : $repositories->news()->countReturnedTo($user->pseudo());
                if ($newsCount > 0) {
                    $todo++;
                    $template->set('home_news_visible', '1');
                    $newsKey = $isAdmin ? 'dashboard_news_review_' : 'home_todo_news_fix_';
                    $template->set('home_news_message', sprintf($translator->text($newsKey . ($newsCount === 1 ? 'one' : 'many')), $newsCount));
                }
            }
            $template->set('home_unread_visible', '0');
            $template->set('home_unread_message', '');
            $template->set('home_unread_action', $translator->text('home_unread_action'));
            if ($p3UnreadMessages > 0) {
                $todo++;
                $template->set('home_unread_visible', '1');
                $template->set('home_unread_message', sprintf(
                    $translator->text($p3UnreadMessages === 1 ? 'home_todo_unread_one' : 'home_todo_unread_many'), $p3UnreadMessages
                ));
            }
            $template->set('home_todo_visible', $todo > 0 ? '1' : '0');
            $template->setSlot('main', './var/admin/templates/dashboard.tpl');
            break;

        case 'writing':
        case 'management':
        case 'configuration':
            if ($adminRoute === 'management' && !$isAdmin) {
                http_response_code(403);
                $template->setSlot('main', './var/admin/templates/access-denied.tpl');
            } else {
                $template->setSlot('main', './var/admin/templates/area.tpl');
            }
            break;

        case 'news':
            if (!$adminNewsEnabled) {
                http_response_code(404);
                $template->setSlot('main', './var/admin/templates/not-found.tpl');
                break;
            }
            $reservedSlugs = [
                'accueil', 'admin', 'install', 'index', 'news',
                'disconnect', 'login', 'personnal', 'forgot-password', 'reset-password', 'invitation', 'usrmgr',
            ];
            foreach ($modules as $currentModule) {
                $reservedSlugs[] = strtolower(trim((string) $currentModule['prefix']));
            }
            (new \Portix\Controller\Admin\NewsAdminController(
                $repositories->news(),
                dirname(__DIR__),
                array_values(array_unique($reservedSlugs)),
                $translator,
                $repositories->contentSafety(),
                ($repositories->modules()->findByPrefix('safety')['enabled'] ?? 0) == 1,
                new \Portix\Mail\EditorialNotifier($CONFIG, $repositories->users(), $translator)
            ))->handle($template, $argument, $user);
            break;

        case 'trash':
            // 1.5.9 : la corbeille suit le module « Protection des contenus ».
            if (($repositories->modules()->findByPrefix('safety')['enabled'] ?? 0) != 1) {
                http_response_code(404);
                $template->setSlot('main', './var/admin/templates/not-found.tpl');
                break;
            }
            $trashArticles = $repositories->modules()->findByPrefix('articles');
            $trashCategories = [];
            if (!empty($trashArticles['enabled'])) {
                require_once dirname(__DIR__) . '/var/modules/articles/src/ArticleRepository.php';
                $trashCategories = (new \PortixModule\Articles\ArticleRepository($database->connection()))->flattenedCategories();
            }
            (new \Portix\Controller\Admin\TrashAdminController(
                $repositories->contentSafety()->usingParticipants(\Portix\Module\ArticleEditorSections::trashParticipants(
                    dirname(__DIR__), $modules, $database->connection(), (string) $CONFIG['lang'], $_LANG ?? [])),
                $translator, $trashCategories,
                new \Portix\Observability\EventLogger($database->connection()), (string) $requestId
            ))->handle($template, $user);
            break;

        case 'users':
            if (!$isAdmin) {
                http_response_code(403);
                $template->setSlot('main', './var/admin/templates/access-denied.tpl');
                break;
            }
            (new \Portix\Controller\Admin\UserAdminController(
                $repositories->users(),
                new \Portix\Observability\EventLogger($database->connection()),
                $translator,
                $requestId,
                $repositories->invitations(),
                $CONFIG
            ))->handle($template, $argument, $user);
            break;

        case 'modmgr':
            if ($isAdmin) {
                include './includes/modmgr.php';
            } else {
                http_response_code(403);
                $template->setSlot('main', './var/admin/templates/not-found.tpl');
            }
            break;

        case 'config':
            if ($isAdmin) {
                $configView = (string) ($argument[2] ?? '');
                include match ($configView) {
                    'modules' => './includes/modmgr.php',
                    'themes' => './includes/themes.php',
                    'updates' => './includes/updates.php',
                    'pending' => './includes/pending.php',
                    default => './includes/config.php',
                };
            } else {
                http_response_code(403);
                $template->setSlot('main', './var/admin/templates/not-found.tpl');
            }
            break;

        case 'assistant':
            if ($isAdmin) {
                include './includes/assistant.php';
            } else {
                http_response_code(403);
                $template->setSlot('main', './var/admin/templates/access-denied.tpl');
            }
            break;

        case 'confirm':
            if ($isAdmin) {
                include './includes/confirm.php';
            } else {
                http_response_code(403);
                $template->setSlot('main', './var/admin/templates/access-denied.tpl');
            }
            break;

        case 'intervention':
            // Le mode intervention n'existe plus (1.5.0) : les anciens liens et signets reviennent au tableau de bord.
            header('Location: Admin.html', true, 303);
            exit;

        case 'starter':
            include './includes/starter.php';
            break;

        case 'help':
            if (!$isAdmin && !$isRedactor) {
                http_response_code(403);
                $template->setSlot('main', './var/admin/templates/access-denied.tpl');
                break;
            }
            $template->set('help_language_note', (string) $CONFIG['lang'] === 'fr' ? '' : $translator->text('help_language_note'));
            (new \Portix\Controller\Admin\HelpAdminController(
                $database->connection(), $repositories->contentSafety(), $translator
            ))->handle($template, $argument, $user);
            break;

        case 'diagnostics':
            if (!$isAdmin) {
                http_response_code(403);
                $template->setSlot('main', './var/admin/templates/access-denied.tpl');
                break;
            }
            $p3SiteStatus();
            (new \Portix\Controller\Admin\DiagnosticAdminController(
                new \Portix\Diagnostics\DiagnosticRunner(dirname(__DIR__), $database->connection()),
                new \Portix\Observability\EventLogger($database->connection()),
                $translator,
                $requestId,
                dirname(__DIR__)
            ))->handle($template, $user);
            break;

        default:
            if ($canAccessAdmin && $adminRoute !== '') {
                $description = $repositories->modules()->findByPrefix($adminRoute);
                $adminAccess = is_array($description) ? $moduleAdminAccess($description) : 'none';
                $canConfigureModule = $isAdmin || ($isRedactor && $adminAccess === 'editor');
                if ($canConfigureModule && !$isAdmin && is_array($description)) {
                    // Module declarations restrict each direct action to its editorial role.
                    $modulePath = basename((string) $description['path']);
                    try {
                        $manifest = \Portix\Module\ModuleManifest::fromXml('./var/modules/' . $modulePath . '/desc.xml', $modulePath);
                        if ($manifest['admin_navigation'] !== []) {
                            $requestedAction = (string) ($argument[2] ?? '');
                            $canConfigureModule = false;
                            foreach ($manifest['admin_navigation'] as $item) {
                                if ($item['action'] === $requestedAction && $item['role'] === 'editor' && $item['area'] === 'writing') {
                                    $canConfigureModule = true;
                                    break;
                                }
                            }
                        }
                    } catch (Throwable) {
                        $canConfigureModule = false;
                    }
                }
                if ($canConfigureModule && is_array($description) && !empty($description['enabled'])) {
                    // Les fichiers de configuration des modules reçoivent ce contexte.
                    $ModAdmin = $description;
                    $modulePath = basename((string) $description['path']);
                    $configFile = './var/modules/' . $modulePath . '/config.php';
                    if (is_file($configFile)) {
                        $language = basename((string) $CONFIG['lang']);
                        $defaultLanguage = basename((string) $description['default_language']);
                        $languageFile = './var/modules/' . $modulePath . '/lang/' . $language . '.php';
                        $fallbackFile = './var/modules/' . $modulePath . '/lang/' . $defaultLanguage . '.php';
                        if (is_file($languageFile)) {
                            include $languageFile;
                        } elseif (is_file($fallbackFile)) {
                            include $fallbackFile;
                        }
                        $translator = new \Portix\Support\Translator($_LANG);
                        include $configFile;
                    } else {
                        $template->setSlot('main', './var/admin/templates/not-found.tpl');
                    }
                } else {
                    http_response_code(403);
                    $template->setSlot('main', './var/admin/templates/not-found.tpl');
                }
            } else {
                http_response_code(403);
                $template->setSlot('main', './var/admin/templates/not-found.tpl');
            }
    }
}

if ($route === 'Admin') {
    $adminSections = $adminSectionsEarly ?? \Portix\Navigation\AdminNavigation::sections(
        dirname(__DIR__), $modules, $isAdmin, $isRedactor, $argument, $translator, (string) $CONFIG['lang'], $p3NavBadges, $p3RedactorTrash ?? false, $p3RedactorPages ?? false, $p3RedactorPublishes ?? false
    );
    $configurationGroups = \Portix\Navigation\AdminNavigation::configurationGroups(
        $adminSections['configuration'], $argument
    );
    $navigationSections = $adminSections;
    $navigationSections['configuration'] = $configurationGroups;
    $navigationSections['management'] = \Portix\Navigation\AdminNavigation::workspaceGroups(
        $adminSections['management'], $argument, 'management'
    );
    // 1.5.2 (G3) : le menu latéral déplie les fonctions du groupe courant (un tableau vide serait « vrai » pour le gabarit).
    foreach (['management', 'configuration'] as $unfoldArea) {
        foreach ($navigationSections[$unfoldArea] as $unfoldKey => $unfoldEntry) {
            $navigationSections[$unfoldArea][$unfoldKey]['has_children'] = ($unfoldEntry['children'] ?? []) !== [] ? '1' : '0';
        }
    }
    $activeArea = in_array($adminRoute, ['writing', 'management', 'configuration'], true) ? $adminRoute : '';
    $activeEntry = '';
    foreach ($adminSections as $section => $entries) {
        foreach ($entries as $entry) {
            if ($entry['current'] === 'is-current') {
                $activeArea = $section;
                $activeEntry = $entry['name'];
            }
            // 1.4.3 : la page principale d'une fonction porte le libellé du menu comme titre.
            if ($entry['url'] === implode('-', $argument) . '.html' && in_array($request->method(), ['GET', 'HEAD'], true)) {
                $template->set('ux_page_heading', $entry['name']);
            }
        }
    }
    $breadcrumbGroup = null;
    foreach ($navigationSections as $section => $entries) {
        foreach ($entries as $entry) {
            $template->addRow('ux_nav_' . $section, $entry);
            if (in_array($section, ['configuration', 'management'], true) && $entry['current'] === 'is-current'
                && $entry['children'] !== []) {
                $breadcrumbGroup = $entry;
            }
        }
        $template->set('ux_has_' . $section, $entries !== [] ? '1' : '0');
    }
    foreach (['writing', 'management', 'configuration'] as $section) {
        $template->set('ux_show_' . $section, $activeArea === $section && $adminSections[$section] !== [] ? '1' : '0');
        $template->set('ux_' . $section . '_current', $activeArea === $section ? 'is-current' : '');
    }
    $template->set('admin_area_class', $activeArea === '' ? 'admin-area-dashboard' : 'admin-area-' . $activeArea);
    $template->set('ux_active_area', $activeArea);
    $template->set('ux_active_label', $activeArea === '' ? '' : $translator->text('ux_' . $activeArea));
    $template->set('ux_breadcrumb_group_url', $breadcrumbGroup['url'] ?? '');
    $template->set('ux_breadcrumb_group_label', $breadcrumbGroup['name'] ?? '');
    $template->set('ux_breadcrumb_leaf', $activeEntry);
    // 1.5.4 (Y2) : le récapitulatif des tâches n'est pas « Changer l'identité du site » (préfixe d'adresse commun).
    if (implode('-', $argument) === 'Admin-config-pending') {
        $template->set('ux_breadcrumb_group_url', '');
        $template->set('ux_breadcrumb_group_label', '');
        $template->set('ux_breadcrumb_leaf', $translator->text('tasks_title'));
    }
    // 1.5.0 (G4) : l'ancien groupe « Préparer l'accueil » n'existe plus ; son adresse mène à « Présenter le site ».
    if ($canAccessAdmin && $isAdmin && $adminRoute === 'management' && ($argument[2] ?? '') === 'home' && count($argument) === 3
        && in_array($request->method(), ['GET', 'HEAD'], true)) {
        header('Location: Admin-configuration-presentation.html', true, 303);
        exit;
    }
    if ($canAccessAdmin && $adminRoute === 'configuration' && !$isAdmin) {
        http_response_code(403);
        $template->setSlot('main', './var/admin/templates/access-denied.tpl');
    } elseif ($canAccessAdmin && in_array($adminRoute, ['writing', 'management', 'configuration'], true) && ($isAdmin || $adminRoute !== 'management')) {
        $template->set('ux_area_title', $translator->text('ux_' . $adminRoute));
        $template->set('ux_area_help', $translator->text('ux_' . $adminRoute . '_help'));
        $areaEntries = $navigationSections[$adminRoute];
        if (in_array($adminRoute, ['configuration', 'management'], true) && isset($argument[2])) {
            $menuUrl = implode('-', $argument) . '.html';
            $menu = null;
            foreach ($navigationSections[$adminRoute] as $group) {
                if ($group['url'] === $menuUrl && $group['children'] !== []) {
                    $menu = $group;
                    break;
                }
            }
            if ($menu === null) {
                http_response_code(404);
                $template->setSlot('main', './var/admin/templates/not-found.tpl');
                $areaEntries = [];
            } elseif (!in_array($request->method(), ['GET', 'HEAD'], true)) {
                http_response_code(405);
                header('Allow: GET, HEAD');
                $template->setSlot('main', './var/admin/templates/access-denied.tpl');
                $areaEntries = [];
            } else {
                $template->set('ux_area_title', $menu['name']);
                $template->set('ux_area_help', $translator->text('navgroup_' . $adminRoute . '_' . (string) $argument[2] . '_help', ''));
                $template->set('ux_breadcrumb_group_url', '');
                $template->set('ux_breadcrumb_group_label', '');
                $template->set('ux_breadcrumb_leaf', $menu['name']);
                $areaEntries = $menu['children'];
            }
        }
        // 1.5.2 (G3) : la page d'espace montre toutes ses fonctions, rangées sous les titres de groupe
        // (un groupe d'une seule fonction n'a pas de titre) ; la page d'un groupe montre ses fonctions.
        $showGroups = isset($areaEntries[0]) && in_array($adminRoute, ['configuration', 'management'], true) && !isset($argument[2]);
        if ($showGroups) {
            foreach ($areaEntries as $group) {
                $many = $group['children'] !== [];
                $groupKey = substr(basename((string) $group['url'], '.html'), strlen('Admin-' . $adminRoute . '-'));
                $template->addRow('ux_groups', [
                    'heading' => $many ? '1' : '0',
                    'name' => $group['name'],
                    'url' => $group['url'],
                    'help' => $many ? $translator->text('navgroup_' . $adminRoute . '_' . $groupKey . '_help', '') : '',
                    'children' => $many ? $group['children'] : [$group],
                ]);
            }
        } elseif ($areaEntries !== []) {
            $template->addRow('ux_groups', ['heading' => '0', 'name' => '', 'url' => '', 'help' => '', 'children' => $areaEntries]);
        }
    }
    foreach (['writing', 'management', 'configuration', 'identity', 'appearance', 'seo', 'mail',
        'updates', 'navigation', 'overview_help', 'writing_help', 'management_help', 'configuration_help',
        'settings_saved', 'install_theme', 'use_theme', 'settings_theme_help'] as $key) {
        $template->set('ux_' . $key, $translator->text('ux_' . $key));
    }
    $template->set('ux_home_current', $adminRoute === '' ? 'is-current' : '');
}

if ($route === 'invitation') {
    $pageMetadata->noIndexNoFollow();
}

if ($route === '__not_found') {
    http_response_code(404);
    $pageMetadata->noIndex();
    $activeTheme = basename((string) ($CONFIG['template'] ?? 'modern'));
    $notFoundTemplate = './var/templates/' . $activeTheme . '/not-found.tpl';
    if (!is_file($notFoundTemplate)) {
        $notFoundTemplate = './var/templates/modern/not-found.tpl';
    }
    $template->setSlot('main', $notFoundTemplate);
}

// 1.5.1 : compte rendu d'une tâche rejouée depuis le récapitulatif (la page n'est pas affichée).
if ($p3TaskReplay !== null && !$p3ReplayState['answered']) {
    $p3ReplayMessage = $confirmationDenied !== '' ? $confirmationDenied : \Portix\Support\Flash::pull();
    if ($p3ReplayMessage === '') {
        foreach (['confmessage', 'modmgr_message', 'safety_message', 'menu_message', 'footer_message', 'users_message', 'home_fix_message',
            'share_message', 'diagnostics_message', 'trash_message', 'articles_message', 'news_message', 'usrmsg', 'inv_error', 'invitation_error', 'core_update_message'] as $p3MessageKey) {
            $p3Value = $template->get($p3MessageKey, '');
            if (is_scalar($p3Value) || $p3Value instanceof Stringable) {
                $p3ReplayMessage = trim((string) $p3Value);
                if ($p3ReplayMessage !== '') {
                    break;
                }
            }
        }
    }
    $p3TaskAnswer($confirmationDenied === '' && !\Portix\Support\Translator::errorShown() && (int) http_response_code() < 400, $p3ReplayMessage);
    exit;
}

// 1.5.0 : le bandeau est calculé après la page, qui a pu mettre un réglage en attente pendant cette requête.
// 1.5.1 : il compte toutes les tâches en attente de validation (réglages et actions protégées), en rouge.
$pendingTotal = 0;
if ($isAdmin && $route === 'Admin') {
    $p3RouteTasks = 0;
    try {
        $pendingTotal = (new \Portix\Configuration\PendingSettings($database->connection()))->count($user->pseudo());
        $p3TaskStore ??= new \Portix\Configuration\PendingTasks($database->connection(), dirname(__DIR__));
        $pendingTotal += $p3TaskStore->count($user->pseudo());
        $p3RouteTasks = $p3TaskStore->countForRoute($user->pseudo(), implode('-', $argument));
    } catch (Throwable) {
        $pendingTotal = 0;
    }
    $template->set('pending_banner', $pendingTotal > 0 && ($argument[2] ?? '') !== 'pending' ? '1' : '');
    $template->set('pending_banner_text', $pendingTotal > 0 ? sprintf($translator->text($pendingTotal === 1 ? 'tasks_banner_one' : 'tasks_banner_many'), $pendingTotal) : '');
    $template->set('pending_banner_link', $translator->text('tasks_banner_link'));
    $template->set('pending_banner_here', $p3RouteTasks > 0 ? sprintf($translator->text($p3RouteTasks === 1 ? 'tasks_banner_here_one' : 'tasks_banner_here_many'), $p3RouteTasks) : '');
}

// 1.7.2 : tant que le site de départ n'est pas créé, l'accueil public dit que le site se prépare.
if ($route !== 'Admin' && ($CONFIG['starter'] ?? '') === 'pending' && $request->isFrontPage() && (int) http_response_code() < 400) {
    $template->set('preparing_title', (string) $CONFIG['title']);
    $template->set('preparing_message', $translator->text('site_preparing'));
    $template->setSlot('main', './var/admin/templates/site-preparing.tpl');
}

include './includes/lang.php';

// 1.7.0 : l'aperçu de l'éditeur de thème n'entre pas dans la mesure d'audience.
if (isset($insightsTracker) && is_callable($insightsTracker) && empty($editorPreview)) {
    $insightsTracker();
}

if (isset($user)) {
    unset($user);
}
