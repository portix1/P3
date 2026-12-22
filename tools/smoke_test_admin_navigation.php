<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }

require dirname(__DIR__) . '/bootstrap/autoload.php';

use Portix\Module\ModuleManifest;
use Portix\Navigation\AdminNavigation;
use Portix\Support\Translator;

$root = dirname(__DIR__);
$_LANG = [];
require $root . '/var/lang/fr.php';
$translator = new Translator($_LANG);

function navigationCheck(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

try {
    $modules = [];
    foreach (glob($root . '/var/modules/*/desc.xml') ?: [] as $file) {
        $definition = ModuleManifest::fromXml($file, basename(dirname($file)));
        // Exercise opt-in modules in their enabled state, without changing shipped defaults.
        if (in_array($definition['prefix'], ['home', 'dwl'], true)) { $definition['enabled'] = true; }
        $modules[] = $definition;
    }
    $sections = AdminNavigation::sections($root, $modules, true, false, ['Admin', 'news'], $translator);
    $urls = array_merge(...array_values(array_map(static fn (array $entries): array => array_column($entries, 'url'), $sections)));
    foreach ($modules as $module) {
        $directory = $root . '/var/modules/' . $module['path'];
        $hasController = is_file($directory . '/config.php') || $module['prefix'] === 'news';
        if ($module['enabled'] && $module['admin_access'] !== 'none' && !is_file($directory . '/AUTH') && $hasController) {
            // 1.5.9 : la protection des contenus ne garde au menu que la remise à une date antérieure.
            $entryUrl = $module['prefix'] === 'safety' ? 'Admin-safety-rollback.html' : 'Admin-' . $module['prefix'] . '.html';
            navigationCheck(in_array($entryUrl, $urls, true), 'Module administrable absent du menu : ' . $module['prefix']);
        }
    }

    navigationCheck(in_array('Admin-dwl.html', array_column($sections['management'], 'url'), true), 'Téléchargements dans Administration');
    navigationCheck(!in_array('Admin-dwl.html', array_column($sections['writing'], 'url'), true), 'Téléchargements absents de Rédaction');

    $moduleManager = AdminNavigation::sections($root, $modules, true, false, ['Admin', 'modmgr'], $translator);
    $managerEntry = array_values(array_filter($moduleManager['configuration'], static fn (array $item): bool => $item['url'] === 'Admin-config-modules.html'));
    navigationCheck(count($managerEntry) === 1 && $managerEntry[0]['current'] === 'is-current', 'Gestion des modules active dans Configuration');
    navigationCheck(!in_array('Admin-modmgr.html', array_column($moduleManager['management'], 'url'), true), 'Ancienne adresse de gestion des modules absente d’Administration');
    navigationCheck(!in_array('Admin-config-modules.html', array_column($moduleManager['management'], 'url'), true), 'Gestion des modules absente d’Administration');
    navigationCheck(in_array('Admin-config-updates.html', array_column($moduleManager['configuration'], 'url'), true),
        'Mises à jour P3 présentes dans Configuration');
    navigationCheck(in_array('Admin-safety-rollback.html', array_column($moduleManager['configuration'], 'url'), true), 'Protection des contenus dans Configuration');
    // 1.5.9 : corbeille dans Administration ; dans Rédaction pour le rédacteur qui peut supprimer ; rien si le module est désactivé.
    $urls = static fn (array $list): array => array_column($list['writing'], 'url');
    navigationCheck(in_array('Admin-trash.html', array_column($sections['management'], 'url'), true)
        && !in_array('Admin-trash.html', array_column($sections['writing'], 'url'), true), 'Corbeille dans Administration pour l’administrateur');
    $plainWriter = AdminNavigation::sections($root, $modules, false, true, ['Admin'], $translator);
    $trashWriter = AdminNavigation::sections($root, $modules, false, true, ['Admin'], $translator, 'fr', [], true);
    navigationCheck(!in_array('Admin-trash.html', $urls($plainWriter), true), 'Pas de corbeille sans droit de supprimer');
    navigationCheck(in_array('Admin-trash.html', $urls($trashWriter), true), 'Corbeille pour le rédacteur qui supprime ses articles');
    navigationCheck(!in_array('Admin-trash.html', $urls(AdminNavigation::sections($root, $modules, false, false, ['Admin'], $translator, 'fr', [], true)), true), 'Pas de corbeille pour un visiteur');
    $noSafety = array_map(static fn (array $m): array => ($m['prefix'] ?? '') === 'safety' ? ['enabled' => 0] + $m : $m, $modules);
    navigationCheck(!in_array('Admin-trash.html', $urls(AdminNavigation::sections($root, $noSafety, true, false, ['Admin'], $translator)), true), 'Pas de corbeille si le module est désactivé');

    // Article structure belongs to Administration, article menu settings to Configuration.
    foreach (['Admin-articles-categories.html', 'Admin-articles-series.html', 'Admin-articles-order.html'] as $url) {
        navigationCheck(in_array($url, array_column($sections['management'], 'url'), true),
            'Organisation des articles présente en Administration : ' . $url);
        navigationCheck(!in_array($url, array_column($sections['writing'], 'url'), true),
            'Organisation des articles absente de Rédaction : ' . $url);
    }
    navigationCheck(in_array('Admin-articles-menu.html', array_column($sections['configuration'], 'url'), true),
        'Réglages du menu des articles dans Configuration');
    navigationCheck(!in_array('Admin-articles-menu.html', array_column($sections['management'], 'url'), true),
        'Réglages du menu des articles absents d’Administration');
    $articlesMenu = AdminNavigation::sections($root, $modules, true, false, ['Admin', 'articles', 'order'], $translator);
    $activeOrder = array_values(array_filter($articlesMenu['management'],
        static fn (array $item): bool => $item['url'] === 'Admin-articles-order.html' && $item['current'] === 'is-current'));
    navigationCheck(count($activeOrder) === 1, 'Page Organisation active dans Administration');

    $oldContact = tempnam(sys_get_temp_dir(), 'p3-contact-');
    try {
        $contactXml = file_get_contents($root . '/var/modules/contact/desc.xml');
        file_put_contents($oldContact, str_replace('<AdminAccess>admin</AdminAccess>', '<AdminAccess>editor</AdminAccess>', $contactXml));
        navigationCheck(ModuleManifest::fromXml($oldContact, 'contact')['admin_access'] === 'admin',
            'Un ancien manifeste Contact ne donne pas accès aux rédacteurs');
    } finally {
        unlink($oldContact);
    }
    navigationCheck(in_array('Admin-contact.html', array_column($sections['management'], 'url'), true),
        'Messagerie Contact en Administration');

    $news = array_values(array_filter($sections['writing'], static fn (array $item): bool => $item['url'] === 'Admin-news.html'));
    navigationCheck(count($news) === 1 && $news[0]['current'] === 'is-current', 'Actualités doit être présent et actif en Rédaction');
    $editor = AdminNavigation::sections($root, $modules, false, true, ['Admin', 'news'], $translator);
    navigationCheck(in_array('Admin-news.html', array_column($editor['writing'], 'url'), true), 'Actualités doit rester accessible aux rédacteurs');
    navigationCheck($editor['management'] === [], 'Administration masquée au rédacteur');
    navigationCheck(!in_array('Admin-contact.html', array_column($editor['writing'], 'url'), true),
        'Messagerie Contact masquée au rédacteur');
    $editorConfiguration = array_column($editor['configuration'], 'url');
    navigationCheck($editorConfiguration === [], 'Configuration inaccessible au rédacteur');
    navigationCheck(!in_array('Admin-config-updates.html', array_column($editor['writing'], 'url'), true),
        'Mises à jour du noyau invisibles aux rédacteurs');
    navigationCheck(!in_array('Admin-menu.html', array_column($editor['writing'], 'url'), true), 'Menu principal masqué au rédacteur');
    navigationCheck(!in_array('Admin-footer.html', array_column($editor['writing'], 'url'), true), 'Menu de bas de page masqué au rédacteur');

    if (is_dir($root.'/var/modules/home')) {
    // 1.5.0 (G4) : composer l'accueil est dans la Configuration ; ses résultats restent dans Administration.
    navigationCheck(in_array('Admin-home-report.html', array_column($sections['management'], 'url'), true), 'Résultats de l’accueil dans Administration');
    navigationCheck(!in_array('Admin-home.html', array_column($sections['management'], 'url'), true), 'Composer l’accueil absent d’Administration');
    navigationCheck(in_array('Admin-home.html', array_column($sections['configuration'], 'url'), true), 'Composer l’accueil dans Configuration');
    navigationCheck(!in_array('Admin-home-report.html', array_column([...$sections['writing'], ...$sections['configuration']], 'url'), true), 'Résultats de l’accueil absents des autres espaces');
    navigationCheck(in_array('Admin-home-settings.html', array_column($sections['configuration'], 'url'), true), 'Réglages Accueil dans Configuration');
    navigationCheck(in_array('Admin-affiliation.html', array_column($sections['management'], 'url'), true), 'Affiliation dans Administration');
    navigationCheck(!in_array('Admin-affiliation.html', array_column($sections['writing'], 'url'), true), 'Affiliation absente de Rédaction');
    navigationCheck(in_array('Admin-footer.html', array_column($sections['configuration'], 'url'), true), 'Menu de bas de page dans Configuration');
    navigationCheck(in_array('Admin-menu.html', array_column($sections['configuration'], 'url'), true), 'Menu principal dans Configuration');
    navigationCheck(!in_array('Admin-footer.html', array_column($sections['management'], 'url'), true), 'Menu de bas de page absent d’Administration');
    navigationCheck(!in_array('Admin-menu.html', array_column($sections['writing'], 'url'), true), 'Menu principal exclu de Rédaction');
    navigationCheck(!in_array('Admin-menu.html', array_column($sections['management'], 'url'), true), 'Menu principal absent d’Administration');
    navigationCheck(in_array('Admin-diagnostics.html', array_column($sections['configuration'], 'url'), true), 'Santé du site dans Configuration');
    $homeDisabled = array_map(static function (array $module): array { if ($module['prefix'] === 'home') { $module['enabled'] = false; } return $module; }, $modules);
    $homeHidden = AdminNavigation::sections($root, $homeDisabled, true, false, ['Admin'], $translator);
    foreach ($homeHidden as $entries) { foreach ($entries as $entry) { navigationCheck(!str_starts_with($entry['url'], 'Admin-home'), 'Accueil désactivé masqué dans tous les espaces'); } }

    }

    $disabled = array_map(static function (array $module): array {
        if ($module['prefix'] === 'news') { $module['enabled'] = false; }
        return $module;
    }, $modules);
    $hidden = AdminNavigation::sections($root, $disabled, true, false, ['Admin'], $translator);
    navigationCheck(!in_array('Admin-news.html', array_column($hidden['writing'], 'url'), true), 'Actualités désactivé doit être masqué');
    $anonymous = AdminNavigation::sections($root, $modules, false, false, ['Admin'], $translator);
    navigationCheck($anonymous === ['writing' => [], 'management' => [], 'configuration' => []], 'Visiteur sans navigation privée');
    navigationCheck(in_array('Admin-config-themes.html', array_column($sections['configuration'], 'url'), true), 'Thèmes dans Configuration');
    navigationCheck(!in_array('Admin-diagnostics.html', array_column($sections['management'], 'url'), true), 'Santé du site exclue d’Administration');
    navigationCheck($editor['management'] === [] && $editor['configuration'] === [], 'Rédacteur cantonné à Rédaction');
    // 1.4.3 (lot 2, décision de Marc du 11 décembre 2026) : regroupement par tâche, libellés en verbes.
    $groups = AdminNavigation::configurationGroups($sections['configuration'], ['Admin', 'configuration']);
    $byUrl = array_column($groups, null, 'url');
    navigationCheck(array_keys($byUrl) === ['Admin-configuration-site.html', 'Admin-configuration-presentation.html',
        'Admin-configuration-services.html', 'Admin-configuration-protection.html', 'Admin-configuration-upkeep.html'], 'Cinq groupes de tâche dans Configuration, dans l’ordre');
    navigationCheck(array_column($groups, 'name') === ['Régler le site', 'Présenter le site', 'Régler les services', 'Protéger les contenus', 'Entretenir le site'], 'Noms des groupes en verbes');
    navigationCheck(array_column($byUrl['Admin-configuration-protection.html']['children'], 'name') === ['Remettre le site à une date antérieure', 'Régler la conservation des contenus'], 'Protection : pas de doublon avec le nom du groupe');
    navigationCheck(array_column($byUrl['Admin-configuration-site.html']['children'], 'url') === ['Admin-assistant.html', 'Admin-config.html',
        'Admin-config-seo.html', 'Admin-config-mail.html'], 'Régler le site : Me guider d’abord');
    navigationCheck(array_column($byUrl['Admin-configuration-presentation.html']['children'], 'url') === ['Admin-config-themes.html', 'Admin-menu.html',
        'Admin-footer.html', 'Admin-articles-menu.html', 'Admin-home.html', 'Admin-home-settings.html'], 'Présenter le site : thème, menus, composition, affichage, tirage de l’accueil');
    navigationCheck(array_column($byUrl['Admin-configuration-upkeep.html']['children'], 'name') === ['Voir la santé du site', 'Mettre à jour'], 'Entretenir le site : libellés en verbes');
    navigationCheck(in_array('Gérer les fonctions', array_column($byUrl['Admin-configuration-services.html']['children'], 'name'), true), 'Régler les services : ajouter ou retirer des fonctions (1.5.0)');
    $totalChildren = array_sum(array_map(static fn (array $group): int => max(1, count($group['children'])), $groups));
    navigationCheck($totalChildren === count($sections['configuration']), 'Aucune fonction perdue au regroupement');
    $activeGroups = AdminNavigation::configurationGroups(
        AdminNavigation::sections($root, $modules, true, false, ['Admin', 'home', 'settings'], $translator)['configuration'],
        ['Admin', 'home', 'settings']
    );
    $activeAppearance = array_values(array_filter($activeGroups, static fn (array $group): bool => $group['url'] === 'Admin-configuration-presentation.html'))[0];
    navigationCheck($activeAppearance['current'] === 'is-current', 'Le groupe reste sélectionné sur une fonction interne');
    $hiddenGroups = AdminNavigation::configurationGroups($homeHidden['configuration'], ['Admin', 'configuration']);
    foreach ($hiddenGroups as $group) {
        foreach ($group['children'] ?: [$group] as $child) {
            navigationCheck(!str_starts_with($child['url'], 'Admin-home'), 'La fonction disparaît à la désactivation');
        }
    }
    navigationCheck(AdminNavigation::configurationGroups($editor['configuration'], ['Admin', 'configuration']) === [],
        'Aucun groupe pour le rédacteur');
    navigationCheck(AdminNavigation::configurationGroups($anonymous['configuration'], ['Admin', 'configuration']) === [],
        'Aucun groupe pour le visiteur');
    $managementGroups = AdminNavigation::workspaceGroups($articlesMenu['management'], ['Admin', 'articles', 'order'], 'management');
    $articleGroup = array_values(array_filter($managementGroups, static fn (array $group): bool => $group['url'] === 'Admin-management-articles.html'))[0];
    navigationCheck($articleGroup['name'] === 'Organiser les articles', 'Titre du groupe d’organisation des articles');
    navigationCheck(array_column($articleGroup['children'], 'name') === ['Classer en catégories', 'Regrouper en séries', 'Changer l’ordre des articles'], 'Trois fonctions existantes regroupées, en verbes');
    navigationCheck($articleGroup['current'] === 'is-current', 'Le parent reste actif sur Organisation');
    $people = array_values(array_filter($managementGroups, static fn (array $group): bool => $group['url'] === 'Admin-users.html'))[0];
    navigationCheck($people['children'] === [] && $people['name'] === 'Inviter et gérer les personnes', 'Fonction unique accessible directement');
    navigationCheck(AdminNavigation::workspaceGroups($editor['management'], ['Admin', 'management'], 'management') === [], 'Pas de gestion pour les rédacteurs');
    $disabledArticles = array_map(static function (array $module): array { if ($module['prefix'] === 'articles') { $module['enabled'] = false; } return $module; }, $modules);
    $withoutArticles = AdminNavigation::sections($root, $disabledArticles, true, false, ['Admin', 'management'], $translator);
    navigationCheck(!in_array('Admin-management-articles.html', array_column(AdminNavigation::workspaceGroups($withoutArticles['management'], ['Admin', 'management'], 'management'), 'url'), true), 'Groupe retiré si Articles est désactivé');
    $editorWriting = array_column($editor['writing'], 'name');
    navigationCheck(in_array('Écrire des articles', $editorWriting, true), 'Rédaction en verbes pour le rédacteur');
    foreach (AdminNavigation::workspaceGroups($sections['management'], ['Admin', 'management'], 'management') as $group) {
        navigationCheck($group['children'] === [] || !in_array($group['name'], array_column($group['children'], 'name'), true), 'Aucun groupe ne porte le nom d’une de ses fonctions');
    }
    navigationCheck(!in_array('Admin-management-home.html', array_column(AdminNavigation::workspaceGroups($sections['management'], ['Admin', 'management'], 'management'), 'url'), true), 'Plus de groupe « Préparer l’accueil »');
    // Pastille des messages non lus : seulement là où le nombre est fourni, avec son texte pour les lecteurs d’écran.
    $badged = AdminNavigation::sections($root, $modules, true, false, ['Admin', 'management'], $translator, 'fr', ['Admin-contact.html' => 3]);
    $badgedEntry = array_values(array_filter($badged['management'], static fn (array $entry): bool => $entry['url'] === 'Admin-contact.html'));
    navigationCheck($badgedEntry !== [] && $badgedEntry[0]['badge'] === '3' && $badgedEntry[0]['badge_label'] === '3 messages non lus', 'Pastille des messages non lus');
    $oneBadge = AdminNavigation::sections($root, $modules, true, false, ['Admin', 'management'], $translator, 'fr', ['Admin-contact.html' => 1]);
    navigationCheck(array_values(array_filter($oneBadge['management'], static fn (array $entry): bool => $entry['url'] === 'Admin-contact.html'))[0]['badge_label'] === '1 message non lu', 'Pastille au singulier');
    navigationCheck(array_filter(array_column($sections['management'], 'badge')) === [], 'Aucune pastille sans message non lu');
    // 1.5.0 : toute la Configuration se consulte librement ; tout envoi demande le mot de passe.
    foreach ([['Admin', 'diagnostics'], ['Admin', 'config', 'updates'], ['Admin', 'config', 'themes'], ['Admin', 'config'], ['Admin', 'modmgr'], ['Admin', 'safety', 'rollback'], ['Admin', 'safety', 'settings']] as $page) {
        navigationCheck(!AdminNavigation::requiresConfirmation($sections['configuration'], $page, 'GET'), 'Consultation libre : ' . implode('-', $page));
        navigationCheck(!AdminNavigation::requiresConfirmation($sections['configuration'], $page, 'HEAD'), 'Consultation libre (HEAD) : ' . implode('-', $page));
        navigationCheck(AdminNavigation::requiresConfirmation($sections['configuration'], $page, 'POST'), 'Action protégée : ' . implode('-', $page));
        navigationCheck(AdminNavigation::requiresConfirmation($sections['configuration'], $page), 'Protégée par défaut sans méthode : ' . implode('-', $page));
    }
    navigationCheck(!AdminNavigation::requiresConfirmation($sections['configuration'], ['Admin', 'assistant', 'summary'], 'POST'), 'L’assistant demande lui-même le mot de passe');
    navigationCheck(!AdminNavigation::requiresConfirmation($sections['configuration'], ['Admin', 'configuration', 'site'], 'POST'), 'Une page-menu ne reçoit rien');
    navigationCheck(!AdminNavigation::requiresConfirmation($sections['configuration'], ['Admin', 'modmgr'], 'POST', ['module_action' => 'uninstall']), 'L’écran de confirmation du retrait est libre');
    navigationCheck(AdminNavigation::requiresConfirmation($sections['configuration'], ['Admin', 'modmgr'], 'POST', ['module_action' => 'uninstall_confirm']), 'Le retrait lui-même est protégé');
    navigationCheck(!AdminNavigation::requiresConfirmation($sections['configuration'], ['Admin', 'config', 'themes'], 'POST', ['themes_action' => 'cancel']), 'Annuler une analyse de thème est libre');
    navigationCheck(AdminNavigation::requiresConfirmation($sections['configuration'], ['Admin', 'config', 'themes'], 'POST', ['themes_action' => 'install']), 'Installer un thème est protégé');
    navigationCheck(!AdminNavigation::isConfigurationPage($sections['configuration'], ['Admin', 'users']), 'Les personnes ne sont pas une page de Configuration');
    navigationCheck(AdminNavigation::isConfigurationPage($sections['configuration'], ['Admin', 'config', 'themes']), 'Les thèmes sont une page de Configuration');
    $allUrls = array_column(array_merge(...array_values($sections)), 'url');
    navigationCheck(!in_array('Admin-intervention.html', $allUrls, true), 'Plus d’entrée du mode intervention dans les menus');

    // Titre de page = libellé du menu (1.4.3) : seul le premier <h1> du contenu change, attributs gardés.
    $page = '<header><h1>P3</h1></header><main class="admin-content" id="admin-content"><h1 data-admin-icon="activity">Diagnostics</h1><h1>Autre</h1></main>';
    $titled = AdminNavigation::withPageHeading($page, 'Voir la santé du site & <test>');
    navigationCheck(str_contains($titled, '<h1 data-admin-icon="activity">Voir la santé du site &amp; &lt;test&gt;</h1>'), 'Titre remplacé et échappé, attributs gardés');
    navigationCheck(str_contains($titled, '<header><h1>P3</h1></header>') && str_contains($titled, '<h1>Autre</h1>'), 'Seul le premier titre du contenu change');
    navigationCheck(AdminNavigation::withPageHeading($page, '') === $page && AdminNavigation::withPageHeading('<h1>X</h1>', 'Y') === '<h1>X</h1>', 'Rien ne change sans libellé ni zone de contenu');
    // Tâches de l'accueil : selon le rôle et les fonctions actives.
    $adminTasks = array_column(AdminNavigation::tasks($sections, true, $translator), 'url');
    navigationCheck($adminTasks[0] === 'Admin-assistant.html' && array_slice($adminTasks, 1, 2) === ['Admin-articles-new.html', 'Admin-news-new.html'], 'Le guide pas à pas ouvre la liste, puis Écrire (1.4.4)');
    navigationCheck(in_array('Admin-users-invite.html', $adminTasks, true) && in_array('Admin-diagnostics.html', $adminTasks, true), 'Tâches de l’administrateur');
    $editorTasks = array_column(AdminNavigation::tasks($editor, false, $translator), 'url');
    navigationCheck(!array_intersect($editorTasks, ['Admin-users-invite.html', 'Admin-menu.html', 'Admin-home.html', 'Admin-diagnostics.html', 'Admin-config-themes.html']), 'Aucune tâche structurelle pour le rédacteur');
    navigationCheck(in_array('Admin-articles-new.html', $editorTasks, true), 'Le rédacteur peut écrire un article');
    navigationCheck(!in_array('Admin-news-new.html', array_column(AdminNavigation::tasks($hidden, true, $translator), 'url'), true), 'Pas d’actualité si le module est désactivé');
    navigationCheck(AdminNavigation::tasks($anonymous, false, $translator) === [], 'Aucune tâche pour le visiteur');
    foreach (AdminNavigation::tasks($sections, true, $translator) as $task) {
        navigationCheck(in_array($task['color'], ['action-content', 'action-management', 'action-configuration'], true), 'Couleur d’espace sur chaque tâche');
    }
    // 1.5.2 (G3) : chaque fonction connue a sa phrase de carte, en français et en anglais.
    foreach (['fr', 'en'] as $helpLanguage) {
        $_LANG = [];
        include dirname(__DIR__) . '/var/lang/' . $helpLanguage . '.php';
        foreach (AdminNavigation::taskCatalog() as $helpArea => $helpEntries) {
            foreach ($helpEntries as $helpUrl => [, $helpKey]) {
                navigationCheck(isset($_LANG[$helpKey . '_help']) && $_LANG[$helpKey . '_help'] !== '', 'Phrase de carte (' . $helpLanguage . ') : ' . $helpUrl);
            }
        }
    }
    echo "Navigation complète des modules, Actualités, rôles et désactivation : OK\n";
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(1);
}
