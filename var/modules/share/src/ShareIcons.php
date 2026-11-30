<?php
declare(strict_types=1);

namespace PortixModule\Share;

use Portix\View\Html;

/**
 * Icônes du module.
 *
 * Les logos officiels des plateformes sont des marques : ils ne sont pas embarqués. Les
 * réseaux sont représentés par un pastille typographique (lettre ou sigle) ; le nom complet
 * reste toujours présent dans le texte accessible du bouton. Les icônes génériques (lien,
 * courriel, partage) sont des tracés SVG simples, locaux, au style Lucide (licence ISC).
 */
final class ShareIcons
{
    private const BADGES = [
        'facebook' => 'f',
        'linkedin' => 'in',
        'x' => 'X',
        'bluesky' => 'B',
        'mastodon' => 'M',
        'whatsapp' => 'W',
        'telegram' => 'T',
    ];

    private const PATHS = [
        'email' => '<rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-10 6L2 7"/>',
        'copy' => '<path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/>',
        'native' => '<circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><path d="M8.59 13.51l6.83 3.98M15.41 6.51l-6.82 3.98"/>',
        'menu' => '<circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><path d="M8.59 13.51l6.83 3.98M15.41 6.51l-6.82 3.98"/>',
    ];

    public static function html(string $key): Html
    {
        if (isset(self::BADGES[$key])) {
            return Html::trusted(
                '<span class="p3-share-icon p3-share-icon-badge" aria-hidden="true">' . self::BADGES[$key] . '</span>'
            );
        }
        $paths = self::PATHS[$key] ?? self::PATHS['native'];
        return Html::trusted(
            '<span class="p3-share-icon" aria-hidden="true"><svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" '
            . 'viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" '
            . 'stroke-linejoin="round" focusable="false">' . $paths . '</svg></span>'
        );
    }
}
