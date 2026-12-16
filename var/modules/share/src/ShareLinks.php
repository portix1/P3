<?php
declare(strict_types=1);

namespace PortixModule\Share;

/**
 * Construction des liens de partage.
 *
 * Seuls des liens documentés par les plateformes sont utilisés, sans clé d'API ni script
 * externe. Le lien partagé est l'URL canonique publique de la page, marquée (1.1.0) par
 * utm_source=<moyen>&utm_medium=social&utm_campaign=partage pour que les Statistiques
 * reconnaissent la visite qui en revient, même quand l'application ne transmet pas d'origine.
 * La balise canonique de la page reste sans paramètre, et les Statistiques comptent la visite
 * sur l'adresse canonique : le marquage ne crée pas de page distincte.
 */
final class ShareLinks
{
    /** Moyens qui s'ouvrent par un lien ordinaire (donc sans JavaScript). */
    public const LINK_NETWORKS = ['facebook', 'linkedin', 'x', 'bluesky', 'whatsapp', 'telegram', 'email'];

    /** Moyens qui exigent JavaScript ; ils restent masqués sans lui. */
    public const SCRIPT_NETWORKS = ['mastodon', 'copy', 'native'];

    /** Campagne commune à tous les boutons de partage. */
    public const UTM_CAMPAIGN = 'partage';

    /** utm_source de chaque moyen ; les autres prennent leur propre nom. */
    private const UTM_SOURCES = ['copy' => 'lien-copie', 'native' => 'partage-natif'];

    /** Valeurs utm du moyen : source, support (email pour le courriel, social sinon), campagne. */
    public static function utm(string $network): array
    {
        return [
            'utm_source' => self::UTM_SOURCES[$network] ?? $network,
            'utm_medium' => $network === 'email' ? 'email' : 'social',
            'utm_campaign' => self::UTM_CAMPAIGN,
        ];
    }

    /**
     * Adresse partagée par un moyen : l'adresse canonique suivie des paramètres utm,
     * ajoutés après d'éventuels paramètres existants et avant le fragment.
     */
    public static function taggedUrl(string $network, string $url): string
    {
        $fragment = '';
        $hash = strpos($url, '#');
        if ($hash !== false) {
            $fragment = substr($url, $hash);
            $url = substr($url, 0, $hash);
        }
        $query = http_build_query(self::utm($network), '', '&', PHP_QUERY_RFC3986);
        return $url . (str_contains($url, '?') ? '&' : '?') . $query . $fragment;
    }

    /** Une URL partageable est absolue, en http(s), sans espace ni caractère de contrôle. */
    public static function isShareableUrl(string $url): bool
    {
        return strlen($url) <= 2048 && preg_match('~^https?://[^\s<>"\'\\\\\x00-\x1F\x7F]+$~i', $url) === 1;
    }

    /**
     * @return string|null l'adresse du lien, ou null pour un moyen sans lien (JavaScript) ou inconnu
     */
    public static function href(string $network, string $url, string $title): ?string
    {
        if (!self::isShareableUrl($url)) {
            return null;
        }
        $title = trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $title) ?? '');
        $url = self::taggedUrl($network, $url);
        $u = rawurlencode($url);
        $t = rawurlencode($title);
        $combined = rawurlencode($title === '' ? $url : $title . "\n" . $url);

        return match ($network) {
            'facebook' => 'https://www.facebook.com/sharer/sharer.php?u=' . $u,
            'linkedin' => 'https://www.linkedin.com/sharing/share-offsite/?url=' . $u,
            'x' => 'https://x.com/intent/tweet?text=' . $t . '&url=' . $u,
            'bluesky' => 'https://bsky.app/intent/compose?text=' . $combined,
            'whatsapp' => 'https://wa.me/?text=' . $combined,
            'telegram' => 'https://t.me/share/url?url=' . $u . '&text=' . $t,
            'email' => 'mailto:?subject=' . $t . '&body=' . rawurlencode($title === '' ? $url : $title . "\r\n\r\n" . $url),
            default => null,
        };
    }
}
