<?php
declare(strict_types=1);

namespace Portix\Navigation;

use Portix\Module\ModuleManifest;
use Portix\Support\Translator;
use Throwable;

final class AdminNavigation
{
    public static function sections(string $root, array $modules, bool $isAdmin, bool $isRedactor, array $arguments, Translator $translator, string $language = 'fr'): array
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
                'module' => $owner,
                'configuration_name' => $ownerName,
                'management_name' => $managementName,
            ];
        };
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
            $add('configuration', 'intervention_nav', 'Admin-intervention.html', 'triangle-alert');
        }

        $places = [
            'articles' => ['writing', 'file-text'], 'news' => ['writing', 'newspaper'],
            'media' => ['writing', 'images'], 'menu' => ['configuration', 'menu'],
            'footer' => ['configuration', 'panel-bottom'], 'dwl' => ['management', 'download'],
            'affiliation' => ['management', 'dollar-sign'], 'contact' => ['management', 'mail'],
            'insights' => ['management', 'chart-bar'], 'search' => ['management', 'search'],
            'safety' => ['configuration', 'triangle-alert'],
        ];
        $settings = ['contact', 'affiliation', 'insights', 'safety'];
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
                }
                continue;
            }
            [$section, $icon] = $places[$prefix] ?? [$access === 'editor' ? 'writing' : 'management', 'boxes'];
            // Only editorial features may be exposed to a redactor.
            if (!$isAdmin && $section !== 'writing') {
                continue;
            }
            $add($section, $manifest['name'], 'Admin-' . $prefix . '.html', $icon);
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

        $route = implode('-', $arguments);
        if ($route === 'Admin-modmgr') {
            $route = 'Admin-config-modules';
        }
        $active = null;
        $longest = -1;
        foreach ($sections as $section => $entries) {
            foreach ($entries as $index => $entry) {
                $match = $entry['match'];
                if (($route === $match || str_starts_with($route, $match . '-')) && strlen($match) > $longest) {
                    $active = [$section, $index];
                    $longest = strlen($match);
                }
            }
        }
        if ($active !== null) {
            $sections[$active[0]][$active[1]]['current'] = 'is-current';
        }
        return $sections;
    }

    /**
     * True when the requested administration page belongs to the Configuration space and therefore needs
     * the intervention mode. The opening screen itself is never covered, or nobody could reach it.
     *
     * @param list<array<string, mixed>> $configurationEntries The "configuration" entries of sections().
     * @param list<string> $arguments The request path split on "-" ("Admin", "config", "themes"...).
     */
    public static function requiresIntervention(array $configurationEntries, array $arguments): bool
    {
        $route = implode('-', $arguments);
        if ($route === 'Admin-modmgr') {
            $route = 'Admin-config-modules';
        }
        if ($route === 'Admin-intervention' || $route === 'Admin-assistant' || str_starts_with($route, 'Admin-assistant-')) {
            return false;
        }
        if (($arguments[1] ?? '') === 'configuration') {
            // The Configuration page and its menu pages only list links: they stay open, so that the
            // assistant ("Me guider") can be reached without the mode, as Marc decided. Every page they
            // lead to is still covered below.
            return false;
        }
        foreach ($configurationEntries as $entry) {
            $match = (string) $entry['match'];
            if ($match === 'Admin-intervention' || $match === 'Admin-assistant') {
                continue;
            }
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

    /** Reuse module grouping in administrative workspaces without changing leaf routes. */
    public static function workspaceGroups(array $entries, array $arguments, string $area): array
    {
        if (!in_array($area, ['configuration', 'management'], true)) {
            return $entries;
        }
        $groups = [];
        foreach ($entries as $entry) {
            $key = $entry['module'] === '' ? 'site' : 'module:' . $entry['module'];
            $groups[$key][] = $entry;
        }
        $route = implode('-', $arguments) . '.html';
        $result = [];
        foreach ($groups as $items) {
            $first = $items[0];
            if (count($items) === 1) {
                $result[] = [...$first, 'children' => []];
                continue;
            }
            $url = $first['module'] === '' ? 'Admin-' . $area . '-site.html'
                : 'Admin-' . $area . '-module-' . $first['module'] . '.html';
            $current = $route === $url || in_array('is-current', array_column($items, 'current'), true);
            foreach ($items as &$item) {
                $item['name'] = $area === 'configuration' ? ($item['configuration_action_name'] ?? $item['name']) : $item['name'];
            }
            unset($item);
            $result[] = [
                'name' => $first[$area . '_name'],
                'url' => $url,
                'icon' => $first['icon'],
                'module' => $first['module'],
                'current' => $current ? 'is-current' : '',
                'children' => $items,
            ];
        }
        return $result;
    }

}
