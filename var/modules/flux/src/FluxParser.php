<?php
declare(strict_types=1);

namespace PortixModule\Flux;

use DOMDocument;
use DOMElement;
use DOMXPath;

/** Transforme un flux RSS ou Atom en textes bruts et en liens web. Aucun HTML reçu n'est gardé. */
final class FluxParser
{
    public const MAX_ITEMS = 20;
    private const SUMMARY = 240;
    /** RSS 0.9x et 2.0 n'ont pas d'espace de noms ; ceux-ci sont RSS 1.0, RSS 0.90 et Atom. */
    private const NAMESPACES = ['', 'http://purl.org/rss/1.0/', 'http://my.netscape.com/rdf/simple/0.9/', 'http://www.w3.org/2005/Atom', 'http://purl.org/atom/ns#'];

    /** @return array{title:string,site_url:string,items:list<array{key:string,title:string,url:string,summary:string,date:?string}>}|null null : ce n'est pas un flux */
    public static function parse(string $body, string $url): ?array
    {
        $body = ltrim($body, "\xEF\xBB\xBF \t\r\n");
        // Sans encodage annoncé, un texte qui n'est pas en UTF-8 est presque toujours en Windows-1252.
        if (str_starts_with($body, '<') && !mb_check_encoding($body, 'UTF-8') && preg_match('/^<\?xml[^>]*encoding=/i', $body) !== 1) {
            $body = mb_convert_encoding($body, 'UTF-8', 'Windows-1252');
        }
        $root = self::root($body);
        if ($root === null) {
            return null;
        }
        $channel = strtolower($root->localName) === 'feed' ? $root : (self::children($root, ['channel'])[0] ?? $root);
        $path = new DOMXPath($root->ownerDocument);
        $items = [];
        foreach ($path->query("//*[local-name()='item' or local-name()='entry']") ?: [] as $node) {
            if (!$node instanceof DOMElement || !in_array((string) $node->namespaceURI, self::NAMESPACES, true)) {
                continue;
            }
            $item = self::item($node, $url);
            if ($item !== null) {
                $items[$item['key']] ??= $item;
            }
            if (count($items) >= 100) {
                break;
            }
        }
        // La plupart des flux commencent par le plus récent ; certains font l'inverse. Sans date, l'ordre reçu est gardé.
        $items = array_values($items);
        usort($items, static fn (array $a, array $b): int => $a['date'] === null || $b['date'] === null ? 0 : $b['date'] <=> $a['date']);

        return [
            'title' => mb_substr(self::plain(self::text($channel, ['title'])), 0, 120),
            'site_url' => self::link($channel, $url),
            'items' => array_slice($items, 0, self::MAX_ITEMS),
        ];
    }

    /** @return list<string> adresses de flux annoncées par une page web, la plus probable d'abord */
    public static function discover(string $html, string $url): array
    {
        $document = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $loaded = $html !== '' && $document->loadHTML($html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if (!$loaded) {
            return [];
        }
        $declared = [];
        $comments = [];
        foreach ($document->getElementsByTagName('link') as $link) {
            if (!in_array('alternate', preg_split('/\s+/', strtolower($link->getAttribute('rel'))) ?: [], true)
                || preg_match('~^application/(rss|atom)\+xml~i', trim($link->getAttribute('type'))) !== 1 || trim($link->getAttribute('href')) === '') {
                continue;
            }
            $address = FluxClient::absolute($link->getAttribute('href'), $url);
            if (preg_match('/comment/i', $link->getAttribute('title') . ' ' . $address) === 1) {
                $comments[] = $address;
            } else {
                $declared[] = $address;
            }
        }
        $visible = [];
        foreach ($document->getElementsByTagName('a') as $link) {
            $href = trim($link->getAttribute('href'));
            if (preg_match('~(^|[/.=_-])(rss|atom|feed|backend)([/.&_-]|$)~i', $href) === 1 && preg_match('~^(mailto|javascript|tel):~i', $href) !== 1) {
                $visible[] = FluxClient::absolute($href, $url);
            }
        }
        return array_slice(array_values(array_unique([...$declared, ...array_slice($visible, 0, 2), ...$comments])), 0, 6);
    }

    /** Texte sans balise, sur une ligne. */
    public static function plain(string $html): string
    {
        $text = (string) preg_replace('~<(script|style|iframe|figcaption)\b.*?</\1\s*>~is', ' ', $html);
        $text = (string) preg_replace('~<(?=/?[a-z!])[^>]*>~i', ' ', $text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = mb_scrub($text, 'UTF-8');
        // Sans caractères de commande ni marques qui inversent le sens de lecture.
        $text = (string) preg_replace('/[\p{Cc}\x{200B}\x{200E}\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}\x{FEFF}]+/u', ' ', $text);
        $text = (string) preg_replace('/\s+/u', ' ', $text);
        return trim((string) preg_replace('/ (?=[.,)])/u', '', $text));
    }

    public static function shorten(string $text, int $limit = self::SUMMARY): string
    {
        if (mb_strlen($text) <= $limit) {
            return $text;
        }
        $cut = mb_substr($text, 0, $limit);
        $space = mb_strrpos($cut, ' ');
        return rtrim($space === false ? $cut : mb_substr($cut, 0, $space), ' ,;:.–-') . '…';
    }

    private static function root(string $body): ?DOMElement
    {
        if ($body === '' || $body[0] !== '<' && !str_starts_with($body, "\xFF\xFE") && !str_starts_with($body, "\xFE\xFF")) {
            return null;
        }
        $document = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        // Ni réseau, ni DTD, ni remplacement d'entités ; un flux légèrement mal formé reste lisible.
        $document->recover = true;
        $loaded = $document->loadXML($body, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NOCDATA);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $root = $loaded ? $document->documentElement : null;
        // Un flux n'a aucune raison de définir ses propres entités : c'est le ressort des attaques par XML.
        if ($root === null || ($document->doctype !== null && $document->doctype->entities->length > 0)) {
            return null;
        }
        return in_array(strtolower((string) $root->localName), ['rss', 'feed', 'rdf'], true) ? $root : null;
    }

    private static function item(DOMElement $node, string $url): ?array
    {
        $link = self::link($node, $url);
        $identifier = trim(self::text($node, ['guid', 'id']));
        if ($link === '' && preg_match('~^https?://~i', $identifier) === 1) {
            $link = self::webAddress($identifier, $url);
        }
        $summary = self::plain(self::text($node, ['description', 'summary']));
        if ($summary === '') {
            $summary = self::plain(self::text($node, ['content', 'encoded'], true));
        }
        // Fins de texte ajoutées par WordPress.
        $summary = (string) preg_replace('/\s*(L[’\']article .{1,300} est apparu en premier sur .{1,200}|The post .{1,300} (?:first appeared|appeared first) on .{1,200})$/u', '', $summary);
        $summary = (string) preg_replace('/\s*(\[(…|\.\.\.)\]|…|\.\.\.)$/u', '…', $summary);
        $title = self::plain(self::text($node, ['title']));
        if ($title === '') {
            $title = self::shorten($summary, 90);
            $summary = '';
        }
        if ($link === '' || $title === '') {
            return null;
        }
        return [
            'key' => hash('sha256', $identifier !== '' ? $identifier : $link),
            'title' => self::shorten($title, 200),
            'url' => $link,
            'summary' => $summary === $title ? '' : self::shorten($summary),
            'date' => self::date(self::text($node, ['pubDate', 'published', 'issued', 'date', 'updated', 'modified'], true)),
        ];
    }

    /** @return list<DOMElement> enfants directs portant un de ces noms, dans l'ordre des noms demandés */
    private static function children(DOMElement $parent, array $names, bool $anyNamespace = false): array
    {
        $found = [];
        foreach ($names as $name) {
            foreach ($parent->childNodes as $child) {
                if ($child instanceof DOMElement && strcasecmp((string) $child->localName, $name) === 0
                    && ($anyNamespace || in_array((string) $child->namespaceURI, self::NAMESPACES, true))) {
                    $found[] = $child;
                }
            }
        }
        return $found;
    }

    private static function text(DOMElement $parent, array $names, bool $anyNamespace = false): string
    {
        foreach (self::children($parent, $names, $anyNamespace) as $child) {
            // Atom en « xhtml » : les balises sont de vrais éléments, le texte suffit.
            if (trim($child->textContent) !== '') {
                return $child->textContent;
            }
        }
        return '';
    }

    private static function link(DOMElement $parent, string $url): string
    {
        foreach (self::children($parent, ['link']) as $child) {
            $address = $child->hasAttribute('href')
                ? (in_array(strtolower($child->getAttribute('rel')), ['', 'alternate'], true) ? $child->getAttribute('href') : '')
                : $child->textContent;
            $address = self::webAddress($address, $url);
            if ($address !== '') {
                return $address;
            }
        }
        return '';
    }

    /** Un lien web, ou rien : « javascript: » et les autres formes n'arrivent jamais dans une page. */
    private static function webAddress(string $address, string $url): string
    {
        // Certains flux codent « & » deux fois.
        $address = str_replace('&amp;', '&', trim($address));
        if ($address === '') {
            return '';
        }
        $address = FluxClient::absolute($address, $url);
        return strlen($address) <= 1000 && preg_match('~^https?://[^\s/@\\\\"<>]+(?:[/?#][^\s"<>\x00-\x1f]*)?$~iD', $address) === 1 ? $address : '';
    }

    /** Date UTC, ou null si elle est absente ou illisible. Une date future est ramenée à maintenant. */
    private static function date(string $value): ?string
    {
        $value = trim($value);
        if (preg_match('/\d{4}|\d{1,2} \w{3} \d{2}/', $value) !== 1 || strlen($value) > 60) {
            return null;
        }
        try {
            $time = (new \DateTimeImmutable($value, new \DateTimeZone('UTC')))->getTimestamp();
        } catch (\Throwable) {
            return null;
        }
        return $time < 0 ? null : gmdate('Y-m-d H:i:s', min($time, time()));
    }
}
