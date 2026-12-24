<?php
declare(strict_types=1);

namespace Portix\Module;

use PDO;
use Portix\Infrastructure\Database;
use Portix\Repository\ModuleRepository;
use RuntimeException;

final class ModuleInstaller
{
    public function __construct(
        private readonly Database $database,
        private readonly ModuleRepository $modules,
        private readonly ?string $root = null
    ) {
    }

    /** @return array{module:array<string, mixed>,tables:list<string>,warnings:list<array{level:string,code:string,file:string,detail:string}>} */
    public function installDirectory(string $moduleDirectory): array
    {
        $moduleDirectory = rtrim($moduleDirectory, '/\\');
        $rootFolder = basename($moduleDirectory);
        $manifestFile = $moduleDirectory . '/desc.xml';
        if (!is_file($manifestFile)) {
            throw new RuntimeException('modules_manifest_missing');
        }
        $manifest = ModuleManifest::fromXml($manifestFile, $rootFolder);
        $findings = $this->conformity($moduleDirectory);
        ModuleManifest::assertCompatible($manifest, trim((string) file_get_contents(dirname(__DIR__, 2) . '/VERSION')));
        $schemaDirectory = $moduleDirectory . '/database';
        if (is_dir($schemaDirectory) && $manifest['schema_format'] !== 'desc-csv') {
            throw new RuntimeException('modules_schema_format_required');
        }
        if ($manifest['schema_format'] === 'desc-csv' && !is_dir($schemaDirectory)) {
            throw new RuntimeException('modules_schema_missing_directory');
        }

        return $this->database->transaction(function (PDO $unused) use ($schemaDirectory, $manifest, $findings): array {
            $tables = (new ModuleSchemaInstaller($this->database))->install(
                (string) $manifest['prefix'],
                $schemaDirectory
            );
            (new ModuleSchemaInstaller($this->database))->registerOwned(
                (string) $manifest['prefix'],
                ModuleManifest::ownedTables($manifest)
            );
            $existing = $this->modules->findByPrefix((string) $manifest['prefix']);
            if ($existing !== null) { $manifest['enabled'] = (bool) $existing['enabled']; }
            // 1.6.4 : un module neuf dont l'adresse est déjà prise reste désactivé.
            elseif ($manifest['enabled'] && $this->modules->addressOccupant((string) $manifest['prefix']) !== null) { $manifest['enabled'] = false; }
            $this->modules->upsert($manifest);
            // The module is back: its data is no longer "retained", it is simply in use again.
            (new RetiredModules($this->root ?? dirname(__DIR__, 2)))->forget((string) $manifest['prefix']);
            return ['module' => $manifest, 'tables' => $tables, 'warnings' => $findings];
        });
    }

    /**
     * Refuses a module that breaks the extension contract before anything is written.
     *
     * @return list<array{level:string,code:string,file:string,detail:string}> Warnings only.
     */
    public function conformity(string $moduleDirectory): array
    {
        $root = $this->root ?? dirname(__DIR__, 2);
        $settingsOwners = (new ModuleLifecycle($this->database, $this->modules, $root))->settingsOwners();
        $findings = (new ModuleConformity($this->tableOwners(), false, dirname(__DIR__, 2), $settingsOwners))->check($moduleDirectory);
        if (ModuleConformity::hasRefusal($findings)) {
            throw new ModuleConformityError($findings);
        }
        return $findings;
    }

    /** @return array<string, string> Table => owning module prefix, from the ownership registry. */
    private function tableOwners(): array
    {
        $pdo = $this->database->connection();
        $exists = $pdo->query("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'module_schema_tables'")->fetchColumn();
        if ($exists === false) {
            return [];
        }
        return $pdo->query('SELECT table_name, module_prefix FROM module_schema_tables')->fetchAll(PDO::FETCH_KEY_PAIR);
    }
}
