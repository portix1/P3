<?php
declare(strict_types=1);

namespace Portix\Configuration;

/**
 * Lecture et écriture des valeurs d'un panneau. Le moteur écrit dans var/sys/config.json
 * (SiteConfiguration) ; un module dans son propre fichier var/sys/<fichier>.json
 * (PortixSettings), en conservant les clés qu'il garde pour lui-même.
 */
final class SettingsStore
{
    public function __construct(
        private readonly SiteConfiguration $configuration,
        private readonly string $root,
    ) {
    }

    /**
     * Valeurs en cours, par clé de stockage ; une clé absente prend la valeur par défaut déclarée.
     *
     * @param array<string, mixed> $texts messages, pour les défauts qui sont un texte traduit (defaultlabel)
     * @return array<string, mixed>
     */
    public function read(SettingsPanel $panel, array $texts = []): array
    {
        if ($panel->owner === '') {
            return $this->configuration->all();
        }
        $this->loadSettingsClass();
        $defaults = [];
        foreach ($panel->settings as $setting) {
            $label = $setting->defaultLabel !== '' ? ($texts[$setting->defaultLabel] ?? null) : null;
            $defaults[$setting->key] = is_scalar($label) ? (string) $label : $setting->default;
        }
        return \PortixSettings::read($panel->file, $defaults, $this->root);
    }

    /**
     * @param array<string, string|int|bool> $values valeurs propres, par clé de stockage
     * @param list<SettingDefinition> $definitions réglages concernés (pour la forme stockée)
     */
    public function write(SettingsPanel $panel, array $values, array $definitions = []): void
    {
        if ($values === []) {
            return;
        }
        if ($panel->owner === '') {
            $this->configuration->update($values);
            return;
        }
        $this->loadSettingsClass();
        $byKey = [];
        foreach ($definitions === [] ? $panel->settings : $definitions as $definition) {
            $byKey[$definition->key] = $definition;
        }
        $stored = \PortixSettings::read($panel->file, [], $this->root);
        foreach ($values as $key => $value) {
            $stored[$key] = isset($byKey[$key]) ? $byKey[$key]->storedValue($value) : $value;
        }
        \PortixSettings::write($panel->file, $stored, $this->root);
    }

    private function loadSettingsClass(): void
    {
        if (!class_exists('PortixSettings', false)) {
            require_once rtrim($this->root, '/\\') . '/includes/class/settings.class.php';
        }
    }
}
