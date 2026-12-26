<?php
declare(strict_types=1);

namespace Portix\Module;

use FilesystemIterator;
use ParseError;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;

/**
 * Conformity check of a module directory against the extension contract (docs/contrat-modules.md).
 *
 * It never executes module code and never writes anything. A "refuse" finding blocks installation;
 * a "warn" finding is shown to the administrator. This is a safeguard, not a guarantee: a PHP module
 * runs with the full rights of the site, so trust ultimately rests on the verified catalogue.
 */
final class ModuleConformity
{
    public const REFUSE = 'refuse';
    public const WARN = 'warn';

    /** Tables owned by the engine: no module may declare, create or reuse them. */
    public const ENGINE_TABLES = [
        'modules', 'users', 'module_schema_tables', 'schema_migrations', 'rate_limits',
        'menu_items', 'content_revisions', 'content_trash', 'audit_logs', 'application_logs',
        'news', 'sqlite_sequence',
    ];

    private const DANGEROUS_CALLS = ['exec', 'shell_exec', 'system', 'passthru', 'proc_open', 'popen', 'pcntl_exec'];
    private const EXTERNAL_CALLS = ['curl_init', 'curl_exec', 'curl_multi_exec', 'fsockopen', 'pfsockopen', 'stream_socket_client'];
    private const URL_READERS = ['file_get_contents', 'fopen', 'copy', 'readfile', 'file', 'simplexml_load_file', 'get_headers'];
    private const WRITERS = ['file_put_contents', 'unlink', 'rename', 'copy', 'mkdir', 'rmdir', 'touch', 'fopen', 'chmod', 'symlink'];
    private const FORBIDDEN_EXTENSIONS = ['phar', 'exe', 'dll', 'so', 'sh', 'bat', 'cmd', 'com'];
    private const ENGINE_PATHS = ['./includes', './src/', './bootstrap', './index.php', './install.php', './VERSION'];
    private const MAX_FILES = 1000;
    private const MAX_PHP_BYTES = 2097152;

    /** @var list<array{level:string,code:string,file:string,detail:string}> */
    private array $findings = [];
    private bool $allowAuthFile = false;

    /**
     * @param array<string, string> $tableOwners Table name => owning module prefix, from the ownership registry.
     * @param bool $allowAuth Engine-internal modules carry an AUTH file; packages from outside never may.
     * @param string $engineRoot Engine root, used to find labels already translated by the engine.
     * @param array<string, string> $settingsOwners Settings file name => owning module prefix (installed or retired modules).
     */
    public function __construct(
        private readonly array $tableOwners = [],
        private readonly bool $allowAuth = false,
        private readonly string $engineRoot = '',
        private readonly array $settingsOwners = []
    ) {
    }

    /** @return list<array{level:string,code:string,file:string,detail:string}> */
    public function check(string $moduleDirectory): array
    {
        $this->findings = [];
        $moduleDirectory = rtrim($moduleDirectory, '/\\');
        $folder = basename($moduleDirectory);
        $manifestFile = $moduleDirectory . '/desc.xml';
        if (!is_file($manifestFile)) {
            $this->add(self::REFUSE, 'manifest_missing', 'desc.xml');
            return $this->findings;
        }
        try {
            $manifest = ModuleManifest::fromXml($manifestFile, $folder);
        } catch (RuntimeException $error) {
            $this->add(self::REFUSE, 'manifest_invalid', 'desc.xml', $error->getMessage());
            return $this->findings;
        }

        $this->allowAuthFile = $this->allowAuth || in_array($folder, ModuleManifest::AUTH_MODULES, true);
        $this->checkContract($manifest, $folder);
        $this->checkDeclaredFiles($manifest, $moduleDirectory);
        $files = $this->checkTree($moduleDirectory);
        $declaredTables = $this->declaredTables($manifest, $moduleDirectory);
        $this->checkTables($manifest, $declaredTables);
        $this->checkSettings($manifest);
        $this->checkSettingsPanels($manifest, $moduleDirectory);
        $this->checkCode($manifest, $moduleDirectory, $files, $declaredTables);
        $this->checkPackaging($manifest, $moduleDirectory);
        return $this->findings;
    }

    /** @param array{level:string,code:string,file:string,detail:string} $finding */
    public static function message(array $finding, \Portix\Support\Translator $translator): string
    {
        $text = $translator->text('conformity_' . $finding['code'], $finding['code']);
        return str_replace(['{file}', '{detail}'], [$finding['file'], $finding['detail']], $text);
    }

    /** @param list<array{level:string}> $findings */
    public static function hasRefusal(array $findings): bool
    {
        foreach ($findings as $finding) {
            if ($finding['level'] === self::REFUSE) {
                return true;
            }
        }
        return false;
    }

    private function add(string $level, string $code, string $file = '', string $detail = ''): void
    {
        $this->findings[] = ['level' => $level, 'code' => $code, 'file' => $file, 'detail' => $detail];
    }

    private function checkContract(array $manifest, string $folder): void
    {
        if ((int) $manifest['extension_contract'] > ModuleManifest::EXTENSION_CONTRACT) {
            $this->add(self::REFUSE, 'contract_newer', 'desc.xml', (string) $manifest['extension_contract']);
        }
        $prefix = (string) $manifest['prefix'];
        $reserved = ModuleManifest::isBundled($prefix) || ModuleManifest::isBundled($folder);
        if ($reserved && !ModuleManifest::isCorePair($folder, $prefix)) {
            $this->add(self::REFUSE, 'bundled_identity', 'desc.xml', $prefix . ' / ' . $folder);
        }
        if ($manifest['bundled'] && !ModuleManifest::isBundled($prefix)) {
            $this->add(self::REFUSE, 'bundled_claimed', 'desc.xml', $prefix);
        }
    }

    private function checkDeclaredFiles(array $manifest, string $directory): void
    {
        foreach (['public_navigation', 'public_route_resolver', 'public_sitemap', 'public_page_hook', 'article_editor_section', 'home_section', 'search_source', 'public_pages'] as $key) {
            $file = (string) $manifest[$key];
            if ($file !== '' && !is_file($directory . '/' . $file)) {
                $this->add(self::REFUSE, 'declared_file_missing', $file, $key);
            }
        }
    }

    /** @return list<string> Relative paths of regular files, for the code analysis. */
    private function checkTree(string $directory): array
    {
        $files = [];
        $count = 0;
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($iterator as $entry) {
            // Windows gives "tests\x.php": every rule below compares paths written with "/".
            $relative = str_replace('\\', '/', substr($entry->getPathname(), strlen($directory) + 1));
            if (++$count > self::MAX_FILES) {
                $this->add(self::REFUSE, 'too_many_files', '', (string) self::MAX_FILES);
                break;
            }
            if ($entry->isLink()) {
                $this->add(self::REFUSE, 'symlink', $relative);
                continue;
            }
            if (!$entry->isFile()) {
                continue;
            }
            $name = $entry->getFilename();
            $extension = strtolower($entry->getExtension());
            if ($name === 'AUTH' && !$this->allowAuthFile) {
                $this->add(self::REFUSE, 'auth_file', $relative);
            } elseif (in_array($extension, self::FORBIDDEN_EXTENSIONS, true)) {
                $this->add(self::REFUSE, 'forbidden_file', $relative);
            } elseif (($entry->getPerms() & 0111) !== 0 && $extension !== '') {
                $this->add(self::REFUSE, 'executable_file', $relative);
            }
            if ($name === '.htaccess') {
                $this->checkHtaccess($relative, (string) file_get_contents($entry->getPathname()));
            }
            $files[] = $relative;
        }
        sort($files);
        return $files;
    }

    private function checkHtaccess(string $relative, string $contents): void
    {
        if (preg_match('/^\s*(AddHandler|SetHandler|AddType\s+application\/x-httpd-php|php_value|php_flag|php_admin_|auto_prepend_file|auto_append_file|Options\s+.*\+?ExecCGI)/im', $contents) === 1) {
            $this->add(self::REFUSE, 'htaccess_handler', $relative);
        } elseif (preg_match('/^\s*(Require\s+all\s+granted|Allow\s+from\s+all)/im', $contents) === 1) {
            $this->add(self::WARN, 'htaccess_open', $relative);
        }
    }

    /** @return list<string> */
    private function declaredTables(array $manifest, string $directory): array
    {
        $tables = ModuleManifest::ownedTables($manifest);
        $schema = $directory . '/database';
        if (is_dir($schema)) {
            foreach (new FilesystemIterator($schema, FilesystemIterator::SKIP_DOTS) as $entry) {
                if ($entry->isDir() && !$entry->isLink()) {
                    $tables[] = $entry->getFilename();
                }
            }
        }
        return array_values(array_unique($tables));
    }

    /** @param list<string> $tables */
    private function checkTables(array $manifest, array $tables): void
    {
        $prefix = (string) $manifest['prefix'];
        foreach ($tables as $table) {
            if (str_starts_with(strtolower($table), 'sqlite_') || $this->isEngineTable($prefix, $table)) {
                $this->add(self::REFUSE, 'table_engine', 'desc.xml', $table);
                continue;
            }
            $owner = $this->tableOwners[$table] ?? ModuleManifest::bundledTableOwner($table);
            if ($owner !== null && strcasecmp($owner, $prefix) !== 0) {
                $this->add(self::REFUSE, 'table_owned', 'desc.xml', $table . ' (' . $owner . ')');
            }
        }
    }

    /**
     * The settings files removed with the module's data: its declaration and its prefix. Neither may
     * name an engine file nor a file another module already owns.
     */
    private function checkSettings(array $manifest): void
    {
        $prefix = (string) $manifest['prefix'];
        foreach (ModuleManifest::settingsFiles($manifest) as $name) {
            if (ModuleManifest::isEngineSettings($name)) {
                $this->add(self::REFUSE, 'settings_engine', 'desc.xml', $name);
                continue;
            }
            $owner = $this->settingsOwners[$name] ?? null;
            if ($owner !== null && strcasecmp($owner, $prefix) !== 0) {
                $this->add(self::REFUSE, 'settings_owned', 'desc.xml', $name . ' (' . $owner . ')');
            }
        }
    }

    /**
     * Panneaux de réglages déclarés (extension contract 1.2) : un module ne déclare que ses propres
     * réglages, dans son propre fichier, en nombre borné pour ne pas noyer l'assistant de configuration.
     */
    private function checkSettingsPanels(array $manifest, string $directory): void
    {
        $declared = (array) ($manifest['settings_panels'] ?? []);
        if ($declared === []) {
            return;
        }
        $prefix = (string) $manifest['prefix'];
        $engineNames = [];
        foreach (\Portix\Configuration\SettingsCatalog::engineSettings() as $engineSetting) {
            $engineNames[$engineSetting->name] = true;
        }
        $ownedFiles = ModuleManifest::settingsFiles($manifest);
        $panelCount = 0; $settingCount = 0; $keys = [];
        foreach ($declared as $position => $declaration) {
            try {
                $panel = \Portix\Configuration\SettingsCatalog::modulePanel($prefix, (array) $declaration, (int) $position);
            } catch (\InvalidArgumentException $error) {
                $this->add(self::REFUSE, 'settings_panels_invalid', 'desc.xml', $error->getMessage());
                continue;
            }
            $panelCount++;
            $keys[] = 'setting_panel_' . $panel->id . '_title';
            $keys[] = 'setting_panel_' . $panel->id . '_intro';
            if ($panel->kind !== 'settings') {
                continue;
            }
            if ($panel->store !== '') {
                if (!is_file($directory . '/' . $panel->store)) {
                    $this->add(self::REFUSE, 'settings_panels_invalid', 'desc.xml', $panel->store);
                }
            } elseif (!in_array($panel->file, $ownedFiles, true) || ModuleManifest::isEngineSettings($panel->file)) {
                $this->add(self::REFUSE, 'settings_file_foreign', 'desc.xml', $panel->file);
            }
            if ($panel->action !== '' && $panel->draft === '') {
                $this->add(self::WARN, 'settings_panel_no_draft', 'desc.xml', $panel->id);
            }
            foreach ($panel->settings as $setting) {
                $settingCount++;
                if (isset($engineNames[$setting->name])) {
                    $this->add(self::REFUSE, 'settings_name_engine', 'desc.xml', $setting->name);
                }
                foreach (['label', 'question', 'help', 'teaching'] as $part) {
                    $keys[] = $setting->textKey($part);
                }
            }
        }
        if ($panelCount > 4 || $settingCount > 40) {
            $this->add(self::REFUSE, 'settings_panels_too_many', 'desc.xml', $panelCount . ' / ' . $settingCount);
        }
        $language = basename((string) ($manifest['default_language'] ?? 'fr'));
        $file = $directory . '/lang/settings.' . $language . '.php';
        $texts = is_file($file) ? (string) file_get_contents($file) : '';
        $missing = array_values(array_filter($keys, static fn (string $key): bool => !str_contains($texts, "'" . $key . "'")));
        if ($missing !== []) {
            $this->add(self::WARN, 'settings_texts_missing', 'lang/settings.' . $language . '.php', $missing[0] . (count($missing) > 1 ? ' (+' . (count($missing) - 1) . ')' : ''));
        }
    }

    private function isEngineTable(string $prefix, string $table): bool
    {
        return in_array($table, self::ENGINE_TABLES, true);
    }

    /**
     * @param list<string> $files
     * @param list<string> $declaredTables
     */
    private function checkCode(array $manifest, string $directory, array $files, array $declaredTables): void
    {
        $prefix = (string) $manifest['prefix'];
        foreach ($files as $relative) {
            if (strtolower(pathinfo($relative, PATHINFO_EXTENSION)) !== 'php') {
                continue;
            }
            $path = $directory . '/' . $relative;
            if ((int) filesize($path) > self::MAX_PHP_BYTES) {
                $this->add(self::WARN, 'file_too_large', $relative);
                continue;
            }
            $code = (string) file_get_contents($path);
            try {
                $tokens = token_get_all($code, TOKEN_PARSE);
            } catch (ParseError $error) {
                $this->add(self::REFUSE, 'php_syntax', $relative, $error->getLine() . ' : ' . $error->getMessage());
                continue;
            }
            // Module tests build their own fixture tables and are never loaded by the engine.
            if (str_starts_with($relative, 'tests/')) {
                continue;
            }
            $this->checkCalls($relative, $tokens);
            $this->checkSql($relative, $code, $prefix, $declaredTables);
        }
    }

    /** @param list<array|string> $raw */
    private function checkCalls(string $relative, array $raw): void
    {
        $tokens = [];
        foreach ($raw as $token) {
            if (is_array($token) && in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }
            $tokens[] = $token;
        }
        $reported = [];
        $total = count($tokens);
        for ($i = 0; $i < $total; $i++) {
            $token = $tokens[$i];
            if (!is_array($token)) {
                continue;
            }
            if ($token[0] === T_EVAL) {
                $this->once($reported, 'dangerous_call', $relative, 'eval');
                continue;
            }
            if (!in_array($token[0], [T_STRING, T_NAME_FULLY_QUALIFIED], true) || ($tokens[$i + 1] ?? null) !== '(') {
                continue;
            }
            $previous = $tokens[$i - 1] ?? null;
            if (is_array($previous) && in_array($previous[0], [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW], true)) {
                continue;
            }
            $name = strtolower(ltrim($token[1], '\\'));
            if (in_array($name, self::DANGEROUS_CALLS, true)) {
                $this->once($reported, 'dangerous_call', $relative, $name);
            } elseif (in_array($name, self::EXTERNAL_CALLS, true)) {
                $this->once($reported, 'external_call', $relative, $name);
            }
            if (in_array($name, self::URL_READERS, true) || in_array($name, self::WRITERS, true)) {
                $argument = $this->firstArgument($tokens, $i + 1);
                if (in_array($name, self::URL_READERS, true) && preg_match('#^["\']?(https?|ftp)://#i', $argument) === 1) {
                    $this->once($reported, 'external_call', $relative, $name);
                }
                if (in_array($name, self::WRITERS, true) && $this->leavesModule($argument)) {
                    $this->once($reported, 'write_outside', $relative, $name);
                }
            }
        }
    }

    /** @param list<array|string> $tokens Literal text of the first argument of the call opened at $open. */
    private function firstArgument(array $tokens, int $open): string
    {
        $depth = 0;
        $text = '';
        for ($i = $open, $total = count($tokens); $i < $total; $i++) {
            $token = $tokens[$i];
            $value = is_array($token) ? $token[1] : $token;
            if ($value === '(') {
                $depth++;
                if ($depth === 1) {
                    continue;
                }
            } elseif ($value === ')') {
                $depth--;
                if ($depth === 0) {
                    break;
                }
            } elseif ($value === ',' && $depth === 1) {
                break;
            }
            $text .= $value;
        }
        return $text;
    }

    private function leavesModule(string $argument): bool
    {
        if (preg_match('#(^|[\\\\/\'"])\.\.([\\\\/\'"]|$)#', $argument) === 1) {
            return true;
        }
        foreach (self::ENGINE_PATHS as $path) {
            if (str_contains($argument, $path)) {
                return true;
            }
        }
        return false;
    }

    /** @param list<string> $declaredTables */
    private function checkSql(string $relative, string $code, string $prefix, array $declaredTables): void
    {
        $reported = [];
        if (preg_match_all('/CREATE\s+(?:VIRTUAL\s+)?TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?[`"\[]?([A-Za-z_][A-Za-z0-9_]*)/i', $code, $created) > 0) {
            foreach (array_unique($created[1]) as $table) {
                if (in_array($table, $declaredTables, true)) {
                    continue;
                }
                if ($this->isEngineTable($prefix, $table)) {
                    $this->once($reported, 'table_engine', $relative, $table);
                } else {
                    $this->once($reported, 'table_undeclared', $relative, $table);
                }
            }
        }
        $pattern = '/\b(?:INSERT\s+(?:OR\s+\w+\s+)?INTO|UPDATE|DELETE\s+FROM|DROP\s+TABLE(?:\s+IF\s+EXISTS)?)\s+[`"\[]?([A-Za-z_][A-Za-z0-9_]*)/';
        if (preg_match_all($pattern, $code, $written) > 0) {
            foreach (array_unique($written[1]) as $table) {
                if (in_array($table, $declaredTables, true)) {
                    continue;
                }
                $owner = $this->tableOwners[$table] ?? null;
                $foreign = $this->isEngineTable($prefix, $table) || ($owner !== null && strcasecmp($owner, $prefix) !== 0);
                if ($foreign) {
                    $this->once($reported, 'foreign_table_write', $relative, $table);
                }
            }
        }
    }

    private function checkPackaging(array $manifest, string $directory): void
    {
        foreach (['MODULE-VERSION', 'README.md', 'lang/fr.php'] as $expected) {
            if (!is_file($directory . '/' . $expected)) {
                $this->add(self::WARN, 'file_missing', $expected);
            }
        }
        $labels = [];
        foreach ((array) $manifest['admin_navigation'] as $item) {
            $labels[(string) $item['label']] = true;
        }
        if ($labels === []) {
            return;
        }
        $languages = '';
        foreach ([$directory . '/lang/fr.php', $this->engineRoot !== '' ? $this->engineRoot . '/var/lang/fr.php' : ''] as $file) {
            if ($file !== '' && is_file($file)) {
                $languages .= (string) file_get_contents($file);
            }
        }
        foreach (array_keys($labels) as $label) {
            if (!str_contains($languages, "'" . $label . "'") && !str_contains($languages, '"' . $label . '"')) {
                $this->add(self::WARN, 'label_untranslated', 'lang/fr.php', $label);
            }
        }
    }

    /** @param array<string, true> $reported */
    private function once(array &$reported, string $code, string $relative, string $detail): void
    {
        $key = $code . '|' . $relative . '|' . $detail;
        if (isset($reported[$key])) {
            return;
        }
        $reported[$key] = true;
        $level = in_array($code, ['table_engine'], true) ? self::REFUSE : self::WARN;
        $this->add($level, $code, $relative, $detail);
    }
}
