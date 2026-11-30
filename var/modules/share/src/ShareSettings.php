<?php
declare(strict_types=1);

namespace PortixModule\Share;

use InvalidArgumentException;
use PDO;

/**
 * Réglages du module Partage social.
 *
 * Seules les valeurs modifiées par l'administrateur sont stockées (clé/valeur). Une valeur
 * absente prend la valeur par défaut du code : une mise à jour peut donc ajouter un réglage
 * sans toucher à la configuration existante.
 */
final class ShareSettings
{
    /** Types de contenu pris en charge (l'agenda s'ajoutera avec son module). */
    public const TYPES = ['articles', 'news'];

    /** Moyens de partage, dans leur ordre d'affichage par défaut. */
    public const NETWORKS = [
        'facebook', 'linkedin', 'x', 'bluesky', 'mastodon',
        'whatsapp', 'telegram', 'email', 'copy', 'native',
    ];

    public const STYLES = ['icons', 'labels', 'menu'];
    public const COLORS = ['theme', 'mono', 'official'];
    public const SIZES = ['small', 'medium', 'large'];

    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array{types:list<string>,networks:list<string>,place_title:bool,place_before:bool,place_after:bool,style:string,colors:string,size:string} */
    public static function defaults(): array
    {
        return [
            'types' => ['articles'],
            'networks' => ['facebook', 'whatsapp', 'email', 'copy', 'native'],
            'place_title' => true,
            'place_before' => false,
            'place_after' => false,
            'style' => 'menu',
            'colors' => 'theme',
            'size' => 'medium',
        ];
    }

    /** @return array{types:list<string>,networks:list<string>,place_title:bool,place_before:bool,place_after:bool,style:string,colors:string,size:string} */
    public function all(): array
    {
        $stored = [];
        foreach ($this->pdo->query('SELECT setting_key, setting_value FROM share_settings')->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $stored[(string) $row['setting_key']] = (string) $row['setting_value'];
        }
        return self::normalise($stored);
    }

    /**
     * Normalise des valeurs stockées (texte) en réglages valides ; toute valeur inconnue ou
     * corrompue est remplacée par la valeur par défaut.
     *
     * @param array<string, string> $stored
     * @return array{types:list<string>,networks:list<string>,place_title:bool,place_before:bool,place_after:bool,style:string,colors:string,size:string}
     */
    public static function normalise(array $stored): array
    {
        $settings = self::defaults();
        foreach (['types' => self::TYPES, 'networks' => self::NETWORKS] as $key => $allowed) {
            if (isset($stored[$key])) {
                $decoded = json_decode($stored[$key], true);
                if (is_array($decoded)) {
                    $settings[$key] = self::onlyAllowed($decoded, $allowed);
                }
            }
        }
        foreach (['place_title', 'place_before', 'place_after'] as $key) {
            if (isset($stored[$key])) {
                $settings[$key] = $stored[$key] === '1';
            }
        }
        foreach (['style' => self::STYLES, 'colors' => self::COLORS, 'size' => self::SIZES] as $key => $allowed) {
            if (isset($stored[$key]) && in_array($stored[$key], $allowed, true)) {
                $settings[$key] = $stored[$key];
            }
        }
        return $settings;
    }

    /**
     * Valide les données envoyées par le formulaire d'administration.
     *
     * @param array<string, mixed> $post
     * @return array{types:list<string>,networks:list<string>,place_title:bool,place_before:bool,place_after:bool,style:string,colors:string,size:string}
     */
    public static function fromForm(array $post): array
    {
        $types = isset($post['types']) && is_array($post['types'])
            ? self::onlyAllowed($post['types'], self::TYPES)
            : [];
        $places = isset($post['places']) && is_array($post['places']) ? array_map('strval', $post['places']) : [];

        $style = (string) ($post['style'] ?? '');
        $colors = (string) ($post['colors'] ?? '');
        $size = (string) ($post['size'] ?? '');
        if (!in_array($style, self::STYLES, true)
            || !in_array($colors, self::COLORS, true)
            || !in_array($size, self::SIZES, true)) {
            throw new InvalidArgumentException('share_error_invalid_choice');
        }

        $rows = [];
        $posted = isset($post['network']) && is_array($post['network']) ? $post['network'] : [];
        foreach (self::NETWORKS as $index => $network) {
            $row = $posted[$network] ?? null;
            if (!is_array($row) || (string) ($row['enabled'] ?? '0') !== '1') {
                continue;
            }
            $position = max(0, min(99, (int) ($row['position'] ?? ($index + 1))));
            $rows[] = ['network' => $network, 'position' => $position, 'index' => $index];
        }
        usort($rows, static fn (array $a, array $b): int => [$a['position'], $a['index']] <=> [$b['position'], $b['index']]);
        $networks = array_column($rows, 'network');

        $placeTitle = in_array('title', $places, true);
        $placeBefore = in_array('before', $places, true);
        $placeAfter = in_array('after', $places, true);
        if ($types !== [] && ($placeTitle || $placeBefore || $placeAfter) && $networks === []) {
            throw new InvalidArgumentException('share_error_no_network');
        }

        return [
            'types' => $types,
            'networks' => $networks,
            'place_title' => $placeTitle,
            'place_before' => $placeBefore,
            'place_after' => $placeAfter,
            'style' => $style,
            'colors' => $colors,
            'size' => $size,
        ];
    }

    /** @param array{types:list<string>,networks:list<string>,place_title:bool,place_before:bool,place_after:bool,style:string,colors:string,size:string} $settings */
    public function save(array $settings): void
    {
        $values = [
            'types' => json_encode($settings['types'], JSON_UNESCAPED_UNICODE),
            'networks' => json_encode($settings['networks'], JSON_UNESCAPED_UNICODE),
            'place_title' => $settings['place_title'] ? '1' : '0',
            'place_before' => $settings['place_before'] ? '1' : '0',
            'place_after' => $settings['place_after'] ? '1' : '0',
            'style' => $settings['style'],
            'colors' => $settings['colors'],
            'size' => $settings['size'],
        ];
        $statement = $this->pdo->prepare(
            'INSERT INTO share_settings (setting_key, setting_value) VALUES (:key, :value) '
            . 'ON CONFLICT(setting_key) DO UPDATE SET setting_value = excluded.setting_value'
        );
        foreach ($values as $key => $value) {
            $statement->execute(['key' => $key, 'value' => (string) $value]);
        }
    }

    /**
     * @param array<mixed> $values
     * @param list<string> $allowed
     * @return list<string>
     */
    private static function onlyAllowed(array $values, array $allowed): array
    {
        $result = [];
        foreach ($values as $value) {
            if (is_string($value) && in_array($value, $allowed, true) && !in_array($value, $result, true)) {
                $result[] = $value;
            }
        }
        return $result;
    }
}
