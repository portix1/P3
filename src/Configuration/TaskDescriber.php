<?php
declare(strict_types=1);

namespace Portix\Configuration;

use Portix\Support\Translator;

/**
 * Description lisible d'une tâche mise en file (P3 1.5.1) : « Supprimer le compte « marie » »,
 * « Installer le module envoyé (contact.zip) », « Menu du site : enregistrer les modifications ».
 * Les gestes connus du moteur ont une phrase propre ; tout autre envoi (module tiers) est décrit par le nom
 * de sa page et le geste demandé.
 */
final class TaskDescriber
{
    /**
     * @param array<string, mixed> $post
     * @param array<string, mixed> $files
     * @param string $pageLabel nom de la page dans les menus (vide si inconnu)
     */
    public static function describe(Translator $translator, string $route, string $action, array $post, array $files, string $pageLabel): string
    {
        $text = static fn (string $key, string ...$values): string => $values === []
            ? $translator->text($key) : vsprintf($translator->text($key), $values);
        $field = static fn (string $name): string => is_scalar($post[$name] ?? null) ? trim((string) $post[$name]) : '';
        $fileName = static function (string $name) use ($files): string {
            $file = $files[$name] ?? null;
            return is_array($file) && is_string($file['name'] ?? null) ? basename($file['name']) : '';
        };
        $routeTail = static fn (string $prefix): string => str_starts_with($route, $prefix) ? rawurldecode(substr($route, strlen($prefix))) : '';

        switch ($action) {
            case 'starter.apply':
                return $text('tasks_d_starter_apply');
            case 'help.remove_guides':
                return $text('tasks_d_help_remove_guides');
            case 'user.delete':
                return $text('tasks_d_user_delete', $routeTail('Admin-users-delete-'));
            case 'user.role':
                if ($routeTail('Admin-users-edit-') !== '') {
                    return $text('tasks_d_user_admin_removed', $routeTail('Admin-users-edit-'));
                }
                return $text('tasks_d_user_role', $routeTail('Admin-users-role-'), $translator->text('role_name_' . $field('role'), $field('role')));
            case 'trash.delete':
                return $text('tasks_d_trash_delete', $field('trash_title'));
            case 'trash.empty':
                return $text('tasks_d_trash_empty', $field('trash_count'));
            case 'user.invite_admin':
                return $text('tasks_d_user_invite_admin', $field('email'));
        }

        if ($route === 'Admin-config-modules' || $route === 'Admin-modmgr') {
            $module = $field('prefix');
            switch ($field('module_action')) {
                case 'upload': return $text('tasks_d_module_upload', $fileName('userfile'));
                case 'uninstall_confirm': return $text($field('data') === 'erase' ? 'tasks_d_module_uninstall_erase' : 'tasks_d_module_uninstall', $module);
                case 'purge': return $text('tasks_d_module_purge', $module);
                case 'rollback': return $text('tasks_d_module_rollback', $module);
                case 'enable': return $text('tasks_d_module_enable', $module);
                case 'disable': return $text('tasks_d_module_disable', $module);
            }
        }
        if ($route === 'Admin-config-themes') {
            switch ($field('themes_action')) {
                case 'analyse': return $text('tasks_d_theme_upload', $fileName('theme_archive'));
                case 'install': return $text('tasks_d_theme_install');
                case 'restore': return $text('tasks_d_theme_restore');
                case 'delete': return $text('tasks_d_theme_delete', $field('theme_id'));
                case 'publish_version': return $text($field('activate') === '1' ? 'tasks_d_theme_publish_use' : 'tasks_d_theme_publish', $field('theme_name'), $field('summary'));
                case 'revert_previous': return $text('tasks_d_theme_previous', $field('theme_name'));
                case 'revert_origin': return $text('tasks_d_theme_origin', $field('theme_name'));
            }
        }
        if ($route === 'Admin-config-updates' && $field('install_core_update') !== '') {
            return $text('tasks_d_core_update', $field('core_target_version'));
        }

        // Geste générique : « <page> : <geste> ».
        $verb = '';
        foreach ($post as $name => $value) {
            if (is_string($name) && str_ends_with($name, '_action') && is_scalar($value) && (string) $value !== '') {
                $value = (string) $value;
                $verb = $translator->text('tasks_verb_' . $value, $translator->text('tasks_verb_other'));
                break;
            }
        }
        if ($verb === '') {
            $verb = $translator->text('tasks_verb_save');
        }
        $page = $pageLabel !== '' ? $pageLabel : $route;
        return $text('tasks_d_generic', $page, $verb);
    }
}
