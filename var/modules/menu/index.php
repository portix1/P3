<?php
$showAccessibilityPage = ($argument[0] ?? '') === 'menu' && ($argument[1] ?? '') === 'waa';
$preferredSiteUrl = \Portix\Seo\PublicUrl::resolve((string) ($CONFIG['site_url'] ?? ''), $request);
$hiddenPages = \Portix\Navigation\PageCatalog::unpublishedPages($database->connection());
// Sur une page (1.7.2), seule l'entrée qui mène à cette page est marquée.
$currentPage = '';
if (($argument[0] ?? '') === 'articles' && ($argument[1] ?? '') === 'page') {
    $currentPage = strtolower(implode('-', array_slice($argument, 2)));
    $isPage = $database->connection()->prepare("SELECT 1 FROM articles WHERE slug = ? AND kind = 'page'");
    $isPage->execute([$currentPage]);
    if ($isPage->fetchColumn() === false) { $currentPage = ''; }
}
foreach ($repositories->menu()->allOrdered() as $res) {
    $menuName = (string) $res['name'];
    $menuLink = \Portix\Seo\PublicUrl::canonicalizeInternal(
        (string) $res['url'],
        $preferredSiteUrl
    );
    $menuDescription = (string) $res['description'];
    if (isset($hiddenPages[strtolower(ltrim((string) $menuLink, '/'))])) {
        continue;
    }
    if ($showAccessibilityPage) {
        $template->addRow('menusimple', [
            'name' => $menuName,
            'url' => $menuLink,
            'desc' => $menuDescription,
        ]);
    }
    $menuUrl = trim((string) $res['url']);
    $menuPath = (string) parse_url($menuUrl, PHP_URL_PATH);
    $menuFullRoute = preg_replace('/\.html$/i', '', basename($menuPath)) ?? '';
    $homeRoute = \Portix\Http\Request::normalizeHomePageTarget((string) $CONFIG['defaultpage']);
    $isHomeMenuItem = strcasecmp($menuFullRoute, 'accueil') === 0
        || ($homeRoute !== null && strcasecmp($menuFullRoute, $homeRoute) === 0);
    if ($isHomeMenuItem) {
        $menuRouteName = $homeRoute ?? 'news';
        $menuLink = ($request->basePath() !== '' ? $request->basePath() : '') . '/';
        $menuCurrent = $request->isFrontPage() ? 'is-current' : '';
    } else {
        $menuRoute = preg_split('/-/', $menuFullRoute, 2);
        $menuRouteName = isset($menuRoute[0]) ? (string) $menuRoute[0] : '';
        $menuCurrent = $currentPage !== ''
            ? (strcasecmp($menuFullRoute, $currentPage) === 0 ? 'is-current' : '')
            : (strcasecmp($menuRouteName, $route) === 0 ? 'is-current' : '');
    }
    $template->addRow('navigation', [
        'name' => $menuName,
        'link' => $menuLink,
        'current' => $menuCurrent,
        'item_class' => '',
        'has_submenu' => '0',
        'submenu_id' => '',
        'toggle_label' => '',
        'submenu' => '',
    ]);
}
if ($showAccessibilityPage) {
    $template->setSlot('main', 'var/modules/menu/templates/access.tpl');
}
?>
