<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
$root = dirname(__DIR__);
require $root . '/bootstrap/autoload.php';

$check = static function (bool $ok, string $message): void {
    if (!$ok) { fwrite(STDERR, "ÉCHEC : $message\n"); exit(1); }
};
$translator = new Portix\Support\Translator(['image_zoom_close' => 'Fermer "vite"']);
$article = '<html><body><div class="news-body news-rich-text"><img src="var/uploads/images/a.jpg" alt=""></div></body></html>';

$on = Portix\View\ImageZoom::inject($article, true, $translator, '1.5.7');
$check(str_contains($on, 'image-zoom.js?v=1.5.7') && str_contains($on, 'image-zoom.css') && str_contains($on, 'data-enabled="1"'), 'script et feuille ajoutés à un article illustré');
$check(str_contains($on, 'data-close="Fermer &quot;vite&quot;"'), 'textes échappés');
$check(strpos($on, 'image-zoom.js') > strpos($on, '</div>') && str_ends_with($on, '</body></html>'), 'ajout en fin de page, après les scripts du thème');

$off = Portix\View\ImageZoom::inject($article, false, $translator, '1.5.7');
$check(str_contains($off, 'data-enabled="0"') && !str_contains($off, 'image-zoom.css'), 'réglage coupé : seul le retrait de l’ancienne popup reste');

foreach ([
    '<html><body><img src="logo.png"></body></html>',
    '<html><body><div class="news-summary news-rich-text"><img src="a.jpg"></div></body></html>',
    '<html><body><div class="news-body news-rich-text"><p>Sans image</p></div></body></html>',
] as $page) {
    $check(Portix\View\ImageZoom::inject($page, true, $translator, '1') === $page, 'page sans image d’article inchangée');
}

$setting = null;
foreach (Portix\Configuration\SettingsCatalog::engineSettings() as $definition) {
    if ($definition->name === 'image_zoom') { $setting = $definition; }
}
$check($setting !== null && $setting->type === 'toggle' && $setting->default === true, 'réglage déclaré, activé par défaut');
$check(Portix\Configuration\SiteConfiguration::load(sys_get_temp_dir() . '/p3-absent')->get('image_zoom') === true, 'site existant : activé sans migration');

foreach (glob($root . '/var/templates/six-cordes*/assets/reading-mobile.js') ?: [] as $script) {
    $check(!str_contains((string) file_get_contents($script), 'reading-image-dialog'), 'popup retirée du thème : ' . $script);
}
echo "Agrandissement des images : OK\n";
