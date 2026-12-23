<?php
declare(strict_types=1);

namespace Portix\Module;

/**
 * 1.5.9 : ce que fait une fonction, et ce qui disparaît du site si on la désactive.
 *
 * Clés facultatives function_name_<préfixe>, function_about_<préfixe> et function_off_<préfixe> : dans
 * var/lang pour les modules livrés, dans les fichiers de langue du module pour les autres.
 */
final class FunctionDescription
{
    /**
     * @param array<string, mixed> $module ligne de la table modules
     * @param array<string, string> $texts textes du moteur dans la langue du site
     * @return array{name:string,about:string,off:string,settings_url:string}
     */
    public static function of(string $root, array $module, string $language, array $texts): array
    {
        $prefix = strtolower((string) ($module['prefix'] ?? ''));
        $path = basename((string) ($module['path'] ?? ''));
        $directory = $root . '/var/modules/' . $path;
        $manifest = null;
        try {
            if (is_file($directory . '/desc.xml')) {
                $manifest = ModuleManifest::fromXml($directory . '/desc.xml', $path);
            }
        } catch (\Throwable) {
        }
        $all = $texts + self::moduleTexts($directory, basename($language), (string) ($manifest['default_language'] ?? 'fr'));
        $text = static fn (string $key): string => is_string($all[$key] ?? null) ? $all[$key] : '';

        $url = '';
        if (!empty($module['enabled'])) {
            $url = (string) ($manifest['settings_panels'][0]['page'] ?? '');
            if ($url === '') {
                foreach ((array) ($manifest['admin_navigation'] ?? []) as $item) {
                    if (($item['area'] ?? '') === 'configuration') {
                        $url = 'Admin-' . $manifest['prefix'] . (($item['action'] ?? '') !== '' ? '-' . $item['action'] : '') . '.html';
                        break;
                    }
                }
            }
        }
        $name = $text('function_name_' . $prefix);

        return [
            'name' => $name !== '' ? $name : (string) ($module['name'] ?? $prefix),
            'about' => $text('function_about_' . $prefix),
            'off' => ModuleManifest::isAlwaysEnabled($prefix) ? '' : $text('function_off_' . $prefix),
            'settings_url' => preg_match('/^Admin-[A-Za-z0-9_-]+\.html$/D', $url) === 1 ? $url : '',
        ];
    }

    /** @return array<string, mixed> */
    private static function moduleTexts(string $directory, string $language, string $fallback): array
    {
        foreach ([$language, basename($fallback)] as $code) {
            $file = $directory . '/lang/' . $code . '.php';
            if (!is_file($file)) {
                continue;
            }
            return (static function (string $languageFile): array {
                $_LANG = [];
                include $languageFile;
                return is_array($_LANG) ? $_LANG : [];
            })($file);
        }
        return [];
    }
}
