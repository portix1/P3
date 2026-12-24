<?php
declare(strict_types=1);

namespace Portix\Module;

use PDO;

/**
 * Charge les objets qu'un module activé apporte à une autre fonction (zone d'accueil, recherche).
 * Le desc.xml nomme un fichier PHP qui renvoie l'objet. Un module défaillant est journalisé et ignoré :
 * il ne doit jamais casser la page qui l'accueille.
 */
final class ModuleContributions
{
    /**
     * @param list<array<string, mixed>> $modules lignes de la table modules (prefix, path, enabled)
     * @param array<string, string> $lang textes du moteur, complétés par ceux du module
     * @return array<string, object> préfixe => objet
     */
    public static function load(string $root, array $modules, PDO $pdo, string $language, array $lang, string $manifestKey, string $contract): array
    {
        $contributions = [];
        foreach ($modules as $module) {
            if (empty($module['enabled'])) {
                continue;
            }
            $path = basename((string) ($module['path'] ?? ''));
            $directory = rtrim($root, '/\\') . '/var/modules/' . $path;
            try {
                if ($path === '' || !is_file($directory . '/desc.xml')) {
                    continue;
                }
                $manifest = ModuleManifest::fromXml($directory . '/desc.xml', $path);
                $file = (string) ($manifest[$manifestKey] ?? '');
                if ($file === '' || !is_file($directory . '/' . $file) || is_link($directory . '/' . $file)) {
                    continue;
                }
                $object = (static function (string $__file, string $__directory, string $__language, string $__default, array $__lang, PDO $pdo): mixed {
                    $_LANG = $__lang;
                    foreach ([basename($__language), basename($__default)] as $__code) {
                        $__langFile = $__directory . '/lang/' . $__code . '.php';
                        if ($__code !== '' && is_file($__langFile) && !is_link($__langFile)) {
                            include $__langFile;
                            break;
                        }
                    }
                    $translator = new \Portix\Support\Translator($_LANG);
                    $moduleDirectory = $__directory;
                    return include $__file;
                })($directory . '/' . $file, $directory, $language, (string) $manifest['default_language'], $lang, $pdo);
                if ($object instanceof $contract) {
                    $contributions[strtolower((string) $manifest['prefix'])] = $object;
                }
            } catch (\Throwable $error) {
                error_log($contract . ' ' . $path . ' : ' . $error->getMessage());
            }
        }
        return $contributions;
    }
}
