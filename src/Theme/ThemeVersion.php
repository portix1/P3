<?php
declare(strict_types=1);

namespace Portix\Theme;

use PDO;

/**
 * 1.7.0 : ce que l'affichage public reçoit d'un thème réglable. Sans différence enregistrée, la page
 * reste celle du thème, à l'octet près pour la feuille de style : rien n'est ajouté.
 * Toutes les valeurs sont revérifiées à la lecture ; une valeur inconnue ou invalide est ignorée.
 */
final class ThemeVersion
{
    /**
     * @param array<string,mixed> $schema
     * @param array<string,string> $settings
     * @param array<string,string> $texts
     */
    private function __construct(
        private readonly string $root,
        public readonly array $schema,
        public readonly array $settings,
        public readonly array $texts,
    ) {
    }

    /** null : le thème n'est pas réglable. Une base illisible donne le thème d'origine. */
    public static function load(string $root, string $theme, ?PDO $pdo, bool $draft = false): ?self
    {
        $schema = ThemeEditorSchema::forTheme($root, $theme);
        if ($schema === null) { return null; }
        $row = null;
        if ($pdo !== null) {
            try {
                $repository = new ThemeVersionRepository($pdo);
                $row = ($draft ? $repository->draft($theme) : null) ?? $repository->published($theme);
            } catch (\Throwable $error) {
                error_log('Version de thème illisible : ' . $error->getMessage());
            }
        }
        return self::of($root, $schema, $row['settings'] ?? [], $row['texts'] ?? []);
    }

    public static function of(string $root, array $schema, array $settings, array $texts): self
    {
        return new self($root, $schema, self::settings($schema, $settings), self::texts($schema, $texts));
    }

    /** Différences acceptables avec le thème : valeurs valides et différentes de l'origine. */
    public static function settings(array $schema, array $values): array
    {
        $clean = [];
        foreach ($schema['settings'] as $key => $setting) {
            if (!array_key_exists($key, $values)) { continue; }
            $value = ThemeEditorSchema::value($setting, $values[$key]);
            if ($value !== null && $value !== $setting['default']) { $clean[$key] = $value; }
        }
        return $clean;
    }

    public static function texts(array $schema, array $values): array
    {
        $clean = [];
        foreach ($schema['texts'] as $key => $declared) {
            if (!array_key_exists($key, $values)) { continue; }
            $value = ThemeEditorSchema::text($values[$key], $declared['max']);
            if ($value === null || $value === $declared['default'] || ($value === '' && !$declared['optional'])) { continue; }
            $clean[$key] = $value;
        }
        foreach (ThemeEditorSchema::P3_TEXTS as $key => $max) {
            $value = array_key_exists($key, $values) ? ThemeEditorSchema::text($values[$key], $max) : null;
            if ($value !== null && $value !== '') { $clean[$key] = $value; }
        }
        return $clean;
    }

    /** Valeurs des gabarits : chaque texte déclaré, d'origine ou modifié. @return array<string,string> */
    public function templateValues(): array
    {
        $values = [];
        foreach ($this->schema['texts'] as $key => $declared) {
            $values['theme_text_' . str_replace('-', '_', $key)] = $this->texts[$key] ?? $declared['default'];
        }
        return $values;
    }

    /** Textes de P3 remplacés. @return array<string,string> */
    public function p3Texts(): array
    {
        return array_intersect_key($this->texts, ThemeEditorSchema::P3_TEXTS);
    }

    /** @return array<string,string> variables CSS (nom complet => valeur) */
    public function variables(string $basePath): array
    {
        $variables = [];
        foreach ($this->settings as $key => $value) {
            $setting = $this->schema['settings'][$key];
            if ($setting['type'] === 'color') { $variables['--p3-' . $key] = $value; }
            if ($setting['type'] === 'range') { $variables['--p3-' . $key] = $value . $setting['unit']; }
            if ($setting['type'] === 'font') {
                [$family, $kind] = ThemeEditorSchema::FONTS[$value];
                $variables['--p3-' . $key] = '"' . $family . '",' . ($kind === 'serif' ? 'Georgia,serif' : 'system-ui,sans-serif');
            }
            if ($setting['type'] === 'image' && ($url = $this->imageUrl($basePath, $value, 1600)) !== '') {
                $variables['--p3-' . $key] = $url;
            }
        }
        return $variables;
    }

    /** @return array<string,string> attributs du body (nom complet => valeur) */
    public function attributes(): array
    {
        $attributes = [];
        foreach ($this->settings as $key => $value) {
            $type = $this->schema['settings'][$key]['type'];
            if ($type === 'choice' || $type === 'toggle') { $attributes['data-p3-' . $key] = $value; }
            if ($type === 'image' && $value !== '') { $attributes['data-p3-' . $key] = 'custom'; }
        }
        return $attributes;
    }

    /** Ajoute les réglages à une page rendue, sans toucher aux fichiers du thème. */
    public function apply(string $html, string $basePath): string
    {
        $head = '';
        foreach ($this->settings as $key => $value) {
            if ($this->schema['settings'][$key]['type'] === 'font' && is_file($this->root . '/var/editor/fonts/' . $value . '.css')) {
                $link = '<link rel="stylesheet" href="var/editor/fonts/' . $value . '.css">';
                if (!str_contains($head, $link)) { $head .= $link . "\n"; }
            }
        }
        $variables = $this->variables($basePath);
        if ($variables !== []) {
            $rules = '';
            foreach ($variables as $name => $value) { $rules .= $name . ':' . $value . ';'; }
            $phone = '';
            foreach ($this->settings as $key => $value) {
                if ($this->schema['settings'][$key]['type'] === 'image' && ($url = $this->imageUrl($basePath, $value, 800)) !== '') {
                    $phone .= '--p3-' . $key . ':' . $url . ';';
                }
            }
            $head .= '<style id="p3-theme-version">:root{' . $rules . '}' . ($phone !== '' ? '@media(max-width:640px){:root{' . $phone . '}}' : '') . '</style>' . "\n";
        }
        if ($head !== '' && ($position = stripos($html, '</head>')) !== false) {
            $html = substr($html, 0, $position) . $head . substr($html, $position);
        }
        $attributes = '';
        foreach ($this->attributes() as $name => $value) {
            $attributes .= ' ' . $name . '="' . htmlspecialchars($value, ENT_QUOTES, 'UTF-8') . '"';
        }
        if ($attributes !== '') { $html = (string) preg_replace('~<body\b~i', '<body' . $attributes, $html, 1); }
        return $html;
    }

    /** url("…") d'une image de la médiathèque, réduite à la largeur demandée quand c'est possible. */
    private function imageUrl(string $basePath, string $path, int $width): string
    {
        if ($path === '') { return ''; }
        $file = $this->root . '/' . $path;
        $base = realpath($this->root . '/var/uploads/images');
        $real = realpath($file);
        if ($base === false || $real === false || !str_starts_with($real, $base . DIRECTORY_SEPARATOR) || !is_file($real)) { return ''; }
        $path = $this->derivative($path, $real, $width);
        return 'url("' . rtrim($basePath, '/') . '/' . $path . '")';
    }

    private function derivative(string $path, string $file, int $width): string
    {
        $info = @getimagesize($file);
        if (!$info || $info[0] <= $width || $info[0] * $info[1] > 16000000 || !function_exists('imagewebp')) { return $path; }
        $digest = hash_file('sha256', $file);
        $directory = $this->root . '/var/uploads/images/responsive';
        if (!is_string($digest) || is_link($directory) || (!is_dir($directory) && !@mkdir($directory, 0755, true) && !is_dir($directory))) { return $path; }
        $name = substr(hash('sha256', 'p3-theme-version:' . $digest . ':' . $width), 0, 32) . '.webp';
        $target = $directory . '/' . $name;
        if (!is_file($target)) {
            $source = @imagecreatefromstring((string) file_get_contents($file));
            if ($source === false) { return $path; }
            $height = max(1, (int) round($info[1] * $width / $info[0]));
            $small = imagecreatetruecolor($width, $height);
            imagealphablending($small, false);
            imagesavealpha($small, true);
            imagecopyresampled($small, $source, 0, 0, 0, 0, $width, $height, $info[0], $info[1]);
            $temporary = $target . '.' . bin2hex(random_bytes(6)) . '.tmp';
            if (!@imagewebp($small, $temporary, 80) || !@rename($temporary, $target)) { @unlink($temporary); return $path; }
            @chmod($target, 0644);
        }
        return 'var/uploads/images/responsive/' . $name;
    }
}
