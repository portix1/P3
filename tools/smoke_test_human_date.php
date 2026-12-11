<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/bootstrap/autoload.php';

use Portix\Support\HumanDate;
use Portix\Support\Translator;

/** Dates lisibles de l'administration (P3 1.4.3) : plus de date brute ni de mention « UTC ». */
$failures = [];
$check = static function (bool $ok, string $message) use (&$failures): void { if (!$ok) { $failures[] = $message; } };
ini_set('date.timezone', 'Europe/Brussels');
$_LANG = [];
require dirname(__DIR__) . '/var/lang/fr.php';
$fr = new Translator($_LANG);
$check(HumanDate::format('2026-12-11T10:43:27+00:00', $fr) === '11 décembre 2026 à 11:43', 'date ISO avec fuseau');
$check(HumanDate::format('2026-07-01 08:05:00', $fr) === '1 juillet 2026 à 10:05', 'date enregistrée en UTC sans fuseau (heure d’été)');
$check(HumanDate::format('2026-03-02 09:00:00', $fr, false) === '2 mars 2026', 'date sans heure');
$check(HumanDate::format('', $fr) === '', 'date vide');
$check(HumanDate::format('pas une date', $fr) === 'pas une date', 'valeur illisible rendue telle quelle');
$_LANG = [];
require dirname(__DIR__) . '/var/lang/en.php';
$check(HumanDate::format('2026-12-11T10:43:27+00:00', new Translator($_LANG)) === 'December 11, 2026 at 11:43', 'anglais');
foreach (['var/modules/safety/lang/fr.php', 'var/modules/safety/lang/en.php'] as $file) {
    $_LANG = [];
    require dirname(__DIR__) . '/' . $file;
    foreach ($_LANG as $key => $value) {
        $check($value !== $key, $file . ' : texte manquant pour ' . $key);
    }
    $check(!str_contains(implode(' ', $_LANG), 'Rollback') && !str_contains(implode(' ', $_LANG), 'UTC'), $file . ' : « Rollback » ou « UTC » visible');
}
if ($failures !== []) {
    fwrite(STDERR, 'ÉCHEC - ' . implode("\nÉCHEC - ", $failures) . PHP_EOL);
    exit(1);
}
echo 'Dates lisibles : OK — français, anglais, UTC converti, valeurs vides ou illisibles.' . PHP_EOL;
