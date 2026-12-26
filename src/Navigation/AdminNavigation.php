<?php
declare(strict_types=1);

namespace Portix\Navigation;

use Portix\Module\ModuleManifest;
use Portix\Support\Translator;
use Throwable;

final class AdminNavigation
{
    public static function sections(string $root, array $modules, bool $isAdmin, bool $isRedactor, array $arguments, Translator $translator, string $language = 'fr', array $badges = [], bool $redactorTrash = false, bool $redactorPages = false, bool $redactorPublishes = false): array
    {
        $sections = ['writing' => [], 'management' => [], 'configuration' => []];
        if (!$isAdmin && !$isRedactor) {
            return $sections;
        }
        $owner = '';
        $ownerName = $translator->text('ux_site_configuration', 'Configuration du site');
        $managementName = $translator->text('ux_management', 'Administration');
        $add = static function (string $section, string $label, string $url, string $icon, string $match = '') use (&$sections, $translator, &$owner, &$ownerName, &$managementName): void {
            $sections[$section][] = [
                'name' => $translator->text($label, $label),
                'url' => $url,
                'icon' => $icon,
                'match' => $match !== '' ? $match : basename($url, '.html'),
                'current' => '',
                'badge' => '',
                'badge_label' => '',
                'help' => '',
                'module' => $owner,
                'configuration_name' => $ownerName,
                'management_name' => $managementName,
            ];
        };
        // 1.7.2 : le mode d'emploi se lit dans le back-office.
        $add('writing', 'nav_help', 'Admin-help.html', 'file-text');
        if ($isAdmin) {
            $add('management', 'ux_accounts', 'Admin-users.html', 'users');
            $add('configuration', 'ux_identity', 'Admin-config.html', 'settings', 'Admin-config');
            $add('configuration', 'ux_modules', 'Admin-config-modules.html', 'boxes');
            $add('configuration', 'ux_updates', 'Admin-config-updates.html', 'settings');
            $add('configuration', 'ux_themes', 'Admin-config-themes.html', 'images');
            $add('configuration', 'ux_seo', 'Admin-config-seo.html', 'search');
            $add('configuration', 'ux_mail', 'Admin-config-mail.html', 'mail');
            $add('configuration', 'ux_assistant', 'Admin-assistant.html', 'list');
            $add('configuration', 'diagnostics_nav', 'Admin-diagnostics.html', 'activity');
        }

        $places = [
            'articles' => ['writing', 'file-text'], 'news' => ['writing', 'newspaper'],
            'media' => ['writing', 'images'], 'menu' => ['configuration', 'menu'],
            'footer' => ['configuration', 'panel-bottom'], 'dwl' => ['management', 'download'],
            'affiliation' => ['management', 'dollar-sign'], 'contact' => ['management', 'mail'],
            'insights' => ['management', 'chart-bar'], 'search' => ['management', 'search'],
            'safety' => ['configuration', 'triangle-alert'], 'galerie' => ['writing', 'images'],
        ];
        $settings = ['contact', 'affiliation', 'insights', 'safety', 'galerie'];
        // 1.5.9 : la corbeille est dans Administration (décision de Marc du 22 décembre 2026). Le rédacteur, qui
        // n'a pas cet espace, retrouve ses propres suppressions dans Rédaction. Elle suit « Protection des contenus ».
        foreach ($modules as $module) {
            if ((string) ($module['prefix'] ?? '') === 'safety' && !empty($module['enabled']) && ($isAdmin || $redactorTrash)) {
                $add($isAdmin ? 'management' : 'writing', 'nav_trash', 'Admin-trash.html', 'rotate-ccw');
            }
        }

        foreach ($modules as $module) {
            $path = (string) $module['path'];
            if ($path !== basename($path) || $path === '.' || $path === '..') {
                continue;
            }
            $directory = $root . '/var/modules/' . $path;
            if (empty($module['enabled']) || is_file($directory . '/AUTH')
                || ((string) $module['prefix'] !== 'news' && !is_file($directory . '/config.php'))) {
                continue;
            }
            try {
                $manifest = ModuleManifest::fromXml($directory . '/desc.xml', $path);
            } catch (Throwable) {
                continue;
            }
            $access = $manifest['prefix'] === 'news' ? 'editor' : $manifest['admin_access'];
            if ($access === 'none' || (!$isAdmin && $access !== 'editor')) {
                continue;
            }
            $prefix = $manifest['prefix'];
            $owner = $prefix;
            $moduleMessages = (static function (string $directory, string $language, string $fallback): array {
                $_LANG = [];
                $file = $directory . '/lang/' . basename($language) . '.php';
                if (!is_file($file)) { $file = $directory . '/lang/' . basename($fallback) . '.php'; }
                if (is_file($file) && !is_link($file)) { include $file; }
                return $_LANG;
            })($directory, $language, $manifest['default_language']);
            $moduleTranslator = new Translator($moduleMessages);
            $ownerName = $moduleTranslator->text($prefix . '_configuration', $manifest['name']);
            $managementName = $moduleTranslator->text($prefix . '_management',
                $translator->text('ux_management_' . $prefix, $manifest['name']));
            if ($manifest['admin_navigation'] !== []) {
                foreach ($manifest['admin_navigation'] as $item) {
                    if (!$isAdmin && ($item['role'] !== 'editor' || $item['area'] !== 'writing')) { continue; }
                    $url = 'Admin-' . $prefix . ($item['action'] !== '' ? '-' . $item['action'] : '') . '.html';
                    $add($item['area'], $moduleTranslator->text($item['label'], $translator->text($item['label'], $manifest['name'])), $url, $item['icon']);
                    $index = array_key_last($sections[$item['area']]);
                    $sections[$item['area']][$index]['configuration_action_name'] = $moduleTranslator->text(
                        $item['label'] . '_short', $sections[$item['area']][$index]['name']
                    );
                    // 1.5.2 (G3) : phrase facultative sous la carte d'une fonction de module tiers.
                    $sections[$item['area']][$index]['help'] = $moduleTranslator->text($item['label'] . '_help', '');
                }
                continue;
            }
            [$section, $icon] = $places[$prefix] ?? [$access === 'editor' ? 'writing' : 'management', 'boxes'];
            // Only editorial features may be exposed to a redactor.
            if (!$isAdmin && $section !== 'writing') {
                continue;
            }
            // 1.7.4 : la galerie s'ouvre au rédacteur seulement s'il publie directement.
            if ($prefix === 'galerie' && !$isAdmin && !$redactorPublishes) {
                continue;
            }
            // 1.5.9 : il ne reste de l'écran de la protection que la remise du site à une date antérieure.
            $add($section, $manifest['name'], 'Admin-' . $prefix . ($prefix === 'safety' ? '-rollback' : '') . '.html', $icon);
            if ($prefix === 'galerie') {
                $add('writing', 'nav_gallery_library', 'Admin-galerie-phototheque.html', 'images');
            }
            // 1.7.2 : les pages, pour qui peut créer un contenu sans catégorie.
            if ($prefix === 'articles' && ($isAdmin || $redactorPages)) {
                $add('writing', 'nav_manage_pages', 'Admin-articles-pages.html', 'file-text');
            }
            if ($isAdmin && $prefix === 'articles') {
                $add('management', 'ux_articles_categories', 'Admin-articles-categories.html', 'folder');
                $add('management', 'ux_articles_series', 'Admin-articles-series.html', 'list');
                $add('management', 'ux_articles_order', 'Admin-articles-order.html', 'arrow-up-down');
                $add('configuration', 'ux_settings_articles', 'Admin-articles-menu.html', 'menu');
            }
            if ($isAdmin && in_array($prefix, $settings, true)) {
                $add('configuration', 'ux_settings_' . $prefix, 'Admin-' . $prefix . '-settings.html', 'settings');
            }
        }

        // 1.4.3 (lot 2, décision de Marc du 11 décembre 2026) : chaque fonction connue reçoit
        // un libellé en verbe et un groupe de tâche ; une fonction inconnue (module tiers) garde
        // son nom et le regroupement par module.
        $catalog = self::taskCatalog();
        foreach ($sections as $section => &$entries) {
            foreach ($entries as &$entry) {
                $known = $catalog[$section][$entry['url']] ?? null;
                if ($known !== null) {
                    $entry['group'] = $known[0];
                    $entry['name'] = $translator->text($known[1], $entry['name']);
                    $entry['help'] = $translator->text($known[1] . '_help', '');
                    $entry['order'] = $known[2];
                } else {
                    $entry['group'] = $entry['module'] === '' ? 'site' : 'module:' . $entry['module'];
                    $entry['order'] = 1000;
                }
            }
            unset($entry);
            usort($entries, static fn (array $a, array $b): int => $a['order'] <=> $b['order']);
        }
        unset($entries);
        $groupNames = [];
        foreach (self::GROUPS as $area => $groups) {
            foreach ($groups as $group => $icon) {
                $groupNames[$area][$group] = [$translator->text('navgroup_' . $area . '_' . $group, $group), $icon];
            }
        }
        foreach ($sections as $section => &$entries) {
            foreach ($entries as &$entry) {
                [$entry['group_name'], $entry['group_icon']] = $groupNames[$section][$entry['group']]
                    ?? [$entry[$section . '_name'] ?? $entry['name'], $entry['icon']];
            }
            unset($entry);
        }
        unset($entries);

        // 1.5.0 (G4) : pastille d'une fonction (messages non lus), avec son texte pour les lecteurs d'écran.
        foreach ($sections as $section => &$entries) {
            foreach ($entries as &$entry) {
                $count = (int) ($badges[$entry['url']] ?? 0);
                if ($count > 0) {
                    $entry['badge'] = (string) $count;
                    $entry['badge_label'] = sprintf($translator->text($count === 1 ? 'nav_unread_one' : 'nav_unread_many'), $count);
                }
            }
            unset($entry);
        }
        unset($entries);

        $route = implode('-', $arguments);
        if ($route === 'Admin-modmgr') {
            $route = 'Admin-config-modules';
        }
        $active = null;
        $longest = -1;
        foreach ($sections as $section => $entries) {
            foreach ($entries as $index => $entry) {
                // 1.4.3 (recette) : certaines sous-pages n'ont pas l'adresse de leur fonction en préfixe
                // (« Admin-articles-category-new » relève de « Classer en catégories », pas de Rédaction).
                foreach (array_merge([$entry['match']], self::MATCH_ALIASES[$entry['url']] ?? []) as $match) {
                    if (($route === $match || str_starts_with($route, $match . '-')) && strlen($match) > $longest) {
                        $active = [$section, $index];
                        $longest = strlen($match);
                    }
                }
            }
        }
        if ($active !== null) {
            $sections[$active[0]][$active[1]]['current'] = 'is-current';
        }
        return $sections;
    }

    /**
     * True when the request sends data (POST...) to a page of the Configuration space: such a request is a
     * sensitive action and needs the password (P3 1.5.0, decision B1: consulting is free, changing is not).
     * Reading (GET and HEAD) is never covered. The assistant ("Me guider") asks the password itself, on its
     * summary screen; the home composer's preview rolls its transaction back and changes nothing.
     *
     * @param list<array<string, mixed>> $configurationEntries The "configuration" entries of sections().
     * @param list<string> $arguments The request path split on "-" ("Admin", "config", "themes"...).
     * @param string $method HTTP method of the request; the strictest one by default.
     * @param array<string, mixed> $post Posted fields (to recognise the actions without effect).
     */
    /** @param list<array{string, string, string}> $draftPages [route, champ, valeur] des envois de panneaux qui ne font que mettre en attente */
    public static function requiresConfirmation(array $configurationEntries, array $arguments, string $method = 'POST', array $post = [], array $draftPages = []): bool
    {
        if (in_array(strtoupper($method), ['GET', 'HEAD'], true)) {
            return false;
        }
        $route = implode('-', $arguments);
        if ($route === 'Admin-assistant' || str_starts_with($route, 'Admin-assistant-') || $route === 'Admin-confirm') {
            return false;
        }
        if (($arguments[1] ?? '') === 'configuration') {
            return false;
        }
        if ($route === 'Admin-modmgr') {
            $route = 'Admin-config-modules';
        }
        foreach ($draftPages as [$draftRoute, $draftField, $draftValue]) {
            if ($draftRoute === $route && ($post[$draftField] ?? null) === $draftValue) {
                return false;
            }
        }
        foreach (self::CONFIRM_EXEMPT[$route] ?? [] as $exempt) {
            [$field, $value] = $exempt;
            // Troisième élément facultatif : champs qui ne doivent pas accompagner l'envoi (pas de geste caché derrière une vérification).
            $absent = $exempt[2] ?? [];
            if (($post[$field] ?? null) === $value && array_intersect_key($post, array_flip($absent)) === []) {
                return false;
            }
        }
        return self::isConfigurationPage($configurationEntries, $arguments);
    }

    /** True for a page of the Configuration inventory (also the pages of its menus are excluded: they only list links). */
    public static function isConfigurationPage(array $configurationEntries, array $arguments): bool
    {
        $route = implode('-', $arguments);
        if ($route === 'Admin-modmgr') {
            $route = 'Admin-config-modules';
        }
        if (($arguments[1] ?? '') === 'configuration' || $route === 'Admin-assistant' || str_starts_with($route, 'Admin-assistant-')) {
            return false;
        }
        foreach ($configurationEntries as $entry) {
            $match = (string) $entry['match'];
            if ($route === $match || str_starts_with($route, $match . '-')) {
                return true;
            }
        }
        return false;
    }

    /** Group the same inventory for the Configuration page and its sidebar. */
    public static function configurationGroups(array $entries, array $arguments): array
    {
        return self::workspaceGroups($entries, $arguments, 'configuration');
    }

    /** Préfixes d'adresse supplémentaires rattachés à une fonction du menu. */
    public const MATCH_ALIASES = ['Admin-articles-categories.html' => ['Admin-articles-category']];

    /**
     * Envois vers la Configuration qui ne changent rien et ne demandent donc pas le mot de passe :
     * route => liste de [champ, valeur]. Chaque entrée est justifiée ici.
     * Composer l'accueil : l'aperçu exécute la composition dans une transaction qu'il annule.
     * Gestion des modules : « uninstall » n'affiche que l'écran de confirmation du retrait ; le retrait
     * lui-même (« uninstall_confirm ») demande le mot de passe.
     */
    public const CONFIRM_EXEMPT = [
        'Admin-home' => [['home_action', 'preview']],
        // Activer ou désactiver : pré-enregistré pour un module tiers ; la page redemande le mot de passe pour les autres cas.
        'Admin-config-modules' => [['module_action', 'uninstall'], ['module_action', 'enable'], ['module_action', 'disable']],
        'Admin-config-themes' => [['themes_action', 'cancel'], ['themes_action', 'try'], ['themes_action', 'stop_try'], ['ux_section', 'appearance'],
            // 1.7.0 : le brouillon de l'éditeur de thème n'a aucun effet sur le site.
            ['themes_action', 'draft'], ['themes_action', 'discard_draft'], ['themes_action', 'try_draft']],
        // 1.5.0 : enregistrer un réglage le met seulement en attente ; le mot de passe est demandé à la validation.
        'Admin-config' => [['ux_section', 'identity']],
        'Admin-config-seo' => [['ux_section', 'seo']],
        'Admin-config-mail' => [['ux_section', 'mail'], ['mail_test', '1', ['ux_section', 'mail_sender_email', 'mail_sender_name']]],
        'Admin-config-pending' => [['pending_action', 'discard'], ['pending_action', 'remove'], ['pending_action', 'remove_task'], ['pending_action', 'apply']],
        // 1.5.1 (décision de Marc du 15 décembre 2026) : les vérifications sans effet sur le site restent immédiates.
        'Admin-diagnostics' => [['diagnostic_mode', 'quick'], ['diagnostic_mode', 'full']],
        'Admin-config-updates' => [['check_extension_updates', '1', ['install_core_update', 'confirm_core_update', 'core_target_version', 'catalogue_install', 'catalogue_update_all']]],
    ];

    /** Groupes de tâche par espace (ordre d'affichage) et leur icône. */
    public const GROUPS = [
        'management' => [
            'messages' => 'mail', 'people' => 'users', 'articles' => 'folder',
            'follow' => 'chart-bar', 'offer' => 'download', 'trash' => 'rotate-ccw',
        ],
        'configuration' => [
            'site' => 'settings', 'presentation' => 'images', 'services' => 'boxes',
            'protection' => 'triangle-alert', 'upkeep' => 'activity',
        ],
    ];

    /**
     * Correspondance centrale des fonctions connues : adresse → [groupe, libellé, ordre].
     * Rédaction n'a pas de groupes. Une adresse absente de cette table (module tiers) garde
     * son libellé et son regroupement par module.
     *
     * @return array<string, array<string, array{0:string,1:string,2:int}>>
     */
    public static function taskCatalog(): array
    {
        return [
            'writing' => [
                'Admin-articles.html' => ['', 'nav_manage_articles', 10],
                'Admin-articles-pages.html' => ['', 'nav_manage_pages', 15],
                'Admin-news.html' => ['', 'nav_manage_news', 20],
                'Admin-media.html' => ['', 'nav_manage_media', 30],
                'Admin-trash.html' => ['', 'nav_trash', 40],
                'Admin-agenda.html' => ['', 'nav_agenda', 25],
                'Admin-galerie.html' => ['', 'nav_gallery', 32],
                'Admin-galerie-phototheque.html' => ['', 'nav_gallery_library', 33],
                'Admin-help.html' => ['', 'nav_help', 90],
            ],
            'management' => [
                'Admin-users.html' => ['people', 'nav_manage_people', 10],
                'Admin-articles-categories.html' => ['articles', 'nav_articles_categories', 20],
                'Admin-articles-series.html' => ['articles', 'nav_articles_series', 21],
                'Admin-articles-order.html' => ['articles', 'nav_articles_order', 22],
                'Admin-contact.html' => ['messages', 'nav_contact', 5],
                'Admin-insights.html' => ['follow', 'nav_insights', 40],
                'Admin-search.html' => ['follow', 'nav_search', 41],
                'Admin-home-report.html' => ['follow', 'nav_home_report', 43],
                'Admin-affiliation.html' => ['offer', 'nav_affiliation', 50],
                'Admin-dwl.html' => ['offer', 'nav_downloads', 51],
                'Admin-flux.html' => ['', 'nav_flux', 55],
                'Admin-trash.html' => ['trash', 'nav_trash', 60],
            ],
            'configuration' => [
                'Admin-assistant.html' => ['site', 'nav_assistant', 10],
                'Admin-config.html' => ['site', 'nav_identity', 11],
                'Admin-config-seo.html' => ['site', 'nav_seo', 12],
                'Admin-config-mail.html' => ['site', 'nav_mail', 13],
                'Admin-config-themes.html' => ['presentation', 'nav_themes', 20],
                'Admin-menu.html' => ['presentation', 'nav_menu', 21],
                'Admin-footer.html' => ['presentation', 'nav_footer', 22],
                'Admin-articles-menu.html' => ['presentation', 'nav_articles_display', 23],
                'Admin-home.html' => ['presentation', 'nav_home_compose', 24],
                'Admin-home-settings.html' => ['presentation', 'nav_home_settings', 25],
                'Admin-contact-settings.html' => ['services', 'nav_contact_settings', 30],
                'Admin-affiliation-settings.html' => ['services', 'nav_affiliation_settings', 31],
                'Admin-insights-settings.html' => ['services', 'nav_insights_settings', 32],
                'Admin-share.html' => ['services', 'nav_share', 33],
                'Admin-agenda-settings.html' => ['services', 'nav_agenda_settings', 36],
                'Admin-galerie-settings.html' => ['services', 'nav_gallery_settings', 37],
                'Admin-newsletter-settings.html' => ['services', 'nav_newsletter_settings', 38],
                'Admin-safety-rollback.html' => ['protection', 'nav_safety', 34],
                'Admin-safety-settings.html' => ['protection', 'nav_safety_settings', 35],
                'Admin-diagnostics.html' => ['upkeep', 'nav_health', 40],
                'Admin-config-updates.html' => ['upkeep', 'nav_updates', 41],
                'Admin-config-modules.html' => ['services', 'nav_modules', 29],
            ],
        ];
    }

    /**
     * Tâches de l'écran « Que voulez-vous faire ? » : [clé de libellé, adresse, icône, adresse de
     * la fonction dont elle dépend]. Une tâche n'est proposée que si cette fonction figure dans
     * l'inventaire de la personne (module actif, rôle). Les sept premières sont visibles (1.4.4 : « Régler le site pas à pas » en tête), le reste
     * va dans « Autres tâches ».
     *
     * @return list<array{label:string,url:string,icon:string,help:string,color:string,badge:string,badge_label:string}>
     */
    public static function tasks(array $sections, bool $isAdmin, Translator $translator): array
    {
        // La carte prend la couleur de l'espace de la fonction (la couleur accompagne le libellé).
        $colors = ['writing' => 'action-content', 'management' => 'action-management', 'configuration' => 'action-configuration'];
        $available = [];
        $badged = [];
        foreach ($sections as $section => $entries) {
            foreach ($entries as $entry) {
                $available[$entry['url']] = $colors[$section] ?? '';
                $badged[$entry['url']] = [(string) ($entry['badge'] ?? ''), (string) ($entry['badge_label'] ?? '')];
            }
        }
        $catalog = $isAdmin ? [
            ['task_guide', 'Admin-assistant.html', 'list', 'Admin-assistant.html'],
            ['task_write_article', 'Admin-articles-new.html', 'pencil', 'Admin-articles.html'],
            ['task_write_news', 'Admin-news-new.html', 'newspaper', 'Admin-news.html'],
            ['task_write_page', 'Admin-articles-pages-new.html', 'file-text', 'Admin-articles-pages.html'],
            ['task_events', 'Admin-agenda.html', 'calendar', 'Admin-agenda.html'],
            ['task_gallery', 'Admin-galerie-new.html', 'images', 'Admin-galerie.html'],
            ['task_messages', 'Admin-contact.html', 'mail', 'Admin-contact.html'],
            ['task_edit_menu', 'Admin-menu.html', 'menu', 'Admin-menu.html'],
            ['task_compose_home', 'Admin-home.html', 'layout-dashboard', 'Admin-home.html'],
            ['task_add_media', 'Admin-media.html', 'images', 'Admin-media.html'],
            ['task_invite', 'Admin-users-invite.html', 'users', 'Admin-users.html'],
            ['task_visits', 'Admin-insights.html', 'chart-bar', 'Admin-insights.html'],
            ['task_appearance', 'Admin-config-themes.html', 'images', 'Admin-config-themes.html'],
            ['task_health', 'Admin-diagnostics.html', 'activity', 'Admin-diagnostics.html'],
            ['task_updates', 'Admin-config-updates.html', 'settings', 'Admin-config-updates.html'],
            ['task_trash', 'Admin-trash.html', 'rotate-ccw', 'Admin-trash.html'],
        ] : [
            ['task_write_article', 'Admin-articles-new.html', 'pencil', 'Admin-articles.html'],
            ['task_write_news', 'Admin-news-new.html', 'newspaper', 'Admin-news.html'],
            ['task_write_page', 'Admin-articles-pages-new.html', 'file-text', 'Admin-articles-pages.html'],
            ['task_add_media', 'Admin-media.html', 'images', 'Admin-media.html'],
            ['task_gallery', 'Admin-galerie-new.html', 'images', 'Admin-galerie.html'],
            ['task_my_articles', 'Admin-articles.html', 'file-text', 'Admin-articles.html'],
            ['task_trash', 'Admin-trash.html', 'rotate-ccw', 'Admin-trash.html'],
        ];
        $tasks = [];
        foreach ($catalog as [$label, $url, $icon, $requires]) {
            if (!isset($available[$requires])) {
                continue;
            }
            $tasks[] = [
                'label' => $translator->text($label, $label),
                'help' => $translator->text($label . '_help', ''),
                'url' => $url,
                'icon' => $icon,
                'color' => $available[$requires],
                'badge' => $badged[$requires][0],
                'badge_label' => $badged[$requires][1],
            ];
        }
        return $tasks;
    }

    /**
     * Titre de page aligné sur le libellé du menu (demande de Marc du 11 décembre 2026) : sur la page
     * principale d'une fonction du menu, le premier titre <h1> du contenu prend le libellé du menu.
     * Les sous-pages (fiche, formulaire de modification…) gardent leur propre titre.
     */
    public static function withPageHeading(string $html, string $heading): string
    {
        if ($heading === '') {
            return $html;
        }
        $main = strpos($html, 'id="admin-content"');
        if ($main === false) {
            return $html;
        }
        if (preg_match('~<h1\b[^>]*>~', $html, $open, PREG_OFFSET_CAPTURE, $main) !== 1) {
            return $html;
        }
        $start = $open[0][1] + strlen($open[0][0]);
        $end = strpos($html, '</h1>', $start);
        if ($end === false) {
            return $html;
        }
        return substr($html, 0, $start) . htmlspecialchars($heading, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . substr($html, $end);
    }

    /** Regroupe l'inventaire d'un espace par tâche, sans changer les adresses des fonctions. */
    public static function workspaceGroups(array $entries, array $arguments, string $area): array
    {
        if (!in_array($area, ['configuration', 'management'], true)) {
            return $entries;
        }
        $groups = [];
        foreach ($entries as $entry) {
            $groups[(string) ($entry['group'] ?? 'site')][] = $entry;
        }
        // Les groupes de tâche suivent l'ordre déclaré, puis les groupes des modules tiers.
        $ordered = [];
        foreach (array_keys(self::GROUPS[$area]) as $group) {
            if (isset($groups[$group])) {
                $ordered[$group] = $groups[$group];
                unset($groups[$group]);
            }
        }
        $groups = $ordered + $groups;
        $route = implode('-', $arguments) . '.html';
        $result = [];
        foreach ($groups as $key => $items) {
            $first = $items[0];
            if (count($items) === 1) {
                $result[] = [...$first, 'children' => []];
                continue;
            }
            $url = str_starts_with((string) $key, 'module:')
                ? 'Admin-' . $area . '-module-' . substr((string) $key, 7) . '.html'
                : 'Admin-' . $area . '-' . $key . '.html';
            if (str_starts_with((string) $key, 'module:') && $area === 'configuration') {
                foreach ($items as &$item) {
                    $item['name'] = $item['configuration_action_name'] ?? $item['name'];
                }
                unset($item);
            }
            $current = $route === $url || in_array('is-current', array_column($items, 'current'), true);
            $result[] = [
                'name' => $first['group_name'] ?? $first['name'],
                'url' => $url,
                'icon' => $first['group_icon'] ?? $first['icon'],
                'module' => $first['module'],
                'current' => $current ? 'is-current' : '',
                'badge' => '',
                'badge_label' => '',
                'children' => $items,
            ];
        }
        return $result;
    }

}
