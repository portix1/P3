<?php
declare(strict_types=1);

namespace Portix\Maintenance;

use RuntimeException;

/** What the screens ask: which installed modules and themes have a newer compatible version. */
final class ExtensionUpdates
{
    private static ?ExtensionCatalogue $source = null;

    /** Tests only: replaces the catalogue reader, so that no test depends on the network. */
    public static function useSource(?ExtensionCatalogue $source): void
    {
        self::$source = $source;
    }

    private static function source(?string $root = null): ExtensionCatalogue
    {
        return self::$source ?? new ExtensionCatalogue($root ?? dirname(__DIR__, 2));
    }

    public static function catalogue(string $root, bool $force = false): array
    {
        return self::source($root)->read($force);
    }

    /**
     * Asked by the dashboard before it says anything: the list and the P3 version are asked again when
     * the answer kept is older than a quarter of an hour, or at once ($signedIn) after a sign-in.
     * A failure is kept with the answer and retried later: it never stops the page.
     */
    public static function refresh(string $root, bool $signedIn): void
    {
        self::source($root)->read($signedIn, ExtensionCatalogue::DASHBOARD);
        self::source($root)->coreVersion($signedIn, ExtensionCatalogue::DASHBOARD);
    }

    /** True only for a list verified recently enough to say "up to date". */
    public static function catalogueKnown(string $root): bool
    {
        return self::catalogue($root)['fresh'];
    }

    /** Empty means a successfully verified catalogue, not a missing update. */
    public static function catalogueError(string $root): string
    {
        return self::catalogue($root)['error'];
    }

    /** @return array<string, array<string, array<string, mixed>>> updates[kind][id] */
    public static function dashboard(string $root, array $modules, array $themes): array
    {
        $read = self::catalogue($root);
        if (!$read['fresh']) {
            return [];
        }
        $updates = [];
        foreach (self::available($read['catalogue']['packages'], self::installed($root, $modules, $themes), self::engineVersion($root)) as $update) {
            $updates[$update['kind']][$update['id']] = $update;
        }
        return $updates;
    }

    /** @return array{module:array<string, array<string, mixed>>,theme:array<string, array<string, mixed>>} */
    public static function installed(string $root, array $modules, array $themes): array
    {
        $installed = ['module' => [], 'theme' => array_column($themes, null, 'id')];
        foreach ($modules as $module) {
            $path = basename((string) $module['path']);
            if (!preg_match('/\A[A-Za-z0-9][A-Za-z0-9_.-]{0,62}\z/', $path)) {
                continue;
            }
            $directory = $root . '/var/modules/' . $path;
            if (is_link($directory) || is_file($directory . '/AUTH') || !is_readable($directory . '/desc.xml')) {
                continue;
            }
            try {
                $manifest = \Portix\Module\ModuleManifest::fromXml($directory . '/desc.xml', $path);
                $installed['module'][$manifest['prefix']] = $manifest;
            } catch (RuntimeException) {
                continue;
            }
        }
        return $installed;
    }

    /**
     * The best version this site can run. A newer one that needs another P3 is named in "needs_p3"
     * and never offered as a button.
     *
     * @param list<array<string, mixed>> $packages
     * @return list<array<string, mixed>>
     */
    public static function available(array $packages, array $installed, string $engine): array
    {
        $best = [];
        $blocked = [];
        foreach ($packages as $package) {
            $kind = $package['kind'];
            $id = $package['id'];
            $local = $installed[$kind][$id] ?? null;
            if ($local === null || (string) $local['version'] === ''
                || !version_compare($package['version'], (string) $local['version'], '>')
                || version_compare(PHP_VERSION, $package['php_min'], '<')
                || (isset($package['p3_max']) && version_compare($engine, $package['p3_max'], '>'))) {
                // Never offered: this site cannot run it, and no engine update would change that.
                continue;
            }
            if (version_compare($engine, $package['p3_min'], '<')) {
                if (!isset($blocked[$kind][$id]) || version_compare($package['version'], $blocked[$kind][$id]['version'], '>')) {
                    $blocked[$kind][$id] = $package;
                }
                continue;
            }
            if (!isset($best[$kind][$id]) || version_compare($package['version'], $best[$kind][$id]['version'], '>')) {
                $best[$kind][$id] = $package;
            }
        }
        $updates = [];
        foreach (['module', 'theme'] as $kind) {
            foreach (($best[$kind] ?? []) + ($blocked[$kind] ?? []) as $id => $package) {
                $offered = isset($best[$kind][$id]);
                $newer = $blocked[$kind][$id] ?? null;
                $updates[] = [
                    'kind' => $kind,
                    'id' => (string) $id,
                    'name' => (string) $installed[$kind][$id]['name'],
                    'installed' => (string) $installed[$kind][$id]['version'],
                    'version' => $package['version'],
                    'sha256' => $package['sha256'],
                    'notes' => (string) ($package['notes'] ?? ''),
                    'url' => $offered ? ExtensionCatalogue::url($package) : '',
                    'needs_p3' => !$offered ? $package['p3_min']
                        : ($newer !== null && version_compare($newer['version'], $package['version'], '>') ? $newer['p3_min'] : ''),
                    'blocked' => !$offered,
                ];
            }
        }
        return $updates;
    }

    public static function runs(array $package, string $engine): bool
    {
        return version_compare(PHP_VERSION, $package['php_min'], '>=') && version_compare($engine, $package['p3_min'], '>=')
            && (!isset($package['p3_max']) || version_compare($engine, $package['p3_max'], '<='));
    }

    /**
     * Official modules and themes this site does not have, in their newest version that runs here.
     *
     * @param list<string> $modulePrefixes every module the site knows, enabled or not
     * @param list<string> $themeIds
     * @return list<array<string, mixed>>
     */
    public static function offers(array $packages, array $modulePrefixes, array $themeIds, string $engine): array
    {
        $best = [];
        foreach ($packages as $package) {
            $owned = $package['kind'] === 'module' ? $modulePrefixes : $themeIds;
            $key = $package['kind'] . ':' . $package['id'];
            if (!in_array($package['id'], $owned, true) && self::runs($package, $engine)
                && (!isset($best[$key]) || version_compare($package['version'], $best[$key]['version'], '>'))) {
                $best[$key] = $package;
            }
        }
        ksort($best);
        return array_values($best);
    }

    /**
     * Installed modules and themes that declare they stop before the engine version about to be installed.
     * Without a declaration, nothing is claimed.
     *
     * @return list<string> names
     */
    public static function notReadyFor(string $target, array $installed, array $packages): array
    {
        $names = [];
        foreach ($installed['theme'] as $theme) {
            if (($theme['p3_max'] ?? null) !== null && $theme['p3_max'] !== '' && version_compare($target, $theme['p3_max'], '>')) {
                $names[] = (string) $theme['name'];
            }
        }
        foreach ($packages as $package) {
            $local = $installed[$package['kind']][$package['id']] ?? null;
            if ($local !== null && (string) $local['version'] === $package['version'] && isset($package['p3_max'])
                && version_compare($target, $package['p3_max'], '>')) {
                $names[] = (string) $local['name'];
            }
        }
        return array_values(array_unique($names));
    }

    public static function core(string $installed, ?string $root = null): string
    {
        $latest = self::source($root)->coreVersion();
        return $latest['fresh'] && version_compare($latest['version'], $installed, '>') ? $latest['version'] : '';
    }

    public static function coreCheckFailed(?string $root = null): bool
    {
        return !self::source($root)->coreVersion()['fresh'];
    }

    /**
     * An archive carrying a catalogue name must be the catalogue's exact bytes. Any other one remains
     * a manual import and is never represented as verified.
     */
    public static function verifyUploadedArchive(string $kind, string $filename, string $archive, ?string $root = null): bool
    {
        if (!in_array($kind, ['module', 'theme'], true) || !is_file($archive)) {
            throw new RuntimeException('Invalid extension archive');
        }
        // An older verified copy is still good enough to recognise an archive it names.
        $catalogue = self::catalogue($root ?? dirname(__DIR__, 2))['catalogue'];
        foreach ($catalogue['packages'] ?? [] as $package) {
            if ($package['file'] !== $filename) {
                continue;
            }
            if ($package['kind'] !== $kind) {
                throw new RuntimeException('extension_updates_package_type_mismatch');
            }
            $actual = hash_file('sha256', $archive);
            if (!is_string($actual) || !hash_equals($package['sha256'], $actual)) {
                throw new RuntimeException('extension_updates_checksum_failed');
            }
            return true;
        }
        return false;
    }

    private static function engineVersion(string $root): string
    {
        return trim((string) file_get_contents($root . '/VERSION'));
    }
}
