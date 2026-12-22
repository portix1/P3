<?php
declare(strict_types=1);

namespace Portix\Content;

use PDO;
use Portix\Seo\PublishedContentEvents;
use Throwable;

/**
 * 1.5.9 : publication programmée. Un contenu programmé reste un brouillon qui porte une date
 * (publish_at, UTC) ; il paraît à la première requête qui suit cette heure. Quand rien n'est dû,
 * cela ne coûte qu'une lecture indexée par type de contenu.
 */
final class ScheduledPublication
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @param bool $articles les articles sont actifs (un module désactivé ne publie rien)
     * @return int nombre de contenus parus
     */
    public function run(bool $articles, bool $news, ?string $now = null): int
    {
        $now ??= gmdate('Y-m-d H:i:s');
        $published = 0;
        foreach (['articles' => $articles, 'news' => $news] as $table => $active) {
            if (!$active) {
                continue;
            }
            try {
                $published += $this->publishDue($table, $now);
            } catch (Throwable $error) {
                // Base verrouillée ou schéma pas encore à jour : la requête suivante reprendra.
                error_log('ScheduledPublication (' . $table . ') : ' . $error->getMessage());
            }
        }
        return $published;
    }

    private function publishDue(string $table, string $now): int
    {
        $due = $this->pdo->prepare(
            "SELECT id, slug FROM {$table} WHERE publish_at IS NOT NULL AND publish_at <= :now AND status = 'draft' ORDER BY publish_at, id"
        );
        $due->execute(['now' => $now]);
        $rows = $due->fetchAll(PDO::FETCH_ASSOC);
        if ($rows === []) {
            return 0;
        }
        // La condition est reprise dans l'UPDATE : deux requêtes simultanées ne publient pas deux fois.
        $publish = $this->pdo->prepare(
            "UPDATE {$table} SET status = 'published', published_at = publish_at, updated_at = :updated, publish_at = NULL "
            . "WHERE id = :id AND status = 'draft' AND publish_at IS NOT NULL AND publish_at <= :now"
        );
        $count = 0;
        foreach ($rows as $row) {
            $publish->execute(['updated' => $now, 'id' => (int) $row['id'], 'now' => $now]);
            if ($publish->rowCount() === 1) {
                $count++;
                PublishedContentEvents::announce($row['slug'] . '.html');
            }
        }
        return $count;
    }
}
