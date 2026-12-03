<?php
declare(strict_types=1);

namespace Portix\Module;

use FilesystemIterator;
use PDO;
use Portix\Infrastructure\Database;
use Portix\Repository\ModuleRepository;

final class BundledModuleSynchronizer
{
    private const RETIRED_PREFIXES = ['NSC', 'COUNT', 'log', 'meta', 'agd', 'GRP'];

    public function __construct(
        private readonly string $root,
        private readonly Database $database
    ) {
    }

    /**
     * Re-applies, to every already-installed module, the desc.csv its files declare today — only
     * once per actual engine update, not on every request : compares the installed engine version
     * to the last one that was caught up, read from module_sync_state (created by the Migrator,
     * which always runs first). A first call after installation, or a version that cannot be
     * determined, is treated as "never caught up". Never installs a module that is not already
     * registered : an optional module shipped in var/modules stays optional until the administrator
     * installs it (desc.csv modifié dans un module n'est sinon appliqué qu'à l'installation, jamais
     * relu à une mise à jour du moteur : défaut généralisé constaté le 3 décembre 2026, après le
     * correctif ponctuel de la 1.1.1 limité à Articles).
     */
    public function synchronizeIfNeeded(string $engineVersion): void
    {
        $pdo = $this->database->connection();
        if (!$this->tableExists($pdo, 'module_sync_state')) {
            return;
        }
        $stored = $pdo->query('SELECT engine_version FROM module_sync_state WHERE id = 1')->fetchColumn();
        if ($stored !== false && hash_equals((string) $stored, $engineVersion)) {
            return;
        }
        try {
            $this->catchUpInstalledModules();
        } catch (\Throwable $error) {
            // Chaque module est déjà protégé individuellement ; ceci ne couvre que l'imprévu.
            // Sans mise à jour de l'état, le rattrapage sera retenté à la prochaine requête.
            error_log('P3 : rattrapage des schémas de modules interrompu : ' . $error->getMessage());
            return;
        }
        $pdo->prepare(
            'INSERT INTO module_sync_state (id, engine_version) VALUES (1, :engine_version) '
            . 'ON CONFLICT(id) DO UPDATE SET engine_version = excluded.engine_version'
        )->execute(['engine_version' => $engineVersion]);
    }

    /**
     * Only modules the site already has installed (a row in "modules") are touched : this never
     * installs, enables, disables or re-registers anything, it only brings an existing module's
     * table up to date with the desc.csv currently on disk, exactly as a manual re-upload of the
     * same module through ModuleInstaller::installDirectory() already does for a third-party module.
     */
    private function catchUpInstalledModules(): void
    {
        $modules = new ModuleRepository($this->database->connection());
        foreach ($modules->allOrdered() as $module) {
            $prefix = (string) ($module['prefix'] ?? '');
            $path = (string) ($module['path'] ?? '');
            if ($prefix === '' || $path === '') {
                continue;
            }
            $directory = $this->root . '/var/modules/' . basename($path);
            $manifestFile = $directory . '/desc.xml';
            if (!is_file($manifestFile)) {
                continue;
            }
            try {
                $manifest = ModuleManifest::fromXml($manifestFile, basename($path));
                if (strcasecmp((string) $manifest['prefix'], $prefix) !== 0) {
                    // Le dossier a été réaffecté à un autre module : laissé à une intervention manuelle.
                    continue;
                }
                if ($manifest['schema_format'] === 'desc-csv') {
                    (new ModuleSchemaInstaller($this->database))->install($prefix, $directory . '/database');
                }
            } catch (\Throwable $error) {
                error_log('P3 : rattrapage du schéma du module "' . $prefix . '" ignoré : ' . $error->getMessage());
            }
        }
    }

    private function tableExists(PDO $pdo, string $table): bool
    {
        $statement = $pdo->prepare("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = :name");
        $statement->execute(['name' => $table]);
        return $statement->fetchColumn() !== false;
    }

    public function synchronize(): void
    {
        $modules = new ModuleRepository($this->database->connection());
        foreach (self::RETIRED_PREFIXES as $prefix) {
            $modules->deleteByPrefix($prefix);
        }

        $directory = $this->root . '/var/modules';
        if (!is_dir($directory)) {
            return;
        }

        $entries = [];
        foreach (new FilesystemIterator($directory, FilesystemIterator::SKIP_DOTS) as $entry) {
            if ($entry->isDir() && !$entry->isLink() && is_file($entry->getPathname() . '/desc.xml')) {
                $entries[] = $entry->getPathname();
            }
        }
        sort($entries);

        foreach ($entries as $moduleDirectory) {
            $path = basename($moduleDirectory);
            try {
                $manifest = ModuleManifest::fromXml($moduleDirectory . '/desc.xml', $path);
                if ($manifest['schema_format'] === 'desc-csv') {
                    (new ModuleSchemaInstaller($this->database))->install(
                        (string) $manifest['prefix'],
                        $moduleDirectory . '/database'
                    );
                }
                (new ModuleSchemaInstaller($this->database))->registerOwned(
                    (string) $manifest['prefix'],
                    ModuleManifest::ownedTables($manifest)
                );
                $modules->synchronizeDefinition($manifest);
                // Les modules internes protégés par AUTH font partie du noyau fonctionnel.
                // Leur désactivation casserait notamment les routes login/personnal/disconnect.
                if (is_file($moduleDirectory . '/AUTH')) {
                    $modules->setEnabled((string) $manifest['prefix'], true);
                }
            } catch (\Throwable $error) {
                // Appelé à chaque requête (via synchronizeIfNeeded) : un module en défaut ne doit
                // jamais empêcher le site de répondre, ni bloquer le rattrapage des autres modules.
                error_log('P3 : synchronisation du module "' . $path . '" ignorée : ' . $error->getMessage());
            }
        }
    }
}
