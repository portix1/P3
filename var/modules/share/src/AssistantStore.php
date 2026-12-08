<?php
declare(strict_types=1);

// Lecture et écriture des réglages du partage pour l'assistant de configuration (contrat
// d'extension 1.2, attribut store du panneau). L'ordre des réseaux déjà choisis est conservé ;
// un réseau ajouté prend la suite. L'ordre fin se règle sur la page du module.
require_once __DIR__ . '/ShareSettings.php';

use PortixModule\Share\ShareSettings;

$split = static fn (mixed $value): array => is_array($value)
    ? array_values(array_map('strval', $value))
    : array_values(array_filter(explode(',', (string) $value), static fn (string $item): bool => $item !== ''));

return [
    'read' => static function (PDO $pdo, string $root): array {
        $settings = (new ShareSettings($pdo))->all();
        $places = [];
        foreach (['title', 'before', 'after'] as $place) {
            if ($settings['place_' . $place]) {
                $places[] = $place;
            }
        }
        return [
            'types' => implode(',', $settings['types']),
            'places' => implode(',', $places),
            'networks' => implode(',', $settings['networks']),
            'style' => $settings['style'],
            'colors' => $settings['colors'],
            'size' => $settings['size'],
        ];
    },
    'validate' => static function (array $values) use ($split): array {
        if (array_key_exists('networks', $values) && $split($values['networks']) === []
            && $split($values['types'] ?? 'x') !== [] && $split($values['places'] ?? 'x') !== []) {
            return ['networks' => 'share_error_no_network'];
        }
        return [];
    },
    'write' => static function (PDO $pdo, string $root, array $values) use ($split): void {
        $store = new ShareSettings($pdo);
        $settings = $store->all();
        if (array_key_exists('types', $values)) {
            $settings['types'] = array_values(array_intersect(ShareSettings::TYPES, $split($values['types'])));
        }
        if (array_key_exists('places', $values)) {
            $places = $split($values['places']);
            foreach (['title', 'before', 'after'] as $place) {
                $settings['place_' . $place] = in_array($place, $places, true);
            }
        }
        if (array_key_exists('networks', $values)) {
            $wanted = array_values(array_intersect(ShareSettings::NETWORKS, $split($values['networks'])));
            $kept = array_values(array_intersect($settings['networks'], $wanted));
            $settings['networks'] = array_values(array_merge($kept, array_diff($wanted, $kept)));
        }
        foreach (['style' => ShareSettings::STYLES, 'colors' => ShareSettings::COLORS, 'size' => ShareSettings::SIZES] as $key => $allowed) {
            if (isset($values[$key]) && in_array((string) $values[$key], $allowed, true)) {
                $settings[$key] = (string) $values[$key];
            }
        }
        $store->save($settings);
    },
];
