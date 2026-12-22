<?php
declare(strict_types=1);

namespace Portix\Support;

/**
 * Message de confirmation affiché une seule fois, en haut de la page suivante de
 * l'administration (« Article enregistré. »). Il est gardé dans la session puis
 * consommé par l'écran d'administration qui s'ouvre après la redirection.
 * Depuis la 1.5.9, il peut porter une action (« Annuler »), envoyée en POST.
 */
final class Flash
{
    private const KEY = 'p3_admin_flash';
    private const ACTION_KEY = 'p3_admin_flash_action';

    /** @param array{url:string,fields:array<string,string>,label:string}|null $action */
    public static function set(string $message, ?array $action = null): void
    {
        $message = trim($message);
        if ($message === '' || session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }
        $_SESSION[self::KEY] = mb_substr($message, 0, 300);
        unset($_SESSION[self::ACTION_KEY]);
        if ($action !== null) {
            $_SESSION[self::ACTION_KEY] = $action;
        }
    }

    /**
     * « Annuler » après une mise à la corbeille.
     *
     * @param string $back liste d'origine : articles, news, categories ou series
     * @return array{url:string,fields:array<string,string>,label:string}
     */
    public static function undo(int $trashId, string $back, string $label): array
    {
        return [
            'url' => 'Admin-trash.html',
            'fields' => ['trash_action' => 'restore', 'id' => (string) $trashId, 'back' => $back],
            'label' => $label,
        ];
    }

    /** Lit puis efface le message en attente ; chaîne vide s'il n'y en a pas. */
    public static function pull(): string
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return '';
        }
        $message = $_SESSION[self::KEY] ?? '';
        unset($_SESSION[self::KEY]);
        return is_string($message) ? $message : '';
    }

    /** @return array{url:string,fields:array<string,string>,label:string}|null action du message, effacée aussi */
    public static function pullAction(): ?array
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return null;
        }
        $action = $_SESSION[self::ACTION_KEY] ?? null;
        unset($_SESSION[self::ACTION_KEY]);
        return is_array($action) && is_string($action['url'] ?? null) && is_array($action['fields'] ?? null)
            && is_string($action['label'] ?? null) ? $action : null;
    }
}
