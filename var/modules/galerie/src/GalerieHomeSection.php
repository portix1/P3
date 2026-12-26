<?php
declare(strict_types=1);

namespace PortixModule\Galerie;

use Portix\Module\HomeSection;
use Portix\Support\HumanDate;
use Portix\Support\Translator;

/** Zone « Derniers albums » de l'accueil composé. */
final class GalerieHomeSection implements HomeSection
{
    public function __construct(
        private readonly GalerieRepository $albums,
        private readonly GaleriePublic $view,
        private readonly Translator $translator
    ) {
    }

    public function label(): string
    {
        return $this->translator->text('galerie_home_label');
    }

    public function help(): string
    {
        return $this->translator->text('galerie_home_help');
    }

    public function items(int $limit): array
    {
        $items = [];
        foreach ($this->albums->latest($limit) as $album) {
            $cover = $this->view->cover($album);
            $items[] = [
                'title' => (string) $album['title'],
                'url' => 'galerie-' . $album['slug'] . '.html',
                'summary' => mb_substr((string) $album['intro'], 0, 200),
                'image' => $cover === null ? '' : GalerieFiles::url((string) $cover['file'], 1200),
                'meta' => $album['day'] ? HumanDate::format((string) $album['day'], $this->translator) : '',
                'badge' => '',
            ];
        }
        return $items;
    }

    public function more(): ?array
    {
        return ['label' => $this->translator->text('galerie_home_more'), 'url' => 'galerie.html'];
    }
}
