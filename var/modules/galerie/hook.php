<?php
declare(strict_types=1);

// Albums rattachés à une page ou un article : affichés sous le texte.
if ($route !== 'articles' || ($argument[1] ?? '') !== 'page' || http_response_code() >= 400) {
    return;
}
require_once __DIR__ . '/src/GalerieBoot.php';

$pdo = $database->connection();
$statement = $pdo->prepare("SELECT id FROM articles WHERE slug = ? AND status = 'published'");
$statement->execute([implode('-', array_slice(array_map('strval', array_values($argument)), 2))]);
$articleId = (int) $statement->fetchColumn();
if ($articleId === 0) {
    return;
}
$repository = new \PortixModule\Galerie\GalerieRepository($pdo);
$view = new \PortixModule\Galerie\GaleriePublic($repository, new \PortixModule\Galerie\GalerieFiles(dirname(__DIR__, 3)), $translator);
$html = '';
foreach ($repository->attachedPublished($articleId) as $album) {
    $items = $view->visibleItems($album);
    if ($items !== []) {
        $html .= '<section class="p3-gallery-attached"><h2>' . htmlspecialchars((string) $album['title'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</h2>'
            . $view->grid($album, $items) . '</section>';
    }
}
if ($html === '') {
    return;
}
$template->set('galerie_asset_version', trim((string) file_get_contents(__DIR__ . '/MODULE-VERSION')));
$template->set('galerie_attached', \Portix\View\Html::trusted($html));
$template->addSlot('content_after', $moduleDirectory . '/templates/attached.tpl');
