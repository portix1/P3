<?php
// P3 1.5.0 : récapitulatif des modifications de la Configuration en attente. Consulter est libre ;
// valider demande le mot de passe (fenêtre « settings.apply »), retirer ou abandonner ne demande rien : rien
// ne devient moins protégé, on revient simplement à ce qui est déjà en vigueur.
// P3 1.5.1 : la page liste toutes les tâches en attente de validation (réglages et actions protégées mises en
// file). « Valider les tâches restantes » applique les réglages, puis autorise le rejeu des autres tâches, que
// le navigateur demande une par une à leur page (var/admin/pending-tasks.js).
use Portix\Configuration\PendingSettings;
use Portix\Configuration\SettingsCatalog;
use Portix\Configuration\SettingsForm;
use Portix\Configuration\SettingsStore;

PortixSecurity::requireRole($user, 'admin');
$pendingRoot = dirname(__DIR__);
$pendingAccount = $user->pseudo();
$pendingSettings = new PendingSettings($database->connection());
$pendingTasks = new \Portix\Configuration\PendingTasks($database->connection(), $pendingRoot);
$pendingReplay = [];
$pendingContext = \Portix\Configuration\ConfigurationContext::build($pendingRoot, $modules, $configuration, $database->connection(),
    $repositories->modules(), (string) ($CONFIG['lang'] ?? 'fr'), $_LANG ?? [],
    \Portix\Configuration\ConfigurationContext::viewModules($modules, $pendingSettings->draftFor($pendingAccount, 'modules')));
$pendingContext->withInvitations($repositories->invitations(), $repositories->users(), $database->connection(), $translator, $requestId, $CONFIG, $user);
$pendingPanels = $pendingContext->pendingPanels();
$pendingCheck = static fn (\Portix\Configuration\SettingsPanel $panel, array $values): array => $pendingContext->check($panel, $values);
$pendingTexts = $pendingContext->texts;
$pendingForm = $pendingContext->form;
$pendingStore = $pendingContext->store;
$pendingCurrent = static fn (\Portix\Configuration\SettingsPanel $panel): array => $pendingContext->current($panel);
$pendingMessage = '';
$pendingLogger = new \Portix\Observability\EventLogger($database->connection());

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    try {
        PortixSecurity::requirePostWithCsrf();
        $pendingAction = (string) ($_POST['pending_action'] ?? '');
        if ($pendingAction === 'discard') {
            $count = $pendingSettings->discard($pendingAccount) + $pendingTasks->removeAll($pendingAccount);
            $pendingLogger->audit($pendingAccount, 'config.pending.discarded', 'configuration', ['count' => $count], $requestId);
            $pendingMessage = $translator->text('config_pending_discarded');
        } elseif ($pendingAction === 'remove') {
            $pendingSettings->discard($pendingAccount, (string) ($_POST['panel'] ?? ''), (string) ($_POST['name'] ?? ''));
            $pendingMessage = $translator->text('config_pending_removed');
        } elseif ($pendingAction === 'remove_task') {
            $pendingTasks->remove($pendingAccount, (int) ($_POST['task'] ?? 0));
            $pendingMessage = $translator->text('tasks_removed');
        } elseif ($pendingAction === 'apply') {
            PortixSecurity::requireConfirmation($user, 'settings.apply');
            $pendingPlan = $pendingSettings->plan($pendingAccount, $pendingPanels, $pendingForm, $pendingCurrent, $pendingCheck);
            if ($pendingPlan['errors'] !== []) {
                throw new InvalidArgumentException($translator->text('config_pending_errors'));
            }
            $pendingMessage = '';
            if ($pendingPlan['changes'] !== []) {
                $written = $pendingSettings->apply($pendingAccount, $pendingPlan['changes'], $pendingStore);
                $names = array_map(static fn (array $change): string => $change['definition']->name, $pendingPlan['changes']);
                $pendingLogger->audit($pendingAccount, 'config.pending.applied', 'configuration',
                    ['panels' => $written, 'settings' => $names], $requestId);
                $CONFIG = $configuration->all();
                $pendingMessage = sprintf($translator->text('config_pending_applied'), count($pendingPlan['changes']));
            }
            // Les autres tâches sont rejouées une par une, dans l'ordre, par leur propre page : le mot de passe
            // vient d'être saisi, il vaut pour ce lot seulement, pendant quinze minutes.
            $pendingReplay = $pendingTasks->all($pendingAccount);
            if ($pendingReplay !== []) {
                $_SESSION['p3_task_replay'] = [
                    'ids' => array_map(static fn (array $task): int => $task['id'], $pendingReplay),
                    'pseudo' => $pendingAccount, 'auth_version' => $user->authVersion(), 'until' => time() + 900,
                ];
                $pendingMessage = trim($pendingMessage . ' ' . $translator->text('tasks_replay_running'));
            }
        }
    } catch (Throwable $pendingError) {
        if (str_starts_with($pendingError->getMessage(), 'confirmation_')) {
            http_response_code(403);
        }
        $pendingMessage = $translator->exception($pendingError);
    }
}

$pendingPlan = $pendingSettings->plan($pendingAccount, $pendingPanels, $pendingForm, $pendingCurrent, $pendingCheck);
$pendingEmpty = $translator->text('assistant_empty_value', '—');
$pendingShow = static function (\Portix\Configuration\SettingDefinition $definition, string $value) use ($pendingForm, $pendingTexts, $pendingEmpty, $translator): string {
    if ($definition->type === 'toggle') {
        return $value === '1' ? $translator->text('assistant_yes', 'Oui') : $translator->text('assistant_no', 'Non');
    }
    if (in_array($definition->type, ['choice', 'choices'], true) && is_array($definition->options)) {
        $labels = array_map(static fn (string $item): string => $pendingForm->text($definition->textKey('option_' . $item), $item), \Portix\Configuration\SettingsForm::split($value));
        return $labels === [] ? $pendingEmpty : implode(', ', $labels);
    }
    return $value === '' ? $pendingEmpty : $value;
};
$pendingNumber = 0;
foreach ($pendingPlan['changes'] as $pendingChange) {
    $definition = $pendingChange['definition'];
    $pendingNumber++;
    $template->addRow('pending_changes', [
        'number' => sprintf($translator->text('tasks_number'), $pendingNumber),
        'panel' => (string) ($pendingTexts[$pendingChange['panel']->titleKey] ?? $translator->text($pendingChange['panel']->titleKey, $pendingChange['panel']->id)),
        'label' => $pendingForm->text($definition->textKey('label'), $definition->name),
        'old' => $pendingShow($definition, (string) $pendingChange['old']),
        'new' => $pendingShow($definition, (string) $pendingChange['new']),
        'base' => $pendingShow($definition, (string) ($pendingChange['base'] ?? '')),
        'conflict' => $pendingChange['conflict'] ? '1' : '',
        'panel_id' => $pendingChange['panel']->id,
        'name' => $definition->name,
        'remove_label' => $translator->text('config_pending_remove'),
    ]);
}
$pendingTaskList = $pendingReplay !== [] ? [] : $pendingTasks->all($pendingAccount);
foreach ($pendingTaskList as $pendingTask) {
    $pendingNumber++;
    $template->addRow('pending_tasks', [
        'number' => sprintf($translator->text('tasks_number'), $pendingNumber),
        'id' => (string) $pendingTask['id'],
        'description' => $pendingTask['description'],
        'remove_label' => $translator->text('tasks_remove'),
    ]);
}
foreach ($pendingReplay as $pendingIndex => $pendingTask) {
    $template->addRow('pending_replay', [
        'number' => sprintf($translator->text('tasks_number'), $pendingIndex + 1),
        'id' => (string) $pendingTask['id'],
        'url' => $pendingTask['url'],
        'description' => $pendingTask['description'],
    ]);
}
foreach ($pendingPlan['errors'] as $pendingPanelId => $pendingFieldErrors) {
    $pendingErrorPanel = SettingsCatalog::find($pendingPanels, (string) $pendingPanelId);
    $template->addRow('pending_errors', [
        'panel' => $pendingErrorPanel !== null ? $translator->text($pendingErrorPanel->titleKey, $pendingErrorPanel->id) : (string) $pendingPanelId,
        'url' => $pendingErrorPanel !== null ? $pendingErrorPanel->action : 'Admin-config.html',
        'messages' => implode(' ', $pendingFieldErrors),
    ]);
}
$template->setSlot('main', './var/admin/templates/config-pending.tpl');
$template->set('confmessage', $pendingMessage);
$pendingAny = $pendingPlan['changes'] !== [] || $pendingTaskList !== [];
$template->set('pending_has_changes', $pendingAny ? '1' : '');
$template->set('pending_has_tasks', $pendingTaskList !== [] ? '1' : '');
$template->set('pending_can_apply', ($pendingAny && $pendingPlan['errors'] === []) ? '1' : '');
$template->set('pending_replaying', $pendingReplay !== [] ? '1' : '');
$template->set('pending_has_errors', $pendingPlan['errors'] !== [] ? '1' : '');
$template->set('pending_has_conflicts', in_array('1', array_map(static fn (array $row): string => $row['conflict'] ? '1' : '', $pendingPlan['changes']), true) ? '1' : '');
foreach (['base', 'conflict', 'errors_found', 'fix'] as $pendingLabel) {
    $template->set('pending_t_' . $pendingLabel, $translator->text('config_pending_' . $pendingLabel));
}
foreach (['title', 'intro', 'none', 'apply', 'discard', 'replay_title', 'replay_waiting', 'replay_done', 'replay_failed', 'replay_finished', 'replay_back'] as $pendingLabel) {
    $template->set('pending_t_' . $pendingLabel, $translator->text('tasks_' . $pendingLabel));
}
