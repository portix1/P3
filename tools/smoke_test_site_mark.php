<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
// P3 1.7.3 : repère du site dans le back-office (image choisie, favicon.ico, ou initiale en couleur).
require dirname(__DIR__) . '/bootstrap/autoload.php';
use Portix\Support\SiteMark;
$check = static function (bool $ok, string $label): void {
    if (!$ok) { fwrite(STDERR, $label . PHP_EOL); exit(1); }
};
$root = sys_get_temp_dir() . '/p3-mark-' . bin2hex(random_bytes(6));
mkdir($root . '/var/uploads/images', 0770, true);
$mark = SiteMark::describe($root, '', '« Élan » Club', 'https://a.example');
$check($mark['image'] === '' && $mark['initial'] === 'É', 'Sans image : initiale du site');
$check(str_starts_with($mark['favicon'], 'data:image/svg+xml,') && str_contains(rawurldecode($mark['favicon']), $mark['color']), 'Onglet : pastille en couleur');
$check(preg_match('/^site-mark-[0-7]$/', $mark['class']) === 1, 'Classe de couleur');
$check($mark === SiteMark::describe($root, '', '« Élan » Club', 'https://a.example'), 'La couleur ne change pas d’une page à l’autre');
$colors = [];
foreach (range(1, 40) as $n) { $colors[SiteMark::describe($root, '', 'Site', "https://$n.example")['color']] = true; }
$check(count($colors) > 4, 'Les sites doivent recevoir des couleurs différentes');
file_put_contents($root . '/favicon.ico', 'ico');
$check(SiteMark::describe($root, '', 'Club', '')['image'] === 'favicon.ico', 'favicon.ico repris');
file_put_contents($root . '/var/uploads/images/icone.webp', 'img');
$check(SiteMark::describe($root, 'var/uploads/images/icone.webp', 'Club', '')['favicon'] === 'var/uploads/images/icone.webp', 'Image choisie prioritaire');
foreach (['var/uploads/images/absente.webp', 'https://autre.example/x.png', '../x.png'] as $refused) {
    $check(SiteMark::describe($root, $refused, 'Club', '')['image'] === 'favicon.ico', 'Image refusée : ' . $refused);
}
echo "Repère du site : OK\n";
