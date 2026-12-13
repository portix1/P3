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
     */
    public static function build(string $root, array $modules, SiteConfiguration $configuration, PDO $pdo, ModuleRepository $moduleRepository, string $language, array $baseTexts): self
    {
        $toggleable = [];
        foreach ($modules as $module) {
            $prefix = strtolower((string) ($module['prefix'] ?? ''));
            $path = basename((string) ($module['path'] ?? ''));
            if ($prefix === '' || preg_match('/\A[a-z][a-z0-9_]{0,55}\z/', $prefix) !== 1 || ModuleManifest::isBundled($prefix)
                || !is_dir($root . '/var/modules/' . $path) || is_file($root . '/var/modules/' . $path . '/AUTH')) {
                continue;
            }
            $toggleable['module_' . $prefix] = $module;
        }
        $texts = array_merge($baseTexts, SettingsForm::texts($root, $language), SettingsCatalog::moduleTexts($root, $modules, $language));
        $toggles = [];
        foreach ($toggleable as $key => $module) {
            $toggles[] = SettingDefinition::fromArray(['name' => $key, 'type' => 'toggle', 'default' => false, 'panel' => 'modules']);
            $name = (string) ($module['name'] ?? $module['prefix']);
            $texts['setting_' . $key . '_label'] = $name;
            $texts['setting_' . $key . '_question'] = sprintf((string) ($texts['assistant_module_question'] ?? '%s'), $name);
            $texts['setting_' . $key . '_help'] = (string) ($texts['assistant_module_help'] ?? '');
        }
        $panels = [];
        foreach (SettingsCatalog::all($root, $modules) as $panel) {
            if ($panel->id === 'modules' && $toggles !== []) {
                $panel = new SettingsPanel('modules', $panel->titleKey, 'modules', $panel->order, $panel->action, $toggles);
            }
            $panels[] = $panel;
        }
        $languages = [];
        foreach (glob($root . '/var/lang/*.php') ?: [] as $file) {
            $languages[] = ['value' => basename($file, '.php'), 'label' => basename($file, '.php')];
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
        $form = new SettingsForm($texts, ['languages' => $languages, 'theme' => $themes], $blocked);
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
        return new self($panels, $texts, $form, $store, $toggleable);
    }

    public function panel(string $id): ?SettingsPanel
    {
        return SettingsCatalog::find($this->panels, $id);
    }

    /** Panneaux dont les valeurs se pré-enregistrent : réglages, thème et activation des modules. */
    public function pendingPanels(): array
    {
        return array_values(array_filter($this->panels, static fn (SettingsPanel $panel): bool => in_array($panel->kind, ['settings', 'theme', 'modules'], true) && $panel->settings !== []));
    }

    /** @return array<string, mixed> */
    public function current(SettingsPanel $panel): array
    {
        return $this->store->read($panel, $this->texts);
    }
}
