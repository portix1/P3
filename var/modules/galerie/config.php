<?php
declare(strict_types=1);

foreach (['GaleriePermissions', 'GalerieFiles', 'GalerieRepository', 'GalerieAdminView'] as $galerieClass) {
    require_once __DIR__ . '/src/' . $galerieClass . '.php';
}

use Portix\Support\Flash;
use PortixModule\Galerie\GalerieAdminView;
use PortixModule\Galerie\GalerieFiles;
use PortixModule\Galerie\GaleriePermissions;
use PortixModule\Galerie\GalerieRepository;

$galerieScreen = (string) ($argument[2] ?? '');
$galeriePost = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
if (!GaleriePermissions::canManage($user) || ($galerieScreen === 'settings' && !$user->isAdmin())) {
    http_response_code(403);
    $template->setSlot('main', './var/admin/templates/access-denied.tpl');
    return;
}
$galerieRoot = dirname(__DIR__, 3);
$galerie = new GalerieRepository($database->connection());
$galerieFiles = new GalerieFiles($galerieRoot);
$galerieView = new GalerieAdminView($translator, PortixSecurity::csrfToken());
$galerieContact = false;
foreach ($modules as $galerieModule) {
    $galerieContact = $galerieContact || ((string) $galerieModule['prefix'] === 'contact' && !empty($galerieModule['enabled']));
}
$galerieError = static function (Throwable $error) use ($translator): string {
    $key = $error->getMessage();
    if (str_starts_with($key, 'galerie_error_')) {
        return $translator->text($key);
    }
    if ($error instanceof RuntimeException) {
        return $translator->exception($error);
    }
    error_log((string) $error);
    return $translator->text('galerie_error_generic');
};
$galerieImage = static fn (array $image): array => [
    'id' => (int) $image['id'], 'thumb' => GalerieFiles::url((string) $image['file'], 480), 'large' => GalerieFiles::url((string) $image['file'], 1200),
    'width' => (int) $image['width'], 'height' => (int) $image['height'], 'name' => (string) $image['original_name'],
    'title' => (string) $image['title'], 'text' => (string) $image['text'], 'alt' => (string) $image['alt'],
];
$galerieAnnounce = static function (?array $album): void {
    if ($album !== null && $album['published_at'] !== null && empty($album['hidden'])) {
        \Portix\Seo\PublishedContentEvents::announce('galerie-' . $album['slug'] . '.html');
        \Portix\Seo\PublishedContentEvents::announce('galerie.html');
    }
};
$galerieRender = static function (string $html) use ($template, $translator): void {
    $template->set('galerie_asset_version', trim((string) file_get_contents(__DIR__ . '/MODULE-VERSION')));
    $template->set('galerie_html', \Portix\View\Html::trusted($html));
    $labels = [];
    foreach (['up', 'down', 'drag', 'rotate', 'cover', 'remove', 'is_cover', 'focus', 'own_caption', 'shared_caption', 'caption_title', 'caption_text', 'alt',
        'alt_help', 'sending', 'sent', 'failed', 'retry', 'leave', 'count_one', 'count_many', 'other_albums', 'no_caption'] as $label) {
        $labels[$label] = $translator->text('galerie_js_' . $label);
    }
    $template->set('galerie_labels', (string) json_encode($labels, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    $template->set('galerie_csrf', PortixSecurity::csrfToken());
    $template->setSlot('main', 'var/modules/galerie/templates/admin.tpl');
};

// Envois de l'éditeur et de la photothèque (réponses JSON).
if (in_array($galerieScreen, ['upload', 'rotate', 'picker'], true)) {
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store');
    try {
        if (!$galeriePost || !PortixSecurity::csrfIsValid()) {
            http_response_code(403);
            throw new RuntimeException('galerie_error_session');
        }
        if ($galerieScreen === 'upload') {
            $upload = $_FILES['image'] ?? [];
            $stored = $galerieFiles->store($upload);
            $result = ['image' => $galerieImage($galerie->addImage($stored, (string) ($upload['name'] ?? ''), $user->pseudo()))];
        } elseif ($galerieScreen === 'rotate') {
            $image = $galerie->image((int) ($_POST['id'] ?? 0));
            if ($image === null || !GaleriePermissions::canEdit($user, $image)) {
                throw new RuntimeException('galerie_error_missing');
            }
            $galerie->replaceFile((int) $image['id'], $galerieFiles->rotate((string) $image['file']));
            $galerieFiles->delete((string) $image['file']);
            $result = ['image' => $galerieImage($galerie->image((int) $image['id'])),
                'albums' => array_values(array_column($galerie->imageAlbums((int) $image['id']), 'title'))];
        } else {
            $library = $galerie->library(mb_substr(trim((string) ($_POST['q'] ?? '')), 0, 80), '', (int) ($_POST['page'] ?? 1));
            $result = ['images' => array_map($galerieImage, $library['images']), 'page' => $library['page'], 'pages' => $library['pages']];
        }
        echo json_encode(['ok' => true] + $result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    } catch (Throwable $error) {
        if (http_response_code() === 200) {
            http_response_code(422);
        }
        echo json_encode(['ok' => false, 'error' => $galerieError($error)], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

$galerie->purge($galerieFiles);
$galerieAction = (string) ($_POST['galerie_action'] ?? '');
$galerieMessage = '';
$galerieFailed = false;
$galerieRedirect = static function (string $url): never {
    header('Location: ' . $url, true, 303);
    exit;
};

if ($galerieScreen === 'settings') {
    $galeriePage = \Portix\Configuration\SettingsPage::open('gallery', $user->pseudo(), $galerieRoot, $modules, $configuration,
        $database->connection(), $repositories->modules(), $CONFIG, $_LANG ?? []);
    if ($galeriePost) {
        try {
            PortixSecurity::requirePostWithCsrf();
            $errors = $galeriePage->record($_POST);
            if ($errors !== []) {
                throw new RuntimeException((string) reset($errors));
            }
            Flash::set($translator->text('config_pending_saved'));
            $galerieRedirect('Admin-galerie-settings.html');
        } catch (RuntimeException $error) {
            $galerieMessage = $galerieError($error);
            $galerieFailed = true;
        }
    }
    $galerieRender($galerieView->settings($galeriePage->overlay(PortixSettings::read('galerie', ['name' => ''])), $galerieMessage, $galerieFailed));
    return;
}

if ($galerieScreen === 'phototheque') {
    if ($galeriePost) {
        try {
            PortixSecurity::requirePostWithCsrf();
            if ($galerieAction === 'recover') {
                PortixSecurity::requireRole($user, 'admin');
                foreach ($galerieFiles->orphans($galerie->knownFiles()) as $file) {
                    $galerie->addImage($galerieFiles->describe($file), '', $user->pseudo());
                }
                Flash::set($translator->text('galerie_recovered'));
            } else {
                $image = $galerie->image((int) ($_POST['id'] ?? 0));
                if ($image === null) {
                    throw new RuntimeException('galerie_error_missing');
                }
                if ($galerieAction === 'caption' && GaleriePermissions::canEdit($user, $image)) {
                    $galerie->saveCaption((int) $image['id'], $_POST['title'] ?? '', $_POST['text'] ?? '', $_POST['alt'] ?? '');
                    Flash::set($translator->text('galerie_saved'));
                } elseif ($galerieAction === 'delete' && GaleriePermissions::canDeleteImage($user, $image, count($galerie->imageAlbums((int) $image['id'])))) {
                    $galerie->deleteImage((int) $image['id']);
                    Flash::set($translator->text('galerie_image_deleted'), ['url' => 'Admin-galerie-phototheque.html',
                        'fields' => ['galerie_action' => 'restore', 'id' => (string) $image['id']], 'label' => $translator->text('galerie_undo')]);
                } elseif ($galerieAction === 'restore' && GaleriePermissions::canEdit($user, $image)) {
                    $galerie->restoreImage((int) $image['id']);
                    Flash::set($translator->text('galerie_restored'));
                } else {
                    throw new RuntimeException('galerie_error_denied');
                }
            }
            $galerieRedirect('Admin-galerie-phototheque.html');
        } catch (RuntimeException $error) {
            $galerieMessage = $galerieError($error);
            $galerieFailed = true;
        }
    }
    $galerieSearch = mb_substr(trim(is_string($_GET['q'] ?? null) ? $_GET['q'] : ''), 0, 80);
    $galerieFilter = is_string($_GET['album'] ?? null) ? $_GET['album'] : '';
    $library = $galerie->library($galerieSearch, $galerieFilter, (int) ($_GET['p'] ?? 1));
    $uses = $missing = [];
    foreach ($library['images'] as $image) {
        $uses[(int) $image['id']] = $galerie->imageAlbums((int) $image['id']);
        if (!$galerieFiles->exists((string) $image['file'])) {
            $missing[(int) $image['id']] = true;
        }
    }
    $galerieRender($galerieView->library($library, $uses, $galerie->albums(), $galerie->library('', '', 1, true)['images'],
        count($galerieFiles->orphans($galerie->knownFiles())), $missing, $galerieSearch, $galerieFilter, $user, $galerieMessage, $galerieFailed));
    return;
}

if ($galerieScreen === 'new' || $galerieScreen === 'edit') {
    $album = null;
    if ($galerieScreen === 'edit') {
        $album = $galerie->album((int) ($argument[3] ?? 0));
        if ($album === null || $album['deleted_at'] !== null || !GaleriePermissions::canEdit($user, $album)) {
            http_response_code(404);
            $template->setSlot('main', './var/admin/templates/not-found.tpl');
            return;
        }
    }
    $state = json_decode((string) ($_POST['album_json'] ?? ''), true, 8);
    $state = is_array($state) ? $state : [];
    $submittedItems = is_array($state['items'] ?? null) ? $state['items'] : [];
    if ($galeriePost) {
        try {
            PortixSecurity::requirePostWithCsrf();
            if (!in_array($galerieAction, ['draft', 'publish', 'save', 'unpublish'], true)) {
                throw new RuntimeException('galerie_error_generic');
            }
            $status = in_array($galerieAction, ['publish', 'save'], true) ? 'published' : 'draft';
            $checked = $galerie->validate(['items' => $submittedItems, 'cover_id' => $state['cover_id'] ?? 0] + $_POST, $status === 'published');
            $id = $galerie->save($album === null ? null : (int) $album['id'], $checked['data'], $checked['items'], $status,
                (string) ($_POST['updated_at'] ?? ''), $user->pseudo());
            // Légendes de la photothèque : modifiables ici tant que l'image ne sert que dans cet album.
            foreach ($submittedItems as $item) {
                $image = is_array($item) && !empty($item['library']) ? $galerie->image((int) ($item['image_id'] ?? 0)) : null;
                if ($image !== null && GaleriePermissions::canEdit($user, $image) && count($galerie->imageAlbums((int) $image['id'])) <= 1) {
                    $own = !empty($item['own']);
                    $galerie->saveCaption((int) $image['id'], $own ? $image['title'] : ($item['title'] ?? ''), $own ? $image['text'] : ($item['text'] ?? ''), $item['alt'] ?? '');
                }
            }
            $saved = $galerie->album($id);
            if ($status === 'published' || $galerieAction === 'unpublish') {
                $galerieAnnounce($saved);
            }
            Flash::set($translator->text(match ($galerieAction) {
                'publish' => 'galerie_published', 'unpublish' => 'galerie_unpublished', 'save' => 'galerie_saved', default => 'galerie_saved_draft',
            }));
            $galerieRedirect('Admin-galerie-edit-' . $id . '.html');
        } catch (Throwable $error) {
            $galerieMessage = $galerieError($error);
            $galerieFailed = true;
        }
    }
    // Valeurs affichées : la saisie refusée est conservée.
    $values = $album ?? ['title' => '', 'intro' => '', 'day' => '', 'crop' => 'square', 'size' => 'medium', 'captions' => 'zoom', 'sort' => 'manual',
        'in_gallery' => 1, 'people' => 0, 'hidden' => 0, 'cover_id' => null];
    $items = [];
    if ($galeriePost) {
        foreach (['title', 'intro', 'day', 'crop', 'size', 'captions', 'sort'] as $key) {
            $values[$key] = is_string($_POST[$key] ?? null) ? $_POST[$key] : $values[$key];
        }
        foreach (['in_gallery', 'people', 'hidden'] as $key) {
            $values[$key] = empty($_POST[$key]) ? 0 : 1;
        }
        $values['cover_id'] = $state['cover_id'] ?? null;
        foreach ($submittedItems as $item) {
            $image = is_array($item) ? $galerie->image((int) ($item['image_id'] ?? 0)) : null;
            if ($image !== null) {
                $items[] = $galerieImage($image) + ['focus_x' => (int) ($item['focus_x'] ?? 50), 'focus_y' => (int) ($item['focus_y'] ?? 50),
                    'own' => !empty($item['own']), 'own_title' => (string) ($item['title'] ?? ''), 'own_text' => (string) ($item['text'] ?? '')];
            }
        }
    } elseif ($album !== null) {
        foreach ($galerie->items(['sort' => 'manual'] + $album) as $row) {
            $items[] = $galerieImage(['title' => $row['library_title'], 'text' => $row['library_text']] + $row)
                + ['focus_x' => (int) $row['focus_x'], 'focus_y' => (int) $row['focus_y'], 'own' => $row['own'],
                    'own_title' => (string) $row['own_title'], 'own_text' => (string) $row['own_text']];
        }
    }
    foreach ($items as &$item) {
        $item['others'] = array_values(array_column(array_filter($galerie->imageAlbums($item['id']),
            static fn (array $other): bool => $album === null || (int) $other['id'] !== (int) $album['id']), 'title'));
        $item['editable'] = GaleriePermissions::canEdit($user, $galerie->image($item['id']));
    }
    unset($item);
    $payload = ['album' => array_intersect_key($values, array_flip(['title', 'intro', 'day', 'crop', 'size', 'captions', 'sort', 'in_gallery', 'people', 'hidden'])),
        'cover_id' => $values['cover_id'] === null ? null : (int) $values['cover_id'], 'items' => $items];
    $galerieRender($galerieView->editor($album, $payload, $album === null ? [] : $galerie->usedOn((int) $album['id']),
        $galerieMessage, $galerieFailed, $user->isAdmin(), $galerieContact));
    return;
}

if ($galeriePost) {
    try {
        PortixSecurity::requirePostWithCsrf();
        $album = $galerie->album((int) ($_POST['id'] ?? 0));
        if ($album === null) {
            throw new RuntimeException('galerie_error_missing');
        }
        if (!GaleriePermissions::canEdit($user, $album) || (in_array($galerieAction, ['up', 'down'], true) && !$user->isAdmin())) {
            throw new RuntimeException('galerie_error_denied');
        }
        if ($galerieAction === 'delete') {
            $galerie->deleteAlbum((int) $album['id']);
            $galerieAnnounce($album);
            Flash::set(sprintf($translator->text('galerie_album_deleted'), $album['title']), ['url' => 'Admin-galerie.html',
                'fields' => ['galerie_action' => 'restore', 'id' => (string) $album['id']], 'label' => $translator->text('galerie_undo')]);
        } elseif ($galerieAction === 'restore') {
            $galerie->restoreAlbum((int) $album['id']);
            $galerieAnnounce($album);
            Flash::set($translator->text('galerie_restored'));
        } elseif ($galerieAction === 'up' || $galerieAction === 'down') {
            $ids = array_map('intval', array_column($galerie->albums(), 'id'));
            $from = array_search((int) $album['id'], $ids, true);
            $to = $galerieAction === 'up' ? $from - 1 : $from + 1;
            if ($from !== false && isset($ids[$to])) {
                [$ids[$from], $ids[$to]] = [$ids[$to], $ids[$from]];
                $galerie->reorder($ids);
            }
        } else {
            throw new RuntimeException('galerie_error_generic');
        }
        $galerieRedirect('Admin-galerie.html');
    } catch (RuntimeException $error) {
        $galerieMessage = $galerieError($error);
        $galerieFailed = true;
    }
}
$albums = $galerie->albums();
$covers = [];
foreach ($albums as $album) {
    $items = $galerie->items($album);
    $cover = current(array_filter($items, static fn (array $row): bool => (int) $row['image_id'] === (int) $album['cover_id'])) ?: ($items[0] ?? null);
    if ($cover !== null && $galerieFiles->exists((string) $cover['file'])) {
        $covers[(int) $album['id']] = GalerieFiles::url((string) $cover['file'], 480);
    }
}
$galerieRender($galerieView->listing($albums, $covers, $galerie->albums(true), $user, $galerieMessage, $galerieFailed));
