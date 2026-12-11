<?php
declare(strict_types=1);

namespace Portix\Support;

/**
 * Message de confirmation affiché une seule fois, en haut de la page suivante de
 * l'administration (« Article enregistré. »). Il est gardé dans la session puis
 * consommé par l'écran d'administration qui s'ouvre après la redirection.
 */
final class Flash
{
    private const KEY = 'p3_admin_flash';

    public static function set(string $message): void
    {
        $message = trim($message);
        if ($message === '' || session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }
        $_SESSION[self::KEY] = mb_substr($message, 0, 300);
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
}
