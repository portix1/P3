<?php
declare(strict_types=1);

require_once './var/modules/nouveautes/src/GithubNews.php';
require_once './var/modules/nouveautes/src/NewsText.php';

$nouveautesAdmin = isset($user) && is_object($user) && method_exists($user, 'isAdmin') && $user->isAdmin();
$nouveautesPost = $nouveautesAdmin && $request->method() === 'POST' && isset($_POST['nouveautes_refresh']);
if (count($argument) > 1 || (!$nouveautesPost && !in_array($request->method(), ['GET', 'HEAD'], true))) {
    http_response_code(404);
    $pageMetadata->noIndexNoFollow();
    $template->setSlot('main', './var/admin/templates/not-found.tpl');
    return;
}
$nouveautesSource = new \PortixModule\Nouveautes\GithubNews(__DIR__);
$nouveautesResult = is_string($_GET['actualiser'] ?? null) ? $_GET['actualiser'] : '';
if ($nouveautesPost) {
    // Jeton périmé : la page se recharge avec un jeton neuf, sans rien demander à GitHub.
    $nouveautesResult = PortixSecurity::csrfIsValid() ? $nouveautesSource->refresh(true) : '';
    if (PHP_SAPI !== 'cli') {
        header('Location: nouveautes.html?actualiser=' . $nouveautesResult, true, 303);
        return;
    }
}
if ($nouveautesAdmin) {
    header('Cache-Control: private, no-store, max-age=0');
}
$pageMetadata->define($translator->text('nouveautes_title'), $translator->text('nouveautes_intro'), 'nouveautes.html');
$template->set('nouveautes_title', $translator->text('nouveautes_title'));
$template->set('nouveautes_intro', $translator->text('nouveautes_intro'));
$template->set('nouveautes_more', $translator->text('nouveautes_more'));
$template->set('nouveautes_empty', $translator->text('nouveautes_empty'));
$template->set('nouveautes_can_refresh', $nouveautesAdmin ? '1' : '0');
$template->set('nouveautes_refresh', $translator->text('nouveautes_refresh'));
$template->set('nouveautes_refresh_help', $translator->text('nouveautes_refresh_help'));
$template->set('nouveautes_refresh_result', $nouveautesAdmin && in_array($nouveautesResult, ['fresh', 'recent', 'failed'], true)
    ? $translator->text('nouveautes_refresh_' . $nouveautesResult) : '');
$nouveautesItems = $nouveautesSource->items();
$template->set('nouveautes_has_items', $nouveautesItems === [] ? '0' : '1');
foreach ($nouveautesItems as $item) {
    $template->addRow('nouveaute', \PortixModule\Nouveautes\NewsText::row($item, $translator, basename((string) ($CONFIG['lang'] ?? 'fr'))));
}
$template->setSlot('main', './var/modules/nouveautes/templates/page.tpl');
