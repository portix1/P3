<?php
// P3 1.5.0 : récapitulatif des modifications de la Configuration en attente. Consulter est libre ;
// valider demande le mot de passe (fenêtre « settings.apply »), retirer ou abandonner ne demande rien : rien
// ne devient moins protégé, on revient simplement à ce qui est déjà en vigueur.
use Portix\Configuration\PendingSettings;
use Portix\Configuration\SettingsCatalog;
use Portix\Configuration\SettingsForm;
use Portix\Configuration\SettingsStore;

PortixSecurity::requireRole($user, 'admin');
$pendingRoot = dirname(__DIR__);
$pendingAccount = $user->pseudo();
$pendingSettings = new PendingSettings($database->connection());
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
            $count = $pendingSettings->discard($pendingAccount);
            $pendingLogger->audit($pendingAccount, 'config.pending.discarded', 'configuration', ['count' => $count], $requestId);
            $pendingMessage = $translator->text('config_pending_discarded');
        } elseif ($pendingAction === 'remove') {
            $pendingSettings->discard($pendingAccount, (string) ($_POST['panel'] ?? ''), (string) ($_POST['name'] ?? ''));
            $pendingMessage = $translator->text('config_pending_removed');
        } elseif ($pendingAction === 'apply') {
            PortixSecurity::requireConfirmation($user, 'settings.apply');
            $pendingPlan = $pendingSettings->plan($pendingAccount, $pendingPanels, $pendingForm, $pendingCurrent, $pendingCheck);
            if ($pendingPlan['errors'] !== []) {
                throw new InvalidArgumentException($translator->text('config_pending_errors'));
            }
            $written = $pendingSettings->apply($pendingAccount, $pendingPlan['changes'], $pendingStore);
            $names = array_map(static fn (array $change): string => $change['definition']->name, $pendingPlan['changes']);
            $pendingLogger->audit($pendingAccount, 'config.pending.applied', 'configuration',
                ['panels' => $written, 'settings' => $names], $requestId);
            $CONFIG = $configuration->all();
            $pendingMessage = sprintf($translator->text('config_pending_applied'), count($pendingPlan['changes']));
        }
    } catch (Throwable $pendingError) {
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
foreach ($pendingPlan['changes'] as $pendingChange) {
    $definition = $pendingChange['definition'];
    $template->addRow('pending_changes', [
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
$template->set('pending_has_changes', $pendingPlan['changes'] !== [] ? '1' : '');
$template->set('pending_can_apply', ($pendingPlan['changes'] !== [] && $pendingPlan['errors'] === []) ? '1' : '');
$template->set('pending_has_errors', $pendingPlan['errors'] !== [] ? '1' : '');
$template->set('pending_has_conflicts', in_array('1', array_map(static fn (array $row): string => $row['conflict'] ? '1' : '', $pendingPlan['changes']), true) ? '1' : '');
foreach (['title', 'intro', 'none', 'old', 'new', 'base', 'conflict', 'apply', 'discard', 'errors_found', 'fix'] as $pendingLabel) {
    $template->set('pending_t_' . $pendingLabel, $translator->text('config_pending_' . $pendingLabel));
}
