<?php
declare(strict_types=1);

namespace PortixModule\Galerie;

use PDO;
use Portix\Module\SearchSource;
use Portix\Support\Translator;

/** Albums dans la recherche du site : titre, présentation et légendes ; un résultat par album. */
final class GalerieSearchSource implements SearchSource
{
    public function __construct(private readonly PDO $pdo, private readonly GalerieRepository $albums, private readonly Translator $translator)
    {
    }

    public function label(): string
    {
        return $this->translator->text('galerie_albums');
    }

    public function kindLabel(): string
    {
        return $this->translator->text('galerie_album');
    }

    public function state(): array
    {
        $row = $this->pdo->query("SELECT COUNT(*) AS n, COALESCE(MAX(a.updated_at), '') AS a, "
            . "(SELECT COALESCE(MAX(updated_at), '') || COUNT(deleted_at) FROM galerie_images) AS i "
            . "FROM galerie_albums a WHERE a.status = 'published' AND a.deleted_at IS NULL")->fetch(PDO::FETCH_ASSOC);
        return ['count' => (int) $row['n'], 'stamp' => $row['a'] . '|' . $row['i']];
    }

    public function documents(): array
    {
        $documents = [];
        foreach ($this->albums->published(false) as $album) {
            $body = [(string) $album['intro']];
            foreach ($this->albums->items($album) as $item) {
                if ($album['captions'] !== 'none') {
                    $body[] = $item['title'] . ' ' . $item['text'];
                }
            }
            $documents[] = [
                'id' => (string) $album['id'],
                'title' => (string) $album['title'],
                'summary' => mb_substr((string) $album['intro'], 0, 200),
                'category' => '',
                'body' => htmlspecialchars(trim(implode("\n", $body)), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                'url' => 'galerie-' . $album['slug'] . '.html',
            ];
        }
        return $documents;
    }

    public function arrange(array $ids): array
    {
        return $ids;
    }
}
