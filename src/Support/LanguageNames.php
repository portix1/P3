<?php
declare(strict_types=1);

namespace Portix\Support;

/**
 * 1.5.4 : nom d'une langue dans sa propre langue (« Français », « English ») pour les listes du
 * back-office, à la place du code technique (« fr », « en »).
 */
final class LanguageNames
{
    private const NAMES = [
        'fr' => 'Français', 'en' => 'English', 'de' => 'Deutsch', 'es' => 'Español',
        'it' => 'Italiano', 'pt' => 'Português', 'nl' => 'Nederlands', 'ca' => 'Català',
    ];

    public static function label(string $code): string
    {
        return self::NAMES[strtolower($code)] ?? strtoupper($code);
    }
}
