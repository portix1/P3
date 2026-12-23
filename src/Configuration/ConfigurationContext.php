<?php
declare(strict_types=1);

namespace Portix\Configuration;

use PDO;
use Portix\Module\ModuleManifest;
use Portix\Repository\ModuleRepository;

/**
 * Tout ce qu'il faut pour lire, contrôler et écrire les réglages de la Configuration (P3 1.5.0) : les panneaux du moteur et
 * des modules, leurs textes, le formulaire et le stockage, y compris l'activation des modules (panneau « modules »).
 * Partagé par le récapitulatif des réglages en attente et par les pages de réglages des modules.
 */
final class ConfigurationContext
{
    /**
     * @param list<SettingsPanel> $panels
     * @param array<string, array<string, mixed>> $toggleable modules activables, par nom de réglage (module_<préfixe>)
     * @param array<string, string> $texts
     */
    private function __construct(
        public readonly array $panels,
        public readonly array $texts,
        public readonly SettingsForm $form,
        public readonly SettingsStore $store,
        public readonly array $toggleable,
    ) {
    }

    /**
     * @param list<array<string, mixed>> $modules lignes de la table modules
     * @param array<string, string> $baseTexts textes de l'interface déjà chargés
     * @param list<array<string, mixed>>|null $viewModules modules tels qu'ils seront une fois les activations en attente appliquées
     */
    public static function build(string $root, array $modules, SiteConfiguration $configuration, PDO $pdo, ModuleRepository $moduleRepository, string $language, array $baseTexts, ?array $viewModules = null): self
    {
        // Les panneaux et les textes peuvent suivre un état d'activation en attente ($viewModules) ; les valeurs en vigueur, jamais.
        $viewModules ??= $modules;
        $toggleable = [];
        foreach ($modules as $module) {
            $prefix = strtolower((string) ($module['prefix'] ?? ''));
            $path = basename((string) ($module['path'] ?? ''));
            if ($prefix === '' || preg_match('/\A[a-z][a-z0-9_]{0,55}\z/', $prefix) !== 1 || ModuleManifest::isAlwaysEnabled($prefix)
                || !is_dir($root . '/var/modules/' . $path) || is_file($root . '/var/modules/' . $path . '/AUTH')) {
                continue;
            }
            $toggleable['module_' . $prefix] = $module;
        }
        $texts = array_merge($baseTexts, SettingsForm::texts($root, $language), SettingsCatalog::moduleTexts($root, $viewModules, $language));
        $toggles = [];
        foreach ($toggleable as $key => $module) {
            $toggles[] = SettingDefinition::fromArray(['name' => $key, 'type' => 'toggle', 'default' => false, 'panel' => 'modules']);
            $name = (string) ($module['name'] ?? $module['prefix']);
            $texts['setting_' . $key . '_label'] = $name;
            $texts['setting_' . $key . '_question'] = sprintf((string) ($texts['assistant_module_question'] ?? '%s'), $name);
            $texts['setting_' . $key . '_help'] = (string) ($texts['assistant_module_help'] ?? '');
        }
        // Inviter quelqu'un : trois champs, écrits à la validation par l'adaptateur de withInvitations().
        $roles = \Portix\Domain\UserRole::CHOICES;
        foreach ($roles as $role) {
            $texts['setting_invite_role_option_' . $role] = (string) ($texts['role_name_' . $role] ?? $role);
        }
        $invite = [
            SettingDefinition::fromArray(['name' => 'invite_first_name', 'type' => 'text', 'maxlength' => 80, 'panel' => 'users']),
            SettingDefinition::fromArray(['name' => 'invite_email', 'type' => 'email', 'maxlength' => 254, 'panel' => 'users']),
            SettingDefinition::fromArray(['name' => 'invite_role', 'type' => 'choice', 'options' => $roles,
                'default' => \Portix\Domain\UserRole::REDACTOR, 'panel' => 'users']),
        ];
        $panels = [];
        foreach (SettingsCatalog::all($root, $viewModules) as $panel) {
            if ($panel->id === 'users') {
                $panel = new SettingsPanel('users', $panel->titleKey, 'editor', $panel->order, $panel->action, $invite);
            }
            if ($panel->id === 'modules' && $toggles !== []) {
                $panel = new SettingsPanel('modules', $panel->titleKey, 'modules', $panel->order, $panel->action, $toggles);
            }
            $panels[] = $panel;
        }
        $languages = [];
        foreach (glob($root . '/var/lang/*.php') ?: [] as $file) {
            $languages[] = ['value' => basename($file, '.php'), 'label' => \Portix\Support\LanguageNames::label(basename($file, '.php'))];
        }
        $themes = [];
        $blocked = [];
        $info = [];
        foreach ((new \Portix\Theme\ThemeCatalog($root, trim((string) file_get_contents($root . '/VERSION'))))->all() as $entry) {
            $info[$entry['id']] = $entry;
            if ($entry['compatible'] === false) {
                $blocked[] = $entry['id'];
            }
        }
        foreach (glob($root . '/var/templates/*', GLOB_ONLYDIR) ?: [] as $directory) {
            if (!is_link($directory) && is_file($directory . '/index.tpl')) {
                $id = basename($directory);
                $themes[] = ['value' => $id, 'label' => isset($info[$id]) ? $info[$id]['name'] : ucfirst($id)];
            }
        }
        $form = new SettingsForm($texts, ['languages' => $languages, 'theme' => $themes,
            'timezones' => SettingsCatalog::timezoneChoices(new \Portix\Support\Translator($texts))], $blocked);
        $store = new SettingsStore($configuration, $root, $pdo);
        $store->withAdapter('modules', [
            'read' => static function () use ($toggleable): array {
                $values = [];
                foreach ($toggleable as $key => $module) {
                    $values[$key] = !empty($module['enabled']);
                }
                return $values;
            },
            'write' => static function (array $values) use ($toggleable, $moduleRepository): void {
                foreach ($values as $key => $enabled) {
                    if (isset($toggleable[$key])) {
                        $moduleRepository->setEnabled((string) $toggleable[$key]['prefix'], (bool) $enabled);
                    }
                }
            },
        ]);
        $store->withAdapter('users', [
            'read' => static fn (): array => ['invite_first_name' => '', 'invite_email' => '', 'invite_role' => \Portix\Domain\UserRole::REDACTOR],
        ]);
        return new self($panels, $texts, $form, $store, $toggleable);
    }

    /**
     * Branche l'invitation (panneau « users ») : contrôle de l'adresse puis envoi à la validation.
     *
     * @param array<string, mixed> $config réglages du site
     */
    public function withInvitations(\Portix\Repository\InvitationRepository $invitations, \Portix\Repository\UserRepository $users,
        \PDO $pdo, \Portix\Support\Translator $translator, string $requestId, array $config, object $actor): void
    {
        $this->store->withAdapter('users', [
            'read' => static fn (): array => ['invite_first_name' => '', 'invite_email' => '', 'invite_role' => \Portix\Domain\UserRole::REDACTOR],
            'validate' => static function (array $values) use ($invitations, $users): array {
                $email = trim((string) ($values['invite_email'] ?? ''));
                if ($email === '') {
                    return (string) ($values['invite_first_name'] ?? '') !== '' ? ['invite_email' => 'assistant_invite_email_needed'] : [];
                }
                if ($users->findUniqueByEmail($email) !== null) {
                    return ['invite_email' => 'users_invitation_email_used'];
                }
                return $invitations->pendingForEmail($email) !== null ? ['invite_email' => 'users_invitation_pending'] : [];
            },
            'write' => static function (array $values) use ($invitations, $users, $pdo, $translator, $requestId, $config, $actor): void {
                $email = trim((string) ($values['invite_email'] ?? ''));
                if ($email === '') {
                    return;
                }
                (new \Portix\Controller\Admin\InvitationAdminController($users, $invitations,
                    new \Portix\Observability\EventLogger($pdo), $translator, $requestId, $config))
                    ->inviteFromAssistant(['first_name' => trim((string) ($values['invite_first_name'] ?? '')), 'email' => $email,
                        'role' => (string) ($values['invite_role'] ?? \Portix\Domain\UserRole::REDACTOR)], $actor);
            },
        ]);
    }

    /** Contrôle propre au panneau (cohérence entre réglages), avant toute écriture : messages d'erreur par champ. */
    public function check(SettingsPanel $panel, array $values): array
    {
        $messages = [];
        foreach ($this->store->validate($panel, $values) as $name => $key) {
            $messages[$name] = (string) ($this->texts[$key] ?? $key);
        }
        return $messages;
    }

    /**
     * Les modules tels qu'ils seront une fois appliquées les activations en attente : un module activé en attente
     * montre déjà ses réglages, un module désactivé en attente les cache.
     *
     * @param list<array<string, mixed>> $modules
     * @param array<string, string> $modulesDraft brouillon du panneau « modules » (module_<préfixe> => 0 ou 1)
     * @return list<array<string, mixed>>
     */
    public static function viewModules(array $modules, array $modulesDraft): array
    {
        $view = [];
        foreach ($modules as $module) {
            $key = 'module_' . strtolower((string) ($module['prefix'] ?? ''));
            if (isset($modulesDraft[$key])) {
                $module['enabled'] = $modulesDraft[$key] === '1' ? 1 : 0;
            }
            $view[] = $module;
        }
        return $view;
    }

    public function panel(string $id): ?SettingsPanel
    {
        return SettingsCatalog::find($this->panels, $id);
    }

    /** Panneaux dont les valeurs se pré-enregistrent : réglages, thème et activation des modules. */
    public function pendingPanels(): array
    {
        return array_values(array_filter($this->panels, static fn (SettingsPanel $panel): bool => (in_array($panel->kind, ['settings', 'theme', 'modules'], true) || $panel->id === 'users') && $panel->settings !== []));
    }

    /** @return array<string, mixed> */
    public function current(SettingsPanel $panel): array
    {
        return $this->store->read($panel, $this->texts);
    }
}
