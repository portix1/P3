<?php
declare(strict_types=1);

namespace PortixModule\Newsletter;

use PDO;

/** Contenus publiés du site que l'on peut glisser dans une lettre. */
final class NewsletterContents
{
    /** @param array<string, bool> $enabled préfixes des fonctions actives */
    public function __construct(private readonly PDO $pdo, private readonly array $enabled)
    {
    }

    /** @return array<string, array{type:string,title:string,url:string,summary:string,image:string}> */
    public function all(): array
    {
        $queries = [
            'articles' => ['article', "SELECT id, title, slug, summary, featured_image AS image FROM articles WHERE status = 'published'
                AND COALESCE(kind, 'article') <> 'page' AND (published_at IS NULL OR published_at = '' OR datetime(published_at) <= datetime('now'))
                ORDER BY published_at DESC, id DESC LIMIT 20", ''],
            'news' => ['news', "SELECT id, title, slug, intro AS summary, featured_image AS image FROM news WHERE status = 'published'
                ORDER BY published_at DESC, id DESC LIMIT 20", ''],
            'agenda' => ['event', "SELECT id, title, slug, summary, image FROM agenda_events WHERE status = 'published' AND deleted_at IS NULL
                AND (period_end IS NULL OR period_end >= date('now')) ORDER BY period_start, id LIMIT 20", 'agenda-'],
        ];
        $contents = [];
        foreach ($queries as $module => [$type, $sql, $prefix]) {
            if (empty($this->enabled[$module])) {
                continue;
            }
            try {
                foreach ($this->pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC) as $row) {
                    $contents[$type . '-' . $row['id']] = [
                        'type' => $type, 'title' => (string) $row['title'], 'url' => $prefix . rawurlencode((string) $row['slug']) . '.html',
                        'summary' => trim(strip_tags((string) $row['summary'])), 'image' => ltrim((string) $row['image'], '/'),
                    ];
                }
            } catch (\PDOException $error) {
                error_log('P3 newsletter contenus ' . $module . ': ' . $error->getMessage());
            }
        }
        return $contents;
    }

    /** @param array{title:string,url:string,summary:string,image:string} $content */
    public static function block(array $content, string $readMore): string
    {
        $e = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $image = preg_match('~^var/uploads/images/[A-Za-z0-9_.-]+$~', $content['image']) === 1
            ? '<p><img src="' . $e($content['image']) . '" alt="' . $e($content['title']) . '"></p>' : '';
        return '<h2>' . $e($content['title']) . '</h2>' . $image
            . ($content['summary'] !== '' ? '<p>' . $e($content['summary']) . '</p>' : '')
            . '<p><a href="' . $e($content['url']) . '">' . $e($readMore) . '</a></p>';
    }
}
