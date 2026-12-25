<?php
declare(strict_types=1);

namespace Portix\Configuration;

use Portix\Module\ModuleManifest;
use Throwable;

/**
 * Source unique des réglages : les pages de configuration, l'assistant et la
 * documentation lisent tous ce catalogue.
 */
final class SettingsCatalog
{
    /** @return list<SettingsPanel> panneaux du moteur, dans l'ordre d'affichage */
    public static function engine(): array
    {
        $s = static fn (array $data): SettingDefinition => SettingDefinition::fromArray($data);

        return [
            new SettingsPanel('identity', 'ux_identity', 'settings', 10, 'Admin-config.html', [
                $s(['name' => 'conftitle', 'key' => 'title', 'type' => 'text', 'default' => 'P3', 'required' => true,
                    'maxlength' => 200, 'panel' => 'identity']),
                $s(['name' => 'site_url', 'type' => 'url', 'default' => '', 'filters' => ['rtrim_slash'],
                    'placeholder' => 'https://www.example.com', 'panel' => 'identity']),
                $s(['name' => 'site_icon', 'type' => 'image', 'default' => '', 'maxlength' => 500,
                    'placeholder' => 'var/uploads/images/icone.webp', 'panel' => 'identity']),
                $s(['name' => 'site_description', 'type' => 'textarea', 'default' => '', 'maxlength' => 320,
                    'rows' => 4, 'panel' => 'identity']),
                $s(['name' => 'langage', 'key' => 'lang', 'type' => 'choice', 'default' => 'fr',
                    'options' => 'languages', 'wide' => false, 'panel' => 'identity']),
                $s(['name' => 'defpage', 'key' => 'defaultpage', 'type' => 'page', 'default' => 'news',
                    'required' => true, 'maxlength' => 512, 'wide' => false, 'placeholder' => 'mon-article.html',
                    'panel' => 'identity']),
                $s(['name' => 'timezone', 'type' => 'choice', 'default' => '', 'options' => 'timezones',
                    'wide' => false, 'panel' => 'identity']),
                $s(['name' => 'image_zoom', 'type' => 'toggle', 'default' => true, 'panel' => 'identity']),
            ]),
            new SettingsPanel('seo', 'ux_seo', 'settings', 190, 'Admin-config-seo.html', [
                $s(['name' => 'seo_home_title', 'type' => 'text', 'default' => '', 'filters' => ['striptags'],
                    'maxlength' => 180, 'wide' => true, 'panel' => 'seo']),
                $s(['name' => 'seo_home_description', 'type' => 'textarea', 'default' => '', 'filters' => ['striptags'],
                    'maxlength' => 170, 'rows' => 3, 'panel' => 'seo']),
                $s(['name' => 'seo_default_author', 'type' => 'text', 'default' => '', 'filters' => ['striptags'],
                    'maxlength' => 160, 'panel' => 'seo']),
                $s(['name' => 'seo_publisher_name', 'type' => 'text', 'default' => '', 'filters' => ['striptags'],
                    'maxlength' => 160, 'panel' => 'seo']),
                $s(['name' => 'seo_publisher_logo', 'type' => 'image', 'default' => '', 'maxlength' => 500,
                    'placeholder' => 'var/uploads/images/logo.webp', 'panel' => 'seo']),
                $s(['name' => 'seo_default_image', 'type' => 'image', 'default' => '', 'maxlength' => 500,
                    'placeholder' => 'var/uploads/images/social.webp', 'panel' => 'seo']),
                $s(['name' => 'seo_x_account', 'type' => 'text', 'default' => '', 'filters' => ['striptags', 'ltrim_at'],
                    'maxlength' => 16, 'pattern' => '/^[A-Za-z0-9_]{1,15}$/', 'placeholder' => 'monsite',
                    'wide' => false, 'panel' => 'seo']),
                $s(['name' => 'seo_indexnow', 'type' => 'toggle', 'default' => false, 'panel' => 'seo']),
            ]),
            new SettingsPanel('mail', 'ux_mail', 'settings', 40, 'Admin-config-mail.html', [
                $s(['name' => 'mail_sender_name', 'type' => 'text', 'default' => '', 'maxlength' => 120, 'panel' => 'mail']),
                $s(['name' => 'mail_sender_email', 'type' => 'email', 'default' => '', 'maxlength' => 254, 'panel' => 'mail']),
            ]),
            new SettingsPanel('appearance', 'ux_appearance', 'theme', 20, 'Admin-config-themes.html', [
                $s(['name' => 'templ', 'key' => 'template', 'type' => 'theme', 'default' => 'modern',
                    'required' => true, 'panel' => 'appearance']),
            ]),
        ];
    }

    /**
     * 1.5.9 : fuseaux proposés pour l'heure du site. La première option laisse P3 choisir.
     *
     * @return list<array{value:string,label:string}>
     */
    public static function timezoneChoices(\Portix\Support\Translator $translator): array
    {
        $choices = [['value' => '', 'label' => sprintf($translator->text('setting_timezone_automatic', 'Automatique (%s)'), \Portix\Support\SiteTime::automaticName())]];
        foreach (\DateTimeZone::listIdentifiers() as $zone) {
            $choices[] = ['value' => $zone, 'label' => str_replace('_', ' ', $zone)];
        }
        return $choices;
    }

    /**
     * Panneaux du moteur qui n'ont pas de réglage à saisir : l'assistant les présente avec une
     * explication et renvoie vers leur page, mieux adaptée (personnes, modules, mises à jour, état du site).
     *
     * @return list<SettingsPanel>
     */
    public static function engineDedicated(): array
    {
        return [
            new SettingsPanel('users', 'setting_panel_users_title', 'editor', 300, 'Admin-users.html', []),
            new SettingsPanel('modules', 'setting_panel_modules_title', 'modules', 30, 'Admin-config-modules.html', []),
            new SettingsPanel('updates', 'setting_panel_updates_title', 'action', 410, 'Admin-config-updates.html', []),
            new SettingsPanel('diagnostics', 'setting_panel_diagnostics_title', 'check', 400, 'Admin-diagnostics.html', []),
        ];
    }

    public static function engineIds(): array
    {
        return array_map(static fn (SettingsPanel $p): string => $p->id, self::engine());
    }

    public static function engineById(string $id): ?SettingsPanel
    {
        foreach (self::engine() as $panel) {
            if ($panel->id === $id) {
                return $panel;
            }
        }
        return null;
    }

    /** @return list<SettingDefinition> tous les réglages du moteur */
    public static function engineSettings(): array
    {
        $all = [];
        foreach (self::engine() as $panel) {
            array_push($all, ...$panel->settings);
        }
        return $all;
    }

    /** Ordre d'affichage des panneaux de modules : après ceux du moteur. */
    /**
     * Ordre de l'assistant, celui d'une mise en route : identité (10), apparence (20), choix des
     * modules (30), messagerie (40), réglages des modules livrés (110 à 170, déclarés dans leur
     * desc.xml), autres modules (180 et suivants), référencement (190), personnes (300), santé du
     * site (400), mises à jour (410).
     */
    private const MODULE_ORDER_BASE = 180;

    /**
     * Panneau déclaré par un module dans son desc.xml (extension contract 1.2).
     * Lève InvalidArgumentException si la déclaration est invalide : c'est ce que
     * ModuleConformity utilise pour refuser un paquet fautif avant installation.
     *
     * @param array<string, mixed> $declaration
     */
    public static function modulePanel(string $prefix, array $declaration, int $position = 0, string $directory = ''): SettingsPanel
    {
        $owner = strtolower($prefix);
        $local = (string) ($declaration['id'] ?? '');
        if (preg_match('/\A[a-z][a-z0-9_]{0,30}\z/', $local) !== 1) {
            throw new \InvalidArgumentException('Identifiant de panneau invalide : ' . $local);
        }
        $id = $owner . '_' . $local;
        $kind = (string) ($declaration['kind'] ?? 'settings');
        if (!in_array($kind, ['settings', 'editor'], true)) {
            throw new \InvalidArgumentException('Genre de panneau non permis à un module : ' . $kind);
        }
        $page = (string) ($declaration['page'] ?? '');
        if ($page !== '' && preg_match('/\AAdmin(?:-[A-Za-z0-9_]+)+\.html\z/', $page) !== 1) {
            throw new \InvalidArgumentException('Page de panneau invalide : ' . $page);
        }
        $file = (string) ($declaration['file'] ?? '') !== '' ? (string) $declaration['file'] : $owner;
        // Un module dont les réglages ne sont pas dans un fichier var/sys/*.json (base de données…)
        // fournit un petit fichier PHP de lecture et d'écriture (store="src/…php"), qui retourne
        // ['read' => fn (PDO, root): array, 'write' => fn (PDO, root, array): void, 'validate' => fn (array): array].
        $store = (string) ($declaration['store'] ?? '');
        if ($store !== '' && (preg_match('#\A[A-Za-z0-9_\-]+(?:/[A-Za-z0-9_\-]+)*\.php\z#', $store) !== 1)) {
            throw new \InvalidArgumentException('Fichier de stockage invalide : ' . $store);
        }
        $settings = [];
        foreach ((array) ($declaration['settings'] ?? []) as $attributes) {
            $settings[] = SettingDefinition::fromManifest((array) $attributes, $id, $owner);
        }
        if ($kind === 'editor' && $settings !== []) {
            throw new \InvalidArgumentException('Un panneau « editor » ne déclare pas de réglage.');
        }
        if ($kind === 'editor' && $page === '') {
            throw new \InvalidArgumentException('Un panneau « editor » renvoie à une page.');
        }
        $names = array_map(static fn (SettingDefinition $s): string => $s->name, $settings);
        if (count($names) !== count(array_unique($names))) {
            throw new \InvalidArgumentException('Réglage déclaré deux fois dans le panneau ' . $id);
        }
        $draft = (string) ($declaration['draft'] ?? '');
        if ($draft !== '' && $draft !== 'password' && preg_match('/\A[a-z][a-z0-9_]{0,40}=[a-z0-9_]{1,40}\z/', $draft) !== 1) {
            throw new \InvalidArgumentException('Envoi en attente invalide : ' . $draft);
        }
        $order = (string) ($declaration['order'] ?? '') !== '' ? (int) $declaration['order'] : self::MODULE_ORDER_BASE + $position;
        return new SettingsPanel($id, 'setting_panel_' . $id . '_title', $kind, $order, $page, $settings, $owner,
            (string) ($declaration['icon'] ?? ''), $file,
            $store !== '' ? ($directory !== '' ? rtrim($directory, '/\\') . '/' . $store : $store) : '', $draft);
    }

    /**
     * Panneaux déclarés par les modules installés et activés.
     *
     * @param list<array<string, mixed>> $modules lignes de la table modules (prefix, path, enabled)
     * @return list<SettingsPanel>
     */
    public static function modulePanels(string $root, array $modules): array
    {
        $panels = [];
        foreach ($modules as $module) {
            if (!(bool) ($module['enabled'] ?? true)) {
                continue;
            }
            $path = basename((string) ($module['path'] ?? ''));
            $file = rtrim($root, '/\\') . '/var/modules/' . $path . '/desc.xml';
            if ($path === '' || !is_file($file)) {
                continue;
            }
            try {
                $manifest = ModuleManifest::fromXml($file, $path);
                foreach ((array) $manifest['settings_panels'] as $position => $declaration) {
                    $panels[] = self::modulePanel((string) $manifest['prefix'], (array) $declaration, (int) $position, dirname($file));
                }
            } catch (Throwable $error) {
                error_log('Panneaux de réglages ignorés (' . $path . ') : ' . $error->getMessage());
            }
        }
        return $panels;
    }

    /**
     * Tous les panneaux : moteur d'abord, puis modules, dans l'ordre déclaré.
     *
     * @param list<array<string, mixed>> $modules
     * @return list<SettingsPanel>
     */
    public static function all(string $root, array $modules): array
    {
        $panels = array_merge(self::engine(), self::engineDedicated(), self::modulePanels($root, $modules));
        usort($panels, static fn (SettingsPanel $a, SettingsPanel $b): int => [$a->order, $a->id] <=> [$b->order, $b->id]);
        return $panels;
    }

    /**
     * Textes des panneaux de modules : lang/settings.<langue>.php de chaque module, repli sur le
     * français puis sur la langue par défaut du module.
     *
     * @param list<array<string, mixed>> $modules
     * @return array<string, string>
     */
    public static function moduleTexts(string $root, array $modules, string $language): array
    {
        $texts = [];
        foreach ($modules as $module) {
            if (!(bool) ($module['enabled'] ?? true)) {
                continue;
            }
            $directory = rtrim($root, '/\\') . '/var/modules/' . basename((string) ($module['path'] ?? '')) . '/lang';
            foreach (array_unique(['fr', basename($language)]) as $code) {
                $file = $directory . '/settings.' . $code . '.php';
                if (is_file($file)) {
                    $loaded = (static fn (): mixed => require $file)();
                    if (is_array($loaded)) {
                        $texts = array_replace($texts, $loaded);
                    }
                }
            }
        }
        return $texts;
    }

    /** @param list<SettingsPanel> $panels */
    public static function find(array $panels, string $id): ?SettingsPanel
    {
        foreach ($panels as $panel) {
            if ($panel->id === $id) {
                return $panel;
            }
        }
        return null;
    }
}
