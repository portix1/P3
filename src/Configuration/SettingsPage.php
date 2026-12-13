<?php
declare(strict_types=1);

namespace Portix\Configuration;

/**
 * Page de réglages d'un module (contrat d'extension 1.3) : au lieu d'écrire lui-même ses réglages, le module
 * confie à cette classe l'envoi du formulaire. Les valeurs sont contrôlées d'après la déclaration du panneau
 * (<SettingsPanels>), puis mises en attente ; le moteur les écrit à la validation, avec le mot de passe.
 */
final class SettingsPage
{
    private ?SettingsPanel $panel;

    public function __construct(
        private readonly ConfigurationContext $context,
        private readonly PendingSettings $pending,
        private readonly string $account,
        private readonly string $panelId,
    ) {
        $this->panel = $context->panel($panelId);
    }

    /**
     * Ouvre la page de réglages d'un panneau pour le compte connecté (à appeler depuis la page du module).
     *
     * @param list<array<string, mixed>> $modules
     * @param array<string, mixed> $config
     * @param array<string, string> $texts
     */
    public static function open(string $panelId, string $account, string $root, array $modules, SiteConfiguration $configuration,
        \PDO $pdo, \Portix\Repository\ModuleRepository $moduleRepository, array $config, array $texts): self
    {
        $context = ConfigurationContext::build($root, $modules, $configuration, $pdo, $moduleRepository, (string) ($config['lang'] ?? 'fr'), $texts);
        return new self($context, new PendingSettings($pdo), $account, $panelId);
    }

    public function declared(): bool
    {
        return $this->panel !== null && $this->panel->settings !== [];
    }

    /**
     * Contrôle et met en attente les champs envoyés.
     *
     * @param array<string, mixed> $post
     * @return array<string, string> messages d'erreur par nom de champ (vide : mis en attente)
     */
    public function record(array $post): array
    {
        if ($this->panel === null) {
            return ['_panel' => $this->panelId];
        }
        $result = $this->pending->record($this->account, $this->panel, $this->context->form, $post, $this->context->current($this->panel));
        return $result['errors'];
    }

    /**
     * Valeurs à montrer dans le formulaire : celles en vigueur, remplacées par ce qui est en attente.
     *
     * @param array<string, mixed> $values valeurs en vigueur, par clé de stockage
     * @return array<string, mixed>
     */
    public function overlay(array $values): array
    {
        if ($this->panel === null) {
            return $values;
        }
        $draft = $this->pending->draftFor($this->account, $this->panelId);
        foreach ($this->panel->settings as $definition) {
            if (array_key_exists($definition->name, $draft)) {
                $values[$definition->key] = is_int($values[$definition->key] ?? null) ? (int) $draft[$definition->name] : $draft[$definition->name];
            }
        }
        return $values;
    }

    /** Nombre de réglages de cette page en attente. */
    public function pendingCount(): int
    {
        return $this->panel === null ? 0 : count($this->pending->draftFor($this->account, $this->panelId));
    }
}
