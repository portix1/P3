<?php
declare(strict_types=1);

require_once './includes/class/html_sanitizer.class.php';
require_once './includes/class/image_storage.class.php';
foreach (['Agenda', 'AgendaPermissions', 'AgendaRepository', 'AgendaForm', 'AgendaAdminView'] as $agendaClass) {
    require_once __DIR__ . '/src/' . $agendaClass . '.php';
}

use Portix\Support\Flash;
use PortixModule\Agenda\Agenda;
use PortixModule\Agenda\AgendaAdminView;
use PortixModule\Agenda\AgendaForm;
use PortixModule\Agenda\AgendaPermissions;
use PortixModule\Agenda\AgendaRepository;

PortixSecurity::requireRole($user, 'admin');
if (!AgendaPermissions::canManage($user)) {
    http_response_code(403);
    $template->setSlot('main', './var/admin/templates/not-found.tpl');
    return;
}

$agendaRepository = new AgendaRepository($database->connection());
$agenda = new Agenda($translator, basename((string) ($CONFIG['lang'] ?? 'fr')));
$agendaView = new AgendaAdminView($agenda, $translator, PortixSecurity::csrfToken());
$agendaScreen = (string) ($argument[2] ?? '');
$agendaAction = (string) ($_POST['agenda_action'] ?? '');
$agendaPost = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';

// Envoi d'image depuis l'éditeur.
if ($agendaScreen === 'upload' && (string) ($argument[3] ?? '') === 'image') {
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store');
    if (!$agendaPost || !PortixSecurity::csrfIsValid()) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => $translator->text('agenda_upload_failed')]);
        exit;
    }
    try {
        $name = PortixImageStorage::storeUploadedFile($_FILES['image'] ?? [], dirname(__DIR__, 3) . '/var/uploads/images');
        http_response_code(201);
        echo json_encode(['ok' => true, 'url' => 'var/uploads/images/' . $name], JSON_UNESCAPED_SLASHES);
    } catch (Throwable $error) {
        error_log((string) $error);
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => $translator->text('agenda_upload_failed')]);
    }
    exit;
}

$agendaRepository->seedCategories();
$agendaContactEnabled = !empty($repositories->modules()->findByPrefix('contact')['enabled']);
$agendaSettings = PortixSettings::read('agenda', ['practical' => '', 'booking_email' => '']);
$agendaContactAvailable = $agendaContactEnabled || (string) $agendaSettings['booking_email'] !== '';
$agendaMessage = '';
$agendaError = false;
$agendaFail = static function (Throwable $error) use (&$agendaMessage, &$agendaError, $translator): void {
    $key = $error->getMessage();
    if (!str_starts_with($key, 'agenda_error_')) {
        $text = $translator->exception($error);
        if ($text === $key && !($error instanceof RuntimeException)) {
            error_log((string) $error);
            $key = 'agenda_error_generic';
        }
    }
    // « Mis en attente de validation » n'est pas une erreur.
    $agendaError = $key !== 'task_queued';
    $agendaMessage = $translator->text($key, $key);
};
$agendaRedirect = static function (string $url): never {
    header('Location: ' . $url, true, 303);
    exit;
};
$agendaRender = static function (string $html) use ($template): void {
    $template->set('agenda_asset_version', trim((string) file_get_contents(__DIR__ . '/MODULE-VERSION')));
    $template->set('agenda_html', \Portix\View\Html::trusted($html));
    $template->setSlot('main', 'var/modules/agenda/templates/admin.tpl');
};
$agendaAnnounce = static function (?array $event): void {
    if ($event !== null && $event['published_at'] !== null) {
        \Portix\Seo\PublishedContentEvents::announce('agenda-' . $event['slug'] . '.html');
        \Portix\Seo\PublishedContentEvents::announce('agenda.html');
    }
};

if ($agendaScreen === 'settings') {
    $agendaSettingsPage = \Portix\Configuration\SettingsPage::open('events', $user->pseudo(), dirname(__DIR__, 3), $modules, $configuration,
        $database->connection(), $repositories->modules(), $CONFIG, $_LANG ?? []);
    if ($agendaPost) {
        try {
            PortixSecurity::requirePostWithCsrf();
            $place = ['name' => (string) ($_POST['place_name'] ?? ''), 'address' => (string) ($_POST['place_address'] ?? ''), 'map_url' => trim((string) ($_POST['place_map_url'] ?? ''))];
            $id = (int) ($_POST['id'] ?? 0) ?: null;
            if ($agendaAction === 'settings') {
                $errors = $agendaSettingsPage->record($_POST);
                if ($errors !== []) {
                    throw new RuntimeException((string) reset($errors));
                }
                Flash::set($translator->text('config_pending_saved'));
            } else {
                // Le mot de passe est déjà demandé par le moteur (page de la Configuration, envoi mis en file).
                match ($agendaAction) {
                    'place_save' => $agendaRepository->savePlace($id, $place, isset($_POST['is_default'])),
                    'place_delete' => $agendaRepository->deletePlace((int) $id),
                    'category_save' => $agendaRepository->saveCategory($id, (string) ($_POST['name'] ?? '')),
                    'category_delete' => $agendaRepository->deleteCategory((int) $id),
                    default => throw new RuntimeException('agenda_error_generic'),
                };
                Flash::set($translator->text('agenda_settings_saved'));
            }
            $agendaRedirect('Admin-agenda-settings.html');
        } catch (RuntimeException $error) {
            $agendaFail($error);
        }
    }
    $agendaRender($agendaView->settings($agendaSettingsPage->overlay($agendaSettings), $agendaRepository->places(), $agendaRepository->categories(), $agendaMessage, $agendaError));
    return;
}

if ($agendaScreen === 'new' || $agendaScreen === 'edit') {
    $event = null;
    if ($agendaScreen === 'edit') {
        $event = $agendaRepository->find((int) ($argument[3] ?? 0));
        if ($event === null || $event['deleted_at'] !== null) {
            http_response_code(404);
            $template->setSlot('main', './var/admin/templates/not-found.tpl');
            return;
        }
    }
    $form = null;
    if ($agendaPost) {
        $form = AgendaForm::fromPost($_POST);
        try {
            PortixSecurity::requirePostWithCsrf();
            $body = PortixImageStorage::optimiseReferencedFilenames(PortixHtmlSanitizer::clean($form['body']), dirname(__DIR__, 3) . '/var/uploads/images');
            if (!\Portix\Media\LocalImage::allowedChange($form['image'], (string) ($event['image'] ?? ''))) {
                throw new RuntimeException('agenda_error_image');
            }
            if ($agendaAction === 'preview') {
                $checked = AgendaForm::validate($form, false, true);
                $place = $checked['place'] === null ? null : ['name' => $checked['place']['name'], 'address' => $checked['place']['address'], 'map_url' => $checked['place']['map_url'], 'is_default' => 0];
                foreach ($agendaRepository->places() as $known) {
                    if ($place === null && (int) $known['id'] === (int) $checked['data']['place_id']) {
                        $place = $known;
                    }
                }
                $category = '';
                foreach ($agendaRepository->categories() as $known) {
                    if ((int) $known['id'] === (int) $checked['data']['category_id']) {
                        $category = $known['name'];
                    }
                }
                $token = (new \Portix\Preview\SessionPreviewStore())->create('agenda', $checked['data'] + [
                    'dates' => $checked['dates'], 'body' => $body, 'image' => $form['image'], 'category_name' => $category,
                    'place_name' => $place['name'] ?? '', 'place_address' => $place['address'] ?? '', 'place_map_url' => $place['map_url'] ?? '',
                    'place_is_default' => $place['is_default'] ?? 0,
                ]);
                $agendaRedirect('agenda-preview-' . $token . '.html');
            }
            $publish = $agendaAction === 'publish' || $agendaAction === 'save';
            if (!in_array($agendaAction, ['draft', 'publish', 'save', 'unpublish'], true)) {
                throw new RuntimeException('agenda_error_generic');
            }
            $checked = AgendaForm::validate($form, $publish, $agendaContactAvailable);
            $id = $agendaRepository->save(
                $event === null ? null : (int) $event['id'],
                $checked['data'] + ['body' => $body, 'image' => $form['image'], 'status' => $publish ? 'published' : 'draft'],
                $checked['dates'],
                $checked['place'],
                (string) ($_POST['updated_at'] ?? ''),
                $user->pseudo()
            );
            $saved = $agendaRepository->find($id);
            if ($publish || $agendaAction === 'unpublish') {
                $agendaAnnounce($saved);
            }
            Flash::set(match (true) {
                $agendaAction === 'publish' => sprintf($translator->text('agenda_published'), $checked['data']['title']),
                $agendaAction === 'save' => $translator->text('agenda_saved'),
                $agendaAction === 'unpublish' => $translator->text('agenda_unpublished'),
                default => $translator->text('agenda_saved_draft'),
            });
            $agendaRedirect('Admin-agenda.html' . ($publish ? '' : '?onglet=drafts'));
        } catch (Throwable $error) {
            $agendaFail($error);
        }
    } elseif ($event === null && isset($_GET['copie'])) {
        $source = $agendaRepository->find((int) $_GET['copie']);
        if ($source !== null) {
            // Une copie garde tout sauf les dates ; l'heure de la première séance est reprise.
            $form = AgendaForm::fromEvent($source);
            $time = (string) ($source['dates'][0]['time'] ?? '');
            $form['dates'] = $time === '' ? [] : [['id' => 0, 'day' => '', 'time' => $time, 'note' => '', 'sold_out' => 0, 'cancelled' => 0, 'postponed_from' => '']];
            $form['period_start'] = $form['period_end'] = '';
        }
    }
    $agendaRender($agendaView->form($form ?? AgendaForm::fromEvent($event), $event, $agendaRepository->categories(), $agendaRepository->places(), $agendaMessage, $agendaError));
    return;
}

if ($agendaPost) {
    try {
        PortixSecurity::requirePostWithCsrf();
        $id = (int) ($_POST['id'] ?? 0);
        $event = $agendaRepository->find($id);
        if ($event === null) {
            throw new RuntimeException('agenda_error_missing');
        }
        if ($agendaAction === 'delete') {
            $agendaRepository->softDelete($id);
            $agendaAnnounce($event);
            Flash::set(sprintf($translator->text('agenda_deleted'), $event['title']), [
                'url' => 'Admin-agenda.html', 'fields' => ['agenda_action' => 'restore', 'id' => (string) $id], 'label' => $translator->text('agenda_undo'),
            ]);
        } elseif ($agendaAction === 'restore') {
            $agendaRepository->restore($id);
            Flash::set($translator->text('agenda_restored'));
        } elseif ($agendaAction === 'purge') {
            PortixSecurity::requireConfirmation($user, 'agenda.purge');
            $agendaRepository->purge($id);
            Flash::set($translator->text('agenda_purged'));
        } else {
            throw new RuntimeException('agenda_error_generic');
        }
        $agendaRedirect('Admin-agenda.html' . ($agendaAction === 'delete' ? '' : '?onglet=drafts'));
    } catch (RuntimeException $error) {
        $agendaFail($error);
    }
}

$agendaTab = in_array($_GET['onglet'] ?? '', ['upcoming', 'past', 'drafts', 'deleted'], true) ? $_GET['onglet'] : 'upcoming';
$agendaSearch = mb_substr(trim(is_string($_GET['q'] ?? null) ? $_GET['q'] : ''), 0, 80);
$agendaRender($agendaView->listing($agendaRepository->adminList($agendaTab, Agenda::today(), $agendaSearch), $agendaTab, $agendaSearch,
    $agendaRepository->deletedCount(), $agendaContactEnabled, $agendaMessage, $agendaError));
