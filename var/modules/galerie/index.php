<?php
declare(strict_types=1);

require_once __DIR__ . '/src/GalerieBoot.php';

use PortixModule\Galerie\GalerieFiles;
use PortixModule\Galerie\GaleriePublic;
use PortixModule\Galerie\GalerieRepository;

$galerie = new GalerieRepository($database->connection());
$galerieView = new GaleriePublic($galerie, new GalerieFiles(dirname(__DIR__, 3)), $translator);
$galerieSettings = PortixSettings::read('galerie', ['name' => '']);
$galerieName = trim((string) $galerieSettings['name']) ?: $translator->text('galerie_title');
$galerieSlug = implode('-', array_slice(array_map('strval', array_values($argument)), 1));
$template->set('galerie_asset_version', trim((string) file_get_contents(__DIR__ . '/MODULE-VERSION')));
$galerieShow = static function (string $html) use ($template): void {
    $template->set('galerie_html', \Portix\View\Html::trusted($html));
    $template->setSlot('main', './var/modules/galerie/templates/page.tpl');
};
$galerieNotFound = static function () use ($template, $pageMetadata, $CONFIG): void {
    http_response_code(404);
    $pageMetadata->noIndexNoFollow();
    $theme = './var/templates/' . basename((string) ($CONFIG['template'] ?? 'modern')) . '/not-found.tpl';
    $template->setSlot('main', is_file($theme) ? $theme : './var/templates/modern/not-found.tpl');
};

if ($galerieSlug === '' || preg_match('/^page-(\d{1,4})$/D', $galerieSlug, $galerieMatch) === 1) {
    $galerieNumber = $galerieSlug === '' ? 1 : (int) $galerieMatch[1];
    $galerieAlbums = $galerie->published();
    $galeriePages = max(1, (int) ceil(count($galerieAlbums) / GalerieRepository::PER_PAGE));
    if ($galerieNumber < 1 || $galerieNumber > $galeriePages || ($galerieSlug !== '' && $galerieNumber === 1)) {
        $galerieNotFound();
        return;
    }
    $pageMetadata->define($galerieName, $translator->text('galerie_public_intro'), $galerieNumber === 1 ? 'galerie.html' : 'galerie-page-' . $galerieNumber . '.html');
    $galerieShow($galerieView->listing($galerieName, array_slice($galerieAlbums, ($galerieNumber - 1) * GalerieRepository::PER_PAGE, GalerieRepository::PER_PAGE),
        $galerieNumber, $galeriePages));
    return;
}

$galerieAlbum = $galerie->publishedBySlug($galerieSlug);
if ($galerieAlbum === null) {
    $galerieNotFound();
    return;
}
$galerieItems = $galerieView->visibleItems($galerieAlbum);
$galerieCover = $galerieView->cover($galerieAlbum, $galerieItems);
$galerieContact = false;
foreach ($modules as $galerieModule) {
    $galerieContact = $galerieContact || ((string) $galerieModule['prefix'] === 'contact' && !empty($galerieModule['enabled']));
}
$pageMetadata->define((string) $galerieAlbum['title'], (string) $galerieAlbum['intro'], 'galerie-' . $galerieAlbum['slug'] . '.html', 'website',
    (string) $galerieAlbum['published_at'], (string) $galerieAlbum['updated_at'], '',
    $galerieCover === null ? '' : GalerieFiles::url((string) $galerieCover['file'], 1200), 'ImageGallery',
    $galerieCover === null ? '' : GaleriePublic::description($galerieCover, 1, (string) $galerieAlbum['title'], $translator));
if (!empty($galerieAlbum['hidden'])) {
    $pageMetadata->noIndex();
}
$galerieShow($galerieView->album($galerieAlbum, $galerieItems, $galerieName, $galerieContact));
