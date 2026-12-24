<?php
declare(strict_types=1);

namespace Portix\Module;

use PDO;

/** Charge les sources de recherche déclarées par les modules activés (`<SearchSource>` du desc.xml). */
final class SearchSources
{
    /**
     * @param list<array<string, mixed>> $modules
     * @param array<string, string> $lang
     * @return array<string, SearchSource> préfixe => source
     */
    public static function load(string $root, array $modules, PDO $pdo, string $language, array $lang = []): array
    {
        return ModuleContributions::load($root, $modules, $pdo, $language, $lang, 'search_source', SearchSource::class);
    }
}
