<?php
declare(strict_types=1);

namespace PortixModule\Articles;

/** Modèles de pages (1.7.2) et passages « [À compléter : …] » encore à remplir. */
final class PageTemplates
{
    /** Adresses des pages dont le texte reste à la charge du responsable du site. */
    private const LEGAL_SLUGS = ['mentions-legales', 'vie-privee', 'legal-notice', 'privacy'];

    /** @return list<array{id:string,name:string,description:string,title:string,body:string}> */
    public static function all(string $language): array
    {
        $directory = dirname(__DIR__) . '/page-templates/';
        $file = $directory . ($language === 'en' ? 'en' : 'fr') . '.json';
        $data = json_decode((string) file_get_contents($file), true, 16, JSON_THROW_ON_ERROR);
        return array_map(static function (array $template): array {
            $template['body'] = \PortixHtmlSanitizer::clean((string) $template['body']);
            return $template;
        }, $data['templates']);
    }

    /** @return array{id:string,name:string,description:string,title:string,body:string}|null */
    public static function find(string $language, string $id): ?array
    {
        foreach (self::all($language) as $template) {
            if ($template['id'] === $id) { return $template; }
        }
        return null;
    }

    public static function isLegal(string $slug): bool
    {
        return in_array($slug, self::LEGAL_SLUGS, true);
    }

    /** @return list<string> les passages encore à compléter, dans l'ordre du texte */
    public static function placeholders(string $html): array
    {
        $text = html_entity_decode(strip_tags(str_replace('><', '> <', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        preg_match_all('/\[\s*(?:À compléter|To complete)\b[^\[\]]{0,300}\]/u', $text, $found);
        return array_map(static fn (string $value): string => trim((string) preg_replace('/\s+/u', ' ', $value)), $found[0]);
    }
}
