<?php
declare(strict_types=1);

require_once './includes/class/html_sanitizer.class.php';
require_once './var/modules/agenda/src/Agenda.php';
require_once './var/modules/agenda/src/AgendaRepository.php';
require_once './var/modules/agenda/src/AgendaPublic.php';
require_once './var/modules/agenda/src/AgendaIcs.php';

use PortixModule\Agenda\Agenda;
use PortixModule\Agenda\AgendaIcs;
use PortixModule\Agenda\AgendaPublic;
use PortixModule\Agenda\AgendaRepository;

$agendaRepository = new AgendaRepository($database->connection());
$agenda = new Agenda($translator, basename((string) ($CONFIG['lang'] ?? 'fr')));
$agendaSettings = PortixSettings::read('agenda', ['practical' => '', 'booking_email' => '']);
$agendaContact = false;
foreach ($modules as $agendaModule) {
    if ((string) $agendaModule['prefix'] === 'contact' && !empty($agendaModule['enabled'])) {
        $agendaContact = true;
    }
}
$agendaView = new AgendaPublic($agenda, $translator, $agendaContact, (string) $agendaSettings['booking_email']);
$agendaToday = Agenda::today();
$agendaArgument = array_map('strval', array_values($argument));
$agendaAction = $agendaArgument[1] ?? '';
$template->set('agenda_asset_version', trim((string) file_get_contents(__DIR__ . '/MODULE-VERSION')));
$agendaShow = static function (string $html) use ($template): void {
    $template->set('agenda_html', \Portix\View\Html::trusted($html));
    $template->setSlot('main', './var/modules/agenda/templates/page.tpl');
};
$agendaNotFound = static function () use ($template, $pageMetadata, $CONFIG): void {
    http_response_code(404);
    $pageMetadata->noIndexNoFollow();
    $theme = './var/templates/' . basename((string) ($CONFIG['template'] ?? 'modern')) . '/not-found.tpl';
    $template->setSlot('main', is_file($theme) ? $theme : './var/templates/modern/not-found.tpl');
};
$agendaBody = static fn (string $body): string => \Portix\Media\ResponsiveImages::enhance(
    PortixHtmlSanitizer::clean($body), dirname(__DIR__, 3), (string) ($CONFIG['template'] ?? '')
);
$agendaCategories = $agendaRepository->categories();
$agendaCategorySlug = is_string($_GET['categorie'] ?? null) ? $_GET['categorie'] : '';
$agendaCategoryId = null;
foreach ($agendaCategories as $category) {
    if ($category['slug'] === $agendaCategorySlug) {
        $agendaCategoryId = (int) $category['id'];
    }
}
if ($agendaCategoryId === null) {
    $agendaCategorySlug = '';
}

if ($agendaAction === '') {
    $pageMetadata->define($translator->text('agenda_title'), $translator->text('agenda_intro'), 'agenda.html');
    $agendaShow($agendaView->listing($agendaRepository->upcoming($agendaToday, $agendaCategoryId), $agendaCategories, $agendaCategorySlug, $agendaToday));
    return;
}

if ($agendaAction === 'archives') {
    $month = count($agendaArgument) === 4 ? $agendaArgument[2] . '-' . $agendaArgument[3] : '';
    if (count($agendaArgument) !== 2 && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', $month) !== 1) {
        $agendaNotFound();
        return;
    }
    $months = $agendaRepository->pastMonths($agendaToday);
    $search = mb_substr(trim(is_string($_GET['q'] ?? null) ? $_GET['q'] : ''), 0, 80);
    // Sans mois choisi ni recherche : le mois le plus récent.
    $shown = $month !== '' ? $month : ($search === '' ? (string) (array_key_first($months) ?? '') : '');
    $events = $months === [] ? [] : $agendaRepository->past($agendaToday, $shown === '' ? null : $shown, $search, $agendaCategoryId, 200);
    $pageMetadata->define(
        $translator->text('agenda_archives') . ($month === '' ? '' : ' : ' . $agenda->monthName($month)),
        $translator->text('agenda_archives_intro'),
        $month === '' ? 'agenda-archives.html' : 'agenda-archives-' . $month . '.html'
    );
    if ($search !== '' || $agendaCategorySlug !== '') {
        $pageMetadata->noIndex();
    }
    $agendaShow($agendaView->archives($months, $month !== '' ? $month : $shown, $events, $agendaCategories, $agendaCategorySlug, $search));
    return;
}

if ($agendaAction === 'calendrier') {
    $period = ($agendaArgument[2] ?? '') === 'periode';
    $id = (int) ($agendaArgument[$period ? 3 : 2] ?? 0);
    if ($period) {
        $event = $agendaRepository->find($id);
        $found = $event !== null && $event['status'] === 'published' && $event['deleted_at'] === null && $event['mode'] === 'period'
            ? ['event' => $event, 'date' => null] : null;
    } else {
        $found = $agendaRepository->publishedDate($id);
    }
    if ($found === null) {
        $agendaNotFound();
        return;
    }
    $event = $found['event'];
    $date = $found['date'];
    $pageMetadata->define((string) $event['title'], '', 'agenda-' . $event['slug'] . '.html');
    $url = $pageMetadata->canonicalUrl();
    $ics = AgendaIcs::build([
        'uid' => ($date === null ? 'periode-' . $event['id'] : 'date-' . $date['id']) . '@' . (parse_url($url, PHP_URL_HOST) ?: 'p3-agenda'),
        'title' => (string) $event['title'],
        'day' => $date === null ? (string) $event['period_start'] : (string) $date['day'],
        'end_day' => $date === null ? (string) $event['period_end'] : (string) $date['day'],
        'time' => $date['time'] ?? null,
        'location' => trim($event['place_name'] . ', ' . $event['place_address'], ', '),
        'description' => (string) ($event['summary'] ?: ($date['note'] ?? '')),
        'url' => $url,
        'cancelled' => !empty($date['cancelled']),
    ]);
    header('Content-Type: text/calendar; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $event['slug'] . '.ics"');
    header('X-Robots-Tag: noindex');
    echo $ics;
    exit;
}

if ($agendaAction === 'preview') {
    $allowed = isset($user) && is_object($user) && method_exists($user, 'isAdmin') && $user->isAdmin();
    $preview = $allowed ? (new \Portix\Preview\SessionPreviewStore())->get('agenda', $agendaArgument[2] ?? '') : null;
    if ($preview === null) {
        $agendaNotFound();
        return;
    }
    header('Cache-Control: private, no-store, max-age=0');
    $pageMetadata->define((string) $preview['title'], '', '');
    $pageMetadata->noIndexNoFollow();
    $agendaShow($agendaView->sheet($preview, $agendaBody((string) $preview['body']),
        (string) ($preview['practical'] ?: $agendaSettings['practical']), $agendaToday, true));
    return;
}

$agendaSlug = implode('-', array_slice($agendaArgument, 1));
$event = $agendaRepository->findPublished($agendaSlug);
if ($event === null) {
    $agendaNotFound();
    return;
}
$description = (string) ($event['summary'] ?: $event['body']);
$pageMetadata->define((string) $event['title'], $description, 'agenda-' . $event['slug'] . '.html', 'website',
    (string) $event['published_at'], (string) $event['updated_at'], '', (string) $event['image'], 'Article', (string) $event['image_alt']);
$url = $pageMetadata->canonicalUrl();
foreach ($agendaView->structuredData($event, $url, $pageMetadata->imageUrl(),
    \Portix\Seo\PageMetadata::descriptionText($description), $agendaToday) as $node) {
    $pageMetadata->addStructuredData($node);
}
$agendaShow($agendaView->sheet($event, $agendaBody((string) $event['body']),
    (string) ($event['practical'] ?: $agendaSettings['practical']), $agendaToday));
