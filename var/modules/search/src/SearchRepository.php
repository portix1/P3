<?php
declare(strict_types=1);

namespace PortixModule\Search;

use PDO;
use PDOException;

final class SearchRepository
{
    private ?PDO $indexPdo = null;
    private ?bool $fts5Available = null;
    private ?string $indexFailure = null;
    private string $suggestedQuery = "";

    /** Mots inconnus qu'une même recherche peut faire comparer à tout le vocabulaire. */
    private const MAX_CORRECTED_WORDS = 4;

    /**
     * @param (callable(): bool)|null $approximateGate Appelée juste avant une correction approchante :
     *        renvoie false pour la refuser (limite de fréquence). Les résultats exacts ne passent jamais par là.
     */
    public function __construct(
        private readonly PDO $sourcePdo,
        private readonly string $indexFile,
        private $approximateGate = null,
        /** @var array<string, \Portix\Module\SearchSource> préfixe => contenus d'un module (P3 1.6.5) */
        private array $sources = []
    ) {
    }

    public function fts5Available(): bool
    {
        if ($this->fts5Available !== null) {
            return $this->fts5Available;
        }

        try {
            $pdo = $this->indexConnection();
            $pdo->exec('CREATE VIRTUAL TABLE IF NOT EXISTS search_fts USING fts5('
                . 'title, summary, category, body, '
                . 'kind UNINDEXED, source_id UNINDEXED, slug UNINDEXED, url UNINDEXED, '
                . "tokenize='unicode61 remove_diacritics 2'"
                . ')');
            $this->fts5Available = true;
        } catch (PDOException $error) {
            if (stripos($error->getMessage(), 'no such module: fts5') === false) {
                throw $error;
            }
            $this->fts5Available = false;
        }

        return $this->fts5Available;
    }

    /**
     * Synchronise l'index seulement lorsque les contenus publiés ont changé.
     *
     * @return array{mode:string,indexed:int,articles:int,news:int,reindexed:bool}
     */
    public function sync(bool $force = false): array
    {
        $state = $this->sourceState();
        try {
            return $this->syncIndex($state, $force);
        } catch (PDOException $error) {
            $this->indexFailure = self::indexFailureReason($error);
            $this->indexPdo = null;
            if (in_array($this->indexFailure, ['corrupt', 'schema'], true)
                && ($recovered = $this->recoverIndex($state)) !== null) {
                return $recovered;
            }
            $this->disableIndex($error);
            return $this->syncIndex($state, false);
        }
    }

    private static function indexFailureReason(PDOException $error): string
    {
        if (str_starts_with($error->getMessage(), 'open_basedir prohibits opening ')) {
            return 'permissions';
        }
        // SQLite extended result codes retain the primary code in the low byte.
        return match (((int) ($error->errorInfo[1] ?? 0)) & 255) {
            3, 8, 14, 23 => 'permissions',
            5, 6 => 'locked',
            10, 13 => 'disk',
            11, 26 => 'corrupt',
            1, 17 => 'schema',
            default => throw $error,
        };
    }

    private function disableIndex(PDOException $error): void
    {
        $this->indexFailure = self::indexFailureReason($error);
        $this->indexPdo = null;
        $this->fts5Available = false;
        error_log('Search index unavailable: ' . $this->indexFailure . ' — ' . $error->getMessage());
    }

    private function recoverIndex(array $state): ?array
    {
        $lockPath = $this->indexFile . '.rebuild.lock';
        if (is_link($lockPath) || is_link($this->indexFile)) {
            return null;
        }
        $lock = @fopen($lockPath, 'c');
        if ($lock === false) {
            return null;
        }
        $temporary = null;
        try {
            if (!flock($lock, LOCK_EX | LOCK_NB)) {
                return null;
            }
            // A previous request may have repaired the index before we acquired the lock.
            $this->fts5Available = null;
            try {
                $result = $this->syncIndex($state, false);
                $this->indexFailure = null;
                return $result;
            } catch (PDOException $error) {
                $this->indexPdo = null;
                $code = ((int) ($error->errorInfo[1] ?? 0)) & 255;
                if (!in_array($code, [1, 11, 17, 26], true)) {
                    return null;
                }
            }
            foreach (['-journal', '-wal', '-shm'] as $suffix) {
                if (file_exists($this->indexFile . $suffix) || is_link($this->indexFile . $suffix)) {
                    return null;
                }
            }
            $directory = dirname($this->indexFile);
            $temporary = @tempnam($directory, 'search-rebuild-');
            if ($temporary === false || dirname($temporary) !== realpath($directory)) {
                return null;
            }
            $replacement = new self($this->sourcePdo, $temporary, null, $this->sources);
            $result = $replacement->syncIndex($state, true);
            unset($replacement);
            if ($result['mode'] !== 'fts5' || !@rename($temporary, $this->indexFile)) {
                return null;
            }
            $temporary = null;
            $this->fts5Available = null;
            $this->indexFailure = null;
            return $result;
        } catch (PDOException $error) {
            error_log('Search index rebuild: ' . $error->getMessage());
            return null;
        } finally {
            if (is_string($temporary)) {
                @unlink($temporary);
            }
            fclose($lock);
        }
    }

    public function indexFailure(): ?string
    {
        return $this->indexFailure;
    }

    private function syncIndex(array $state, bool $force): array
    {
        $articleCount = $state['articles'];
        $newsCount = $state['news'];

        if (!$this->fts5Available()) {
            return [
                'mode' => 'fallback',
                'indexed' => 0,
                'articles' => $articleCount,
                'news' => $newsCount,
                'reindexed' => false,
            ];
        }

        $fingerprint = $state['fingerprint'];
        $pdo = $this->indexConnection();
        $storedFingerprint = (string) ($this->metaValue('source_fingerprint') ?? '');
        $indexedCount = (int) $pdo->query('SELECT COUNT(*) FROM search_fts')->fetchColumn();

        if (!$force && $storedFingerprint === $fingerprint && $indexedCount === $articleCount + $newsCount + $state['extra']) {
            return [
                'mode' => 'fts5',
                'indexed' => $indexedCount,
                'articles' => $articleCount,
                'news' => $newsCount,
                'reindexed' => false,
            ];
        }

        $documents = $this->collectDocuments();
        $pdo->beginTransaction();
        try {
            $pdo->exec('DELETE FROM search_fts');
            $statement = $pdo->prepare(
                'INSERT INTO search_fts '
                . '(title, summary, category, body, kind, source_id, slug, url) '
                . 'VALUES (:title, :summary, :category, :body, :kind, :source_id, :slug, :url)'
            );
            foreach ($documents as $document) {
                $statement->execute($document);
            }
            $this->setMetaValue('source_fingerprint', $fingerprint);
            $this->setMetaValue('last_sync', date('c'));
            $pdo->commit();
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }

        return [
            'mode' => 'fts5',
            'indexed' => count($documents),
            'articles' => $articleCount,
            'news' => $newsCount,
            'reindexed' => true,
        ];
    }

    /**
     * @return list<array{kind:string,source_id:string,slug:string,url:string,title:string,summary:string,category:string,excerpt:string}>
     */
    public function search(string $query, string $kind = 'all', int $limit = 50): array
    {
        $this->suggestedQuery = '';
        $query = mb_substr(trim($query), 0, 120);
        $kind = $this->knownKind($kind);
        $results = $this->exactSearch($query, $kind, $limit);
        if ($results !== [] || $query === '') { return $results; }
        if ($this->approximateGate !== null && !($this->approximateGate)()) { return []; }
        $corrected = $this->correctedQuery($query, $kind);
        if ($corrected === '' || $corrected === $query) { return []; }
        $results = $this->exactSearch($corrected, $kind, $limit);
        if ($results !== []) { $this->suggestedQuery = $corrected; }
        return $results;
    }

    private function knownKind(string $kind): string
    {
        return $kind === 'article' || $kind === 'news' || isset($this->sources[$kind]) ? $kind : 'all';
    }

    /**
     * Chaque module ordonne ses propres résultats (l'agenda : à venir avant passés), aux places que la
     * pertinence leur avait données : les articles et les actualités ne bougent pas.
     *
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    private function arrange(array $rows): array
    {
        foreach ($this->sources as $prefix => $source) {
            $places = [];
            $byId = [];
            foreach ($rows as $place => $row) {
                if ($row['kind'] === $prefix) {
                    $places[] = $place;
                    $byId[(string) $row['source_id']] = $row;
                }
            }
            if (count($places) < 2) {
                continue;
            }
            try {
                $ordered = [];
                foreach ($source->arrange(array_map('strval', array_keys($byId))) as $id) {
                    if (isset($byId[$id])) {
                        $ordered[$id] = $byId[$id];
                    }
                }
                foreach (array_values($ordered + $byId) as $index => $row) {
                    $rows[$places[$index]] = $row;
                }
            } catch (\Throwable $error) {
                error_log('Search source ' . $prefix . ': ' . $error->getMessage());
            }
        }
        return $rows;
    }

    public function suggestedQuery(): string
    {
        return $this->suggestedQuery;
    }

    /** Limited typo recovery from words actually present in published content. */
    private function correctedQuery(string $query, string $kind): string
    {
        preg_match_all('/[\p{L}\p{N}]{2,}/u', mb_strtolower($query), $matches);
        $tokens = array_slice($matches[0] ?? [], 0, 12);
        if ($tokens === []) { return ''; }
        $vocabulary = [];
        foreach ($this->collectDocuments() as $document) {
            if ($kind !== 'all' && $document['kind'] !== $kind) { continue; }
            foreach (['title' => 10, 'summary' => 4, 'category' => 3, 'body' => 1] as $field => $weight) {
                preg_match_all('/[\p{L}\p{N}]{2,48}/u', mb_strtolower($document[$field]), $words);
                foreach (array_unique($words[0] ?? []) as $word) {
                    $key = self::foldWord($word);
                    if (!isset($vocabulary[$key])) { $vocabulary[$key] = ['word' => $word, 'score' => 0]; }
                    $vocabulary[$key]['score'] += $weight;
                }
            }
        }
        $corrected = [];
        $compared = 0;
        foreach ($tokens as $token) {
            $folded = self::foldWord($token);
            if (isset($vocabulary[$folded])) { $corrected[] = $vocabulary[$folded]['word']; continue; }
            $length = mb_strlen($folded);
            if ($length < 4 || $length > 48 || preg_match('/\p{N}/u', $token)) { $corrected[] = $token; continue; }
            // Au-delà de quelques mots inconnus, ce n'est plus une faute de frappe : on s'arrête
            // plutôt que de comparer chaque mot à tout le vocabulaire (coût mesuré : 12 fois une page).
            if (++$compared > self::MAX_CORRECTED_WORDS) { return ''; }
            // Keep existing prefix matching (e.g. "fend"), including in compatibility mode.
            $prefix = false;
            foreach ($vocabulary as $word => $entry) {
                if (str_starts_with((string) $word, $folded)) { $prefix = true; break; }
            }
            if ($prefix) { $corrected[] = $token; continue; }
            $maximum = $length >= 8 ? 2 : 1;
            $bestDistance = $maximum + 1; $bestScore = -1; $best = $token;
            foreach ($vocabulary as $word => $entry) {
                $word = (string) $word;
                if (abs(mb_strlen($word) - $length) > $maximum) { continue; }
                $distance = self::wordDistance($folded, $word);
                if ($distance <= $maximum && ($distance < $bestDistance
                    || ($distance === $bestDistance && $entry['score'] > $bestScore))) {
                    $best = $entry['word']; $bestDistance = $distance; $bestScore = $entry['score'];
                }
            }
            $corrected[] = $best;
        }
        return implode(' ', $corrected);
    }

    private static function foldWord(string $word): string
    {
        return strtr(mb_strtolower($word), [
            'à'=>'a','â'=>'a','ä'=>'a','á'=>'a','ã'=>'a','å'=>'a','æ'=>'ae',
            'é'=>'e','è'=>'e','ê'=>'e','ë'=>'e','î'=>'i','ï'=>'i','í'=>'i','ì'=>'i',
            'ô'=>'o','ö'=>'o','ó'=>'o','ò'=>'o','õ'=>'o','œ'=>'oe',
            'ù'=>'u','û'=>'u','ü'=>'u','ú'=>'u','ç'=>'c','ÿ'=>'y',
        ]);
    }

    /** Optimal-string-alignment distance: an adjacent transposition is one error. */
    private static function wordDistance(string $left, string $right): int
    {
        $a = preg_split('//u', $left, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $b = preg_split('//u', $right, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $previous = range(0, count($b)); $beforePrevious = [];
        foreach ($a as $i => $character) {
            $current = [$i + 1];
            foreach ($b as $j => $other) {
                $current[$j + 1] = min($previous[$j + 1] + 1, $current[$j] + 1, $previous[$j] + ($character === $other ? 0 : 1));
                if ($i > 0 && $j > 0 && $character === $b[$j - 1] && $a[$i - 1] === $other) {
                    $current[$j + 1] = min($current[$j + 1], $beforePrevious[$j - 1] + 1);
                }
            }
            $beforePrevious = $previous; $previous = $current;
        }
        return $previous[count($b)];
    }

    private function exactSearch(string $query, string $kind = 'all', int $limit = 50): array
    {
        $query = trim($query);
        if ($query === '') {
            return [];
        }

        $kind = $this->knownKind($kind);
        $limit = max(1, min(100, $limit));

        if ($this->sync()['mode'] === 'fallback') {
            return $this->fallbackSearch($query, $kind, $limit);
        }
        $match = $this->ftsQuery($query);
        if ($match === '') {
            return [];
        }

        $sql = 'SELECT kind, source_id, slug, url, title, summary, category, '
            . 'snippet(search_fts, 3, char(1), char(2), char(3), 30) AS excerpt, '
            . 'snippet(search_fts, 1, char(1), char(2), char(3), 30) AS summary_excerpt, '
            . 'bm25(search_fts, 10.0, 4.0, 3.0, 1.0) AS rank '
            . 'FROM search_fts WHERE search_fts MATCH :match ';
        if ($kind !== 'all') {
            $sql .= 'AND kind = :kind ';
        }
        $sql .= 'ORDER BY rank, title COLLATE NOCASE LIMIT :limit';

        try {
            $statement = $this->indexConnection()->prepare($sql);
            $statement->bindValue(':match', $match, PDO::PARAM_STR);
            if ($kind !== 'all') {
                $statement->bindValue(':kind', $kind, PDO::PARAM_STR);
            }
            // Avec un module, on lit plus large avant de couper : un événement à venir peu pertinent
            // ne doit pas être écarté au profit d'événements passés.
            $statement->bindValue(':limit', $this->sources === [] ? $limit : 500, PDO::PARAM_INT);
            $statement->execute();

            $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $error) {
            $this->disableIndex($error);
            return $this->fallbackSearch($query, $kind, $limit);
        }

        $results = [];
        foreach (array_slice($this->arrange($rows), 0, $limit) as $row) {
            $markedExcerpt = (string) ($row['excerpt'] ?? '');
            $markedFragment = $markedExcerpt;
            // L'introduction d'une actualité est affichée sur sa page ; le
            // résumé d'un article ne l'est pas nécessairement.
            if ($row['kind'] === 'news' && !str_contains($markedFragment, "\x01")) {
                $markedFragment = (string) ($row['summary_excerpt'] ?? '');
            }
            $excerpt = trim(str_replace(
                ["\x01", "\x02", "\x03"],
                ['', '', ' … '],
                $markedExcerpt
            ));
            if ($excerpt === '') {
                $excerpt = $this->excerpt(
                    (string) (($row['summary'] ?? '') !== '' ? $row['summary'] : '')
                );
            }
            $results[] = [
                'kind' => (string) $row['kind'],
                'source_id' => (string) $row['source_id'],
                'slug' => (string) $row['slug'],
                'url' => $this->textFragmentUrl(
                    (string) $row['url'],
                    $markedFragment,
                    (string) $row['title']
                ),
                'title' => (string) $row['title'],
                'summary' => (string) $row['summary'],
                'category' => (string) $row['category'],
                'excerpt' => $this->excerpt($excerpt),
            ];
        }

        return $results;
    }

    /** @return array{mode:string,indexed:int,articles:int,news:int,last_sync:string} */
    public function stats(): array
    {
        $state = $this->sourceState();

        if (!$this->fts5Available()) {
            return [
                'mode' => 'fallback',
                'indexed' => 0,
                'articles' => $state['articles'],
                'news' => $state['news'],
                'last_sync' => '',
            ];
        }

        return [
            'mode' => 'fts5',
            'indexed' => (int) $this->indexConnection()->query('SELECT COUNT(*) FROM search_fts')->fetchColumn(),
            'articles' => $state['articles'],
            'news' => $state['news'],
            'last_sync' => (string) ($this->metaValue('last_sync') ?? ''),
        ];
    }

    /** @return list<array<string,string>> */
    private function collectDocuments(): array
    {
        $documents = [];

        // Un module désactivé ou désinstallé ne contribue pas à la recherche.
        $articleStatement = !$this->sourceEnabled('articles') ? null : $this->sourcePdo->query(
            "SELECT a.id, a.title, a.slug, a.summary, a.body, COALESCE(c.name, '') AS category "
            . 'FROM articles a '
            . 'LEFT JOIN article_categories c ON c.id = a.category_id '
            . "WHERE a.status = 'published' "
            . 'ORDER BY a.id'
        );
        foreach ($articleStatement === null ? [] : $articleStatement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $slug = trim((string) $row['slug']);
            if ($slug === '') {
                continue;
            }
            $documents[] = [
                'title' => $this->normaliseText((string) $row['title']),
                'summary' => $this->normaliseText((string) $row['summary']),
                'category' => $this->normaliseText((string) $row['category']),
                'body' => $this->normaliseText((string) $row['body'], true),
                'kind' => 'article',
                'source_id' => (string) $row['id'],
                'slug' => $slug,
                'url' => $slug . '.html',
            ];
        }

        $newsStatement = !$this->sourceEnabled('news') ? null : $this->sourcePdo->query(
            "SELECT id, title, slug, intro, body FROM news "
            . "WHERE status = 'published' ORDER BY id"
        );
        foreach ($newsStatement === null ? [] : $newsStatement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $slug = trim((string) $row['slug']);
            if ($slug === '') {
                continue;
            }
            $documents[] = [
                'title' => $this->normaliseText((string) $row['title']),
                'summary' => $this->normaliseText((string) $row['intro'], true),
                'category' => '',
                'body' => $this->normaliseText((string) $row['body'], true),
                'kind' => 'news',
                'source_id' => (string) $row['id'],
                'slug' => $slug,
                'url' => $slug . '.html',
            ];
        }

        foreach ($this->sources as $prefix => $source) {
            try {
                foreach ($source->documents() as $row) {
                    $documents[] = [
                        'title' => $this->normaliseText(htmlspecialchars((string) $row['title'])),
                        'summary' => $this->normaliseText(htmlspecialchars((string) $row['summary'])),
                        'category' => $this->normaliseText(htmlspecialchars((string) $row['category'])),
                        'body' => $this->normaliseText((string) $row['body'], true),
                        'kind' => $prefix,
                        'source_id' => (string) $row['id'],
                        'slug' => (string) preg_replace('/\.html$/', '', (string) $row['url']),
                        'url' => (string) $row['url'],
                    ];
                }
            } catch (\Throwable $error) {
                error_log('Search source ' . $prefix . ': ' . $error->getMessage());
            }
        }

        return $documents;
    }

    /** Le module source est installé et activé (le préfixe porte le nom de sa table principale). */
    private function sourceEnabled(string $prefix): bool
    {
        try {
            $statement = $this->sourcePdo->prepare('SELECT enabled FROM modules WHERE prefix = :prefix');
            $statement->execute([':prefix' => $prefix]);
            return (int) $statement->fetchColumn() === 1;
        } catch (PDOException) {
            return false;
        }
    }

    /** @return array{fingerprint:string,articles:int,news:int,extra:int} */
    private function sourceState(): array
    {
        // Reconstruire aussi les index 1.0.1 pour conserver les frontières
        // entre blocs HTML utilisées par les liens vers le texte.
        $parts = ['text_format' => 'block-text-1'];
        $counts = [];
        foreach (['articles', 'news'] as $table) {
            $parts[$table . '_enabled'] = $this->sourceEnabled($table);
            if (!$parts[$table . '_enabled']) {
                $counts[$table] = 0;
                continue;
            }
            $statement = $this->sourcePdo->query(
                'SELECT COUNT(*) AS item_count, COALESCE(MAX(id), 0) AS max_id, '
                . "COALESCE(MAX(updated_at), '') AS max_updated, "
                . "COUNT(CASE WHEN trim(slug, char(9,10,11,13,32)) <> '' THEN 1 END) AS indexable_count "
                . 'FROM ' . $table . " WHERE status = 'published'"
            );
            $row = $statement->fetch(PDO::FETCH_ASSOC) ?: [];
            $counts[$table] = (int) ($row['indexable_count'] ?? 0);
            $parts[$table] = [
                'count' => (int) ($row['item_count'] ?? 0),
                'max_id' => (int) ($row['max_id'] ?? 0),
                'updated' => (string) ($row['max_updated'] ?? ''),
            ];
        }

        $counts['extra'] = 0;
        foreach ($this->sources as $prefix => $source) {
            try {
                $state = $source->state();
                $parts['source_' . $prefix] = $state;
                $counts['extra'] += (int) $state['count'];
            } catch (\Throwable $error) {
                error_log('Search source ' . $prefix . ': ' . $error->getMessage());
                unset($this->sources[$prefix]);
            }
        }

        return $counts + [
            'fingerprint' => hash('sha256', json_encode($parts, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: ''),
        ];
    }

    private function indexConnection(): PDO
    {
        if ($this->indexPdo instanceof PDO) {
            return $this->indexPdo;
        }

        $directory = dirname($this->indexFile);
        if (!is_dir($directory)) {
            @mkdir($directory, 0775, true);
        }

        $this->indexPdo = new PDO('sqlite:' . $this->indexFile, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $this->indexPdo->exec('PRAGMA busy_timeout = 3000');
        $this->indexPdo->exec(
            'CREATE TABLE IF NOT EXISTS search_meta ('
            . 'meta_key TEXT PRIMARY KEY, meta_value TEXT NOT NULL'
            . ')'
        );

        return $this->indexPdo;
    }

    private function metaValue(string $key): ?string
    {
        $statement = $this->indexConnection()->prepare(
            'SELECT meta_value FROM search_meta WHERE meta_key = :key'
        );
        $statement->execute(['key' => $key]);
        $value = $statement->fetchColumn();
        return $value === false ? null : (string) $value;
    }

    private function setMetaValue(string $key, string $value): void
    {
        $statement = $this->indexConnection()->prepare(
            'INSERT INTO search_meta (meta_key, meta_value) VALUES (:key, :value) '
            . 'ON CONFLICT(meta_key) DO UPDATE SET meta_value = excluded.meta_value'
        );
        $statement->execute(['key' => $key, 'value' => $value]);
    }

    private function ftsQuery(string $query): string
    {
        preg_match_all('/[\p{L}\p{N}]{2,}/u', $query, $matches);
        $tokens = array_values(array_unique(array_slice($matches[0] ?? [], 0, 12)));
        $parts = [];
        foreach ($tokens as $token) {
            $parts[] = '"' . str_replace('"', '""', $token) . '"*';
        }
        return implode(' AND ', $parts);
    }

    /**
     * @return list<array{kind:string,source_id:string,slug:string,url:string,title:string,summary:string,category:string,excerpt:string}>
     */
    private function fallbackSearch(string $query, string $kind, int $limit): array
    {
        preg_match_all('/[\p{L}\p{N}]{2,}/u', mb_strtolower($query), $matches);
        $tokens = array_values(array_unique(array_slice($matches[0] ?? [], 0, 12)));
        if ($tokens === []) {
            return [];
        }

        $ranked = [];
        foreach ($this->collectDocuments() as $document) {
            if ($kind !== 'all' && $document['kind'] !== $kind) {
                continue;
            }

            $fields = [
                'title' => mb_strtolower($document['title']),
                'summary' => mb_strtolower($document['summary']),
                'category' => mb_strtolower($document['category']),
                'body' => mb_strtolower($document['body']),
            ];
            $score = 0;
            $matchesAll = true;
            foreach ($tokens as $token) {
                $tokenFound = false;
                foreach (['title' => 10, 'summary' => 4, 'category' => 3, 'body' => 1] as $field => $weight) {
                    if (mb_strpos($fields[$field], $token) !== false) {
                        $score += $weight;
                        $tokenFound = true;
                    }
                }
                if (!$tokenFound) {
                    $matchesAll = false;
                    break;
                }
            }
            if (!$matchesAll) {
                continue;
            }

            $markedFragment = $this->markFirstMatch($document['body'], $tokens);
            if ($markedFragment === '' && $document['kind'] === 'news') {
                $markedFragment = $this->markFirstMatch($document['summary'], $tokens);
            }

            $ranked[] = [
                'score' => $score,
                'document' => [
                    'kind' => $document['kind'],
                    'source_id' => $document['source_id'],
                    'slug' => $document['slug'],
                    'url' => $this->textFragmentUrl(
                        $document['url'],
                        $markedFragment,
                        $document['title']
                    ),
                    'title' => $document['title'],
                    'summary' => $document['summary'],
                    'category' => $document['category'],
                    'excerpt' => $this->excerpt(
                        $document['summary'] !== '' ? $document['summary'] : $document['body']
                    ),
                ],
            ];
        }

        usort($ranked, static function (array $left, array $right): int {
            $scoreCompare = (int) $right['score'] <=> (int) $left['score'];
            return $scoreCompare !== 0
                ? $scoreCompare
                : strcasecmp((string) $left['document']['title'], (string) $right['document']['title']);
        });

        return array_slice($this->arrange(array_column($ranked, 'document')), 0, $limit);
    }

    /** @param list<string> $tokens */
    private function markFirstMatch(string $text, array $tokens): string
    {
        preg_match_all('/[\p{L}\p{N}\p{M}]+/u', $text, $words, PREG_OFFSET_CAPTURE);
        foreach ($words[0] ?? [] as [$word, $offset]) {
            foreach ($tokens as $token) {
                if (mb_stripos($word, $token) !== false) {
                    return substr($text, 0, $offset) . "\x01" . $word . "\x02"
                        . substr($text, $offset + strlen($word));
                }
            }
        }
        return '';
    }

    private function textFragmentUrl(string $url, string $markedText, string $title): string
    {
        $fragment = trim($title);
        // Un texte exact ne doit pas traverser deux blocs HTML. Le caractère
        // 3 délimite les coupures ajoutées par snippet(), pas le contenu réel.
        foreach (preg_split('/[\r\n\x03]+/u', $markedText) ?: [] as $block) {
            if (preg_match('/\x01([^\x01\x02]+)\x02/u', $block, $match, PREG_OFFSET_CAPTURE) !== 1) {
                continue;
            }
            $text = str_replace(["\x01", "\x02"], '', $block);
            $matchStart = strlen(str_replace(
                ["\x01", "\x02"],
                '',
                substr($block, 0, (int) $match[0][1])
            ));
            $matchEnd = $matchStart + strlen((string) $match[1][0]);
            preg_match_all('/\S+/u', $text, $words, PREG_OFFSET_CAPTURE);
            $words = $words[0] ?? [];
            $firstMatch = null;
            $lastMatch = null;
            foreach ($words as $position => [$word, $offset]) {
                if ($offset < $matchEnd && $offset + strlen($word) > $matchStart) {
                    $firstMatch ??= $position;
                    $lastMatch = $position;
                }
            }
            if ($firstMatch === null || $lastMatch === null) {
                continue;
            }
            $first = max(0, $firstMatch - 2);
            $last = min(count($words) - 1, $lastMatch + 3);
            $start = (int) $words[$first][1];
            $end = (int) $words[$last][1] + strlen((string) $words[$last][0]);
            $fragment = substr($text, $start, $end - $start);
            break;
        }

        if ($fragment === '') {
            return $url;
        }
        // rawurlencode() conserve le tiret, qui est réservé à la syntaxe des
        // fragments de texte ; il faut donc l'encoder explicitement.
        $encoded = str_replace('-', '%2D', rawurlencode($fragment));
        $highlightUrl = $url
            . (str_contains($url, '?') ? '&' : '?')
            . 'p3hl=' . rawurlencode($fragment);
        return $highlightUrl
            . (str_contains($highlightUrl, '#') ? ':~:text=' : '#:~:text=')
            . $encoded;
    }

    private function normaliseText(string $html, bool $preserveBlocks = false): string
    {
        if ($preserveBlocks) {
            $html = preg_replace(
                '/<\/?(?:address|article|aside|blockquote|br|dd|div|dl|dt|figcaption|figure|footer|h[1-6]|header|hr|li|main|nav|ol|p|pre|section|table|tbody|td|tfoot|th|thead|tr|ul)\b[^>]*>/iu',
                "\n",
                $html
            ) ?? $html;
        } else {
            $html = preg_replace('/<(br|\/p|\/div|\/li|\/h[1-6])\b[^>]*>/iu', ' ', $html) ?? $html;
        }
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = str_replace(["\x01", "\x02", "\x03"], '', $text);
        if ($preserveBlocks) {
            $text = str_replace("\r", "\n", $text);
            $text = preg_replace('/[^\S\n]+/u', ' ', $text) ?? $text;
            return trim(preg_replace('/ *\n+ */u', "\n", $text) ?? $text);
        }
        return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
    }

    private function excerpt(string $text, int $length = 280): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
        if (mb_strlen($text) <= $length) {
            return $text;
        }
        $excerpt = mb_substr($text, 0, $length);
        $space = mb_strrpos($excerpt, ' ');
        if ($space !== false && $space > (int) ($length * 0.65)) {
            $excerpt = mb_substr($excerpt, 0, $space);
        }
        return rtrim($excerpt, " \t\n\r\0\x0B.,;:") . '…';
    }
}
