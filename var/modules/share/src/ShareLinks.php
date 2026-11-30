<?php
declare(strict_types=1);

namespace PortixModule\Share;

/**
 * Construction des liens de partage.
 *
 * Seuls des liens documentés par les plateformes sont utilisés, sans clé d'API ni script
 * externe. Le lien partagé est toujours l'URL canonique publique de la page, sans paramètre
 * de suivi ajouté.
 */
final class ShareLinks
{
    /** Moyens qui s'ouvrent par un lien ordinaire (donc sans JavaScript). */
    public const LINK_NETWORKS = ['facebook', 'linkedin', 'x', 'bluesky', 'whatsapp', 'telegram', 'email'];

    /** Moyens qui exigent JavaScript ; ils restent masqués sans lui. */
    public const SCRIPT_NETWORKS = ['mastodon', 'copy', 'native'];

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
