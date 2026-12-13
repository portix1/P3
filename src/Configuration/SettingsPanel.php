<?php
declare(strict_types=1);

namespace Portix\Configuration;

/** Un panneau : un ensemble de réglages qui se règlent ensemble (une page, un écran d'assistant). */
final class SettingsPanel
{
    public const KINDS = ['settings', 'theme', 'modules', 'check', 'editor', 'action'];

    /** @param list<SettingDefinition> $settings */
    public function __construct(
        public readonly string $id,
        public readonly string $titleKey,
        public readonly string $kind,
        public readonly int $order,
        public readonly string $action,
        public readonly array $settings,
        public readonly string $owner = '',
        public readonly string $icon = '',
        public readonly string $file = '',
        public readonly string $store = '',
        /** « champ=valeur » d'un envoi qui ne fait que mettre en attente (contrat d'extension 1.3) : le mot de passe est demandé à la validation. */
        public readonly string $draft = '',
    ) {
    }

    /** Clé de traduction du texte d'introduction (assistant). */
    public function introKey(): string
    {
        return 'setting_panel_' . $this->id . '_intro';
    }

    /** @return list<SettingDefinition> réglages visibles par défaut (hors « avancé ») */
    public function basicSettings(): array
    {
        return array_values(array_filter($this->settings, static fn (SettingDefinition $s): bool => !$s->advanced));
    }
}
