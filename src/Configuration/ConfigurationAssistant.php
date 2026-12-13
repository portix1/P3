<?php
declare(strict_types=1);

namespace Portix\Configuration;

/**
 * État et calcul de l'assistant de configuration. Les réponses restent dans la session tant que la
 * personne n'a pas validé le récapitulatif : rien n'est écrit avant. Cette classe ne lit ni n'écrit
 * aucun fichier de réglages elle-même, elle passe par SettingsForm et SettingsStore.
 */
final class ConfigurationAssistant
{
    public const SESSION_KEY = 'config_wizard';
    public const SUMMARY = 'summary';

    /** @param array<string, mixed> $session tableau de session (passé par référence) */
    public function __construct(private array &$session, private readonly ?PendingSettings $pending = null, private readonly string $account = '')
    {
    }

    /** @var (callable(string, array<string, string>): void)|null enregistre les réponses d'un panneau dans les réglages en attente */
    private $recorder = null;

    /**
     * 1.5.0 : les réponses vivent dans les réglages en attente (table config_pending), comme celles des pages ;
     * seuls les écrans déjà vus restent en session. La fonction reçoit l'identifiant du panneau et les réponses contrôlées.
     *
     * @param callable(string, array<string, string>): void $recorder
     */
    public function recordWith(callable $recorder): void
    {
        $this->recorder = $recorder;
    }

    /** Un panneau se règle dans l'assistant s'il porte des réglages à saisir. */
    public static function isWizardPanel(SettingsPanel $panel): bool
    {
        return $panel->settings !== [];
    }

    /**
     * @param list<SettingsPanel> $panels
     * @return list<SettingsPanel> panneaux de l'assistant, dans l'ordre d'affichage
     */
    public static function wizardPanels(array $panels): array
    {
        return array_values(array_filter($panels, [self::class, 'isWizardPanel']));
    }

    /** @return array<string, array<string, string>> réponses saisies, par panneau puis par nom de champ */
    public function answers(): array
    {
        if ($this->pending !== null) {
            return $this->pending->drafts($this->account);
        }
        $state = $this->session[self::SESSION_KEY] ?? null;
        return is_array($state) && is_array($state['answers'] ?? null) ? $state['answers'] : [];
    }

    /** @return array<string, string> */
    public function answersFor(string $panelId): array
    {
        return $this->answers()[$panelId] ?? [];
    }

    public function hasAnswers(): bool
    {
        foreach ($this->answers() as $draft) {
            if ($draft !== []) {
                return true;
            }
        }
        return false;
    }

    /** @param array<string, string> $draft */
    public function record(string $panelId, array $draft): void
    {
        if ($this->pending !== null && $this->recorder !== null) {
            ($this->recorder)($panelId, $draft);
            $state = is_array($this->session[self::SESSION_KEY] ?? null) ? $this->session[self::SESSION_KEY] : ['answers' => [], 'visited' => [], 'started_at' => time()];
            $visited = is_array($state['visited'] ?? null) ? $state['visited'] : [];
            if (!in_array($panelId, $visited, true)) {
                $visited[] = $panelId;
            }
            $state['visited'] = $visited;
            $this->session[self::SESSION_KEY] = $state;
            return;
        }
        $state = is_array($this->session[self::SESSION_KEY] ?? null) ? $this->session[self::SESSION_KEY] : ['answers' => [], 'visited' => [], 'started_at' => time()];
        $state['answers'][$panelId] = $draft;
        $visited = is_array($state['visited'] ?? null) ? $state['visited'] : [];
        if (!in_array($panelId, $visited, true)) {
            $visited[] = $panelId;
        }
        $state['visited'] = $visited;
        $this->session[self::SESSION_KEY] = $state;
    }

    /** @return list<string> */
    public function visited(): array
    {
        $state = $this->session[self::SESSION_KEY] ?? null;
        return is_array($state) && is_array($state['visited'] ?? null) ? array_values(array_map('strval', $state['visited'])) : [];
    }

    public function reset(): void
    {
        if ($this->pending !== null) {
            $this->pending->discard($this->account);
        }
        unset($this->session[self::SESSION_KEY]);
    }

    /**
     * Identifiant de l'écran qui suit celui-ci : le panneau suivant, ou le récapitulatif.
     *
     * @param list<SettingsPanel> $wizardPanels
     */
    public static function nextAfter(array $wizardPanels, string $panelId): string
    {
        foreach ($wizardPanels as $index => $panel) {
            if ($panel->id === $panelId) {
                return isset($wizardPanels[$index + 1]) ? $wizardPanels[$index + 1]->id : self::SUMMARY;
            }
        }
        return self::SUMMARY;
    }

    /** @param list<SettingsPanel> $wizardPanels */
    public static function previousBefore(array $wizardPanels, string $panelId): string
    {
        foreach ($wizardPanels as $index => $panel) {
            if ($panel->id === $panelId) {
                return $index > 0 ? $wizardPanels[$index - 1]->id : '';
            }
        }
        return '';
    }

    /**
     * Compare les réponses aux valeurs en cours. Ne renvoie que ce qui change réellement.
     *
     * @param list<SettingsPanel> $wizardPanels
     * @param callable(SettingsPanel): array<string, mixed> $current valeurs en cours d'un panneau, par clé
     * @param (callable(SettingsPanel, array<string, mixed>): array<string, string>)|null $check contrôle propre au panneau
     * @return array{changes: list<array{panel: SettingsPanel, definition: SettingDefinition, old: string, new: string, value: string|int|bool}>, errors: array<string, array<string, string>>}
     */
    public function compute(array $wizardPanels, SettingsForm $form, callable $current, ?callable $check = null): array
    {
        $changes = [];
        $errors = [];
        foreach ($wizardPanels as $panel) {
            $draft = $this->answersFor($panel->id);
            if ($draft === []) {
                continue;
            }
            $config = $current($panel);
            $result = $form->validate($panel->settings, $draft, $config);
            if ($result['errors'] === [] && $check !== null) {
                $result['errors'] = $check($panel, $result['values']);
            }
            if ($result['errors'] !== []) {
                $errors[$panel->id] = $result['errors'];
                continue;
            }
            foreach ($panel->settings as $definition) {
                if (!array_key_exists($definition->key, $result['values'])) {
                    continue;
                }
                $old = self::asText(SettingsForm::currentValue($definition, $config));
                $new = self::asText($result['values'][$definition->key]);
                // Une page se stocke sans « .html » : on compare ce qui serait écrit, on affiche la forme saisie.
                $comparable = $definition->type === 'page' ? preg_replace('/\.html\z/', '', $old) : $old;
                if ($comparable !== $new) {
                    $newShown = $definition->type === 'page' ? $new . '.html' : $new;
                    $changes[] = ['panel' => $panel, 'definition' => $definition, 'old' => $old, 'new' => $newShown,
                        'value' => $result['values'][$definition->key]];
                }
            }
        }
        return ['changes' => $changes, 'errors' => $errors];
    }

    private static function asText(string|int|bool $value): string
    {
        return is_bool($value) ? ($value ? '1' : '0') : (string) $value;
    }
}
