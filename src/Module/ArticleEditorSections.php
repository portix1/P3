<?php
declare(strict_types=1);

namespace Portix\Module;

use PDO;

/**
 * Charge les sections d'éditeur d'article déclarées par les modules activés
 * (`<ArticleEditorSection>` du desc.xml). Un module défaillant est journalisé et ignoré :
 * il ne doit jamais empêcher d'écrire un article.
 */
final class ArticleEditorSections
{
    /**
     * @param list<array<string, mixed>> $modules lignes de la table modules (prefix, path, enabled)
     * @param array<string, string> $lang textes du moteur, complétés par ceux du module
     * @return list<ArticleEditorSection>
     */
    public static function load(string $root, array $modules, PDO $pdo, string $language, array $lang = []): array
    {
        $sections = [];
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
                $file = (string) ($manifest['article_editor_section'] ?? '');
                if ($file === '' || !is_file($directory . '/' . $file) || is_link($directory . '/' . $file)) {
                    continue;
                }
                $section = (static function (string $__file, string $__directory, string $__language, string $__default, array $__lang, PDO $pdo): mixed {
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
                if ($section instanceof ArticleEditorSection) {
                    $sections[] = $section;
                }
            } catch (\Throwable $error) {
                error_log('ArticleEditorSection ' . $path . ' : ' . $error->getMessage());
            }
        }
        return $sections;
    }

    /**
     * Sections des modules activés qui gardent des données à mettre à la corbeille avec l'article.
     *
     * @param list<array<string, mixed>> $modules
     * @param array<string, string> $lang
     * @return list<ArticleTrashParticipant>
     */
    public static function trashParticipants(string $root, array $modules, PDO $pdo, string $language = 'fr', array $lang = []): array
    {
        return array_values(array_filter(
            self::load($root, $modules, $pdo, $language, $lang),
            static fn (ArticleEditorSection $s): bool => $s instanceof ArticleTrashParticipant
        ));
    }
}
