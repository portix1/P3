<?php
declare(strict_types=1);

require_once './var/modules/nouveautes/src/GithubNews.php';
require_once './var/modules/nouveautes/src/NewsText.php';

if (count($argument) > 1 || !in_array($request->method(), ['GET', 'HEAD'], true)) {
    http_response_code(404);
    $pageMetadata->noIndexNoFollow();
    $template->setSlot('main', './var/admin/templates/not-found.tpl');
    return;
}
$pageMetadata->define($translator->text('nouveautes_title'), $translator->text('nouveautes_intro'), 'nouveautes.html');
$template->set('nouveautes_title', $translator->text('nouveautes_title'));
$template->set('nouveautes_intro', $translator->text('nouveautes_intro'));
$template->set('nouveautes_more', $translator->text('nouveautes_more'));
$template->set('nouveautes_empty', $translator->text('nouveautes_empty'));
$nouveautesItems = (new \PortixModule\Nouveautes\GithubNews(__DIR__))->items();
$template->set('nouveautes_has_items', $nouveautesItems === [] ? '0' : '1');
foreach ($nouveautesItems as $item) {
    $template->addRow('nouveaute', \PortixModule\Nouveautes\NewsText::row($item, $translator, basename((string) ($CONFIG['lang'] ?? 'fr'))));
}
$template->setSlot('main', './var/modules/nouveautes/templates/page.tpl');
