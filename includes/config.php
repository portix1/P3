<?php
PortixSecurity::requireRole($user, 'admin');
$configSection = (string) ($argument[2] ?? 'identity');
$settingsPanel = \Portix\Configuration\SettingsCatalog::engineById($configSection);
if ($settingsPanel === null) {
    http_response_code(404);
    $template->setSlot('main', './var/admin/templates/not-found.tpl');
    return;
}
// Un formulaire de panneau ne règle que les réglages de ce panneau. Une requête
// sans ux_section (ancien formulaire unique) peut en revanche viser tous ceux du moteur.
$settingsScope = $settingsPanel->settings;
if (isset($_POST['ux_section'])) {
    if ($_POST['ux_section'] !== $configSection) {
        http_response_code(400);
        $template->setSlot('main', './var/admin/templates/not-found.tpl');
        return;
    }
} else {
    $settingsScope = \Portix\Configuration\SettingsCatalog::engineSettings();
}

$themeCatalog = new \Portix\Theme\ThemeCatalog(dirname(__DIR__), trim((string) file_get_contents(dirname(__DIR__) . '/VERSION')));
$themeInventory = $themeCatalog->all();
$themeById = [];
foreach ($themeInventory as $themeEntry) { $themeById[$themeEntry['id']] = $themeEntry; }
$languages = array();
foreach (glob('./var/lang/*.php') as $languageFile) {
    $languages[] = basename($languageFile, '.php');
}

$templates = array();
foreach (glob('./var/templates/*', GLOB_ONLYDIR) as $templateDirectory) {
    if (!is_link($templateDirectory) && is_file($templateDirectory . '/index.tpl')) {
        $templates[] = basename($templateDirectory);
    }
}
sort($templates, SORT_NATURAL | SORT_FLAG_CASE);
if (($modernIndex = array_search('modern', $templates, true)) !== false && $modernIndex > 0) {
    unset($templates[$modernIndex]);
    array_unshift($templates, 'modern');
    $templates = array_values($templates);
}
$themeLabels = [
    'modern' => 'Modern',
    'editorial' => 'Editorial',
    'terminal' => 'Terminal',
    'brutal' => 'Brutal',
    'sidebar-left' => 'Sidebar gauche',
    'sidebar-right' => 'Sidebar droite',
    'cupertino' => 'Cupertino',
    'univers-guitare' => 'Univers Guitare',
];
$themeOptionLabel = static fn (string $theme): string => isset($themeById[$theme]) && $themeById[$theme]['versioned']
    ? $themeById[$theme]['name'] . ' — ' . $themeById[$theme]['version']
    : ($themeLabels[$theme] ?? ucfirst($theme)) . ' — ' . $translator->text('themes_not_versioned');

$settingsChoices = [
    'languages' => array_map(static fn (string $code): array => ['value' => $code, 'label' => \Portix\Support\LanguageNames::label($code)], $languages),
    'theme' => array_map(static fn (string $theme): array => ['value' => $theme, 'label' => $themeOptionLabel($theme)], $templates),
    'timezones' => \Portix\Configuration\SettingsCatalog::timezoneChoices($translator),
];
$settingsBlocked = array_keys(array_filter($themeById, static fn (array $entry): bool => $entry['compatible'] === false));
$settingsTexts = array_merge($_LANG ?? [], \Portix\Configuration\SettingsForm::texts(dirname(__DIR__), (string) ($CONFIG['lang'] ?? 'fr')));
$settingsForm = new \Portix\Configuration\SettingsForm($settingsTexts, $settingsChoices, $settingsBlocked);

$configurationMessage = '';
$settingsDraft = [];
$settingsErrors = [];
// 1.5.0 : enregistrer ne change rien sur le site, la modification est mise en attente jusqu'à la validation
// (récapitulatif et mot de passe). Chaque champ en attente reste affiché avec sa valeur saisie.
$pendingSettings = new \Portix\Configuration\PendingSettings($database->connection());
$scopeNames = array_map(static fn (\Portix\Configuration\SettingDefinition $setting): string => $setting->name, $settingsScope);
if (isset($_POST['ux_section']) || array_intersect_key($_POST, array_flip($scopeNames)) !== []) {
    foreach ($scopeNames as $scopeName) {
        if (isset($_POST[$scopeName]) && is_scalar($_POST[$scopeName])) {
            $settingsDraft[$scopeName] = (string) $_POST[$scopeName];
        }
    }
    try {
        PortixSecurity::requirePostWithCsrf();
        $recorded = ['errors' => [], 'draft' => [], 'pending' => 0];
        $panelsToRecord = isset($_POST['ux_section']) ? [$settingsPanel] : \Portix\Configuration\SettingsCatalog::engine();
        foreach ($panelsToRecord as $recordPanel) {
            $recorded = $pendingSettings->record($user->pseudo(), $recordPanel, $settingsForm, $_POST, $CONFIG);
            if ($recorded['errors'] !== []) {
                $settingsErrors = $recorded['errors'];
                throw new InvalidArgumentException($translator->text('config_invalid'));
            }
        }
        $settingsDraft = [];
        $configurationMessage = $translator->text('config_pending_saved');
    } catch (Throwable $error) {
        $configurationMessage = $translator->exception($error);
    }
}
// 1.5.9 : essai immédiat, vers l'adresse du compte connecté seulement, avec les réglages déjà validés.
if ($configSection === 'mail' && ($_POST['mail_test'] ?? '') === '1') {
    try {
        PortixSecurity::requirePostWithCsrf();
        if (filter_var($user->email(), FILTER_VALIDATE_EMAIL) === false) {
            throw new RuntimeException('mail_test_no_address');
        }
        $senderEmail = trim((string) ($CONFIG['mail_sender_email'] ?? ''));
        if ($senderEmail === '') {
            throw new RuntimeException('mail_test_no_sender');
        }
        if (PortixSecurity::consumeMailTestRateLimit($user->pseudo()) > 0) {
            throw new RuntimeException('mail_test_wait');
        }
        $siteTitle = trim((string) ($CONFIG['title'] ?? '')) ?: 'P3';
        if (!(new \Portix\Mail\NativeMailTransport())->send(
            $user->email(),
            $siteTitle . ' — ' . $translator->text('mail_test_subject'),
            $translator->text('mail_test_body'),
            trim((string) ($CONFIG['mail_sender_name'] ?? '')) ?: $siteTitle,
            $senderEmail
        )) {
            throw new RuntimeException('mail_test_failed');
        }
        $configurationMessage = sprintf($translator->text('mail_test_sent'), $user->email());
    } catch (RuntimeException $error) {
        $configurationMessage = $translator->exception($error);
    }
}
$pendingDraft = $pendingSettings->draftFor($user->pseudo(), $configSection);
// Le bandeau reflète l'enregistrement qui vient d'avoir lieu.
$pendingNow = $pendingSettings->count($user->pseudo());
$template->set('pending_banner', $pendingNow > 0 ? '1' : '');
$template->set('pending_banner_text', $pendingNow > 0 ? sprintf($translator->text('config_pending_banner'), $pendingNow) : '');

$template->setSlot('main', './var/admin/templates/config-' . $configSection . '.tpl');
$template->set('confmessage', $configurationMessage);
$template->set('setting_more', $settingsForm->text('setting_more', 'En savoir plus'));
$settingsShown = $settingsDraft + $pendingDraft;
foreach ($settingsForm->rows($settingsPanel->settings, $CONFIG, 'page', $settingsShown, $settingsErrors) as $settingsRow) {
    $isPending = $settingsDraft === [] && array_key_exists($settingsRow['name'], $pendingDraft);
    $settingsRow['pending'] = $isPending ? '1' : '';
    $settingsRow['pending_label'] = $isPending ? $translator->text('config_pending_field') : '';
    $template->addRow('settings_rows', $settingsRow);
}

foreach ($languages as $language) {
    $template->addRow('languages', array(
        'name' => $language,
        'label' => \Portix\Support\LanguageNames::label($language),
        'check' => $language === $CONFIG['lang'] ? 'selected' : '',
    ));
}

foreach ($templates as $theme) {
    $template->addRow('templates', array(
        'name' => $theme,
        'label' => $themeOptionLabel($theme),
        'checked' => $theme === $CONFIG['template'] ? 'selected' : '',
    ));
}

$template->set('title', $CONFIG['title']);
