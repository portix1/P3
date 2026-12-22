<?php
declare(strict_types=1);

namespace Portix\View;

use Portix\Support\Translator;

/**
 * Agrandissement des images des articles et des actualités, pour tous les thèmes.
 * Ajouté à l'affichage seulement : ni le contenu enregistré ni les thèmes ne sont modifiés.
 */
final class ImageZoom
{
    private const LABELS = [
        'title' => 'image_zoom_title',
        'enlarge' => 'image_zoom_enlarge',
        'close' => 'image_zoom_close',
        'open' => 'image_zoom_open',
        'actual' => 'image_zoom_actual',
        'fit' => 'image_zoom_fit',
    ];

    /**
     * Le script est aussi ajouté quand le réglage est désactivé (data-enabled="0") : il retire alors
     * la popup que les anciens thèmes Six Cordes installés attachent à chaque image.
     */
    public static function inject(string $html, bool $enabled, Translator $translator, string $version): string
    {
        $end = strripos($html, '</body>');
        if ($end === false
            || preg_match('~class="(?:news-body|news-intro) news-rich-text"~', $html) !== 1
            || stripos($html, '<img') === false) {
            return $html;
        }
        $query = '?v=' . rawurlencode($version);
        $attributes = ' data-enabled="' . ($enabled ? '1' : '0') . '"';
        foreach (self::LABELS as $name => $key) {
            $attributes .= ' data-' . $name . '="' . htmlspecialchars($translator->text($key), ENT_QUOTES | ENT_HTML5, 'UTF-8') . '"';
        }
        $tags = ($enabled ? '<link rel="stylesheet" href="var/editor/image-zoom.css' . $query . '">' . "\n" : '')
            . '<script src="var/editor/image-zoom.js' . $query . '" defer' . $attributes . '></script>' . "\n";

        return substr($html, 0, $end) . $tags . substr($html, $end);
    }
}
