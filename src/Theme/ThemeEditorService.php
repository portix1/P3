<?php
declare(strict_types=1);

namespace Portix\Theme;

use PDO;
use RuntimeException;

/** 1.7.0 : les gestes de l'éditeur de thème (brouillon, publication, retour arrière). */
final class ThemeEditorService
{
    /** Contraste minimal pour publier ; sous 4,5 l'éditeur alerte sans bloquer. */
    public const MINIMUM_CONTRAST = 3.0;

    private readonly ThemeVersionRepository $versions;

    public function __construct(private readonly string $root, PDO $pdo)
    {
        $this->versions = new ThemeVersionRepository($pdo);
    }

    public function schema(string $theme): array
    {
        return ThemeEditorSchema::forTheme($this->root, $theme) ?? throw new RuntimeException('theme_editor_unavailable');
    }

    public function versions(): ThemeVersionRepository { return $this->versions; }

    /** Lit un envoi « {nom: valeur} » en JSON. */
    public static function decode(mixed $json): array
    {
        $value = is_string($json) && strlen($json) <= 65536 ? json_decode($json, true, 4) : null;
        if (!is_array($value) || ($value !== [] && array_is_list($value))) {
            throw new RuntimeException('theme_editor_invalid');
        }
        return $value;
    }

    /** @param list<string> $keep noms dont l'administrateur garde sa valeur malgré un changement du thème */
    public function saveDraft(string $theme, array $settings, array $texts, string $account, ?string $expected = null, array $keep = []): string
    {
        [$schema, $settings, $texts, $originals] = $this->prepare($theme, $settings, $texts, $keep);
        return $this->versions->saveDraft($theme, $settings, $texts, $originals, $schema['version'], $account, $expected);
    }

    /** Met ces différences en ligne. Refuse un texte illisible. */
    public function publish(string $theme, array $settings, array $texts, string $account, bool $checkContrast = true): void
    {
        [$schema, $settings, $texts, $originals] = $this->prepare($theme, $settings, $texts, []);
        if ($checkContrast && self::unreadable($schema, $settings) !== []) {
            throw new RuntimeException('theme_editor_contrast');
        }
        $this->versions->publish($theme, $settings, $texts, $originals, $schema['version'], $account);
        // Le brouillon identique à ce qui vient d'être publié n'a plus de raison d'être.
        $draft = $this->versions->draft($theme);
        if ($draft !== null && $draft['settings'] == $settings && $draft['texts'] == $texts) {
            $this->versions->discardDraft($theme);
        }
    }

    public function revertPrevious(string $theme, string $account): void
    {
        $previous = $this->versions->archived($theme)[0] ?? throw new RuntimeException('theme_editor_no_previous');
        $this->publish($theme, $previous['settings'], $previous['texts'], $account, false);
        $this->versions->discardDraft($theme);
    }

    public function revertOrigin(string $theme, string $account): void
    {
        $this->publish($theme, [], [], $account, false);
        $this->versions->discardDraft($theme);
    }

    /** Paires modifiées dont le texte est illisible. @return list<array{0:string,1:string,ratio:float}> */
    public static function unreadable(array $schema, array $settings): array
    {
        $bad = [];
        foreach ($schema['contrast'] as [$front, $back]) {
            if (!isset($settings[$front]) && !isset($settings[$back])) { continue; }
            $ratio = ThemeEditorSchema::contrast($settings[$front] ?? $schema['settings'][$front]['default'], $settings[$back] ?? $schema['settings'][$back]['default']);
            if ($ratio < self::MINIMUM_CONTRAST) { $bad[] = [$front, $back, 'ratio' => $ratio]; }
        }
        return $bad;
    }

    /**
     * Textes et réglages modifiés ici alors que le thème les a changés depuis.
     *
     * @return list<array{name:string,kind:string,mine:string,theirs:string}>
     */
    public static function conflicts(array $schema, array $version): array
    {
        $conflicts = [];
        foreach (['settings' => 'setting', 'texts' => 'text'] as $group => $kind) {
            foreach ($version[$group] ?? [] as $name => $mine) {
                $default = $schema[$group][$name]['default'] ?? null;
                $original = $version['originals'][$name] ?? null;
                if ($default !== null && $original !== null && $original !== $default && $mine !== $default) {
                    $conflicts[] = ['name' => (string) $name, 'kind' => $kind, 'mine' => (string) $mine, 'theirs' => (string) $default];
                }
            }
        }
        return $conflicts;
    }

    private function prepare(string $theme, array $settings, array $texts, array $keep): array
    {
        $schema = $this->schema($theme);
        $settings = ThemeVersion::settings($schema, $settings);
        $texts = ThemeVersion::texts($schema, $texts);
        $known = ($this->versions->draft($theme)['originals'] ?? []) + ($this->versions->published($theme)['originals'] ?? []);
        $originals = [];
        foreach (['settings' => $settings, 'texts' => $texts] as $group => $values) {
            foreach (array_keys($values) as $name) {
                $default = $schema[$group][$name]['default'] ?? null;
                if ($default === null) { continue; }
                $originals[$name] = in_array($name, $keep, true) ? $default : ($known[$name] ?? $default);
            }
        }
        return [$schema, $settings, $texts, $originals];
    }
}
