<?php
declare(strict_types=1);

namespace Portix\Theme;

use RuntimeException;

/**
 * 1.7.0 : bloc « editor » de theme.json. Il dit ce qu'un administrateur peut régler dans ce thème.
 * Un réglage n'est qu'une variable CSS (couleur, mesure, police, image) ou un attribut du body (choix,
 * interrupteur) : le moteur n'écrit jamais de règle CSS.
 */
final class ThemeEditorSchema
{
    public const SCHEMA = 1;
    public const TYPES = ['color', 'choice', 'range', 'toggle', 'font', 'image'];
    public const UNITS = ['', 'px', '%', 'em'];
    /** Familles livrées avec le moteur dans var/editor/fonts, plus Georgia, présente partout. */
    public const FONTS = [
        'literata' => ['Literata', 'serif'],
        'fraunces' => ['Fraunces', 'serif'],
        'archivo' => ['Archivo', 'sans'],
        'oswald' => ['Oswald', 'sans'],
        'karla' => ['Karla', 'sans'],
        'work-sans' => ['Work Sans', 'sans'],
        'source-sans-3' => ['Source Sans 3', 'sans'],
        'georgia' => ['Georgia', 'serif'],
    ];
    /** Textes de P3 remplaçables : liste fermée, clés des fichiers de langue. */
    public const P3_TEXTS = [
        'ui_menu' => 40, 'ui_skip_content' => 80, 'ui_home' => 40, 'search_placeholder_short' => 60,
        'articles_byline_published' => 40, 'home_all' => 60,
    ];
    private const NAME = '/^[a-z][a-z0-9-]{0,39}$/D';

    /**
     * Contrôle le bloc et le complète. Lève une exception s'il est invalide.
     *
     * @return array{zones:list<array<string,mixed>>,settings:array<string,array<string,mixed>>,texts:array<string,array<string,mixed>>,contrast:list<array{0:string,1:string}>}
     */
    public static function normalize(mixed $block): array
    {
        $fail = static fn (string $why): RuntimeException => new RuntimeException('Bloc « editor » du thème invalide : ' . $why . '.');
        if (!is_array($block) || ($block['schema'] ?? null) !== self::SCHEMA) { throw $fail('format inconnu'); }
        $settings = [];
        $declared = $block['settings'] ?? [];
        if (!is_array($declared) || count($declared) > 200) { throw $fail('réglages'); }
        foreach ($declared as $key => $setting) {
            $key = (string) $key;
            if (preg_match(self::NAME, $key) !== 1 || !is_array($setting) || !in_array($setting['type'] ?? null, self::TYPES, true)) {
                throw $fail('réglage « ' . $key . ' »');
            }
            $type = $setting['type'];
            $clean = ['type' => $type, 'group' => (string) ($setting['group'] ?? '')];
            foreach (['label_fr', 'label_en'] as $label) {
                if (isset($setting[$label]) && is_string($setting[$label])) { $clean[$label] = mb_substr($setting[$label], 0, 80); }
            }
            if ($type === 'range') {
                foreach (['min', 'max', 'step'] as $bound) {
                    if (!is_int($setting[$bound] ?? null) && !is_float($setting[$bound] ?? null)) { throw $fail('bornes de « ' . $key . ' »'); }
                    $clean[$bound] = $setting[$bound];
                }
                $clean['unit'] = (string) ($setting['unit'] ?? '');
                if ($clean['max'] <= $clean['min'] || $clean['step'] <= 0 || !in_array($clean['unit'], self::UNITS, true)) { throw $fail('bornes de « ' . $key . ' »'); }
            }
            if ($type === 'choice') {
                $options = $setting['options'] ?? null;
                if (!is_array($options) || !array_is_list($options) || count($options) < 2 || count($options) > 20) { throw $fail('choix de « ' . $key . ' »'); }
                foreach ($options as $option) {
                    if (!is_string($option) || preg_match('/^[a-z0-9][a-z0-9-]{0,39}$/D', $option) !== 1) { throw $fail('choix de « ' . $key . ' »'); }
                }
                $clean['options'] = $options;
            }
            $default = self::defaultString($setting['default'] ?? null);
            // Une image peut n'avoir aucune valeur d'origine réglable : elle vient du thème.
            $clean['default'] = $type === 'image' ? '' : $default;
            if ($type !== 'image' && self::value($clean, $default) === null) { throw $fail('valeur d’origine de « ' . $key . ' »'); }
            $settings[$key] = $clean;
        }
        $texts = [];
        $declared = $block['texts'] ?? [];
        if (!is_array($declared) || count($declared) > 60) { throw $fail('textes'); }
        foreach ($declared as $key => $text) {
            $key = (string) $key;
            if (preg_match(self::NAME, $key) !== 1 || isset(self::P3_TEXTS[$key]) || !is_array($text) || !is_string($text['default'] ?? null)) {
                throw $fail('texte « ' . $key . ' »');
            }
            $max = $text['max'] ?? 120;
            if (!is_int($max) || $max < 1 || $max > 400 || mb_strlen($text['default']) > $max) { throw $fail('longueur de « ' . $key . ' »'); }
            $clean = ['default' => $text['default'], 'max' => $max, 'optional' => !empty($text['optional'])];
            foreach (['label_fr', 'label_en'] as $label) {
                if (isset($text[$label]) && is_string($text[$label])) { $clean[$label] = mb_substr($text[$label], 0, 80); }
            }
            $texts[$key] = $clean;
        }
        $zones = [];
        $declared = $block['zones'] ?? [];
        if (!is_array($declared) || !array_is_list($declared) || count($declared) > 60) { throw $fail('parties'); }
        foreach ($declared as $zone) {
            if (!is_array($zone) || preg_match(self::NAME, (string) ($zone['id'] ?? '')) !== 1
                || preg_match('/^[A-Za-z0-9_#. -]{1,120}(,[A-Za-z0-9_#. -]{1,120}){0,4}$/D', (string) ($zone['selector'] ?? '')) !== 1) {
                throw $fail('partie de page');
            }
            $names = static fn (mixed $list): array => is_array($list) ? array_values(array_filter($list, 'is_string')) : [];
            $zones[] = [
                'id' => (string) $zone['id'], 'selector' => (string) $zone['selector'],
                'settings' => array_values(array_intersect($names($zone['settings'] ?? []), array_keys($settings))),
                'texts' => array_values(array_intersect($names($zone['texts'] ?? []), array_merge(array_keys($texts), array_keys(self::P3_TEXTS)))),
                'content' => (string) ($zone['content'] ?? ''),
                'page' => (string) ($zone['page'] ?? ''),
                'label_fr' => (string) ($zone['label_fr'] ?? ''), 'label_en' => (string) ($zone['label_en'] ?? ''),
            ];
        }
        $contrast = [];
        foreach (is_array($block['contrast'] ?? null) ? $block['contrast'] : [] as $pair) {
            if (!is_array($pair) || count($pair) !== 2 || ($settings[(string) $pair[0]]['type'] ?? '') !== 'color'
                || ($settings[(string) $pair[1]]['type'] ?? '') !== 'color') { throw $fail('paire de contraste'); }
            $contrast[] = [(string) $pair[0], (string) $pair[1]];
        }
        return ['zones' => $zones, 'settings' => $settings, 'texts' => $texts, 'contrast' => $contrast];
    }

    private static function defaultString(mixed $value): string
    {
        if (is_bool($value)) { return $value ? '1' : '0'; }
        return is_scalar($value) ? (string) $value : '';
    }

    /** Valeur propre d'un réglage, ou null si elle n'est pas acceptable. */
    public static function value(array $setting, mixed $value): ?string
    {
        if (!is_scalar($value)) { return null; }
        $value = is_bool($value) ? ($value ? '1' : '0') : trim((string) $value);
        switch ($setting['type']) {
            case 'color':
                return preg_match('/^#[0-9a-fA-F]{6}$/D', $value) === 1 ? strtolower($value) : null;
            case 'choice':
                return in_array($value, $setting['options'], true) ? $value : null;
            case 'toggle':
                return in_array($value, ['0', '1'], true) ? $value : null;
            case 'font':
                return isset(self::FONTS[$value]) ? $value : null;
            case 'range':
                if (preg_match('/^-?[0-9]{1,6}(\.[0-9]{1,3})?$/D', $value) !== 1) { return null; }
                $number = (float) $value;
                return $number >= $setting['min'] && $number <= $setting['max'] ? $value : null;
            case 'image':
                return $value === '' || (preg_match('~^var/uploads/images/[A-Za-z0-9_-]+(?:/[A-Za-z0-9_-]+)*\.(?:webp|png|jpe?g)$~D', $value) === 1
                    && strlen($value) <= 200) ? $value : null;
        }
        return null;
    }

    /** Texte sur une ligne, sans caractère de contrôle, coupé à la longueur permise. */
    public static function text(mixed $value, int $max): ?string
    {
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) { return null; }
        $value = trim((string) preg_replace('/[\x00-\x1F\x7F\x{2028}\x{2029}\s]+/u', ' ', $value));
        return mb_substr($value, 0, $max);
    }

    /** Bloc « editor » d'un thème installé, ou null (pas déclaré, illisible ou invalide). */
    public static function forTheme(string $root, string $theme): ?array
    {
        if (preg_match('/^[a-z0-9][a-z0-9-]{0,62}$/D', $theme) !== 1) { return null; }
        $file = $root . '/var/templates/' . $theme . '/theme.json';
        if (!is_file($file) || is_link($file) || filesize($file) > 131072) { return null; }
        $data = json_decode((string) file_get_contents($file), true, 32);
        if (!is_array($data) || !isset($data['editor'])) { return null; }
        try {
            return self::normalize($data['editor']) + ['version' => (string) ($data['version'] ?? '')];
        } catch (RuntimeException) {
            return null;
        }
    }

    /** Rapport de contraste WCAG entre deux couleurs « #rrggbb ». */
    public static function contrast(string $a, string $b): float
    {
        $luminance = static function (string $hex): float {
            $channels = [];
            foreach ([1, 3, 5] as $offset) {
                $c = hexdec(substr($hex, $offset, 2)) / 255;
                $channels[] = $c <= 0.04045 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
            }
            return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
        };
        [$low, $high] = [min($luminance($a), $luminance($b)), max($luminance($a), $luminance($b))];
        return ($high + 0.05) / ($low + 0.05);
    }
}
