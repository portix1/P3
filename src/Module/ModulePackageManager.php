<?php
declare(strict_types=1);

namespace Portix\Module;

use FilesystemIterator;
use Portix\Infrastructure\Database;
use Portix\Repository\ModuleRepository;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Throwable;

/**
 * Installs a module archive over the installed one and keeps what it replaced (P3 1.6.0). The same path
 * serves a ZIP sent by the administrator and one downloaded from the official list.
 *
 * Going back restores the files only: columns or tables a newer version added stay in the database.
 */
final class ModulePackageManager
{
    public const KEPT_BACKUPS = 3;
    public const MAX_ARCHIVE_BYTES = 5 * 1024 * 1024;
    /** Data a module may write inside its own folder: it never counts as a change to the delivered files. */
    private const RUNTIME_DIRECTORIES = ['uploads', 'private', 'cache', 'sessions'];

    private readonly string $root;
    private readonly string $private;

    public function __construct(
        private readonly Database $database,
        private readonly ModuleRepository $modules,
        string $root
    ) {
        $this->root = rtrim($root, '/\\');
        $this->private = $this->root . '/var/private/module-packages';
    }

    /**
     * @param array{prefix:string,version:string}|null $expected what the official list announced
     * @return array{module:array<string, mixed>,warnings:list<array{level:string,code:string,file:string,detail:string}>,previous:string}
     */
    public function install(string $archive, ?array $expected = null): array
    {
        if (!is_file($archive) || filesize($archive) > self::MAX_ARCHIVE_BYTES) {
            throw new RuntimeException('modules_zip_required');
        }
        return $this->locked(function () use ($archive, $expected): array {
            if (!class_exists(\PortixZip::class, false)) {
                require_once dirname(__DIR__, 2) . '/includes/class/zip.class.php';
            }
            $stage = $this->private . '/stage-' . bin2hex(random_bytes(12));
            if (!mkdir($stage, 0700, true)) {
                throw new RuntimeException('modules_temp_failed');
            }
            try {
                $folder = \PortixZip::extractSingleRoot($archive, $stage);
                $staged = $stage . '/' . $folder;
                if (!is_file($staged . '/desc.xml')) {
                    throw new RuntimeException('modules_manifest_missing');
                }
                $manifest = ModuleManifest::fromXml($staged . '/desc.xml', $folder);
                ModuleManifest::assertCompatible($manifest, trim((string) file_get_contents(dirname(__DIR__, 2) . '/VERSION')));
                $installer = new ModuleInstaller($this->database, $this->modules, $this->root);
                if ($expected !== null && ($manifest['prefix'] !== $expected['prefix'] || $manifest['version'] !== $expected['version'])) {
                    throw new RuntimeException('catalogue_package_mismatch');
                }
                // Refused here, before anything is replaced.
                $warnings = $installer->conformity($staged);

                $target = $this->moduleDirectory($folder);
                $current = null;
                if (is_dir($target)) {
                    if (!is_file($target . '/desc.xml')) {
                        throw new RuntimeException('modules_installed_manifest_missing');
                    }
                    $current = ModuleManifest::fromXml($target . '/desc.xml', $folder);
                    ModuleManifest::assertUpgrade($manifest, $current);
                }

                $token = bin2hex(random_bytes(16));
                $backup = $this->private . '/backup-' . $token;
                if ($current !== null) {
                    if (!mkdir($backup, 0700, true) || !rename($target, $backup . '/previous')) {
                        throw new RuntimeException('modules_backup_failed');
                    }
                }
                try {
                    if (!rename($staged, $target)) {
                        throw new RuntimeException('modules_activate_failed');
                    }
                    $installer->installDirectory($target);
                } catch (Throwable $error) {
                    $this->remove($target);
                    if ($current !== null) {
                        if (!rename($backup . '/previous', $target)) {
                            throw new RuntimeException('modules_restore_failed', 0, $error);
                        }
                        $this->remove($backup);
                    }
                    throw $error;
                }
                if ($current !== null) {
                    // The update is committed: a failure to note it only means "no going back".
                    try {
                        file_put_contents($backup . '/receipt.json', json_encode([
                            'folder' => $folder, 'from' => $current['version'], 'to' => $manifest['version'],
                            'created' => microtime(true), 'installed' => $this->fingerprint($target),
                        ], JSON_THROW_ON_ERROR), LOCK_EX);
                        $this->prune($folder);
                    } catch (Throwable $error) {
                        error_log('P3 : reçu de mise à jour du module non enregistré : ' . $error->getMessage());
                    }
                }
                $this->forgetCompiledCode();
                return ['module' => $manifest, 'warnings' => $warnings, 'previous' => (string) ($current['version'] ?? '')];
            } finally {
                $this->remove($stage);
            }
        });
    }

    /** Version that "go back" would restore, or '' when the installed files are not those of the last update. */
    public function previousVersion(string $folder): string
    {
        try {
            return (string) ($this->lastUpdate($folder)['from'] ?? '');
        } catch (RuntimeException) {
            return '';
        }
    }

    /** @return string The restored version. */
    public function rollback(string $folder): string
    {
        return $this->locked(function () use ($folder): string {
            $update = $this->lastUpdate($folder);
            if ($update === null) {
                throw new RuntimeException('modules_rollback_unavailable');
            }
            $target = $this->moduleDirectory($folder);
            $held = $update['directory'] . '/held';
            if (!rename($target, $held)) {
                throw new RuntimeException('modules_backup_failed');
            }
            try {
                if (!rename($update['directory'] . '/previous', $target)) {
                    throw new RuntimeException('modules_activate_failed');
                }
                (new ModuleInstaller($this->database, $this->modules, $this->root))->installDirectory($target);
            } catch (Throwable $error) {
                if (is_dir($target) && !rename($target, $update['directory'] . '/previous')) {
                    throw new RuntimeException('modules_restore_failed', 0, $error);
                }
                if (!rename($held, $target)) {
                    throw new RuntimeException('modules_restore_failed', 0, $error);
                }
                throw $error;
            }
            $this->remove($update['directory']);
            $this->forgetCompiledCode();
            return (string) $update['from'];
        });
    }

    /** @return array<string, mixed>|null */
    private function lastUpdate(string $folder): ?array
    {
        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9_.-]{0,62}$/D', $folder) !== 1) {
            throw new RuntimeException('modules_rollback_unavailable');
        }
        $last = $this->updates($folder)[0] ?? null;
        $target = $this->moduleDirectory($folder);
        if ($last === null || !is_dir($last['directory'] . '/previous') || !is_dir($target) || is_link($target)
            || $this->fingerprint($target) !== $last['installed']) {
            return null;
        }
        return $last;
    }

    /** @return list<array<string, mixed>> Newest first. */
    private function updates(string $folder): array
    {
        $updates = [];
        foreach (glob($this->private . '/backup-*', GLOB_ONLYDIR) ?: [] as $directory) {
            $file = $directory . '/receipt.json';
            if (is_link($directory) || !is_file($file)) {
                continue;
            }
            $receipt = json_decode((string) file_get_contents($file), true);
            if (is_array($receipt) && ($receipt['folder'] ?? '') === $folder
                && is_string($receipt['from'] ?? null) && is_string($receipt['installed'] ?? null)) {
                $updates[] = $receipt + ['directory' => $directory];
            }
        }
        usort($updates, static fn (array $a, array $b): int => ($b['created'] ?? 0) <=> ($a['created'] ?? 0));
        return $updates;
    }

    private function prune(string $folder): void
    {
        foreach (array_slice($this->updates($folder), self::KEPT_BACKUPS) as $old) {
            $this->remove($old['directory']);
        }
    }

    private function moduleDirectory(string $folder): string
    {
        $target = $this->root . '/var/modules/' . basename($folder);
        if (is_link($target)) {
            throw new RuntimeException('modules_unsafe_target');
        }
        return $target;
    }

    private function fingerprint(string $directory): string
    {
        $entries = [];
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            $name = str_replace('\\', '/', substr($file->getPathname(), strlen($directory) + 1));
            if (array_intersect(explode('/', dirname($name)), self::RUNTIME_DIRECTORIES) !== []) {
                continue;
            }
            if ($file->isLink()) {
                throw new RuntimeException('modules_unsafe_target');
            }
            $entries[$name] = hash_file('sha256', $file->getPathname());
        }
        ksort($entries);
        return hash('sha256', json_encode($entries, JSON_THROW_ON_ERROR));
    }

    private function forgetCompiledCode(): void
    {
        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }
    }

    private function remove(string $directory): void
    {
        if (is_link($directory)) {
            @unlink($directory);
            return;
        }
        if (!is_dir($directory)) {
            return;
        }
        $entries = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($entries as $entry) {
            $entry->isDir() && !$entry->isLink() ? @rmdir($entry->getPathname()) : @unlink($entry->getPathname());
        }
        @rmdir($directory);
    }

    /** One change to the installed code at a time: engine update, restoration, modules and themes. */
    private function locked(callable $action): mixed
    {
        if (!is_dir($this->private) && !mkdir($this->private, 0700, true) && !is_dir($this->private)) {
            throw new RuntimeException('modules_temp_failed');
        }
        $file = $this->root . '/var/sys/core-update.lock';
        if (!is_dir(dirname($file))) {
            mkdir(dirname($file), 0770, true);
        }
        $lock = is_link($file) ? false : @fopen($file, 'c');
        if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
            if (is_resource($lock)) {
                fclose($lock);
            }
            throw new RuntimeException('modules_busy');
        }
        try {
            return $action();
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}
