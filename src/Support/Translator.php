<?php
declare(strict_types=1);

namespace Portix\Support;

use Throwable;

final class Translator
{
    /** 1.7.0 : textes de P3 remplacés par la version du thème affiché (pages publiques seulement). */
    private static array $overrides = [];

    /** @param array<string, string> $texts */
    public static function override(array $texts): void { self::$overrides = $texts; }

    /**
     * 1.7.1 : une page qui refuse un envoi traduit l'erreur pour l'afficher. La file des tâches s'en sert
     * pour ne pas annoncer « Effectuée » quand la page a répondu normalement en montrant un refus.
     */
    private static bool $errorShown = false;

    public static function resetError(): void { self::$errorShown = false; }

    public static function errorShown(): bool { return self::$errorShown; }

    /** @param array<string, mixed> $messages */
    public function __construct(private readonly array $messages)
    {
    }

    public function text(string $key, ?string $fallback = null): string
    {
        $message = self::$overrides[$key] ?? $this->messages[$key] ?? null;
        return is_scalar($message) ? (string) $message : ($fallback ?? $key);
    }

    public function exception(Throwable $error): string
    {
        self::$errorShown = true;
        $message = $error->getMessage();
        if (str_starts_with($message, 'confirmation_wait:')) {
            return $this->text('login_wait_prefix') . (int) substr($message, 18) . $this->text('login_wait_suffix');
        }
        if (str_starts_with($message, 'modules_address_taken:')) {
            return sprintf($this->text('modules_address_taken'), substr($message, 22));
        }
        if (isset($this->messages[$message]) && is_scalar($this->messages[$message])) {
            return (string) $this->messages[$message];
        }

        $key = match ($message) {
            'Cette action exige une requête POST.' => 'security_post_required',
            'Jeton de formulaire invalide. Rechargez la page.' => 'security_invalid_csrf',
            'Accès refusé.' => 'security_access_denied',
            default => '',
        };
        return $key === '' ? $message : $this->text($key, $message);
    }
}
