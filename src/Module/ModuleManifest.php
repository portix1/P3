<?php
declare(strict_types=1);

namespace Portix\Module;

use DOMDocument;
use RuntimeException;

final class ModuleManifest
{
    public const EXTENSION_CONTRACT = 1;
    /**
     * Core modules, folder => prefix (P3 1.6.0). They ship with the engine, are updated with it and are
     * never uninstalled. The engine is the authority, never desc.xml.
     */
    public const CORE_MODULES = [
        'UserZone' => 'USR', 'articles' => 'articles', 'news' => 'news', 'media' => 'media', 'menu' => 'menu',
        'footer-menu' => 'footer', 'home' => 'home', 'search' => 'search', 'safety' => 'safety',
    ];

    /** Core modules that cannot even be disabled (the others may be switched off by the administrator). */
    public const ALWAYS_ENABLED_PREFIXES = ['articles', 'home', 'search', 'menu'];

    /** Tables created at run time by modules shipped with the engine, whose desc.xml files stay untouched. */
    public const BUNDLED_OWNED_TABLES = [
        'articles' => ['article_autosaves'],
        'search' => ['search_meta', 'search_fts'],
    ];

    /** Internal modules protected by an AUTH file (login, account, password reset). */
    public const AUTH_MODULES = ['UserZone'];

    /**
     * Tables a module creates at run time: its own OwnedTables declaration plus, for the modules
     * shipped with the engine, the list the engine keeps (their desc.xml files stay untouched).
     *
     * @param array<string, mixed> $manifest
     * @return list<string>
     */
    public static function ownedTables(array $manifest): array
    {
        $bundled = self::BUNDLED_OWNED_TABLES[strtolower((string) ($manifest['prefix'] ?? ''))] ?? [];
        return array_values(array_unique(array_merge((array) ($manifest['owned_tables'] ?? []), $bundled)));
    }

    /** Settings files (var/sys/*.json) owned by modules shipped before the Settings declaration existed. */
    public const KNOWN_SETTINGS = ['safety' => ['content_safety']];

    /**
     * Names in var/sys that belong to the engine. No module may declare them, take them as prefix,
     * or have them removed with its data: deleting config.json would reopen install.php.
     */
    public const ENGINE_SETTINGS = [
        'config', 'release', 'diagnostics', 'retired_modules', 'install', 'maintenance',
        'core-update', 'core-release-public', 'mail_status', 'catalogue-state',
    ];

    /** Owner of a run-time table of a module shipped with the engine, before it is registered. */
    public static function bundledTableOwner(string $table): ?string
    {
        foreach (self::BUNDLED_OWNED_TABLES as $prefix => $tables) {
            if (in_array($table, $tables, true)) {
                return $prefix;
            }
        }
        return null;
    }

    public static function isEngineSettings(string $name): bool
    {
        return in_array(strtolower($name), self::ENGINE_SETTINGS, true);
    }

    /**
     * Settings files a module owns: its own declaration, the file named after its prefix, and the
     * historical names of modules shipped with the engine.
     *
     * @param array<string, mixed> $manifest
     * @return list<string>
     */
    public static function settingsFiles(array $manifest): array
    {
        $prefix = strtolower((string) ($manifest['prefix'] ?? ''));
        $files = array_merge((array) ($manifest['settings'] ?? []), self::KNOWN_SETTINGS[$prefix] ?? []);
        if (preg_match('/^[a-z][a-z0-9_-]{0,63}$/D', $prefix) === 1) {
            $files[] = $prefix;
        }
        return array_values(array_unique($files));
    }

    /** A core module, named by its prefix or by its folder: it cannot be uninstalled. */
    public static function isBundled(string $name): bool
    {
        $name = strtolower($name);
        foreach (self::CORE_MODULES as $folder => $prefix) {
            if ($name === strtolower($folder) || $name === strtolower($prefix)) {
                return true;
            }
        }
        return false;
    }

    /** True when folder and prefix are the pair the engine expects for one core module. */
    public static function isCorePair(string $folder, string $prefix): bool
    {
        foreach (self::CORE_MODULES as $expectedFolder => $expectedPrefix) {
            if (strcasecmp($folder, $expectedFolder) === 0 && strcasecmp($prefix, $expectedPrefix) === 0) {
                return true;
            }
        }
        return false;
    }

    public static function isAlwaysEnabled(string $prefix): bool
    {
        return in_array(strtolower($prefix), self::ALWAYS_ENABLED_PREFIXES, true);
    }

    /** @return array{name:string,prefix:string,type:string,priority:int,default_language:string,enabled:bool,path:string,admin_access:string,schema_format:string,version:string,public_navigation:string,public_route_resolver:string,public_sitemap:string,public_page_hook:string,home_section:string,search_source:string,minimum_p3:string,admin_navigation:array,sessionless_post_actions:array,extension_contract:int,bundled:bool,owned_tables:list<string>,settings:list<string>,settings_panels:list<array<string,mixed>>} */
    public static function fromXml(string $file, string $expectedPath): array
    {
        $contents = file_get_contents($file);
        if ($contents === false) {
            throw new RuntimeException('modules_manifest_read_failed');
        }

        $previous = libxml_use_internal_errors(true);
        try {
            $document = new DOMDocument();
            if (!$document->loadXML($contents, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
                throw new RuntimeException('modules_manifest_invalid_xml');
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        $value = static function (string $name) use ($document): string {
            $nodes = $document->getElementsByTagName($name);
            return $nodes->length > 0 ? trim((string) $nodes->item(0)?->textContent) : '';
        };

        $manifest = [
            'name' => $value('Name'),
            'prefix' => $value('Prefix'),
            'type' => $value('Type'),
            'priority' => (int) $value('Priority'),
            'default_language' => $value('DefLang') ?: 'fr',
            'enabled' => in_array(strtolower($value('Enabled')), ['1', 'true', 'yes'], true),
            'path' => $value('Path'),
            'admin_access' => strtolower($value('AdminAccess') ?: 'admin'),
            'schema_format' => strtolower($value('SchemaFormat') ?: 'none'),
            'version' => $value('Version'),
            'public_navigation' => $value('PublicNavigation'),
            'public_route_resolver' => $value('PublicRouteResolver'),
            'public_sitemap' => $value('PublicSitemap'),
            'public_page_hook' => $value('PublicPageHook'),
            'article_editor_section' => $value('ArticleEditorSection'),
            'home_section' => $value('HomeSection'),
            'search_source' => $value('SearchSource'),
            'public_pages' => $value('PublicPages'),
            'minimum_p3' => $value('MinimumP3'),
            'admin_navigation' => self::navigation($document),
            'sessionless_post_actions' => self::sessionlessActions($value('SessionlessPostActions')),
            'extension_contract' => self::contractVersion($value('ExtensionContract')),
            'bundled' => in_array(strtolower($value('Bundled')), ['1', 'true', 'yes'], true),
            'owned_tables' => self::identifierList($value('OwnedTables'), '/^[a-z][a-z0-9_]{0,62}$/D'),
            'settings' => self::identifierList($value('Settings'), '/^[a-z][a-z0-9_-]{0,63}$/D'),
            'settings_panels' => self::settingsPanels($document),
        ];

        if ($manifest['name'] === ''
            || preg_match('/^[A-Za-z0-9_]+$/', $manifest['prefix']) !== 1
            || !in_array($manifest['type'], ['module', 'plugin'], true)
            || preg_match('/^[A-Za-z0-9_-]+$/', $manifest['default_language']) !== 1
            || !in_array($manifest['admin_access'], ['none', 'editor', 'admin'], true)
            || !in_array($manifest['schema_format'], ['none', 'desc-csv'], true)
            || ($manifest['version'] !== '' && preg_match('/^[0-9]+(?:\.[0-9]+){0,3}(?:[-+][A-Za-z0-9.-]+)?$/', $manifest['version']) !== 1)
            || ($manifest['minimum_p3'] !== '' && preg_match('/^[0-9]+\.[0-9]+\.[0-9]+(?:-[A-Za-z0-9.-]+)?$/D', $manifest['minimum_p3']) !== 1)
            || ($manifest['public_navigation'] !== ''
                && preg_match('/^[A-Za-z0-9_-]+\.php$/', $manifest['public_navigation']) !== 1)
            || ($manifest['public_route_resolver'] !== ''
                && preg_match('/^[A-Za-z0-9_-]+\.php$/', $manifest['public_route_resolver']) !== 1)
            || ($manifest['public_sitemap'] !== ''
                && preg_match('/^[A-Za-z0-9_-]+\.php$/', $manifest['public_sitemap']) !== 1)
            || ($manifest['public_page_hook'] !== ''
                && preg_match('/^[A-Za-z0-9_-]+\.php$/', $manifest['public_page_hook']) !== 1)
            || ($manifest['article_editor_section'] !== ''
                && preg_match('/^[A-Za-z0-9_-]+\.php$/', $manifest['article_editor_section']) !== 1)
            || ($manifest['home_section'] !== ''
                && preg_match('/^[A-Za-z0-9_-]+\.php$/', $manifest['home_section']) !== 1)
            || ($manifest['search_source'] !== ''
                && preg_match('/^[A-Za-z0-9_-]+\.php$/', $manifest['search_source']) !== 1)
            || ($manifest['public_pages'] !== ''
                && preg_match('/^[A-Za-z0-9_-]+\.php$/', $manifest['public_pages']) !== 1)
            || preg_match('/^[A-Za-z0-9][A-Za-z0-9_.-]{0,62}$/', $manifest['path']) !== 1
            || $manifest['path'] !== $expectedPath) {
            throw new RuntimeException('modules_manifest_invalid');
        }
        // A legacy Contact package must not reopen access to private messages.
        if ($manifest['prefix'] === 'contact' && $manifest['admin_access'] === 'editor') {
            $manifest['admin_access'] = 'admin';
        }
        $manifest['priority'] = max(0, $manifest['priority']);

        return $manifest;
    }
    /** Version requirements are checked before installation mutates files or tables. */
    public static function assertCompatible(array $manifest, string $version): void
    {
        if ((int) ($manifest['extension_contract'] ?? 1) > self::EXTENSION_CONTRACT) {
            throw new RuntimeException('modules_contract_unsupported');
        }
        if (($manifest['minimum_p3'] ?? '') !== '' && version_compare($version, $manifest['minimum_p3'], '<')) {
            throw new RuntimeException('P3 >= ' . $manifest['minimum_p3'] . ' requis pour ce module.');
        }
    }

    /** Prevent an accidental downgrade or replacement by a different module. */
    public static function assertUpgrade(array $candidate, array $installed): void
    {
        foreach (['prefix', 'path', 'type'] as $identity) {
            if (($candidate[$identity] ?? '') !== ($installed[$identity] ?? '')) {
                throw new RuntimeException('modules_identity_mismatch');
            }
        }
        $previous = (string) ($installed['version'] ?? '');
        $next = (string) ($candidate['version'] ?? '');
        if ($previous !== '' && ($next === '' || version_compare($next, $previous, '<'))) {
            throw new RuntimeException('modules_downgrade_denied');
        }
        // An equal version is allowed for a repair/reinstall of the same module.
    }

    /** An absent declaration means the first contract; zero, negative or textual values are invalid. */
    private static function contractVersion(string $value): int
    {
        if ($value === '') { return 1; }
        if (preg_match('/^[1-9][0-9]{0,2}$/D', $value) !== 1) { throw new RuntimeException('modules_manifest_invalid'); }
        return (int) $value;
    }

    /** @return list<string> Comma-separated identifiers, at most 32, without duplicates. */
    private static function identifierList(string $value, string $pattern): array
    {
        if ($value === '') { return []; }
        $items = array_map('trim', explode(',', $value));
        if (count($items) > 32) { throw new RuntimeException('modules_manifest_invalid'); }
        foreach ($items as $item) {
            if (preg_match($pattern, $item) !== 1) { throw new RuntimeException('modules_manifest_invalid'); }
        }
        return array_values(array_unique($items));
    }

    /** Attributes a <Setting> element may carry; ModuleConformity checks their values. */
    public const SETTING_ATTRIBUTES = [
        'name', 'key', 'type', 'default', 'options', 'min', 'max', 'maxlength', 'pattern', 'required', 'advanced',
        'filters', 'wide', 'rows', 'placeholder', 'storage', 'defaultlabel',
    ];

    /**
     * Panels of settings a module declares (extension contract 1.2) : the administration page and the
     * configuration assistant are both built from them. Only the structure is read here; the values are
     * checked by ModuleConformity so that a faulty package gets a precise refusal.
     *
     * @return list<array<string, mixed>>
     */
    private static function settingsPanels(DOMDocument $document): array
    {
        $xpath = new \DOMXPath($document);
        $nodes = $xpath->query('/modules/SettingsPanels/Panel');
        if ($nodes === false || $nodes->length > 16) { throw new RuntimeException('modules_manifest_invalid'); }
        $panels = []; $total = 0;
        foreach ($nodes as $node) {
            $panel = [];
            foreach (['id', 'kind', 'file', 'page', 'icon', 'order', 'store', 'draft'] as $attribute) { $panel[$attribute] = $node->getAttribute($attribute); }
            $panel['kind'] = $panel['kind'] === '' ? 'settings' : $panel['kind'];
            $panel['settings'] = [];
            foreach ($node->childNodes as $child) {
                if (!$child instanceof \DOMElement || $child->nodeName !== 'Setting') { continue; }
                if (++$total > 200) { throw new RuntimeException('modules_manifest_invalid'); }
                $setting = [];
                foreach (self::SETTING_ATTRIBUTES as $attribute) {
                    if ($child->hasAttribute($attribute)) { $setting[$attribute] = $child->getAttribute($attribute); }
                }
                $panel['settings'][] = $setting;
            }
            $panels[] = $panel;
        }
        return $panels;
    }

    private static function sessionlessActions(string $value): array
    {
        if ($value === '') { return []; }
        $actions = array_map('trim', explode(',', $value));
        if (count($actions) > 8) { throw new RuntimeException('modules_manifest_invalid'); }
        foreach ($actions as $action) {
            if (preg_match('/^[a-z][a-z0-9_]{0,31}$/D', $action) !== 1) { throw new RuntimeException('modules_manifest_invalid'); }
        }
        return array_values(array_unique($actions));
    }

    private static function navigation(DOMDocument $document): array
    {
        $xpath = new \DOMXPath($document);
        $nodes = $xpath->query('/modules/AdminNavigation/Item');
        if ($nodes === false || $nodes->length > 20) { throw new RuntimeException('modules_manifest_invalid'); }
        $items = []; $seen = [];
        foreach ($nodes as $node) {
            $item = [];
            foreach (['area', 'action', 'role', 'icon', 'label'] as $attribute) { $item[$attribute] = $node->getAttribute($attribute); }
            if (!in_array($item['area'], ['writing', 'management', 'configuration'], true)
                || !in_array($item['role'], ['editor', 'admin'], true)
                || ($item['role'] === 'editor' && $item['area'] !== 'writing')
                || preg_match('/^(?:[a-z][a-z0-9_]*(?:-[a-z0-9_]+)*)?$/D', $item['action']) !== 1
                || strlen($item['action']) > 80
                || preg_match('/^[a-z][a-z0-9-]{0,40}$/D', $item['icon']) !== 1
                || preg_match('/^[a-z][a-z0-9_]{0,80}$/D', $item['label']) !== 1
                || isset($seen[$item['action']])) { throw new RuntimeException('modules_manifest_invalid'); }
            $seen[$item['action']] = true;
            $items[] = $item;
        }
        return $items;
    }
}
