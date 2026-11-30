<?php
declare(strict_types=1);

namespace Portix\Module;

use RuntimeException;

/**
 * Memory of uninstalled modules whose data was kept (extension contract 1.1).
 *
 * Uninstalling removes the module files, and with them its desc.xml. What the engine still needs in
 * order to offer "Supprimer les données" later (display name, settings files) is recorded here, in
 * var/sys/retired_modules.json. The entry disappears when the module is installed again or its
 * data is deleted.
 */
final class RetiredModules
{
    private const FILE = 'retired_modules';

    public function __construct(private readonly string $root)
    {
        if (!class_exists(\PortixSettings::class, false)) {
            require_once dirname(__DIR__, 2) . '/includes/class/settings.class.php';
        }
    }

    /** @return array<string, array{name:string,version:string,settings:list<string>}> */
    public function all(): array
    {
        try {
            $stored = \PortixSettings::read(self::FILE, [], $this->root);
        } catch (RuntimeException) {
            return [];
        }
        $retired = [];
        foreach ($stored as $prefix => $entry) {
            if (!is_string($prefix) || preg_match('/^[A-Za-z0-9_]+$/', $prefix) !== 1 || !is_array($entry)) {
                continue;
            }
            $retired[$prefix] = [
                'name' => (string) ($entry['name'] ?? $prefix),
                'version' => (string) ($entry['version'] ?? ''),
                'settings' => array_values(array_filter(
                    (array) ($entry['settings'] ?? []),
                    static fn (mixed $name): bool => is_string($name) && preg_match('/^[a-z][a-z0-9_-]{0,63}$/D', $name) === 1
                )),
            ];
        }
        return $retired;
    }

    /** @param list<string> $settings */
    public function remember(string $prefix, string $name, string $version, array $settings): void
    {
        $all = $this->all();
        $all[$prefix] = ['name' => $name, 'version' => $version, 'settings' => array_values($settings)];
        \PortixSettings::write(self::FILE, $all, $this->root);
    }

    public function forget(string $prefix): void
    {
        $all = $this->all();
        if (!isset($all[$prefix])) {
            return;
        }
        unset($all[$prefix]);
        \PortixSettings::write(self::FILE, $all, $this->root);
    }
}
