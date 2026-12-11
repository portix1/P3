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
$assistantState = new ConfigurationAssistant($_SESSION);
$assistantPdo = $database->connection();

// Modules que l'on peut activer ou désactiver (ni ceux du moteur, ni la zone de connexion).
// Un choix encore en attente compte déjà pour la suite du parcours : activer un module fait
// apparaître ses réglages dans les écrans suivants.
$assistantToggleable = [];
foreach ($modules as $assistantModule) {
    $assistantPrefix = strtolower((string) ($assistantModule['prefix'] ?? ''));
    $assistantPath = basename((string) ($assistantModule['path'] ?? ''));
    if ($assistantPrefix === '' || preg_match('/\A[a-z][a-z0-9_]{0,55}\z/', $assistantPrefix) !== 1
        || \Portix\Module\ModuleManifest::isBundled($assistantPrefix)
        || !is_dir($assistantRoot . '/var/modules/' . $assistantPath) || is_file($assistantRoot . '/var/modules/' . $assistantPath . '/AUTH')) {
        continue;
    }
    $assistantToggleable['module_' . $assistantPrefix] = $assistantModule;
}
$assistantPendingModules = $assistantState->answersFor('modules');
$assistantModulesView = [];
foreach ($modules as $assistantModule) {
    $assistantKey = 'module_' . strtolower((string) ($assistantModule['prefix'] ?? ''));
    if (isset($assistantToggleable[$assistantKey], $assistantPendingModules[$assistantKey])) {
        $assistantModule['enabled'] = $assistantPendingModules[$assistantKey] === '1' ? 1 : 0;
    }
    $assistantModulesView[] = $assistantModule;
}

$assistantTexts = array_merge(
    $_LANG ?? [],
    SettingsForm::texts($assistantRoot, $assistantLanguage),
    SettingsCatalog::moduleTexts($assistantRoot, $assistantModulesView, $assistantLanguage)
);
$assistantText = static fn (string $key, string $fallback = ''): string => (string) ($assistantTexts[$key] ?? $fallback);

// Panneaux du moteur sans page propre dans l'assistant jusqu'ici : on les rend réglables ici même.
$assistantModuleToggles = [];
foreach ($assistantToggleable as $assistantKey => $assistantModule) {
    $assistantModuleToggles[] = \Portix\Configuration\SettingDefinition::fromArray(['name' => $assistantKey, 'type' => 'toggle',
        'default' => false, 'panel' => 'modules']);
    $assistantName = (string) ($assistantModule['name'] ?? $assistantModule['prefix']);
    $assistantTexts['setting_' . $assistantKey . '_label'] = $assistantName;
    $assistantTexts['setting_' . $assistantKey . '_question'] = sprintf($assistantText('assistant_module_question'), $assistantName);
    $assistantTexts['setting_' . $assistantKey . '_help'] = $assistantText('assistant_module_help');
}
$assistantRoleOptions = \Portix\Domain\UserRole::CHOICES;
foreach ($assistantRoleOptions as $assistantRole) {
    $assistantTexts['setting_invite_role_option_' . $assistantRole] = $assistantText('role_name_' . $assistantRole, $assistantRole);
}
$assistantInvite = [
    \Portix\Configuration\SettingDefinition::fromArray(['name' => 'invite_first_name', 'type' => 'text', 'maxlength' => 80, 'panel' => 'users']),
    \Portix\Configuration\SettingDefinition::fromArray(['name' => 'invite_email', 'type' => 'email', 'maxlength' => 254, 'panel' => 'users']),
    \Portix\Configuration\SettingDefinition::fromArray(['name' => 'invite_role', 'type' => 'choice', 'options' => $assistantRoleOptions,
        'default' => \Portix\Domain\UserRole::REDACTOR, 'panel' => 'users']),
];
$assistantPanels = [];
foreach (SettingsCatalog::all($assistantRoot, $assistantModulesView) as $assistantPanel) {
    if ($assistantPanel->id === 'modules' && $assistantModuleToggles !== []) {
        $assistantPanel = new \Portix\Configuration\SettingsPanel('modules', $assistantPanel->titleKey, 'modules', $assistantPanel->order,
            $assistantPanel->action, $assistantModuleToggles);
    } elseif ($assistantPanel->id === 'users') {
        $assistantPanel = new \Portix\Configuration\SettingsPanel('users', $assistantPanel->titleKey, 'editor', $assistantPanel->order,
            $assistantPanel->action, $assistantInvite);
    }
    $assistantPanels[] = $assistantPanel;
}
// Parcours : tous les panneaux, dans l'ordre d'une mise en route. Seuls l'état de santé et les
// mises à jour ne se saisissent pas : leur écran montre un résumé, sans quitter l'assistant.
$assistantSteps = ConfigurationAssistant::wizardPanels($assistantPanels);
$assistantRoute = array_values(array_filter($assistantPanels, static fn (\Portix\Configuration\SettingsPanel $p): bool => ConfigurationAssistant::isWizardPanel($p) || $p->action !== ''));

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
$assistantStore = new SettingsStore($configuration, $assistantRoot, $assistantPdo);
$assistantModuleRepository = $repositories->modules();
$assistantStore->withAdapter('modules', [
    'read' => static function () use ($assistantToggleable): array {
        $values = [];
        foreach ($assistantToggleable as $key => $module) { $values[$key] = !empty($module['enabled']); }
        return $values;
    },
    'write' => static function (array $values) use ($assistantToggleable, $assistantModuleRepository): void {
        foreach ($values as $key => $enabled) {
            if (isset($assistantToggleable[$key])) {
                $assistantModuleRepository->setEnabled((string) $assistantToggleable[$key]['prefix'], (bool) $enabled);
            }
        }
    },
]);
$assistantInvitations = $repositories->invitations();
$assistantUsers = $repositories->users();
$assistantStore->withAdapter('users', [
    'read' => static fn (): array => ['invite_first_name' => '', 'invite_email' => '', 'invite_role' => \Portix\Domain\UserRole::REDACTOR],
    'validate' => static function (array $values) use ($assistantInvitations, $assistantUsers): array {
        $email = trim((string) ($values['invite_email'] ?? ''));
        if ($email === '') {
            return (string) ($values['invite_first_name'] ?? '') !== '' ? ['invite_email' => 'assistant_invite_email_needed'] : [];
        }
        if ($assistantUsers->findUniqueByEmail($email) !== null) {
            return ['invite_email' => 'users_invitation_email_used'];
        }
        return $assistantInvitations->pendingForEmail($email) !== null ? ['invite_email' => 'users_invitation_pending'] : [];
    },
    'write' => static function (array $values) use ($assistantInvitations, $assistantUsers, $database, $translator, $requestId, $CONFIG, $user): void {
        $email = trim((string) ($values['invite_email'] ?? ''));
        if ($email === '') {
            return;
        }
        (new \Portix\Controller\Admin\InvitationAdminController($assistantUsers, $assistantInvitations,
            new \Portix\Observability\EventLogger($database->connection()), $translator, $requestId, $CONFIG))
            ->inviteFromAssistant(['first_name' => trim((string) ($values['invite_first_name'] ?? '')), 'email' => $email,
                'role' => (string) ($values['invite_role'] ?? \Portix\Domain\UserRole::REDACTOR)], $user);
    },
]);
$assistantCurrent = static fn (\Portix\Configuration\SettingsPanel $panel): array => $assistantStore->read($panel, $assistantTexts);
$assistantCheck = static function (\Portix\Configuration\SettingsPanel $panel, array $values) use ($assistantStore, $assistantText, $translator): array {
    $messages = [];
    foreach ($assistantStore->validate($panel, $values) as $name => $key) {
        $messages[$name] = $assistantText($key, $translator->text($key));
    }
    return $messages;
};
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
                $assistantPlan = $assistantState->compute($assistantSteps, $assistantForm, $assistantCurrent, $assistantCheck);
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
    $assistantPlan = $assistantState->compute($assistantSteps, $assistantForm, $assistantCurrent, $assistantCheck);
    $assistantEmpty = $assistantText('assistant_empty_value');
    $assistantShow = static function (\Portix\Configuration\SettingDefinition $definition, string $value) use ($assistantText, $assistantEmpty, $assistantForm): string {
        if ($definition->type === 'toggle') { return $value === '1' ? $assistantText('assistant_yes') : $assistantText('assistant_no'); }
        if (in_array($definition->type, ['choice', 'choices'], true) && is_array($definition->options)) {
            $labels = array_map(static fn (string $item): string => $assistantForm->text($definition->textKey('option_' . $item), $item), SettingsForm::split($value));
            return $labels === [] ? $assistantEmpty : implode(', ', $labels);
        }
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
