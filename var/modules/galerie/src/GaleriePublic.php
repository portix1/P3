<?php
declare(strict_types=1);

namespace PortixModule\Galerie;

use Portix\Support\HumanDate;
use Portix\Support\Translator;

/** Pages publiques : liste des albums, album, album affiché sous une page. Tout texte est échappé ici. */
final class GaleriePublic
{
    private const WIDTHS = ['small' => 200, 'medium' => 300, 'large' => 460];

    public function __construct(
        private readonly GalerieRepository $albums,
        private readonly GalerieFiles $files,
        private readonly Translator $translator
    ) {
    }

    private static function e(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private function t(string $key): string
    {
        return self::e($this->translator->text($key));
    }

    /** Images visibles : un fichier absent (retour en arrière) est caché au public. */
    public function visibleItems(array $album): array
    {
        return array_values(array_filter($this->albums->items($album), fn (array $item): bool => $this->files->exists((string) $item['file'])));
    }

    public function cover(array $album, ?array $items = null): ?array
    {
        $items ??= $this->visibleItems($album);
        foreach ($items as $item) {
            if ((int) $item['image_id'] === (int) $album['cover_id']) {
                return $item;
            }
        }
        return $items[0] ?? null;
    }

    public static function description(array $item, int $number, string $album, Translator $translator): string
    {
        $alt = trim((string) $item['alt']);
        if ($alt === '') {
            $alt = trim((string) $item['title'] . ' ' . (string) $item['text']);
        }
        return $alt !== '' ? mb_substr($alt, 0, 300) : sprintf($translator->text('galerie_image_of'), $number, $album);
    }

    public function listing(string $name, array $albums, int $page, int $pages): string
    {
        $html = '<div class="p3-gallery-page"><h1>' . self::e($name) . '</h1>';
        if ($albums === []) {
            return $html . '<p>' . $this->t('galerie_public_empty') . '</p></div>';
        }
        $html .= '<ul class="p3-albums">';
        foreach ($albums as $album) {
            $cover = $this->cover($album);
            $html .= '<li><a href="galerie-' . self::e($album['slug']) . '.html">'
                . ($cover === null ? '<span class="p3-albums-nocover" aria-hidden="true"></span>'
                    : '<img src="' . self::e(GalerieFiles::url((string) $cover['file'], 480)) . '" alt="" loading="lazy" style="object-position:'
                        . (int) $cover['focus_x'] . '% ' . (int) $cover['focus_y'] . '%">')
                . '<strong>' . self::e($album['title']) . '</strong></a>'
                . ($album['day'] ? '<span class="p3-albums-date">' . self::e(HumanDate::format((string) $album['day'], $this->translator)) . '</span>' : '') . '</li>';
        }
        $html .= '</ul>';
        if ($pages > 1) {
            $html .= '<nav class="p3-gallery-pagination" aria-label="' . $this->t('galerie_pages') . '">';
            for ($number = 1; $number <= $pages; $number++) {
                $html .= '<a href="' . ($number === 1 ? 'galerie.html' : 'galerie-page-' . $number . '.html') . '"'
                    . ($number === $page ? ' aria-current="page"' : '') . '>' . $number . '</a>';
            }
            $html .= '</nav>';
        }
        return $html . '</div>';
    }

    /** Les images d'un album ; sans JavaScript, un clic ouvre la grande image. */
    public function grid(array $album, array $items): string
    {
        $captions = (string) $album['captions'];
        $width = self::WIDTHS[(string) $album['size']] ?? 300;
        $html = '<ul class="p3-gallery is-' . self::e($album['crop']) . ' is-' . self::e($album['size']) . ' is-captions-' . self::e($captions) . '"'
            . ' data-close="' . $this->t('galerie_close') . '" data-prev="' . $this->t('galerie_previous') . '" data-next="' . $this->t('galerie_next')
            . '" data-count="' . $this->t('galerie_position') . '" data-label="' . self::e($album['title']) . '">';
        foreach ($items as $index => $item) {
            $file = (string) $item['file'];
            $title = $captions === 'none' ? '' : (string) $item['title'];
            $text = $captions === 'none' ? '' : (string) $item['text'];
            $largest = max(1, (int) $item['width'], (int) $item['height']);
            $srcset = [];
            foreach (GalerieFiles::SIZES as $size) {
                $real = (int) round((int) $item['width'] * min(1, $size / $largest));
                $srcset[$real] = self::e(GalerieFiles::url($file, $size)) . ' ' . $real . 'w';
            }
            $alt = self::description($item, $index + 1, (string) $album['title'], $this->translator);
            $html .= '<li><figure><a data-p3-gallery="a' . (int) $album['id'] . '" href="' . self::e(GalerieFiles::url($file, 2400)) . '" data-title="' . self::e($title)
                . '" data-text="' . self::e($text) . '"><img src="' . self::e(GalerieFiles::url($file, 480)) . '" srcset="' . implode(', ', $srcset)
                . '" sizes="(max-width: 600px) 92vw, ' . $width . 'px" alt="' . self::e($alt) . '" width="' . (int) $item['width'] . '" height="' . (int) $item['height'] . '"'
                . ($index < 4 ? '' : ' loading="lazy"') . ' style="object-position:' . (int) $item['focus_x'] . '% ' . (int) $item['focus_y'] . '%"></a>';
            if ($captions === 'below' && ($title !== '' || $text !== '')) {
                $html .= '<figcaption>' . ($title === '' ? '' : '<strong>' . self::e($title) . '</strong>') . ($text === '' ? '' : '<span>' . nl2br(self::e($text), false) . '</span>') . '</figcaption>';
            }
            $html .= '</figure></li>';
        }
        return $html . '</ul>';
    }

    public function album(array $album, array $items, string $name, bool $contact): string
    {
        $html = '<div class="p3-gallery-page"><p><a href="galerie.html">← ' . self::e($name) . '</a></p><h1>' . self::e($album['title']) . '</h1>';
        if ($album['day']) {
            $html .= '<p class="p3-albums-date">' . self::e(HumanDate::format((string) $album['day'], $this->translator)) . '</p>';
        }
        if ((string) $album['intro'] !== '') {
            $html .= '<p class="p3-gallery-intro">' . nl2br(self::e($album['intro']), false) . '</p>';
        }
        $html .= $this->grid($album, $items);
        if (!empty($album['people']) && $contact) {
            $query = http_build_query([
                'sujet' => sprintf($this->translator->text('galerie_removal_subject'), $album['title']),
                'message' => sprintf($this->translator->text('galerie_removal_message'), $album['title']),
            ], '', '&', PHP_QUERY_RFC3986);
            $html .= '<p class="p3-gallery-removal"><a href="contact.html?' . self::e($query) . '">' . $this->t('galerie_removal_link') . '</a></p>';
        }
        return $html . '</div>';
    }
}
