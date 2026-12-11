<?php
declare(strict_types=1);

namespace Portix\Installation;

use JsonException;
use PDO;

/**
 * Met à jour les guides intégrés (articles « Mode d'emploi » et actualités du
 * contenu initial) sur les sites existants.
 *
 * Un guide n'est remplacé que si son titre et son texte sont encore identiques à
 * ceux d'une version publiée de P3 (src/Installation/default-content-history.json) :
 * un guide modifié par le site, ou supprimé, n'est jamais touché.
 */
final class DefaultContentRefresher
{
    private readonly string $contentFile;
    private readonly string $historyFile;

    public function __construct(?string $contentFile = null, ?string $historyFile = null)
    {
        $this->contentFile = $contentFile ?? __DIR__ . '/default-content.json';
        $this->historyFile = $historyFile ?? __DIR__ . '/default-content-history.json';
    }

    /**
     * Ne lève jamais d'exception : un guide non mis à jour ne doit pas empêcher la migration du site.
     * @return int nombre de guides mis à jour
     */
    public function refresh(PDO $pdo, string $now): int
    {
        try {
            return $this->refreshGuides($pdo, $now);
        } catch (\Throwable) {
            return 0;
        }
    }

    private function refreshGuides(PDO $pdo, string $now): int
    {
        $content = $this->json($this->contentFile);
        $history = $this->json($this->historyFile);
        if ($content === null || $history === null) {
            return 0;
        }

        $updated = 0;
        if ($this->hasColumns($pdo, 'articles', ['slug', 'title', 'body', 'updated_at'])) {
            $hasContentDate = $this->columnExists($pdo, 'articles', 'content_updated_at');
            $find = $pdo->prepare('SELECT id, title, body FROM articles WHERE slug = :slug');
            $update = $pdo->prepare(
                'UPDATE articles SET title = :title, body = :body, updated_at = :now'
                . ($hasContentDate ? ', content_updated_at = :now' : '')
                . ' WHERE id = :id'
            );
            foreach ((array) ($content['articles'] ?? []) as $item) {
                $slug = trim((string) ($item['slug'] ?? ''));
                $known = (array) ($history['articles'][$slug] ?? []);
                $find->execute(['slug' => $slug]);
                $row = $find->fetch(PDO::FETCH_ASSOC);
                if ($slug === '' || $row === false) {
                    continue;
                }
                $current = self::fingerprint([(string) $row['title'], (string) $row['body']]);
                $target = self::fingerprint([(string) ($item['title'] ?? ''), (string) ($item['body'] ?? '')]);
                if ($current === $target || !in_array($current, $known, true)) {
                    continue;
                }
                $update->execute([
                    'title' => trim((string) ($item['title'] ?? '')),
                    'body' => (string) ($item['body'] ?? ''),
                    'now' => $now,
                    'id' => (int) $row['id'],
                ]);
                $updated++;
            }
        }

        if ($this->hasColumns($pdo, 'news', ['slug', 'title', 'intro', 'body', 'updated_at'])) {
            $find = $pdo->prepare('SELECT id, title, intro, body FROM news WHERE slug = :slug');
            $update = $pdo->prepare('UPDATE news SET title = :title, intro = :intro, body = :body, updated_at = :now WHERE id = :id');
            foreach ((array) ($content['news'] ?? []) as $item) {
                $slug = trim((string) ($item['slug'] ?? ''));
                $known = (array) ($history['news'][$slug] ?? []);
                $find->execute(['slug' => $slug]);
                $row = $find->fetch(PDO::FETCH_ASSOC);
                if ($slug === '' || $row === false) {
                    continue;
                }
                $current = self::fingerprint([(string) $row['title'], (string) $row['intro'], (string) $row['body']]);
                $target = self::fingerprint([(string) ($item['title'] ?? ''), (string) ($item['intro'] ?? ''), (string) ($item['body'] ?? '')]);
                if ($current === $target || !in_array($current, $known, true)) {
                    continue;
                }
                $update->execute([
                    'title' => trim((string) ($item['title'] ?? '')),
                    'intro' => (string) ($item['intro'] ?? ''),
                    'body' => (string) ($item['body'] ?? ''),
                    'now' => $now,
                    'id' => (int) $row['id'],
                ]);
                $updated++;
            }
        }

        return $updated;
    }

    /** Même calcul que tools/build_default_content_history.py. @param list<string> $parts */
    public static function fingerprint(array $parts): string
    {
        return hash('sha256', implode("\0", array_map(
            static fn (string $part): string => trim(str_replace("\r\n", "\n", $part)),
            $parts
        )));
    }

    /** @return array<string,mixed>|null */
    private function json(string $file): ?array
    {
        $raw = @file_get_contents($file);
        if (!is_string($raw) || $raw === '') {
            return null;
        }
        try {
            $data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }
        return is_array($data) ? $data : null;
    }

    /** @param list<string> $columns */
    private function hasColumns(PDO $pdo, string $table, array $columns): bool
    {
        foreach ($columns as $column) {
            if (!$this->columnExists($pdo, $table, $column)) {
                return false;
            }
        }
        return true;
    }

    private function columnExists(PDO $pdo, string $table, string $column): bool
    {
        foreach ($pdo->query('PRAGMA table_info(' . $table . ')')->fetchAll(PDO::FETCH_ASSOC) as $info) {
            if (($info['name'] ?? '') === $column) {
                return true;
            }
        }
        return false;
    }
}
