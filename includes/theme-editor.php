<?php
// 1.7.0 : éditeur de thème. Le brouillon s'enregistre sans effet sur le site ; publier et revenir en
// arrière passent par la file des tâches, comme les autres changements de la Configuration.
use Portix\Theme\ThemeEditorService;
use Portix\Theme\ThemePreview;

PortixSecurity::requireRole($user, 'admin');
$themeEditorDone = false;
$editorRoot = dirname(__DIR__);
$editorService = new ThemeEditorService($editorRoot, $database->connection());
$editorAction = (string) ($_POST['themes_action'] ?? '');
$editorId = $editorAction !== '' ? (string) ($_POST['theme_id'] ?? '') : implode('-', array_slice($argument, 4));
$editorCatalog = new \Portix\Theme\ThemeCatalog($editorRoot, trim((string) file_get_contents($editorRoot . '/VERSION')));
$editorEntry = preg_match('/^[a-z0-9][a-z0-9-]{0,62}$/D', $editorId) === 1 && is_file($editorRoot . '/var/templates/' . $editorId . '/index.tpl')
    ? $editorCatalog->inspect($editorId) : null;
$editorUsable = $editorEntry !== null && $editorEntry['compatible'] !== false
    && \Portix\Theme\ThemeEditorSchema::forTheme($editorRoot, $editorId) !== null;

if ($editorAction !== '') {
    $themeEditorDone = true;
    $editorError = '';
    $editorSaved = '';
    try {
        PortixSecurity::requirePostWithCsrf();
        if (!$editorUsable) { throw new RuntimeException('theme_editor_unavailable'); }
        if ($editorAction === 'draft' || $editorAction === 'try_draft') {
            if (isset($_POST['version_settings'])) {
                $keep = json_decode((string) ($_POST['keep'] ?? '[]'), true);
                $editorSaved = $editorService->saveDraft($editorId, ThemeEditorService::decode($_POST['version_settings']),
                    ThemeEditorService::decode($_POST['version_texts'] ?? '{}'), $user->pseudo(),
                    isset($_POST['expected']) ? (string) $_POST['expected'] : null, is_array($keep) ? $keep : []);
            }
            if ($editorAction === 'try_draft') {
                $_SESSION[ThemePreview::KEY] = $editorId;
                $_SESSION[ThemePreview::DRAFT_KEY] = '1';
                if (PHP_SAPI !== 'cli') { header('Location: ./', true, 303); exit; }
            }
        } elseif ($editorAction === 'discard_draft') {
            $editorService->versions()->discardDraft($editorId);
        } else {
            if ($editorAction === 'publish_version') {
                $editorService->publish($editorId, ThemeEditorService::decode($_POST['version_settings'] ?? null),
                    ThemeEditorService::decode($_POST['version_texts'] ?? null), $user->pseudo());
                if (($_POST['activate'] ?? '') === '1') { $configuration->update(['template' => $editorId]); }
            } elseif ($editorAction === 'revert_previous') {
                $editorService->revertPrevious($editorId, $user->pseudo());
            } else {
                $editorService->revertOrigin($editorId, $user->pseudo());
            }
            unset($_SESSION[ThemePreview::KEY], $_SESSION[ThemePreview::DRAFT_KEY]);
            (new \Portix\Observability\EventLogger($database->connection()))->audit($user->pseudo(), 'theme.version', 'configuration',
                ['theme' => $editorId, 'action' => $editorAction], $requestId);
        }
    } catch (Throwable $error) {
        $editorError = $translator->exception($error);
    }
    if ($editorAction === 'draft' || $editorAction === 'discard_draft') {
        if (!headers_sent()) {
            http_response_code($editorError === '' ? 200 : 422);
            header('Content-Type: application/json; charset=UTF-8');
            header('Cache-Control: no-store');
        }
        echo json_encode(['ok' => $editorError === '', 'updated_at' => $editorSaved, 'message' => $editorError], JSON_UNESCAPED_UNICODE);
        exit;
    }
    if ($editorError !== '') {
        // La galerie des thèmes s'affiche avec la raison ; une tâche rejouée est comptée comme un échec.
        http_response_code(422);
        $_SESSION['themes_flash'] = $editorError;
        unset($_POST['themes_action']);
        $themeEditorDone = false;
        return;
    }
    $_SESSION['themes_flash'] = $translator->text($editorAction === 'publish_version' ? 'theme_editor_published' : 'theme_editor_reverted');
    if (PHP_SAPI !== 'cli') {
        header('Location: Admin-config-themes.html', true, 303);
        exit;
    }
    unset($_POST['themes_action']);
    $themeEditorDone = false;
    return;
}

if (!$editorUsable) {
    http_response_code(404);
    $template->setSlot('main', './var/admin/templates/not-found.tpl');
    return;
}
$editorSchema = $editorService->schema($editorId);
$editorDraft = $editorService->versions()->draft($editorId);
$editorPublished = $editorService->versions()->published($editorId);
$editorCurrent = $editorDraft ?? $editorPublished ?? ['settings' => [], 'texts' => [], 'originals' => []];
$editorLanguage = basename((string) $CONFIG['lang']) === 'en' ? 'en' : 'fr';
$editorActive = (string) $CONFIG['template'] === $editorId;
PortixSecurity::allowSameOriginFrame(false, true);
// Valeurs d'origine des textes de P3 : certaines vivent dans la langue d'une fonction.
$editorModuleTexts = (static function (string $root, string $language): array {
    $_LANG = [];
    foreach (['search', 'articles', 'home'] as $module) {
        $file = $root . '/var/modules/' . $module . '/lang/' . $language . '.php';
        if (is_file($file)) { require $file; }
    }
    return $_LANG;
})($editorRoot, $editorLanguage);
$editorP3Texts = [];
foreach (\Portix\Theme\ThemeEditorSchema::P3_TEXTS as $editorKey => $editorMax) {
    $editorText = $translator->text($editorKey, $editorKey);
    if ($editorText === $editorKey) { $editorText = (string) ($editorModuleTexts[$editorKey] ?? $editorKey); }
    $editorP3Texts[$editorKey] = ['default' => $editorText, 'max' => $editorMax];
}
$editorState = [
    'theme' => ['id' => $editorId, 'name' => $editorEntry['name'], 'active' => $editorActive],
    'token' => \Portix\Theme\ThemeEditorPreview::token($editorId),
    'csrf' => PortixSecurity::csrfToken(),
    'lang' => $editorLanguage,
    'schema' => ['zones' => $editorSchema['zones'], 'settings' => (object) $editorSchema['settings'], 'texts' => (object) $editorSchema['texts'],
        'contrast' => $editorSchema['contrast']],
    'p3Texts' => (object) $editorP3Texts,
    'fonts' => array_map(static fn (array $font): string => $font[0], \Portix\Theme\ThemeEditorSchema::FONTS),
    'values' => ['settings' => (object) \Portix\Theme\ThemeVersion::settings($editorSchema, $editorCurrent['settings']),
        'texts' => (object) \Portix\Theme\ThemeVersion::texts($editorSchema, $editorCurrent['texts'])],
    'published' => ['settings' => (object) ($editorPublished['settings'] ?? []), 'texts' => (object) ($editorPublished['texts'] ?? [])],
    'draftDate' => $editorDraft['updated_at'] ?? '',
    'hasPrevious' => $editorService->versions()->archived($editorId) !== [],
    'hasPublished' => $editorPublished !== null,
    'conflicts' => ThemeEditorService::conflicts($editorSchema, $editorCurrent),
    // Réglages enregistrés que le thème ne propose plus : ignorés à l'affichage, et signalés.
    'removed' => array_values(array_merge(array_diff(array_keys($editorCurrent['settings']), array_keys($editorSchema['settings'])),
        array_diff(array_keys($editorCurrent['texts']), array_keys($editorSchema['texts']), array_keys(\Portix\Theme\ThemeEditorSchema::P3_TEXTS)))),
];
$template->setSlot('main', './var/admin/templates/theme-editor.tpl');
$template->set('theme_editor_state', json_encode($editorState, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
$template->set('theme_editor_name', $editorEntry['name']);
$template->set('theme_editor_id', $editorId);
$template->set('ux_page_heading', '');
