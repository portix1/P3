<?php
declare(strict_types=1);

namespace Portix\Theme;

use PDO;
use RuntimeException;

/**
 * Versions personnelles d'un thème (table theme_versions, migration 26) : un brouillon, une version
 * publiée et les précédentes. Seules les différences avec le thème d'origine sont enregistrées.
 */
final class ThemeVersionRepository
{
    private const KEPT = 10;

    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array{id:int,settings:array<string,string>,texts:array<string,string>,originals:array<string,mixed>,theme_version:string,updated_at:string,published_at:string,created_by:string}|null */
    public function draft(string $theme): ?array { return $this->first($theme, 'draft'); }

    public function published(string $theme): ?array { return $this->first($theme, 'published'); }

    public function find(string $theme, int $id): ?array
    {
        $statement = $this->pdo->prepare('SELECT * FROM theme_versions WHERE theme_id = ? AND id = ?');
        $statement->execute([$theme, $id]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->row($row) : null;
    }

    /** @return list<array<string,mixed>> versions remplacées, la plus récente d'abord */
    public function archived(string $theme): array
    {
        $statement = $this->pdo->prepare("SELECT * FROM theme_versions WHERE theme_id = ? AND state = 'archived' ORDER BY id DESC");
        $statement->execute([$theme]);
        return array_map($this->row(...), $statement->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * Enregistre le brouillon. $expected est la date connue de l'éditeur : si un autre administrateur a
     * enregistré entre-temps, rien n'est écrasé.
     */
    public function saveDraft(string $theme, array $settings, array $texts, array $originals, string $themeVersion, string $account, ?string $expected = null): string
    {
        $draft = $this->draft($theme);
        if ($expected !== null && ($draft['updated_at'] ?? '') !== $expected) {
            throw new RuntimeException('theme_editor_conflict');
        }
        // Microsecondes : deux enregistrements rapprochés restent distincts.
        $now = gmdate('Y-m-d H:i:s') . substr((string) microtime(), 1, 7);
        $data = [$this->json($settings), $this->json($texts), $this->json($originals), $themeVersion, $account, $now];
        if ($draft === null) {
            $this->pdo->prepare("INSERT INTO theme_versions (settings, texts, originals, theme_version, created_by, updated_at, theme_id, state, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, 'draft', ?)")->execute([...$data, $theme, $now]);
        } else {
            $this->pdo->prepare('UPDATE theme_versions SET settings = ?, texts = ?, originals = ?, theme_version = ?, created_by = ?, updated_at = ? WHERE id = ?')
                ->execute([...$data, $draft['id']]);
        }
        return $now;
    }

    public function discardDraft(string $theme): void
    {
        $this->pdo->prepare("DELETE FROM theme_versions WHERE theme_id = ? AND state = 'draft'")->execute([$theme]);
    }

    /** Publie ces différences : la version en ligne devient « précédente ». Sans différence, on revient au thème d'origine. */
    public function publish(string $theme, array $settings, array $texts, array $originals, string $themeVersion, string $account): void
    {
        $now = gmdate('Y-m-d H:i:s');
        $own = !$this->pdo->inTransaction();
        if ($own) { $this->pdo->beginTransaction(); }
        try {
            $this->pdo->prepare("UPDATE theme_versions SET state = 'archived' WHERE theme_id = ? AND state = 'published'")->execute([$theme]);
            if ($settings !== [] || $texts !== []) {
                $this->pdo->prepare("INSERT INTO theme_versions (theme_id, state, settings, texts, originals, theme_version, created_by, created_at, updated_at, published_at)
                    VALUES (?, 'published', ?, ?, ?, ?, ?, ?, ?, ?)")
                    ->execute([$theme, $this->json($settings), $this->json($texts), $this->json($originals), $themeVersion, $account, $now, $now, $now]);
            }
            $this->pdo->prepare("DELETE FROM theme_versions WHERE theme_id = :theme AND state = 'archived' AND id NOT IN
                (SELECT id FROM theme_versions WHERE theme_id = :theme AND state = 'archived' ORDER BY id DESC LIMIT " . self::KEPT . ')')
                ->execute(['theme' => $theme]);
            if ($own) { $this->pdo->commit(); }
        } catch (\Throwable $error) {
            if ($own) { $this->pdo->rollBack(); }
            throw $error;
        }
    }

    private function first(string $theme, string $state): ?array
    {
        $statement = $this->pdo->prepare('SELECT * FROM theme_versions WHERE theme_id = ? AND state = ? ORDER BY id DESC LIMIT 1');
        $statement->execute([$theme, $state]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->row($row) : null;
    }

    private function row(array $row): array
    {
        $decode = static function (mixed $json): array {
            $value = json_decode((string) $json, true, 8);
            return is_array($value) ? $value : [];
        };
        return [
            'id' => (int) $row['id'], 'settings' => $decode($row['settings']), 'texts' => $decode($row['texts']),
            'originals' => $decode($row['originals']), 'theme_version' => (string) $row['theme_version'],
            'updated_at' => (string) $row['updated_at'], 'published_at' => (string) ($row['published_at'] ?? ''),
            'created_by' => (string) $row['created_by'],
        ];
    }

    private function json(array $value): string
    {
        return json_encode((object) $value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }
}
