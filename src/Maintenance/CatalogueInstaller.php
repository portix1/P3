<?php
declare(strict_types=1);

namespace Portix\Maintenance;

use Closure;
use Portix\Infrastructure\Database;
use Portix\Module\ModulePackageManager;
use Portix\Repository\ModuleRepository;
use Portix\Theme\ThemePackageManager;
use RuntimeException;

/**
 * Installs one module or theme from the official list (P3 1.6.0). It only installs the exact package the
 * administrator validated: the list is read and verified again, and nothing else is put in its place.
 */
final class CatalogueInstaller
{
    private readonly string $root;
    private readonly Closure $download;

    public function __construct(
        private readonly Database $database,
        private readonly ModuleRepository $modules,
        string $root,
        ?Closure $download = null
    ) {
        $this->root = rtrim($root, '/\\');
        $this->download = $download ?? static function (string $url, int $maximum): string {
            $context = stream_context_create(['http' => [
                'timeout' => 30, 'follow_location' => 0, 'header' => "User-Agent: Portix-P3\r\n",
            ]]);
            $bytes = @file_get_contents($url, false, $context, 0, $maximum);
            if (!is_string($bytes)) {
                throw new RuntimeException('catalogue_download_failed');
            }
            return $bytes;
        };
    }

    /** @return array{name:string,version:string,warnings:list<array<string, string>>} */
    public function install(string $kind, string $id, string $version, string $sha256): array
    {
        $package = $this->package($kind, $id, $version, $sha256);
        $bytes = ($this->download)(ExtensionCatalogue::url($package), $package['size'] + 1);
        if (strlen($bytes) !== $package['size'] || !hash_equals($package['sha256'], hash('sha256', $bytes))) {
            throw new RuntimeException('extension_updates_checksum_failed');
        }
        $temporary = $this->root . '/tmp/catalogue-' . bin2hex(random_bytes(12)) . '.zip';
        if (!is_dir(dirname($temporary)) && !mkdir(dirname($temporary), 0775, true)) {
            throw new RuntimeException('modules_temp_failed');
        }
        if (file_put_contents($temporary, $bytes, LOCK_EX) !== strlen($bytes)) {
            @unlink($temporary);
            throw new RuntimeException('modules_temp_failed');
        }
        try {
            if ($kind === 'module') {
                $result = (new ModulePackageManager($this->database, $this->modules, $this->root))
                    ->install($temporary, ['prefix' => $id, 'version' => $version]);
                return ['name' => $package['name'], 'version' => $version, 'warnings' => $result['warnings']];
            }
            $themes = new ThemePackageManager($this->root, $this->engine());
            $plan = $themes->stage($temporary);
            if ($plan['id'] !== $id || $plan['version'] !== $version) {
                $themes->cancel($plan['token']);
                throw new RuntimeException('catalogue_package_mismatch');
            }
            if ($plan['conflicts'] !== []) {
                $themes->cancel($plan['token']);
                throw new CatalogueConflict($plan['conflicts']);
            }
            $themes->install($plan['token']);
            return ['name' => $package['name'], 'version' => $version, 'warnings' => []];
        } finally {
            @unlink($temporary);
        }
    }

    /** @return array<string, mixed> The listed package, only from a list verified recently. */
    public function package(string $kind, string $id, string $version, string $sha256): array
    {
        $read = ExtensionUpdates::catalogue($this->root);
        if (!$read['fresh']) {
            throw new RuntimeException($read['error'] !== '' ? $read['error'] : 'extension_updates_failed');
        }
        $engine = $this->engine();
        foreach ($read['catalogue']['packages'] as $package) {
            if ($package['kind'] === $kind && $package['id'] === $id && $package['version'] === $version
                && hash_equals($package['sha256'], $sha256)) {
                if (!ExtensionUpdates::runs($package, $engine)) {
                    throw new RuntimeException('catalogue_package_incompatible');
                }
                return $package;
            }
        }
        throw new RuntimeException('catalogue_package_gone');
    }

    private function engine(): string
    {
        return trim((string) file_get_contents($this->root . '/VERSION'));
    }
}
