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
    /** @var array<string, array{read: callable, write: callable, validate?: callable}> */
    private array $adapters = [];

    public function __construct(
        private readonly SiteConfiguration $configuration,
        private readonly string $root,
        private readonly ?\PDO $pdo = null,
    ) {
    }

    /**
     * Panneau dont les valeurs ne vivent ni dans config.json ni dans un fichier de module (modules
     * à activer, invitation…) : lecture et écriture fournies par l'appelant.
     *
     * @param array{read: callable(): array<string, mixed>, write: callable(array<string, mixed>): void, validate?: callable(array<string, mixed>): array<string, string>} $adapter
     */
    public function withAdapter(string $panelId, array $adapter): void
    {
        $this->adapters[$panelId] = $adapter;
    }

    /** @return array{read: callable, write: callable, validate?: callable}|null */
    private function adapterFor(SettingsPanel $panel): ?array
    {
        if (isset($this->adapters[$panel->id])) {
            return $this->adapters[$panel->id];
        }
        if ($panel->store === '' || !is_file($panel->store) || $this->pdo === null) {
            return null;
        }
        $loaded = (static fn (string $file): mixed => require $file)($panel->store);
        if (!is_array($loaded) || !is_callable($loaded['read'] ?? null) || !is_callable($loaded['write'] ?? null)) {
            return null;
        }
        $pdo = $this->pdo;
        $root = $this->root;
        $adapter = [
            'read' => static fn (): array => (array) ($loaded['read'])($pdo, $root),
            'write' => static function (array $values) use ($loaded, $pdo, $root): void { ($loaded['write'])($pdo, $root, $values); },
        ];
        if (is_callable($loaded['validate'] ?? null)) {
            $adapter['validate'] = static fn (array $values): array => (array) ($loaded['validate'])($values);
        }
        return $this->adapters[$panel->id] = $adapter;
    }

    /**
     * Contrôle propre au panneau (cohérence entre réglages), avant toute écriture.
     *
     * @param array<string, mixed> $values valeurs propres, par clé
     * @return array<string, string> clés de message d'erreur, par nom de champ
     */
    public function validate(SettingsPanel $panel, array $values): array
    {
        $adapter = $this->adapterFor($panel);
        return $adapter !== null && isset($adapter['validate']) ? ($adapter['validate'])($values) : [];
    }

    /**
     * Valeurs en cours, par clé de stockage ; une clé absente prend la valeur par défaut déclarée.
     *
     * @param array<string, mixed> $texts messages, pour les défauts qui sont un texte traduit (defaultlabel)
     * @return array<string, mixed>
     */
    public function read(SettingsPanel $panel, array $texts = []): array
    {
        $adapter = $this->adapterFor($panel);
        if ($adapter !== null) {
            return ($adapter['read'])();
        }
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
        $adapter = $this->adapterFor($panel);
        if ($adapter !== null) {
            ($adapter['write'])($values);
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
