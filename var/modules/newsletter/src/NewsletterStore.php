<?php
declare(strict_types=1);

namespace PortixModule\Newsletter;

use PDO;
use Portix\Infrastructure\Database;
use RuntimeException;

/**
 * Abonnés, lettres et file d'envoi, dans un fichier SQLite à part : var/private/module-data n'est ni
 * copié ni restauré par les points de retour, une désinscription ne peut donc pas être annulée.
 */
final class NewsletterStore
{
    public const DIRECTORY = 'var/private/module-data/newsletter';
    public const PENDING_DAYS = 7;
    /** Délai avant qu'une personne puisse se faire renvoyer sa confirmation par le formulaire. */
    private const RESEND_SECONDS = 900;
    private const SCHEMA = 1;

    private PDO $pdo;
    private Database $database;
    private readonly string $directory;

    /** @param (callable(): int)|null $clock */
    public function __construct(private readonly string $root, private $clock = null)
    {
        $this->directory = rtrim($root, '/\\') . '/' . self::DIRECTORY;
        foreach (['var', 'var/private', 'var/private/module-data', self::DIRECTORY] as $relative) {
            $path = rtrim($root, '/\\') . '/' . $relative;
            if (is_link($path) || (!is_dir($path) && !@mkdir($path, 0700, true) && !is_dir($path))) {
                throw new RuntimeException('newsletter_error_storage');
            }
        }
        if (is_link($this->file())) {
            throw new RuntimeException('newsletter_error_storage');
        }
        $this->database = new Database($this->file());
        $this->pdo = $this->database->connection();
        @chmod($this->file(), 0600);
        $this->migrate();
    }

    public function file(): string { return $this->directory . '/newsletter.sqlite'; }
    public function directory(): string { return $this->directory; }
    public function pdo(): PDO { return $this->pdo; }
    public function now(): int { return $this->clock === null ? time() : (int) ($this->clock)(); }
    public function date(?int $time = null): string { return gmdate('Y-m-d H:i:s', $time ?? $this->now()); }

    public function transaction(callable $operation): mixed
    {
        // BEGIN IMMEDIATE : deux écritures simultanées attendent au lieu d'échouer au milieu.
        $this->pdo->exec('BEGIN IMMEDIATE');
        try {
            $result = $operation();
            $this->pdo->exec('COMMIT');
            return $result;
        } catch (\Throwable $error) {
            $this->pdo->exec('ROLLBACK');
            throw $error;
        }
    }

    private function migrate(): void
    {
        if ((int) $this->pdo->query('PRAGMA user_version')->fetchColumn() >= self::SCHEMA) {
            return;
        }
        $this->transaction(function (): void {
            foreach ([
                'CREATE TABLE IF NOT EXISTS subscribers (id INTEGER PRIMARY KEY AUTOINCREMENT, email TEXT NOT NULL UNIQUE,
                    state TEXT NOT NULL, confirm_hash TEXT, confirm_due INTEGER NOT NULL DEFAULT 0, confirm_sent_at TEXT,
                    unsubscribe_key TEXT NOT NULL UNIQUE, source TEXT NOT NULL, consent_text TEXT NOT NULL DEFAULT \'\',
                    requested_at TEXT NOT NULL, confirmed_at TEXT)',
                'CREATE TABLE IF NOT EXISTS suppressed (fingerprint TEXT PRIMARY KEY, created_at TEXT NOT NULL)',
                'CREATE TABLE IF NOT EXISTS letters (id INTEGER PRIMARY KEY AUTOINCREMENT, subject TEXT NOT NULL, preheader TEXT NOT NULL DEFAULT \'\',
                    body TEXT NOT NULL DEFAULT \'\', state TEXT NOT NULL, pause_reason TEXT NOT NULL DEFAULT \'\', retry_at TEXT, pauses INTEGER NOT NULL DEFAULT 0,
                    created_by TEXT NOT NULL, created_at TEXT NOT NULL, updated_at TEXT NOT NULL, scheduled_at TEXT, started_at TEXT, finished_at TEXT,
                    html_sent TEXT, text_sent TEXT, sender_name TEXT, sender_email TEXT, total INTEGER NOT NULL DEFAULT 0, sent INTEGER NOT NULL DEFAULT 0,
                    refused INTEGER NOT NULL DEFAULT 0, uncertain INTEGER NOT NULL DEFAULT 0, unsubscribed INTEGER NOT NULL DEFAULT 0, deleted_at TEXT)',
                'CREATE TABLE IF NOT EXISTS deliveries (letter_id INTEGER NOT NULL REFERENCES letters(id) ON DELETE CASCADE,
                    subscriber_id INTEGER NOT NULL REFERENCES subscribers(id) ON DELETE CASCADE, state TEXT NOT NULL, claimed_at TEXT,
                    PRIMARY KEY (letter_id, subscriber_id))',
                'CREATE INDEX IF NOT EXISTS deliveries_state ON deliveries (letter_id, state)',
                'CREATE TABLE IF NOT EXISTS send_log (id INTEGER PRIMARY KEY AUTOINCREMENT, sent_at TEXT NOT NULL, kind TEXT NOT NULL)',
                'CREATE INDEX IF NOT EXISTS send_log_date ON send_log (sent_at)',
                'CREATE TABLE IF NOT EXISTS state (name TEXT PRIMARY KEY, value TEXT NOT NULL)',
                'PRAGMA user_version = ' . self::SCHEMA,
            ] as $statement) {
                $this->pdo->exec($statement);
            }
        });
    }

    // Réglages et état.

    public function get(string $name, string $default = ''): string
    {
        $query = $this->pdo->prepare('SELECT value FROM state WHERE name = ?');
        $query->execute([$name]);
        $value = $query->fetchColumn();
        return $value === false ? $default : (string) $value;
    }

    public function set(string $name, string $value): void
    {
        $this->pdo->prepare('INSERT INTO state (name, value) VALUES (?, ?) ON CONFLICT(name) DO UPDATE SET value = excluded.value')
            ->execute([$name, $value]);
    }

    public function secret(string $name): string
    {
        $this->pdo->prepare('INSERT OR IGNORE INTO state (name, value) VALUES (?, ?)')->execute([$name, bin2hex(random_bytes(32))]);
        return $this->get($name);
    }

    /** @return array{per_hour:int,per_day:int,footer:bool,consent:string,privacy:string} */
    public function settings(): array
    {
        return [
            'per_hour' => max(1, (int) $this->get('per_hour', '40')),
            'per_day' => max(1, (int) $this->get('per_day', '100')),
            'footer' => $this->get('footer', '0') === '1',
            'consent' => $this->get('consent'),
            'privacy' => $this->get('privacy'),
        ];
    }

    public function saveSettings(int $perHour, int $perDay, bool $footer, string $consent, string $privacy): void
    {
        $perHour = min(100000, max(1, $perHour));
        $this->set('per_hour', (string) $perHour);
        $this->set('per_day', (string) min(1000000, max($perHour, $perDay)));
        $this->set('footer', $footer ? '1' : '0');
        $this->set('consent', mb_substr(trim($consent), 0, 600));
        $this->set('privacy', preg_match('/^[A-Za-z0-9_%~.-]+\.html$/D', trim($privacy)) === 1 ? trim($privacy) : '');
        $flag = $this->directory . '/pied';
        if ($footer) {
            @file_put_contents($flag, '1');
        } else {
            @unlink($flag);
        }
    }

    // Plafonds.

    public function sentSince(int $seconds): int
    {
        $query = $this->pdo->prepare('SELECT COUNT(*) FROM send_log WHERE sent_at > ?');
        $query->execute([$this->date($this->now() - $seconds)]);
        return (int) $query->fetchColumn();
    }

    /** Nombre d'e-mails que les plafonds permettent encore d'envoyer maintenant. */
    public function allowance(): int
    {
        $settings = $this->settings();
        return max(0, min($settings['per_hour'] - $this->sentSince(3600), $settings['per_day'] - $this->sentSince(86400)));
    }

    public function logSend(string $kind): void
    {
        $this->pdo->prepare('INSERT INTO send_log (sent_at, kind) VALUES (?, ?)')->execute([$this->date(), $kind]);
    }

    // Abonnés.

    public static function normalise(string $email): string
    {
        $email = trim($email);
        return strlen($email) <= 254 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false ? strtolower($email) : '';
    }

    public function fingerprint(string $email): string
    {
        return hash_hmac('sha256', self::normalise($email), $this->secret('fingerprint_key'));
    }

    public function isSuppressed(string $email): bool
    {
        $query = $this->pdo->prepare('SELECT 1 FROM suppressed WHERE fingerprint = ?');
        $query->execute([$this->fingerprint($email)]);
        return (bool) $query->fetchColumn();
    }

    /**
     * Demande d'inscription. Rend l'identifiant si une confirmation est à envoyer, sinon null :
     * adresse invalide, déjà abonnée, redemandée depuis moins d'un jour, ou retirée (liste collée).
     */
    public function request(string $email, string $consent, string $source): ?int
    {
        $email = self::normalise($email);
        if ($email === '' || ($source === 'list' && $this->isSuppressed($email))) {
            return null;
        }
        return $this->transaction(function () use ($email, $consent, $source): ?int {
            $query = $this->pdo->prepare('SELECT * FROM subscribers WHERE email = ?');
            $query->execute([$email]);
            $row = $query->fetch();
            if (!$row) {
                $this->pdo->prepare('INSERT INTO subscribers (email, state, confirm_due, unsubscribe_key, source, consent_text, requested_at) VALUES (?, \'pending\', 1, ?, ?, ?, ?)')
                    ->execute([$email, bin2hex(random_bytes(32)), $source, $consent, $this->date()]);
                return (int) $this->pdo->lastInsertId();
            }
            // Une demande dont l'e-mail n'est pas parti se retente tout de suite.
            if ($row['state'] !== 'pending' || ((int) $row['confirm_due'] === 1 && $source !== 'form') || ($row['confirm_sent_at'] !== null && strtotime($row['confirm_sent_at'] . ' UTC') > $this->now() - ($source === 'form' ? self::RESEND_SECONDS : 86400))) {
                return null;
            }
            $this->pdo->prepare('UPDATE subscribers SET confirm_due = 1, source = ?, consent_text = ?, requested_at = ? WHERE id = ?')
                ->execute([$source, $consent, $this->date(), $row['id']]);
            return (int) $row['id'];
        });
    }

    /** Ligne encore en attente pour ce jeton, ou null. */
    public function pendingByToken(string $token): ?array
    {
        if (preg_match('/^[a-f0-9]{64}$/D', $token) !== 1) {
            return null;
        }
        $query = $this->pdo->prepare('SELECT * FROM subscribers WHERE confirm_hash = ? AND state = \'pending\' AND confirm_sent_at > ?');
        $query->execute([hash('sha256', $token), $this->date($this->now() - self::PENDING_DAYS * 86400)]);
        return $query->fetch() ?: null;
    }

    public function confirm(string $token): bool
    {
        $row = $this->pendingByToken($token);
        if ($row === null) {
            return false;
        }
        $this->transaction(function () use ($row): void {
            $this->pdo->prepare('UPDATE subscribers SET state = \'active\', confirm_hash = NULL, confirm_due = 0, confirmed_at = ? WHERE id = ?')
                ->execute([$this->date(), $row['id']]);
            $this->pdo->prepare('DELETE FROM suppressed WHERE fingerprint = ?')->execute([$this->fingerprint($row['email'])]);
        });
        return true;
    }

    public function subscriberByKey(string $key): ?array
    {
        if (preg_match('/^[a-f0-9]{64}$/D', $key) !== 1) {
            return null;
        }
        $query = $this->pdo->prepare('SELECT * FROM subscribers WHERE unsubscribe_key = ?');
        $query->execute([$key]);
        return $query->fetch() ?: null;
    }

    /** L'adresse est effacée ; son empreinte empêche de la réinscrire par une liste. */
    public function unsubscribe(string $key, int $letterId = 0): bool
    {
        $row = $this->subscriberByKey($key);
        if ($row === null) {
            return false;
        }
        $this->remove((int) $row['id']);
        if ($letterId > 0) {
            $this->pdo->prepare('UPDATE letters SET unsubscribed = unsubscribed + 1 WHERE id = ? AND started_at IS NOT NULL')->execute([$letterId]);
        }
        return true;
    }

    public function remove(int $id): void
    {
        $query = $this->pdo->prepare('SELECT email FROM subscribers WHERE id = ?');
        $query->execute([$id]);
        $email = $query->fetchColumn();
        if ($email === false) {
            return;
        }
        $fingerprint = $this->fingerprint((string) $email);
        $this->transaction(function () use ($id, $fingerprint): void {
            $this->pdo->prepare('INSERT OR IGNORE INTO suppressed (fingerprint, created_at) VALUES (?, ?)')->execute([$fingerprint, $this->date()]);
            $this->pdo->prepare('DELETE FROM subscribers WHERE id = ?')->execute([$id]);
        });
    }

    /** @return array{active:int,pending:int} */
    public function counts(): array
    {
        $counts = ['active' => 0, 'pending' => 0];
        foreach ($this->pdo->query('SELECT state, COUNT(*) AS n FROM subscribers GROUP BY state') as $row) {
            $counts[$row['state']] = (int) $row['n'];
        }
        return $counts;
    }

    /** @return array{rows:list<array<string,mixed>>,page:int,pages:int} */
    public function subscribers(string $search, int $page): array
    {
        $where = $search === '' ? '' : ' WHERE instr(email, :search) > 0';
        $count = $this->pdo->prepare('SELECT COUNT(*) FROM subscribers' . $where);
        $count->execute($search === '' ? [] : ['search' => mb_strtolower($search)]);
        $pages = max(1, (int) ceil((int) $count->fetchColumn() / 50));
        $page = min($pages, max(1, $page));
        $query = $this->pdo->prepare('SELECT id, email, state, source, requested_at, confirm_due, confirm_sent_at, confirmed_at FROM subscribers' . $where . ' ORDER BY email LIMIT 50 OFFSET ' . (($page - 1) * 50));
        $query->execute($search === '' ? [] : ['search' => mb_strtolower($search)]);
        return ['rows' => $query->fetchAll(), 'page' => $page, 'pages' => $pages];
    }

    public function exportCsv(): string
    {
        $out = fopen('php://temp', 'r+');
        fputcsv($out, ['email', 'state', 'source', 'requested_at', 'confirmed_at'], ';', '"', '');
        foreach ($this->pdo->query('SELECT email, state, source, requested_at, confirmed_at FROM subscribers ORDER BY email') as $row) {
            // Un tableur ne doit jamais lire une cellule comme une formule.
            fputcsv($out, array_map(static fn ($v): string => preg_match('/^[=+\-@\t\r]/', (string) $v) === 1 ? "'" . $v : (string) $v, array_values($row)), ';', '"', '');
        }
        rewind($out);
        return (string) stream_get_contents($out);
    }

    public function purge(): void
    {
        $expired = $this->date($this->now() - self::PENDING_DAYS * 86400);
        $this->pdo->prepare('DELETE FROM subscribers WHERE state = \'pending\' AND confirm_due = 0 AND COALESCE(confirm_sent_at, requested_at) <= ?')->execute([$expired]);
        $this->pdo->prepare('DELETE FROM send_log WHERE sent_at <= ?')->execute([$this->date($this->now() - 2 * 86400)]);
        foreach ($this->pdo->query('SELECT id FROM letters WHERE deleted_at IS NOT NULL AND deleted_at <= ' . $this->pdo->quote($this->date($this->now() - 30 * 86400)))->fetchAll() as $row) {
            $this->pdo->prepare('DELETE FROM letters WHERE id = ?')->execute([$row['id']]);
        }
    }

    // Lettres.

    /** @return list<array<string,mixed>> */
    public function letters(bool $deleted = false): array
    {
        return $this->pdo->query('SELECT * FROM letters WHERE deleted_at IS ' . ($deleted ? 'NOT ' : '') . 'NULL ORDER BY id DESC LIMIT 200')->fetchAll();
    }

    public function letter(int $id): ?array
    {
        $query = $this->pdo->prepare('SELECT * FROM letters WHERE id = ?');
        $query->execute([$id]);
        return $query->fetch() ?: null;
    }

    public function saveLetter(?int $id, string $subject, string $preheader, string $body, string $pseudo): int
    {
        $subject = mb_substr(trim((string) preg_replace('/\s+/u', ' ', $subject)), 0, 150);
        $preheader = mb_substr(trim((string) preg_replace('/\s+/u', ' ', $preheader)), 0, 150);
        if ($id === null) {
            $this->pdo->prepare('INSERT INTO letters (subject, preheader, body, state, created_by, created_at, updated_at) VALUES (?, ?, ?, \'draft\', ?, ?, ?)')
                ->execute([$subject, $preheader, $body, $pseudo, $this->date(), $this->date()]);
            return (int) $this->pdo->lastInsertId();
        }
        $update = $this->pdo->prepare('UPDATE letters SET subject = ?, preheader = ?, body = ?, updated_at = ? WHERE id = ? AND state = \'draft\'');
        $update->execute([$subject, $preheader, $body, $this->date(), $id]);
        if ($update->rowCount() !== 1) {
            throw new RuntimeException('newsletter_error_locked');
        }
        return $id;
    }

    public function deleteLetter(int $id, bool $restore = false): void
    {
        $this->pdo->prepare('UPDATE letters SET deleted_at = ? WHERE id = ? AND state IN (\'draft\', \'sent\', \'stopped\')')
            ->execute([$restore ? null : $this->date(), $id]);
    }

    /** Fige le message et prépare l'envoi, maintenant ou à la date choisie. */
    public function schedule(int $id, string $html, string $text, string $senderName, string $senderEmail, ?int $at): void
    {
        $update = $this->pdo->prepare('UPDATE letters SET state = \'scheduled\', html_sent = ?, text_sent = ?, sender_name = ?, sender_email = ?, scheduled_at = ?, updated_at = ?
            WHERE id = ? AND state = \'draft\' AND deleted_at IS NULL');
        $update->execute([$html, $text, $senderName, $senderEmail, $this->date($at), $this->date(), $id]);
        if ($update->rowCount() !== 1) {
            throw new RuntimeException('newsletter_error_locked');
        }
        $this->refreshFlag();
    }

    public function pause(int $id): void
    {
        $this->pdo->prepare('UPDATE letters SET state = \'paused\', pause_reason = \'manual\', retry_at = NULL WHERE id = ? AND state = \'sending\'')->execute([$id]);
        $this->refreshFlag();
    }

    public function resume(int $id): void
    {
        $this->pdo->prepare('UPDATE letters SET state = \'sending\', pause_reason = \'\', retry_at = NULL, pauses = 0 WHERE id = ? AND state = \'paused\'')->execute([$id]);
        $this->set('refused_streak', '');
        $this->refreshFlag();
    }

    /** Arrête un envoi, ou remet en brouillon une lettre seulement programmée. */
    public function stop(int $id): void
    {
        $letter = $this->letter($id);
        if ($letter === null) {
            return;
        }
        if ($letter['state'] === 'scheduled') {
            $this->pdo->prepare('UPDATE letters SET state = \'draft\', scheduled_at = NULL, html_sent = NULL, text_sent = NULL WHERE id = ?')->execute([$id]);
        } elseif (in_array($letter['state'], ['sending', 'paused'], true)) {
            $this->finish($id, 'stopped');
        }
        $this->refreshFlag();
    }

    /** Copie une lettre en nouveau brouillon. */
    public function duplicate(int $id, string $pseudo): int
    {
        $letter = $this->letter($id);
        if ($letter === null) {
            throw new RuntimeException('newsletter_error_missing');
        }
        return $this->saveLetter(null, (string) $letter['subject'], (string) $letter['preheader'], (string) $letter['body'], $pseudo);
    }

    /** Fin d'une lettre : seuls les compteurs restent. */
    public function finish(int $id, string $state): void
    {
        $this->transaction(function () use ($id, $state): void {
            $claimed = $this->pdo->prepare('SELECT COUNT(*) FROM deliveries WHERE letter_id = ? AND state = \'claimed\'');
            $claimed->execute([$id]);
            $this->pdo->prepare('UPDATE letters SET state = ?, finished_at = ?, uncertain = uncertain + ?, pause_reason = \'\', retry_at = NULL WHERE id = ?')
                ->execute([$state, $this->date(), (int) $claimed->fetchColumn(), $id]);
            $this->pdo->prepare('DELETE FROM deliveries WHERE letter_id = ?')->execute([$id]);
        });
    }

    public function waiting(int $letterId): int
    {
        $query = $this->pdo->prepare('SELECT COUNT(*) FROM deliveries WHERE letter_id = ? AND state = \'waiting\'');
        $query->execute([$letterId]);
        return (int) $query->fetchColumn();
    }

    /** Durée approximative, en secondes, pour envoyer $count e-mails avec les plafonds réglés. */
    public function estimate(int $count): int
    {
        $settings = $this->settings();
        $hour = $settings['per_hour'];
        $day = $settings['per_day'];
        $first = min($hour - min($hour, $this->sentSince(3600)), $day - min($day, $this->sentSince(86400)));
        if ($count <= $first) {
            return 60;
        }
        $rest = $count - $first;
        $days = intdiv($rest, $day);
        $remainder = $rest % $day;
        return $days * 86400 + (int) ceil($remainder / $hour * 3600);
    }

    /** Fichier témoin : les pages publiques ne doivent pas ouvrir la base quand il n'y a rien à faire. */
    public function refreshFlag(): void
    {
        $next = null;
        if ((int) $this->pdo->query('SELECT COUNT(*) FROM subscribers WHERE confirm_due = 1')->fetchColumn() > 0
            || (int) $this->pdo->query('SELECT COUNT(*) FROM letters WHERE state = \'sending\'')->fetchColumn() > 0) {
            $next = 0;
        } else {
            $due = $this->pdo->query('SELECT MIN(at) FROM (SELECT scheduled_at AS at FROM letters WHERE state = \'scheduled\'
                UNION ALL SELECT retry_at FROM letters WHERE state = \'paused\' AND retry_at IS NOT NULL)')->fetchColumn();
            if (is_string($due) && $due !== '') {
                $next = (int) strtotime($due . ' UTC');
            }
        }
        $flag = $this->directory . '/actif';
        if ($next === null) {
            @unlink($flag);
        } else {
            @file_put_contents($flag, (string) $next, LOCK_EX);
        }
    }

    // Copies et effacement.

    /** Une copie au plus par jour, trois gardées. */
    public function backup(): void
    {
        $target = $this->directory . '/copie-' . gmdate('Ymd', $this->now()) . '.sqlite';
        if (is_file($target)) {
            return;
        }
        try {
            $this->pdo->exec('VACUUM INTO ' . $this->pdo->quote($target));
            @chmod($target, 0600);
        } catch (\PDOException $error) {
            error_log('P3 newsletter backup: ' . $error->getMessage());
            return;
        }
        $copies = glob($this->directory . '/copie-*.sqlite') ?: [];
        sort($copies, SORT_STRING);
        foreach (array_slice($copies, 0, max(0, count($copies) - 3)) as $old) {
            @unlink($old);
        }
    }

    public function erase(): void
    {
        foreach (glob($this->directory . '/*') ?: [] as $file) {
            if (is_file($file) && !is_link($file)) {
                @unlink($file);
            }
        }
    }
}
