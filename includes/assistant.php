<?php
// Assistant de configuration (P3 1.4.0, lot C) : les mêmes réglages que les pages de Configuration,
// présentés écran par écran. Depuis la 1.5.0, les réponses sont des réglages en attente comme ceux des pages ;
// rien n'est écrit avant la validation du récapitulatif commun (Admin-config-pending), avec le mot de passe.
use Portix\Configuration\ConfigurationAssistant;
use Portix\Configuration\SettingsCatalog;
use Portix\Configuration\SettingsForm;
use Portix\Configuration\SettingsStore;

PortixSecurity::requireRole($user, 'admin');
$assistantRoot = dirname(__DIR__);
$assistantScreen = (string) ($argument[2] ?? '');
$assistantLanguage = (string) ($CONFIG['lang'] ?? 'fr');
$assistantPdo = $database->connection();

// 1.5.0 : l'assistant et les pages de la Configuration partagent le même stockage des réponses : les réglages en attente
// (table config_pending). Les panneaux, textes, formulaire et écriture viennent du même contexte que le récapitulatif.
$assistantPendingStore = new \Portix\Configuration\PendingSettings($assistantPdo);
$assistantAccount = $user->pseudo();
$assistantState = new ConfigurationAssistant($_SESSION, $assistantPendingStore, $assistantAccount);

// Un choix d'activation encore en attente compte déjà pour la suite du parcours : activer un module fait
// apparaître ses réglages dans les écrans suivants.
$assistantPendingModules = $assistantPendingStore->draftFor($assistantAccount, 'modules');
$assistantModulesView = \Portix\Configuration\ConfigurationContext::viewModules($modules, $assistantPendingModules);
$assistantContext = \Portix\Configuration\ConfigurationContext::build($assistantRoot, $modules, $configuration, $assistantPdo,
    $repositories->modules(), $assistantLanguage, $_LANG ?? [], $assistantModulesView);
$assistantContext->withInvitations($repositories->invitations(), $repositories->users(), $database->connection(), $translator, $requestId, $CONFIG, $user);
$assistantTexts = $assistantContext->texts;
$assistantText = static fn (string $key, string $fallback = ''): string => (string) ($assistantTexts[$key] ?? $fallback);
$assistantPanels = $assistantContext->panels;
// Parcours : tous les panneaux, dans l'ordre d'une mise en route. Seuls l'état de santé et les
// mises à jour ne se saisissent pas : leur écran montre un résumé, sans quitter l'assistant.
$assistantSteps = ConfigurationAssistant::wizardPanels($assistantPanels);
$assistantRoute = array_values(array_filter($assistantPanels, static fn (\Portix\Configuration\SettingsPanel $p): bool => ConfigurationAssistant::isWizardPanel($p) || $p->action !== ''));
$assistantForm = $assistantContext->form;
$assistantStore = $assistantContext->store;
$assistantCurrent = static fn (\Portix\Configuration\SettingsPanel $panel): array => $assistantContext->current($panel);
$assistantCheck = static fn (\Portix\Configuration\SettingsPanel $panel, array $values): array => $assistantContext->check($panel, $values);
// Chaque écran validé met ses réponses en attente ; une réponse remise à la valeur en vigueur quitte l'attente.
$assistantState->recordWith(static function (string $panelId, array $answers) use ($assistantPendingStore, $assistantAccount, $assistantContext): void {
    $panel = $assistantContext->panel($panelId);
    if ($panel !== null) {
        $assistantPendingStore->record($assistantAccount, $panel, $assistantContext->form, $answers, $assistantContext->current($panel));
    }
});
// 1.4.3 (demande de Marc du 11 décembre 2026) : un écran dont la page figure au menu porte le même nom.
$assistantMenuLabels = [];
foreach (\Portix\Navigation\AdminNavigation::taskCatalog() as $assistantArea) {
    foreach ($assistantArea as $assistantUrl => [, $assistantLabelKey]) {
        $assistantMenuLabels[$assistantUrl] = $translator->text($assistantLabelKey, '');
    }
}
$assistantTitle = static fn (\Portix\Configuration\SettingsPanel $panel): string => ($assistantMenuLabels[$panel->action] ?? '') !== ''
    ? $assistantMenuLabels[$panel->action] : $assistantText($panel->titleKey, $panel->id);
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
    // 1.5.0 : un seul récapitulatif, celui des réglages en attente (valeurs, conflits, mot de passe à la validation).
    header('Location: Admin-config-pending.html', true, 303);
    exit;
}

if ($assistantScreen === 'all') {
    // 1.4.3 (demande de Marc du 11 décembre 2026) : « Voir tous les réglages » montre vraiment tous les
    // réglages, sans quitter l'assistant. Une réponse saisie mais pas encore enregistrée est signalée.
    $assistantEmpty = $assistantText('assistant_empty_value');
    $assistantReturn = (string) ($_GET['retour'] ?? '');
    if (SettingsCatalog::find($assistantSteps, $assistantReturn) === null) {
        $assistantReturn = '';
    }
    foreach ($assistantSteps as $assistantPanel) {
        $assistantConfig = $assistantCurrent($assistantPanel);
        $assistantPending = $assistantState->answersFor($assistantPanel->id);
        $assistantItems = [];
        foreach ($assistantPanel->settings as $assistantSetting) {
            $assistantSaved = SettingsForm::currentValue($assistantSetting, $assistantConfig);
            $assistantSaved = is_bool($assistantSaved) ? ($assistantSaved ? '1' : '0') : (string) $assistantSaved;
            $assistantHasPending = array_key_exists($assistantSetting->name, $assistantPending);
            $assistantValue = $assistantHasPending ? (string) $assistantPending[$assistantSetting->name] : $assistantSaved;
            if ($assistantSetting->type === 'toggle') {
                $assistantValue = in_array(strtolower($assistantValue), ['1', 'on', 'true', 'yes'], true) ? '1' : '0';
                $assistantDisplay = $assistantValue === '1' ? $assistantText('assistant_yes') : $assistantText('assistant_no');
            } elseif (in_array($assistantSetting->type, ['choice', 'choices'], true) && is_array($assistantSetting->options)) {
                $assistantLabels = array_map(static fn (string $item): string => $assistantForm->text($assistantSetting->textKey('option_' . $item), $item), SettingsForm::split($assistantValue));
                $assistantDisplay = $assistantLabels === [] ? $assistantEmpty : implode(', ', $assistantLabels);
            } else {
                $assistantDisplay = $assistantValue === '' ? $assistantEmpty : $assistantValue;
            }
            $assistantItems[] = [
                'label' => $assistantForm->text($assistantSetting->textKey('label'), $assistantSetting->name),
                'value' => $assistantDisplay,
                'pending' => $assistantHasPending && $assistantValue !== $assistantSaved ? '1' : '',
            ];
        }
        $template->addRow('all_sections', [
            'title' => $assistantTitle($assistantPanel),
            'url' => 'Admin-assistant-' . $assistantPanel->id . '.html',
            'items' => $assistantItems,
        ]);
    }
    $template->setSlot('main', './var/admin/templates/assistant-all.tpl');
    $template->set('all_title', $assistantText('assistant_all_settings'));
    $template->set('all_intro', $assistantText('assistant_all_intro'));
    $template->set('all_pending', $assistantText('assistant_all_pending'));
    $template->set('all_edit', $assistantText('assistant_all_edit'));
    $template->set('all_return_url', $assistantReturn !== '' ? 'Admin-assistant-' . $assistantReturn . '.html' : '');
    $template->set('all_return_label', $assistantText('assistant_all_return'));
    $template->set('all_summary_url', ConfigurationAssistant::SUMMARY !== '' ? 'Admin-assistant-' . ConfigurationAssistant::SUMMARY . '.html' : '');
    $template->set('all_has_pending', $assistantState->hasAnswers() ? '1' : '');
    $template->set('all_summary_label', $assistantText('assistant_summary_link'));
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
    // Invitation envoyée depuis l'assistant : le lien reste affiché, au cas où l'e-mail ne part pas.
    $assistantInvitation = $_SESSION['invitation_flash'] ?? null;
    unset($_SESSION['invitation_flash']);
    $template->set('assistant_invitation', is_array($assistantInvitation) ? '1' : '');
    if (is_array($assistantInvitation)) {
        $template->set('assistant_invitation_text', sprintf($assistantText('assistant_invitation_done'), (string) $assistantInvitation['email'])
            . ' ' . $translator->text('invite_mail_' . (string) $assistantInvitation['mail']));
        $template->set('assistant_invitation_link', (string) $assistantInvitation['link']);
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
            'action_label' => $assistantText($assistantIsStep ? 'assistant_open' : 'assistant_open_page'),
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
// Santé du site et mises à jour : un résumé lisible ici même, sans quitter l'assistant.
$assistantInfo = [];
$assistantInfoText = '';
if ($assistantPanel->id === 'diagnostics') {
    $assistantRunner = new \Portix\Diagnostics\DiagnosticRunner($assistantRoot, $assistantPdo);
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && (string) ($_POST['assistant_action'] ?? '') === 'check') {
        PortixSecurity::requirePostWithCsrf();
        $assistantChecked = $assistantRunner->run('quick');
        (new \Portix\Observability\EventLogger($assistantPdo))->audit($user->pseudo(), 'diagnostics.run', 'quick',
            ['total' => $assistantChecked['total'], 'pass' => $assistantChecked['pass'], 'fail' => $assistantChecked['fail']], $requestId);
        $assistantInfo = $assistantChecked['rows'];
        $assistantInfoText = sprintf($assistantText('assistant_health_result'), $assistantChecked['pass'], $assistantChecked['total']);
    } else {
        $assistantEnvironment = $assistantRunner->environment();
        $assistantInfo = $assistantEnvironment['rows'];
        $assistantInfoText = sprintf($assistantText('assistant_health_result'), $assistantEnvironment['pass'], $assistantEnvironment['total']);
    }
} elseif ($assistantPanel->id === 'updates') {
    $assistantInstalled = trim((string) file_get_contents($assistantRoot . '/VERSION'));
    $assistantLatest = \Portix\Maintenance\ExtensionUpdates::core($assistantInstalled);
    $assistantInfoText = \Portix\Maintenance\ExtensionUpdates::coreCheckFailed()
        ? sprintf($assistantText('assistant_updates_unknown'), $assistantInstalled)
        : ($assistantLatest !== '' ? sprintf($assistantText('assistant_updates_available'), $assistantInstalled, $assistantLatest)
            : sprintf($assistantText('assistant_updates_current'), $assistantInstalled));
}
foreach ($assistantInfo as $assistantInfoRow) {
    $template->addRow('assistant_info_rows', ['label' => (string) $assistantInfoRow['label'], 'status' => (string) $assistantInfoRow['status_label'],
        'detail' => (string) $assistantInfoRow['detail']]);
}
$template->set('assistant_info_text', $assistantInfoText);
$template->set('assistant_has_info_rows', $assistantInfo !== [] ? '1' : '');
$template->set('assistant_can_check', $assistantPanel->id === 'diagnostics' ? '1' : '');
$template->set('assistant_check_label', $assistantText('assistant_health_check'));
$template->set('assistant_info_caption', $assistantTitle($assistantPanel));
$template->set('assistant_col_check', $assistantText('assistant_col_check'));
$template->set('assistant_col_status', $assistantText('assistant_col_status'));
$template->set('assistant_col_detail', $assistantText('assistant_col_detail'));
if (!$assistantIsDedicated && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    try {
        PortixSecurity::requirePostWithCsrf();
        $assistantPosted = [];
        foreach ($assistantPanel->settings as $assistantSetting) {
            $assistantValue = array_key_exists($assistantSetting->name, $_POST) ? SettingsForm::posted($_POST[$assistantSetting->name]) : null;
            if ($assistantValue !== null) {
                $assistantPosted[$assistantSetting->name] = $assistantValue;
            }
        }
        $assistantResult = $assistantForm->validate($assistantPanel->settings, $assistantPosted, $assistantConfig);
        $assistantDraft = $assistantPosted;
        $assistantErrors = $assistantResult['errors'];
        if ($assistantErrors === []) {
            $assistantErrors = $assistantCheck($assistantPanel, $assistantResult['values']);
        }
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
$template->set('assistant_all_url', 'Admin-assistant-all.html?retour=' . rawurlencode($assistantPanel->id));
$template->set('assistant_is_dedicated', $assistantIsDedicated ? '1' : '');
$template->set('assistant_dedicated_help', $assistantText('assistant_dedicated_help'));
$template->set('assistant_dedicated_open', $assistantText('assistant_dedicated_open'));
$template->set('assistant_continue_label', $assistantText($assistantInfoText !== '' ? 'assistant_continue_plain' : 'assistant_continue_next'));
$template->set('assistant_has_all_url', '1');
$template->set('assistant_page_url', $assistantPanel->action);
$template->set('assistant_kept_note', $assistantState->answersFor($assistantPanel->id) !== [] ? $assistantText('assistant_kept') : '');
