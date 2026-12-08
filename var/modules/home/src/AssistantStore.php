<?php
declare(strict_types=1);

// Lecture et écriture des réglages de l'accueil pour l'assistant de configuration (contrat
// d'extension 1.2, attribut store du panneau) : mêmes règles que la page Réglages de l'accueil.
require_once __DIR__ . '/Settings.php';

return [
    'read' => static function (PDO $pdo, string $root): array {
        return \PortixModule\Home\Settings::read($root);
    },
    'write' => static function (PDO $pdo, string $root, array $values): void {
        $current = \PortixModule\Home\Settings::read($root);
        $data = \PortixModule\Home\Settings::normalize($values + $current);
        $data['secret'] = strlen((string) $current['secret']) >= 32 ? (string) $current['secret'] : bin2hex(random_bytes(32));
        \PortixSettings::write('home', $data, $root);
        try {
            $pdo->exec('DELETE FROM analytics_home_cache');
        } catch (Throwable) {
            // Pas encore de cache : rien à vider.
        }
    },
];
