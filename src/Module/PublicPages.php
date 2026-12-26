<?php
declare(strict_types=1);

namespace Portix\Module;

use PDO;
use Portix\Support\Translator;

/**
 * Pages qu'un module propose dans le sélecteur de pages (contrat d'extension 1.5, P3 1.7.4).
 *
 * Le module déclare `<PublicPages>fichier.php</PublicPages>` ; le fichier renvoie une fonction
 * `(PDO $pdo, Translator $translator): array{label:string,pages:list<array{title:string,url:string}>}`.
 * Un module en erreur est journalisé et ignoré.
 */
final class PublicPages
{
    /**
     * @param list<array<string,mixed>> $modules
     * @return list<array{label:string,items:list<array{label:string,url:string}>}>
     */
    public static function groups(string $root, array $modules, PDO $pdo, string $language): array
    {
        $groups = [];
        foreach ($modules as $module) {
            $path = basename((string) ($module['path'] ?? ''));
            $directory = rtrim($root, '/\\') . '/var/modules/' . $path;
            if (empty($module['enabled']) || $path === '' || !is_file($directory . '/desc.xml')) {
                continue;
            }
            try {
                $manifest = ModuleManifest::fromXml($directory . '/desc.xml', $path);
                $file = (string) $manifest['public_pages'];
                if ($file === '' || !is_file($directory . '/' . $file) || is_link($directory . '/' . $file)) {
                    continue;
                }
                $_LANG = [];
                foreach ([basename($language), basename((string) $manifest['default_language'])] as $code) {
                    if ($code !== '' && is_file($directory . '/lang/' . $code . '.php')) {
                        include $directory . '/lang/' . $code . '.php';
                        break;
                    }
                }
                $contribution = (include $directory . '/' . $file)($pdo, new Translator($_LANG));
                $items = [];
                foreach ((array) ($contribution['pages'] ?? []) as $page) {
                    $url = (string) ($page['url'] ?? '');
                    if (preg_match('/^[A-Za-z0-9._-]+\.html$/D', $url) === 1) {
                        $items[] = ['label' => (string) ($page['title'] ?? $url), 'url' => $url];
                    }
                }
                if ($items !== []) {
                    $groups[] = ['label' => (string) ($contribution['label'] ?? $manifest['name']), 'items' => $items];
                }
            } catch (\Throwable $error) {
                error_log('PublicPages ' . $path . ' : ' . $error->getMessage());
            }
        }
        return $groups;
    }
}
