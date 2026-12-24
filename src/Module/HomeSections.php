<?php
declare(strict_types=1);

namespace Portix\Module;

use PDO;

/**
 * Charge les zones d'accueil déclarées par les modules activés (`<HomeSection>` du desc.xml).
 * Un module défaillant est journalisé et ignoré : il ne doit jamais casser l'accueil.
 */
final class HomeSections
{
    /**
     * @param list<array<string, mixed>> $modules lignes de la table modules (prefix, path, enabled)
     * @param array<string, string> $lang textes du moteur, complétés par ceux du module
     * @return array<string, HomeSection> préfixe => zone
     */
    public static function load(string $root, array $modules, PDO $pdo, string $language, array $lang = []): array
    {
        return ModuleContributions::load($root, $modules, $pdo, $language, $lang, 'home_section', HomeSection::class);
    }
}
