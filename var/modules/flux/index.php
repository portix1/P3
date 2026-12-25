<?php
declare(strict_types=1);

require_once './var/modules/flux/src/autoload.php';

$fluxRepository = new \PortixModule\Flux\FluxRepository($database->connection());
$fluxSources = $fluxRepository->sources();
if (count($argument) > 1 || !in_array($request->method(), ['GET', 'HEAD'], true) || $fluxSources === []) {
    http_response_code(404);
    $pageMetadata->noIndexNoFollow();
    $fluxNotFound = './var/templates/' . basename((string) ($CONFIG['template'] ?? 'modern')) . '/not-found.tpl';
    $template->setSlot('main', is_file($fluxNotFound) ? $fluxNotFound : './var/templates/modern/not-found.tpl');
    return;
}
$fluxTitle = \PortixModule\Flux\Flux::title($fluxSources, $translator);
$pageMetadata->define($fluxTitle, $translator->text('flux_intro'), 'flux.html');
// Ces textes appartiennent à d'autres sites : les moteurs de recherche n'ont pas à les retrouver ici.
$pageMetadata->noIndex();
$template->set('flux_asset_version', trim((string) file_get_contents(__DIR__ . '/MODULE-VERSION')));
foreach (['flux_intro', 'flux_empty', 'flux_new_tab'] as $fluxText) {
    $template->set($fluxText, $translator->text($fluxText));
}
$template->set('flux_page_title', $fluxTitle);
$fluxItems = $fluxRepository->latest(30);
$template->set('flux_has_items', $fluxItems === [] ? '0' : '1');
foreach ($fluxItems as $fluxItem) {
    $template->addRow('fluxitem', [
        'title' => (string) $fluxItem['title'], 'url' => (string) $fluxItem['url'], 'summary' => (string) $fluxItem['summary'],
        // Avec un seul site suivi, son nom est déjà dans le titre de la page.
        'source' => count($fluxSources) > 1 ? (string) $fluxItem['source'] : '', 'iso' => substr((string) $fluxItem['published_at'], 0, 10),
        'date' => \Portix\Support\HumanDate::format((string) $fluxItem['published_at'], $translator, false),
    ]);
}
$template->setSlot('main', './var/modules/flux/templates/page.tpl');
(new \PortixModule\Flux\Flux($fluxRepository))->refreshLater();
