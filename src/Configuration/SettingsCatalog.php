<?php
declare(strict_types=1);

namespace Portix\Configuration;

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
                $s(['name' => 'site_description', 'type' => 'textarea', 'default' => '', 'maxlength' => 320,
                    'rows' => 4, 'panel' => 'identity']),
                $s(['name' => 'langage', 'key' => 'lang', 'type' => 'choice', 'default' => 'fr',
                    'options' => 'languages', 'wide' => false, 'panel' => 'identity']),
                $s(['name' => 'defpage', 'key' => 'defaultpage', 'type' => 'page', 'default' => 'news',
                    'required' => true, 'maxlength' => 512, 'wide' => false, 'placeholder' => 'mon-article.html',
                    'panel' => 'identity']),
            ]),
            new SettingsPanel('seo', 'ux_seo', 'settings', 20, 'Admin-config-seo.html', [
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
            ]),
            new SettingsPanel('mail', 'ux_mail', 'settings', 30, 'Admin-config-mail.html', [
                $s(['name' => 'mail_sender_name', 'type' => 'text', 'default' => '', 'maxlength' => 120, 'panel' => 'mail']),
                $s(['name' => 'mail_sender_email', 'type' => 'email', 'default' => '', 'maxlength' => 254, 'panel' => 'mail']),
            ]),
            new SettingsPanel('appearance', 'ux_appearance', 'theme', 40, 'Admin-config-themes.html', [
                $s(['name' => 'templ', 'key' => 'template', 'type' => 'theme', 'default' => 'modern',
                    'required' => true, 'panel' => 'appearance']),
            ]),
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
}
