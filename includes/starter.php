<?php
declare(strict_types=1);

// 1.7.2 : « Que voulez-vous présenter ? », le site de départ d'un site neuf.
if (!$isAdmin) {
    http_response_code(403);
    $template->setSlot('main', './var/admin/templates/access-denied.tpl');
    return;
}
$starterConfiguration = \Portix\Configuration\SiteConfiguration::load(dirname(__DIR__));
if (!\Portix\Installation\StarterSite::isPending($starterConfiguration)) {
    header('Location: Admin.html', true, 303);
    exit;
}
$starter = new \Portix\Installation\StarterSite(dirname(__DIR__), $database, (string) $CONFIG['lang']);
require_once './includes/class/html_sanitizer.class.php';
$starterMessage = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    try {
        PortixSecurity::requirePostWithCsrf();
        $starterAction = (string) ($_POST['starter_action'] ?? '');
        if ($starterAction === 'later') {
            $_SESSION['p3_starter_seen'] = true;
            header('Location: Admin.html', true, 303);
            exit;
        }
        if ($starterAction === 'skip') {
            $starterConfiguration->update(['starter' => 'skipped']);
            \Portix\Support\Flash::set($translator->text('starter_skipped'));
            header('Location: Admin.html', true, 303);
            exit;
        }
        if ($starterAction !== 'apply') {
            throw new RuntimeException('starter_invalid');
        }
        PortixSecurity::requireConfirmation($user, 'starter.apply');
        $starter->apply($starterConfiguration, (string) ($_POST['activity'] ?? ''), $user->pseudo(), [
            'agenda' => $translator->text('starter_label_agenda'), 'news' => $translator->text('starter_label_news'),
            'events' => $translator->text('starter_label_events'),
        ]);
        \Portix\Support\Flash::set($translator->text('starter_created'));
        header('Location: Admin-articles-pages.html', true, 303);
        exit;
    } catch (RuntimeException $error) {
        $starterMessage = $translator->exception($error);
    }
}

$template->setSlot('main', './var/admin/templates/starter.tpl');
$template->set('starter_message', $starterMessage);
$activities = $starter->activities();
$chosen = is_string($_GET['activity'] ?? null) ? $_GET['activity'] : (string) ($_POST['activity'] ?? '');
$preview = null;
foreach ($activities as $activity) {
    if ($activity['id'] === $chosen) {
        $preview = $activity;
    }
    $names = array_column(array_merge($activity['pages'], $activity['legal']), 'title');
    $template->addRow('activity', ['id' => $activity['id'], 'name' => $activity['name'],
        'pages' => $names === [] ? $translator->text('starter_no_page') : implode(', ', $names)]);
}
$template->set('starter_preview', $preview === null ? '0' : '1');
if ($preview !== null) {
    $template->set('starter_id', $preview['id']);
    $template->set('starter_name', $preview['name']);
    $pages = array_merge($preview['pages'], $preview['legal']);
    foreach ($pages as $page) {
        $template->addRow('starterpage', ['title' => $page['title']]);
    }
    $template->set('starter_has_pages', $pages === [] ? '0' : '1');
    $menuNames = array_merge([$translator->text('starter_label_home')], array_column($preview['pages'], 'title'));
    $states = $starter->functions($preview['functions']);
    foreach ($states as $state) {
        if ($state['prefix'] === 'agenda' && $state['state'] === 'active') { $menuNames[] = $translator->text('starter_label_agenda'); }
        if ($state['prefix'] === 'contact' && $state['state'] !== 'absent') { $menuNames[] = $translator->text('starter_label_contact'); }
    }
    $template->set('starter_menu', implode(' · ', $menuNames) . ($preview['legal'] === [] ? '' : '. ' . sprintf($translator->text('starter_footer'), implode(', ', array_column($preview['legal'], 'title')))));
    $template->set('starter_home', $translator->text($pages === [] ? 'starter_home_plain' : 'starter_home_help'));
    foreach ($states as $state) {
        $template->addRow('starterfunction', [
            'name' => $translator->text('starter_function_' . $state['prefix']),
            'state' => $translator->text('starter_state_' . $state['state']),
            'url' => $state['state'] === 'disabled' ? 'Admin-config-modules.html' : ($state['state'] === 'absent' ? 'Admin-config-updates.html' : ''),
            'action' => $translator->text($state['state'] === 'disabled' ? 'starter_enable' : 'starter_install'),
        ]);
    }
}
