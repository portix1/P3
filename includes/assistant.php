<?php
// Assistant de configuration (P3 1.4.0, lot C) : les mêmes réglages que les pages de Configuration,
// présentés écran par écran. Les réponses restent en session ; l'enregistrement n'a lieu qu'au
// récapitulatif, avec le mode intervention.
use Portix\Configuration\ConfigurationAssistant;
use Portix\Configuration\SettingsCatalog;
use Portix\Configuration\SettingsForm;
use Portix\Configuration\SettingsStore;

PortixSecurity::requireRole($user, 'admin');
$assistantRoot = dirname(__DIR__);
$assistantScreen = (string) ($argument[2] ?? '');
$assistantLanguage = (string) ($CONFIG['lang'] ?? 'fr');
$assistantPanels = SettingsCatalog::all($assistantRoot, $modules);
// Parcours : tous les panneaux, dans l'ordre d'une mise en route ; ceux à page dédiée (modules,
// personnes…) y figurent avec leur explication et un lien. Seuls les panneaux à réglages se saisissent.
$assistantSteps = ConfigurationAssistant::wizardPanels($assistantPanels);
$assistantRoute = array_values(array_filter($assistantPanels, static fn (\Portix\Configuration\SettingsPanel $p): bool => ConfigurationAssistant::isWizardPanel($p) || $p->action !== ''));
$assistantTexts = array_merge(
    $_LANG ?? [],
    SettingsForm::texts($assistantRoot, $assistantLanguage),
    SettingsCatalog::moduleTexts($assistantRoot, $modules, $assistantLanguage)
);
$assistantText = static fn (string $key, string $fallback = ''): string => (string) ($assistantTexts[$key] ?? $fallback);

// Choix proposés par les listes (langues, thèmes) : les mêmes que sur la page classique.
$assistantLanguages = [];
foreach (glob($assistantRoot . '/var/lang/*.php') ?: [] as $assistantLanguageFile) {
    $assistantLanguages[] = ['value' => basename($assistantLanguageFile, '.php'), 'label' => basename($assistantLanguageFile, '.php')];
}
$assistantThemes = [];
$assistantBlocked = [];
$assistantThemeCatalog = new \Portix\Theme\ThemeCatalog($assistantRoot, trim((string) file_get_contents($assistantRoot . '/VERSION')));
$assistantThemeInfo = [];
foreach ($assistantThemeCatalog->all() as $assistantThemeEntry) {
    $assistantThemeInfo[$assistantThemeEntry['id']] = $assistantThemeEntry;
    if ($assistantThemeEntry['compatible'] === false) { $assistantBlocked[] = $assistantThemeEntry['id']; }
}
foreach (glob($assistantRoot . '/var/templates/*', GLOB_ONLYDIR) ?: [] as $assistantThemeDirectory) {
    if (!is_link($assistantThemeDirectory) && is_file($assistantThemeDirectory . '/index.tpl')) {
        $assistantThemeId = basename($assistantThemeDirectory);
        $assistantThemes[] = ['value' => $assistantThemeId, 'label' => isset($assistantThemeInfo[$assistantThemeId]) ? $assistantThemeInfo[$assistantThemeId]['name'] : ucfirst($assistantThemeId)];
    }
}
$assistantForm = new SettingsForm($assistantTexts, ['languages' => $assistantLanguages, 'theme' => $assistantThemes], $assistantBlocked);
$assistantStore = new SettingsStore($configuration, $assistantRoot);
$assistantState = new ConfigurationAssistant($_SESSION);
$assistantCurrent = static fn (\Portix\Configuration\SettingsPanel $panel): array => $assistantStore->read($panel, $assistantTexts);
$assistantTitle = static fn (\Portix\Configuration\SettingsPanel $panel): string => $assistantText($panel->titleKey, $panel->id);
$assistantStepNumbers = [];
foreach ($assistantRoute as $assistantIndex => $assistantStep) { $assistantStepNumbers[$assistantStep->id] = $assistantIndex + 1; }
$assistantMessage = '';

$template->set('assistant_title', $assistantText('assistant_title'));
$template->set('assistant_intro', $assistantText('assistant_intro'));
$template->set('assistant_intro_single', $assistantText('assistant_intro_single'));
$template->set('assistant_back_to_list', $assistantText('assistant_back_to_list'));
$template->set('assistant_summary_link', $assistantText('assistant_summary_link'));
$template->set('confmessage', '');

if ($assistantScreen === ConfigurationAssistant::SUMMARY) {
    $assistantErrorRows = [];
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        try {
            PortixSecurity::requirePostWithCsrf();
            $assistantAction = (string) ($_POST['assistant_action'] ?? '');
            if ($assistantAction === 'cancel') {
                $assistantState->reset();
                header('Location: Admin-assistant.html?fin=abandon', true, 303);
                exit;
            }
            if ($assistantAction === 'apply') {
                // Le mode intervention n'est demandé qu'ici, et sur cet écran même : le mot de passe
                // se tape dans le récapitulatif, sans passer par une autre page.
                if (!PortixSecurity::interventionIsOpen($user)) {
                    if ((string) ($_POST['pass'] ?? '') === '') {
                        throw new RuntimeException($assistantText('assistant_password_missing'));
                    }
                    $assistantLogger = new \Portix\Observability\EventLogger($database->connection());
                    $assistantScope = 'intervention:' . $user->pseudo();
                    $assistantWait = PortixSecurity::reserveLoginAttempt($assistantScope);
                    if ($assistantWait > 0) {
                        throw new RuntimeException($translator->text('login_wait_prefix') . $assistantWait . $translator->text('login_wait_suffix'));
                    }
                    $assistantAccount = $repositories->users()->find($user->pseudo());
                    if ($assistantAccount === null || !$assistantAccount->verifyPassword((string) ($_POST['pass'] ?? ''))) {
                        PortixSecurity::recordLoginFailure($assistantScope);
                        $assistantLogger->audit($user->pseudo(), 'intervention.failed', 'session', [], $requestId);
                        throw new RuntimeException($translator->text('intervention_bad_password'));
                    }
                    PortixSecurity::clearLoginFailures($assistantScope);
                    PortixSecurity::openIntervention($assistantAccount);
                    $assistantLogger->audit($user->pseudo(), 'intervention.open', 'session', [], $requestId);
                }
                $assistantPlan = $assistantState->compute($assistantSteps, $assistantForm, $assistantCurrent);
                if ($assistantPlan['errors'] !== []) {
                    throw new InvalidArgumentException($assistantText('assistant_errors_found'));
                }
                $assistantByPanel = [];
                foreach ($assistantPlan['changes'] as $assistantChange) {
                    $assistantByPanel[$assistantChange['panel']->id]['panel'] = $assistantChange['panel'];
                    $assistantByPanel[$assistantChange['panel']->id]['values'][$assistantChange['definition']->key] = $assistantChange['value'];
                    $assistantByPanel[$assistantChange['panel']->id]['names'][] = $assistantChange['definition']->name;
                }
                foreach ($assistantByPanel as $assistantEntry) {
                    $assistantStore->write($assistantEntry['panel'], $assistantEntry['values'], $assistantEntry['panel']->settings);
                }
                (new \Portix\Observability\EventLogger($database->connection()))->audit(
                    $user->pseudo(), 'config_wizard.applied', 'configuration',
                    ['panels' => array_keys($assistantByPanel), 'settings' => array_merge([], ...array_column($assistantByPanel, 'names'))],
                    $requestId
                );
                $assistantState->reset();
                header('Location: Admin-assistant.html?fin=ok&n=' . count($assistantPlan['changes']), true, 303);
                exit;
            }
        } catch (Throwable $assistantError) {
            $assistantMessage = $translator->exception($assistantError);
        }
    }
    $assistantPlan = $assistantState->compute($assistantSteps, $assistantForm, $assistantCurrent);
    $assistantEmpty = $assistantText('assistant_empty_value');
    $assistantShow = static function (\Portix\Configuration\SettingDefinition $definition, string $value) use ($assistantText, $assistantEmpty): string {
        if ($definition->type === 'toggle') { return $value === '1' ? $assistantText('assistant_yes') : $assistantText('assistant_no'); }
        return $value === '' ? $assistantEmpty : $value;
    };
    foreach ($assistantPlan['changes'] as $assistantChange) {
        $template->addRow('assistant_changes', [
            'panel' => $assistantTitle($assistantChange['panel']),
            'label' => $assistantForm->text($assistantChange['definition']->textKey('label'), $assistantChange['definition']->name),
            'old' => $assistantShow($assistantChange['definition'], $assistantChange['old']),
            'new' => $assistantShow($assistantChange['definition'], $assistantChange['new']),
        ]);
    }
    foreach ($assistantPlan['errors'] as $assistantPanelId => $assistantFieldErrors) {
        $assistantErrorPanel = SettingsCatalog::find($assistantSteps, (string) $assistantPanelId);
        $template->addRow('assistant_errors', [
            'panel' => $assistantErrorPanel !== null ? $assistantTitle($assistantErrorPanel) : (string) $assistantPanelId,
            'url' => 'Admin-assistant-' . $assistantPanelId . '.html',
            'messages' => implode(' ', $assistantFieldErrors),
            'fix' => $assistantText('assistant_fix'),
        ]);
    }
    $template->setSlot('main', './var/admin/templates/assistant-summary.tpl');
    $template->set('confmessage', $assistantMessage);
    $template->set('assistant_has_changes', $assistantPlan['changes'] !== [] ? '1' : '');
    $template->set('assistant_can_apply', ($assistantPlan['changes'] !== [] && $assistantPlan['errors'] === []) ? '1' : '');
    $template->set('assistant_needs_password', PortixSecurity::interventionIsOpen($user) ? '' : '1');
    $template->set('assistant_password_label', $assistantText('assistant_password_label'));
    $template->set('assistant_password_help', $assistantText('assistant_password_help'));
    $template->set('assistant_has_errors', $assistantPlan['errors'] !== [] ? '1' : '');
    $template->set('assistant_summary_title', $assistantText('assistant_summary_title'));
    $template->set('assistant_summary_intro', $assistantText('assistant_summary_intro'));
    $template->set('assistant_summary_none', $assistantText('assistant_summary_none'));
    $template->set('assistant_summary_apply', $assistantText('assistant_summary_apply'));
    $template->set('assistant_summary_cancel', $assistantText('assistant_summary_cancel'));
    $template->set('assistant_errors_found', $assistantText('assistant_errors_found'));
    $template->set('assistant_old', $assistantText('assistant_old'));
    $template->set('assistant_new', $assistantText('assistant_new'));
    return;
}

if ($assistantScreen === 'handover') {
    // Fiche de passation : lecture seule des réglages en cours, sans mot de passe ni donnée privée.
    $assistantEmpty = $assistantText('assistant_empty_value');
    foreach ($assistantSteps as $assistantPanel) {
        $assistantConfig = $assistantCurrent($assistantPanel);
        $assistantItems = [];
        foreach ($assistantPanel->settings as $assistantSetting) {
            $assistantValue = SettingsForm::currentValue($assistantSetting, $assistantConfig);
            $assistantItems[] = [
                'label' => $assistantForm->text($assistantSetting->textKey('label'), $assistantSetting->name),
                'value' => $assistantSetting->type === 'toggle'
                    ? ($assistantValue ? $assistantText('assistant_yes') : $assistantText('assistant_no'))
                    : ((string) $assistantValue === '' ? $assistantEmpty : (string) $assistantValue),
            ];
        }
        $template->addRow('handover_sections', ['title' => $assistantTitle($assistantPanel), 'items' => $assistantItems]);
    }
    foreach ($assistantPanels as $assistantPanel) {
        if (!ConfigurationAssistant::isWizardPanel($assistantPanel) && $assistantPanel->action !== '') {
            $template->addRow('handover_pages', ['title' => $assistantTitle($assistantPanel), 'intro' => $assistantText($assistantPanel->introKey()), 'url' => $assistantPanel->action]);
        }
    }
    $template->setSlot('main', './var/admin/templates/assistant-handover.tpl');
    $template->set('handover_title', $assistantText('assistant_handover_title'));
    $template->set('handover_intro', $assistantText('assistant_handover_intro'));
    $template->set('handover_site_label', $assistantText('assistant_handover_site'));
    $template->set('handover_site', (string) ($CONFIG['title'] ?? ''));
    $template->set('handover_date_label', $assistantText('assistant_handover_date'));
    $template->set('handover_date', gmdate('Y-m-d H:i') . ' UTC');
    return;
}

if ($assistantScreen === '') {
    $assistantEnd = (string) ($_GET['fin'] ?? '');
    if ($assistantEnd === 'ok') {
        $assistantMessage = sprintf($assistantText('assistant_applied'), (int) ($_GET['n'] ?? 0));
    } elseif ($assistantEnd === 'abandon') {
        $assistantMessage = $assistantText('assistant_cancelled');
    }
    $assistantSeen = $assistantState->visited();
    foreach ($assistantPanels as $assistantPanel) {
        $assistantIsStep = ConfigurationAssistant::isWizardPanel($assistantPanel);
        if (!$assistantIsStep && $assistantPanel->action === '') { continue; }
        $template->addRow('assistant_panels', [
            'title' => $assistantTitle($assistantPanel),
            'intro' => $assistantText($assistantPanel->introKey()),
            'url' => 'Admin-assistant-' . $assistantPanel->id . '.html',
            'is_step' => $assistantIsStep ? '1' : '',
            'status' => $assistantIsStep ? (in_array($assistantPanel->id, $assistantSeen, true) ? $assistantText('assistant_done') : $assistantText('assistant_todo')) : $assistantText('assistant_dedicated'),
            'action_label' => $assistantText('assistant_open'),
        ]);
    }
    $assistantFirst = $assistantRoute[0]->id ?? '';
    $template->setSlot('main', './var/admin/templates/assistant.tpl');
    $template->set('confmessage', $assistantMessage);
    $template->set('assistant_start_url', $assistantFirst !== '' ? 'Admin-assistant-' . $assistantFirst . '.html' : '');
    $template->set('assistant_start', $assistantText($assistantState->hasAnswers() ? 'assistant_continue' : 'assistant_start'));
    $template->set('assistant_handover_link', $assistantText('assistant_handover_link'));
    $template->set('assistant_has_answers', $assistantState->hasAnswers() ? '1' : '');
    return;
}

$assistantPanel = SettingsCatalog::find($assistantRoute, $assistantScreen);
if ($assistantPanel === null) {
    http_response_code(404);
    $template->setSlot('main', './var/admin/templates/not-found.tpl');
    return;
}
$assistantConfig = $assistantCurrent($assistantPanel);
$assistantDraft = $assistantState->answersFor($assistantPanel->id);
$assistantErrors = [];
$assistantNext = ConfigurationAssistant::nextAfter($assistantRoute, $assistantPanel->id);
$assistantPrevious = ConfigurationAssistant::previousBefore($assistantRoute, $assistantPanel->id);
$assistantIsDedicated = !ConfigurationAssistant::isWizardPanel($assistantPanel);
if (!$assistantIsDedicated && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    try {
        PortixSecurity::requirePostWithCsrf();
        $assistantPosted = [];
        foreach ($assistantPanel->settings as $assistantSetting) {
            if (isset($_POST[$assistantSetting->name]) && is_scalar($_POST[$assistantSetting->name])) {
                $assistantPosted[$assistantSetting->name] = (string) $_POST[$assistantSetting->name];
            }
        }
        $assistantResult = $assistantForm->validate($assistantPanel->settings, $assistantPosted, $assistantConfig);
        $assistantDraft = $assistantPosted;
        $assistantErrors = $assistantResult['errors'];
        if ($assistantErrors !== []) {
            throw new InvalidArgumentException($translator->text('config_invalid'));
        }
        $assistantState->record($assistantPanel->id, $assistantPosted);
        header('Location: Admin-assistant-' . $assistantNext . '.html', true, 303);
        exit;
    } catch (InvalidArgumentException $assistantError) {
        $assistantMessage = $translator->exception($assistantError);
    }
}
foreach ($assistantForm->rows($assistantPanel->settings, $assistantConfig, 'wizard', $assistantDraft, $assistantErrors) as $assistantRow) {
    $template->addRow('settings_rows', $assistantRow);
}
$template->setSlot('main', './var/admin/templates/assistant-panel.tpl');
$template->set('confmessage', $assistantMessage);
$template->set('setting_more', $assistantForm->text('setting_more', 'En savoir plus'));
$template->set('assistant_panel_id', $assistantPanel->id);
$template->set('assistant_panel_title', $assistantTitle($assistantPanel));
$template->set('assistant_panel_intro', $assistantText($assistantPanel->introKey()));
$template->set('assistant_step_label', sprintf($assistantText('assistant_step'), $assistantStepNumbers[$assistantPanel->id] ?? 1, count($assistantRoute)));
$template->set('assistant_next_label', $assistantText('assistant_next'));
$template->set('assistant_skip_label', $assistantText('assistant_skip'));
$template->set('assistant_skip_url', 'Admin-assistant-' . $assistantNext . '.html');
$template->set('assistant_previous_label', $assistantText('assistant_previous'));
$template->set('assistant_previous_url', $assistantPrevious !== '' ? 'Admin-assistant-' . $assistantPrevious . '.html' : 'Admin-assistant.html');
$template->set('assistant_all_label', $assistantText('assistant_all_settings'));
$template->set('assistant_all_url', $assistantPanel->action);
$template->set('assistant_is_dedicated', $assistantIsDedicated ? '1' : '');
$template->set('assistant_dedicated_help', $assistantText('assistant_dedicated_help'));
$template->set('assistant_dedicated_open', $assistantText('assistant_dedicated_open'));
$template->set('assistant_continue_label', $assistantText('assistant_continue_next'));
$template->set('assistant_has_all_url', $assistantPanel->action !== '' ? '1' : '');
$template->set('assistant_kept_note', $assistantState->answersFor($assistantPanel->id) !== [] ? $assistantText('assistant_kept') : '');
