<?php
declare(strict_types=1);

namespace Portix\Module;

use FilesystemIterator;
use PDO;
use Portix\Infrastructure\Database;
use Portix\Repository\ModuleRepository;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;

/**
 * Uninstallation and data removal of modules (extension contract 1.1, MOD-09).
 *
 *  - Disable / enable stay in ModuleRepository::setEnabled().
 *  - Uninstall removes the module files and registration, and keeps tables and settings.
 *  - Data removal is a separate, explicitly confirmed action that only touches what the module owns.
 */
final class ModuleLifecycle
{
    private const BACKUP_DIRECTORY = 'var/private/module-data';

    /** Each copy is a whole database: only the most recent ones are kept (audit of 1 December 2026). */
    public const KEPT_BACKUPS = 3;

    private readonly RetiredModules $retired;

    public function __construct(
        private readonly Database $database,
        private readonly ModuleRepository $modules,
        private readonly string $root
    ) {
        $this->retired = new RetiredModules($root);
    }

    /** @param array<string, mixed> $module Row of the modules table. */
    public function canUninstall(array $module): bool
    {
        $path = (string) ($module['path'] ?? '');
        return preg_match('/^[A-Za-z0-9][A-Za-z0-9_.-]{0,62}$/', $path) === 1
            && !ModuleManifest::isBundled((string) ($module['prefix'] ?? ''))
            && !ModuleManifest::isBundled($path)
            && !is_file($this->moduleDirectory($path) . '/AUTH');
    }

    public function uninstall(string $prefix): void
    {
        $module = $this->modules->findByPrefix($prefix);
        if ($module === null || !$this->canUninstall($module)) {
            throw new RuntimeException('modules_uninstall_unavailable');
        }
        $path = (string) $module['path'];
        $directory = $this->moduleDirectory($path);
        $name = (string) $module['name'];
        $version = '';
        $settings = $this->defaultSettings((string) $module['prefix']);
        if (is_file($directory . '/desc.xml')) {
            $manifest = ModuleManifest::fromXml($directory . '/desc.xml', $path);
            if (strcasecmp((string) $manifest['prefix'], $prefix) !== 0) {
                throw new RuntimeException('modules_uninstall_unavailable');
            }
            $name = (string) $manifest['name'];
            $version = (string) $manifest['version'];
            $settings = ModuleManifest::settingsFiles($manifest);
        }
        // The entry is written first: if removal fails halfway, the data stays reachable.
        $this->retired->remember((string) $module['prefix'], $name, $version, $settings);
        $this->modules->setEnabled($prefix, false);
        $this->removeTree($directory);
        $this->modules->deleteByPrefix($prefix);
    }

    /**
     * What "Supprimer les données" would remove for a module, without touching anything.
     *
     * @return array{name:string,installed:bool,tables:list<array{name:string,rows:int}>,settings:list<string>}
     */
    public function dataPlan(string $prefix, bool $requireDisabled = true): array
    {
        $this->assertDeletable($prefix, $requireDisabled);
        $module = $this->modules->findByPrefix($prefix);
        $retired = $this->retired->all()[$prefix] ?? null;
        $pdo = $this->database->connection();
        $tables = [];
        foreach ($this->ownedTableNames($pdo, $prefix, $module) as $table) {
            $tables[] = ['name' => $table, 'rows' => $this->countRows($pdo, $table)];
        }
        $settings = [];
        $owners = $this->settingsOwners();
        foreach ($module !== null ? $this->installedSettings($module) : (array) ($retired['settings'] ?? []) as $file) {
            // desc.xml is only a claim: engine files and files of other modules are never removed.
            $owner = $owners[$file] ?? null;
            if ($owner !== null && strcasecmp($owner, $prefix) !== 0) {
                continue;
            }
            if (is_file($this->root . '/var/sys/' . $file . '.json') && !is_link($this->root . '/var/sys/' . $file . '.json')) {
                $settings[] = $file;
            }
        }
        return [
            'name' => $module !== null ? (string) $module['name'] : (string) ($retired['name'] ?? $prefix),
            'installed' => $module !== null,
            'tables' => $tables,
            'settings' => $settings,
            'uploads' => count($this->uploadedFiles($prefix)),
        ];
    }

    /**
     * Who owns each settings file: "core" for the engine, then installed modules, then retired ones.
     * The first owner wins, so an engine name is never handed to a module.
     *
     * @return array<string, string> Settings file name => owner prefix.
     */
    public function settingsOwners(): array
    {
        $owners = array_fill_keys(ModuleManifest::ENGINE_SETTINGS, 'core');
        $installed = $this->modules->allOrdered();
        $retired = $this->retired->all();
        // A file named after a module, or kept for it by the engine, is that module's before any claim.
        foreach (array_merge(array_column($installed, 'prefix'), array_keys($retired)) as $prefix) {
            foreach ($this->defaultSettings((string) $prefix) as $file) {
                $owners[$file] ??= (string) $prefix;
            }
        }
        foreach ($installed as $module) {
            try {
                $files = $this->installedSettings($module);
            } catch (\Throwable) {
                $files = $this->defaultSettings((string) ($module['prefix'] ?? ''));
            }
            foreach ($files as $file) {
                $owners[$file] ??= (string) $module['prefix'];
            }
        }
        foreach ($retired as $prefix => $entry) {
            foreach ($entry['settings'] as $file) {
                $owners[$file] ??= (string) $prefix;
            }
        }
        return $owners;
    }

    /**
     * Modules that were uninstalled but still own tables or settings.
     *
     * @return list<array{prefix:string,name:string,tables:int,settings:int}>
     */
    public function retainedData(): array
    {
        $rows = [];
        foreach (array_keys($this->retired->all()) as $prefix) {
            if ($this->modules->findByPrefix($prefix) !== null) {
                continue;
            }
            $plan = $this->dataPlan($prefix);
            if ($plan['tables'] !== [] || $plan['settings'] !== []) {
                $rows[] = ['prefix' => $prefix, 'name' => $plan['name'], 'tables' => count($plan['tables']), 'settings' => count($plan['settings'])];
            }
        }
        return $rows;
    }

    /**
     * Deletes the tables and settings owned by the module, after a copy of the database.
     *
     * @return array{backup:string,tables:list<string>,settings:list<string>}
     */
    public function purgeData(string $prefix, string $confirmation): array
    {
        $plan = $this->dataPlan($prefix);
        if (strcasecmp(trim($confirmation), $plan['name']) !== 0) {
            throw new RuntimeException('modules_data_confirmation');
        }
        $pdo = $this->database->connection();
        $tables = array_column($plan['tables'], 'name');
        $order = $this->dropOrder($pdo, $tables);
        $backup = $this->backupDatabase($prefix, $plan['settings']);

        $this->database->transaction(function (PDO $pdo) use ($order, $prefix): void {
            foreach ($order as $table) {
                $pdo->exec('DROP TABLE IF EXISTS "' . $table . '"');
            }
            $delete = $pdo->prepare('DELETE FROM module_schema_tables WHERE table_name = :table_name AND module_prefix = :module_prefix');
            foreach ($order as $table) {
                $delete->execute(['table_name' => $table, 'module_prefix' => $prefix]);
            }
        });
        foreach ($plan['settings'] as $file) {
            $path = $this->root . '/var/sys/' . $file . '.json';
            if (is_file($path) && !is_link($path) && !unlink($path)) {
                throw new RuntimeException('modules_cleanup_failed');
            }
        }
        $this->deleteUploads($prefix);
        $this->retired->forget($prefix);
        return ['backup' => $backup, 'tables' => $order, 'settings' => $plan['settings']];
    }

    /**
     * Fichiers envoyés d'un module (contrat d'extension 1.5) : seulement ceux de var/uploads/<préfixe>,
     * et seulement si le module y a laissé son marqueur « .p3-owner ».
     *
     * @return list<string>
     */
    private function uploadedFiles(string $prefix): array
    {
        $name = strtolower($prefix);
        $directory = $this->root . '/var/uploads/' . $name;
        if (preg_match('/^[a-z0-9_]{1,40}$/D', $name) !== 1 || in_array($name, ['images', 'media'], true)
            || is_link($directory) || !is_file($directory . '/.p3-owner')
            || trim((string) file_get_contents($directory . '/.p3-owner')) !== $name) {
            return [];
        }
        $files = [];
        foreach (scandir($directory) ?: [] as $entry) {
            if ($entry !== '.' && $entry !== '..' && $entry !== '.p3-owner' && $entry !== '.htaccess' && is_file($directory . '/' . $entry)) {
                $files[] = $directory . '/' . $entry;
            }
        }
        return $files;
    }

    private function deleteUploads(string $prefix): void
    {
        $directory = $this->root . '/var/uploads/' . strtolower($prefix);
        $files = $this->uploadedFiles($prefix);
        if ($files === [] && !is_file($directory . '/.p3-owner')) {
            return;
        }
        foreach ([...$files, $directory . '/.p3-owner', $directory . '/.htaccess'] as $file) {
            if (is_file($file) && !unlink($file)) {
                throw new RuntimeException('modules_cleanup_failed');
            }
        }
        @rmdir($directory);
    }

    /** A module may lose its data only once it has stopped working: disabled or uninstalled. */
    private function assertDeletable(string $prefix, bool $requireDisabled = true): void
    {
        if (preg_match('/^[A-Za-z0-9_]+$/', $prefix) !== 1 || strcasecmp($prefix, 'core') === 0) {
            throw new RuntimeException('modules_data_unavailable');
        }
        $module = $this->modules->findByPrefix($prefix);
        if ($module === null) {
            if (!isset($this->retired->all()[$prefix])) {
                throw new RuntimeException('modules_data_unavailable');
            }
            return;
        }
        if (!$this->canUninstall($module)) {
            throw new RuntimeException('modules_data_unavailable');
        }
        if ($requireDisabled && !empty($module['enabled'])) {
            throw new RuntimeException('modules_data_enabled');
        }
    }

    /**
     * @param array<string, mixed>|null $module
     * @return list<string>
     */
    private function ownedTableNames(PDO $pdo, string $prefix, ?array $module): array
    {
        $names = [];
        $owned = $pdo->prepare('SELECT table_name FROM module_schema_tables WHERE lower(module_prefix) = lower(:prefix)');
        $owned->execute(['prefix' => $prefix]);
        foreach ($owned->fetchAll(PDO::FETCH_COLUMN) as $table) {
            $names[(string) $table] = true;
        }
        // Tables created at run time are claimed by name; a table registered to someone else never is.
        $declared = ModuleManifest::BUNDLED_OWNED_TABLES[strtolower($prefix)] ?? [];
        $directory = $module !== null ? $this->moduleDirectory((string) $module['path']) : '';
        if ($directory !== '' && is_file($directory . '/desc.xml')) {
            $declared = ModuleManifest::ownedTables(ModuleManifest::fromXml($directory . '/desc.xml', basename($directory)));
        }
        $registered = $pdo->prepare('SELECT module_prefix FROM module_schema_tables WHERE table_name = :table_name');
        foreach ($declared as $table) {
            $registered->execute(['table_name' => $table]);
            $owner = $registered->fetchColumn();
            if ($owner === false || strcasecmp((string) $owner, $prefix) === 0) {
                $names[$table] = true;
            }
        }
        $existing = [];
        foreach (array_keys($names) as $table) {
            if (preg_match('/^[a-z][a-z0-9_]{0,62}$/D', $table) !== 1 || in_array($table, ModuleConformity::ENGINE_TABLES, true)) {
                continue;
            }
            $bundledOwner = ModuleManifest::bundledTableOwner($table);
            if ($bundledOwner !== null && strcasecmp($bundledOwner, $prefix) !== 0) {
                continue;
            }
            $found = $pdo->prepare("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = :name");
            $found->execute(['name' => $table]);
            if ($found->fetchColumn() !== false) {
                $existing[] = $table;
            }
        }
        sort($existing);
        return $existing;
    }

    private function countRows(PDO $pdo, string $table): int
    {
        try {
            return (int) $pdo->query('SELECT COUNT(*) FROM "' . $table . '"')->fetchColumn();
        } catch (\PDOException) {
            return 0; // Virtual tables whose module is unavailable cannot be counted.
        }
    }

    /**
     * Tables that reference others go first. A table referenced from outside the module blocks the removal.
     *
     * @param list<string> $tables
     * @return list<string>
     */
    private function dropOrder(PDO $pdo, array $tables): array
    {
        $inSet = array_fill_keys($tables, true);
        $referencedBy = array_fill_keys($tables, []);
        $all = $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table'")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($all as $other) {
            foreach ($pdo->query('PRAGMA foreign_key_list("' . str_replace('"', '', (string) $other) . '")')->fetchAll() as $key) {
                $target = (string) $key['table'];
                if (!isset($inSet[$target]) || $target === $other) {
                    continue;
                }
                if (!isset($inSet[(string) $other])) {
                    throw new RuntimeException('modules_data_referenced');
                }
                $referencedBy[$target][(string) $other] = true;
            }
        }
        $order = [];
        $remaining = $tables;
        while ($remaining !== []) {
            $progress = false;
            foreach ($remaining as $index => $table) {
                if (array_diff(array_keys($referencedBy[$table]), $order) === []) {
                    $order[] = $table;
                    unset($remaining[$index]);
                    $progress = true;
                }
            }
            if (!$progress) {
                throw new RuntimeException('modules_data_referenced');
            }
        }
        return $order;
    }

    /** @param list<string> $settings Settings files copied next to the database before they are removed. */
    private function backupDatabase(string $prefix, array $settings = []): string
    {
        foreach (['var', 'var/private', self::BACKUP_DIRECTORY] as $relative) {
            if (is_link($this->root . '/' . $relative)) {
                throw new RuntimeException('modules_backup_failed');
            }
        }
        $directory = $this->root . '/' . self::BACKUP_DIRECTORY;
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('modules_backup_failed');
        }
        $target = $directory . '/' . gmdate('Ymd-His') . '-' . preg_replace('/[^A-Za-z0-9_]/', '', $prefix) . '.sqlite';
        // VACUUM INTO writes a consistent copy, WAL content included.
        $pdo = $this->database->connection();
        try {
            $pdo->exec('VACUUM INTO ' . $pdo->quote($target));
        } catch (\PDOException) {
            // SQLite older than 3.27: fold the journal into the file, then copy it.
            $pdo->exec('PRAGMA wal_checkpoint(TRUNCATE)');
            if (!copy($this->database->file(), $target)) {
                throw new RuntimeException('modules_backup_failed');
            }
        }
        if (!is_file($target)) {
            throw new RuntimeException('modules_backup_failed');
        }
        @chmod($target, 0600);
        // The settings are not in the database: without this copy, removing them could not be undone.
        $stem = substr($target, 0, -strlen('.sqlite'));
        foreach ($settings as $file) {
            $copy = $stem . '-' . $file . '.json';
            if (!copy($this->root . '/var/sys/' . $file . '.json', $copy)) {
                throw new RuntimeException('modules_backup_failed');
            }
            @chmod($copy, 0600);
        }
        $this->pruneBackups($directory);
        return substr($target, strlen($this->root) + 1);
    }

    /**
     * Removes the oldest copies, with their settings files, beyond KEPT_BACKUPS. Names start with
     * the UTC time, so the alphabetical order is the chronological one. Best effort: a copy that
     * cannot be removed is left in place.
     */
    private function pruneBackups(string $directory): void
    {
        $copies = glob($directory . '/*.sqlite') ?: [];
        sort($copies, SORT_STRING);
        foreach (array_slice($copies, 0, max(0, count($copies) - self::KEPT_BACKUPS)) as $old) {
            if (is_link($old)) {
                continue;
            }
            $stem = substr($old, 0, -strlen('.sqlite'));
            foreach (glob($stem . '-*.json') ?: [] as $settings) {
                if (!is_link($settings)) {
                    @unlink($settings);
                }
            }
            @unlink($old);
        }
    }

    /** @param array<string, mixed> $module @return list<string> */
    private function installedSettings(array $module): array
    {
        $file = $this->moduleDirectory((string) $module['path']) . '/desc.xml';
        if (is_file($file)) {
            return ModuleManifest::settingsFiles(ModuleManifest::fromXml($file, (string) $module['path']));
        }
        return $this->defaultSettings((string) $module['prefix']);
    }

    /** @return list<string> */
    private function defaultSettings(string $prefix): array
    {
        return ModuleManifest::settingsFiles(['prefix' => $prefix, 'settings' => []]);
    }

    private function moduleDirectory(string $path): string
    {
        return $this->root . '/var/modules/' . basename($path);
    }

    private function removeTree(string $directory): void
    {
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
    }
}
