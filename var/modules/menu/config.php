<?php
// Administration du menu public.
$template->setSlot('main', 'var/modules/menu/templates/admin.tpl');
$menuMessage = '';

$normaliseMenuUrl = function ($value) {
    $value = trim((string) $value);
    if ($value === '' || preg_match('/[\x00-\x1F\x7F]/', $value)) {
        throw new InvalidArgumentException($translator->text('menu_invalid_url'));
    }

    $scheme = parse_url($value, PHP_URL_SCHEME);
    if (is_string($scheme) && $scheme !== '') {
        if (!in_array(strtolower($scheme), array('http', 'https'), true)
            || !is_string(parse_url($value, PHP_URL_HOST))
            || parse_url($value, PHP_URL_HOST) === '') {
            throw new InvalidArgumentException($translator->text('menu_allowed_urls'));
        }
    } elseif (substr($value, 0, 2) === '//'
        || $value[0] === '/'
        || !preg_match('!^[A-Za-z0-9][A-Za-z0-9._~%/?#=&+\-]*$!', $value)) {
        throw new InvalidArgumentException($translator->text('menu_relative_url_help'));
    }

    return $value;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST'
    && isset($_POST['menu_action'])
    && (string) $_POST['menu_action'] === 'save') {
    try {
        PortixSecurity::requirePostWithCsrf();

        $names = isset($_POST['name']) && is_array($_POST['name']) ? $_POST['name'] : array();
        $urls = isset($_POST['url']) && is_array($_POST['url']) ? $_POST['url'] : array();
        $descriptions = isset($_POST['description']) && is_array($_POST['description'])
            ? $_POST['description']
            : array();
        $deletedNames = isset($_POST['delete']) && is_array($_POST['delete'])
            ? array_map('strval', $_POST['delete'])
            : array();

        $existingNames = array();
        foreach ($repositories->menu()->allOrdered() as $existing) {
            $existingNames[(string) $existing['name']] = true;
        }

        // 1.5.4 : le nom d'une entrée existante se modifie (champ label[], même rang que name[]).
        $labels = isset($_POST['label']) && is_array($_POST['label']) ? $_POST['label'] : array();
        $renames = array();
        foreach ($names as $index => $name) {
            $name = (string) $name;
            if (!isset($existingNames[$name]) || in_array($name, $deletedNames, true)) {
                continue;
            }
            $label = trim((string) (isset($labels[$index]) ? $labels[$index] : $name));
            if ($label === '' || $label === $name) {
                continue;
            }
            $taken = isset($existingNames[$label]) && !in_array($label, $deletedNames, true);
            if (mb_strlen($label) > 100 || $taken || in_array($label, $renames, true)) {
                throw new InvalidArgumentException($translator->text('menu_invalid_name'));
            }
            $renames[$name] = $label;
        }

        $validatedUrls = array();
        foreach ($names as $index => $name) {
            if (!in_array((string) $name, $deletedNames, true)) {
                $submittedUrl = trim((string) ($urls[$index] ?? ''));
                $validatedUrls[$index] = $submittedUrl === ''
                    ? $repositories->menu()->localUrlFromName((string) $name, (string) $name)
                    : $normaliseMenuUrl($submittedUrl);
            }
        }

        $newName = trim((string) ($_POST['newname'] ?? ''));
        $newUrl = '';
        if ($newName !== '') {
            if (strlen($newName) > 100 || isset($existingNames[$newName]) || in_array($newName, $renames, true)) {
                throw new InvalidArgumentException($translator->text('menu_invalid_name'));
            }
            // 1.5.3 : un nouveau lien se choisit dans la liste des pages (ou s'écrit) ; on ne fabrique plus d'adresse à partir du nom.
            $newUrl = $normaliseMenuUrl(trim((string) ($_POST['newurl'] ?? '')));
        }

        foreach ($names as $index => $name) {
            $name = (string) $name;
            if (!isset($existingNames[$name])) {
                continue;
            }
            if (in_array($name, $deletedNames, true)) {
                $repositories->menu()->delete($name);
                continue;
            }

            $repositories->menu()->update(
                $name,
                trim((string) (isset($descriptions[$index]) ? $descriptions[$index] : '')),
                $validatedUrls[$index]
            );
            if (isset($renames[$name])) {
                $repositories->menu()->rename($name, $renames[$name]);
            }
        }

        if ($newName !== '') {
            $repositories->menu()->create(
                $newName,
                trim((string) ($_POST['newdescription'] ?? '')),
                $newUrl
            );
        }

        $order = isset($_POST['order']) && is_array($_POST['order'])
            ? array_map('strval', $_POST['order'])
            : array();
        $order = array_map(static function ($orderName) use ($renames) {
            return isset($renames[$orderName]) ? $renames[$orderName] : $orderName;
        }, $order);
        $repositories->menu()->reorder($order);
        $menuMessage = $translator->text('menu_saved');
    } catch (Throwable $error) {
        $menuMessage = $translator->exception($error);
    }
}

$template->set('menu_message', $menuMessage);

// 1.5.3 : si un envoi attend la validation, l'écran montre cette version (pas l'ancienne) ; un nouvel envoi la remplace.
$pendingMenu = null;
if (isset($user, $database)) {
    $pendingStore = $p3TaskStore instanceof \Portix\Configuration\PendingTasks
        ? $p3TaskStore
        : new \Portix\Configuration\PendingTasks($database->connection(), (string) realpath('.'));
    $pendingMenu = $pendingStore->latestForRoute($user->pseudo(), 'Admin-menu');
}
$template->set('menu_pending', $pendingMenu !== null ? '1' : '');
$template->set('newname_value', '');
$template->set('newurl_value', '');
$template->set('newdescription_value', '');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && $pendingMenu === null && is_string($_GET['add'] ?? null)
    && preg_match('/^[A-Za-z0-9._~%\-]+\.html$/', $_GET['add']) === 1) {
    $template->set('newurl_value', $_GET['add']);
    $template->set('newname_value', is_string($_GET['label'] ?? null) ? mb_substr(trim(strip_tags($_GET['label'])), 0, 100) : '');
}

$menuRows = array();
if ($pendingMenu !== null) {
    $fields = (array) $pendingMenu['fields'];
    $pNames = isset($fields['name']) && is_array($fields['name']) ? array_values($fields['name']) : array();
    $pUrls = isset($fields['url']) && is_array($fields['url']) ? array_values($fields['url']) : array();
    $pDescriptions = isset($fields['description']) && is_array($fields['description']) ? array_values($fields['description']) : array();
    $pLabels = isset($fields['label']) && is_array($fields['label']) ? array_values($fields['label']) : array();
    $pDeleted = isset($fields['delete']) && is_array($fields['delete']) ? array_map('strval', $fields['delete']) : array();
    $pOrder = isset($fields['order']) && is_array($fields['order']) ? array_map('strval', array_values($fields['order'])) : array();
    $byName = array();
    foreach ($pNames as $i => $pName) {
        $byName[(string) $pName] = array(
            'name' => (string) $pName,
            'label' => trim((string) ($pLabels[$i] ?? '')) !== '' ? trim((string) $pLabels[$i]) : (string) $pName,
            'url' => (string) ($pUrls[$i] ?? ''),
            'description' => (string) ($pDescriptions[$i] ?? ''),
            'deleted' => in_array((string) $pName, $pDeleted, true) ? '1' : '',
        );
    }
    foreach (array_merge($pOrder, array_keys($byName)) as $pName) {
        if (isset($byName[$pName])) {
            $menuRows[] = $byName[$pName];
            unset($byName[$pName]);
        }
    }
    $template->set('newname_value', (string) ($fields['newname'] ?? ''));
    $template->set('newurl_value', (string) ($fields['newurl'] ?? ''));
    $template->set('newdescription_value', (string) ($fields['newdescription'] ?? ''));
} else {
    foreach ($repositories->menu()->allOrdered() as $record) {
        $menuRows[] = array(
            'name' => (string) $record['name'],
            'label' => (string) $record['name'],
            'url' => (string) $record['url'],
            'description' => (string) $record['description'],
            'deleted' => '',
        );
    }
}
$menuPrefixes = array();
foreach ((array) $modules as $menuModule) {
    if (!empty($menuModule['enabled'])) {
        $menuPrefixes[(string) ($menuModule['prefix'] ?? '')] = true;
    }
}
$menuModuleEnabled = static function (string $prefix) use ($menuPrefixes): bool {
    return isset($menuPrefixes[$prefix]);
};
$menuHiddenPages = \Portix\Navigation\PageCatalog::unpublishedPages($database->connection());
$position = 0;
foreach ($menuRows as $record) {
    $position++;
    // 1.7.2 : une page en brouillon n'est pas « disparue », son lien attend seulement la publication.
    $waiting = isset($menuHiddenPages[strtolower((string) $record['url'])]);
    $record['missing'] = $record['deleted'] === '' && !$waiting && \Portix\Navigation\PageCatalog::isMissing($database->connection(), $menuModuleEnabled, (string) $record['url']) ? $translator->text('pp_missing') : '';
    $record['waiting'] = $waiting && $record['deleted'] === '' ? $translator->text('pp_waiting') : '';
    $template->addRow('simplemenu', array(
        'name' => $record['name'],
        'label' => $record['label'],
        'url' => $record['url'],
        'description' => $record['description'],
        'deleted' => $record['deleted'],
        'missing' => $record['missing'],
        'waiting' => $record['waiting'],
        'position' => (string) $position,
    ));
}
?>
