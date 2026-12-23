<?php
declare(strict_types=1);

namespace Portix\Maintenance;

use Portix\Configuration\PendingTasks;
use Portix\Repository\ModuleRepository;
use Portix\Support\Translator;
use Portix\Theme\ThemeCatalog;
use RuntimeException;

/**
 * Turns a click on "Update", "Install" or "Update all" into pending tasks: one per module or theme, so that
 * each runs in its own request on a shared hosting. Nothing is downloaded before the administrator validates.
 */
final class CatalogueTasks
{
    /**
     * Descriptions come from the verified list and the installed files, never from the posted form.
     *
     * @param array<string, mixed> $post
     * @return list<string> descriptions of the tasks now waiting
     */
    public static function queue(
        PendingTasks $store,
        string $account,
        string $route,
        string $url,
        string $action,
        Translator $translator,
        string $root,
        ModuleRepository $modules,
        array $post
    ): array {
        $read = ExtensionUpdates::catalogue($root);
        if (!$read['fresh']) {
            throw new RuntimeException($read['error'] !== '' ? $read['error'] : 'extension_updates_failed');
        }
        $engine = trim((string) file_get_contents($root . '/VERSION'));
        $installed = ExtensionUpdates::installed($root, $modules->allOrdered(), (new ThemeCatalog($root, $engine))->all(verifyFiles: false));
        $wanted = [];
        if (isset($post['catalogue_update_all'])) {
            foreach (ExtensionUpdates::available($read['catalogue']['packages'], $installed, $engine) as $update) {
                if (!$update['blocked']) {
                    $wanted[] = [$update['kind'], $update['id'], $update['version'], $update['sha256']];
                }
            }
        } else {
            $wanted[] = array_map(
                static fn (string $key): string => is_string($post[$key] ?? null) ? $post[$key] : '',
                ['kind', 'id', 'version', 'sha256']
            );
        }
        $descriptions = [];
        foreach ($wanted as [$kind, $id, $version, $sha256]) {
            $package = null;
            foreach ($read['catalogue']['packages'] as $candidate) {
                if ($candidate['kind'] === $kind && $candidate['id'] === $id && $candidate['version'] === $version
                    && $candidate['sha256'] === $sha256 && ExtensionUpdates::runs($candidate, $engine)) {
                    $package = $candidate;
                }
            }
            if ($package === null) {
                throw new RuntimeException('catalogue_package_gone');
            }
            $local = $installed[$kind][$id] ?? null;
            $description = $local === null
                ? sprintf($translator->text('tasks_d_catalogue_install'), $package['name'], $version)
                : sprintf($translator->text('tasks_d_catalogue_update'), (string) $local['name'], (string) $local['version'], $version);
            // A second click replaces the pending task for the same module or theme.
            $store->removeForRouteWhere($account, $route, static fn (array $fields): bool =>
                ($fields['catalogue_install'] ?? '') === '1' && ($fields['kind'] ?? '') === $kind && ($fields['id'] ?? '') === $id);
            $store->capture($account, $route, $url, $action, $description,
                ['catalogue_install' => '1', 'kind' => $kind, 'id' => $id, 'version' => $version, 'sha256' => $sha256], []);
            $descriptions[] = $description;
        }
        return $descriptions;
    }
}
