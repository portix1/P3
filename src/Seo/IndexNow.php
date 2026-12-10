<?php
declare(strict_types=1);

namespace Portix\Seo;

use PDO;
use Portix\Configuration\SiteConfiguration;
use Portix\Observability\EventLogger;
use Throwable;

/**
 * Prévient les moteurs compatibles IndexNow (Bing, Yandex, Seznam, Naver…) qu'une page publiée
 * a changé. Les adresses sont mises en file au moment de l'enregistrement, puis envoyées en un
 * seul appel une fois la réponse rendue à la personne qui édite : l'éditeur n'attend jamais le réseau.
 */
final class IndexNow
{
    public const ENDPOINT = 'https://api.indexnow.org/indexnow';
    /** Une même adresse n'est pas renvoyée plus d'une fois par dix minutes. */
    public const RESEND_AFTER = 600;
    public const MAX_ATTEMPTS = 3;
    private const BATCH = 100;
    private const TIMEOUT = 3;
    private const KEEP_DAYS = 30;

    /** @var callable(string, string): int */
    private $transport;

    /**
     * @param callable(string, string): int|null $transport envoie (adresse, corps JSON) et rend le code HTTP, 0 si échec réseau
     */
    public function __construct(
        private readonly PDO $pdo,
        private readonly string $siteUrl,
        private readonly string $key,
        ?callable $transport = null,
        private readonly ?EventLogger $logger = null
    ) {
        $this->transport = $transport ?? [self::class, 'post'];
    }

    /** Adresse de base utilisable par IndexNow : publique, avec un nom de domaine. */
    public static function usableSiteUrl(string $siteUrl): string
    {
        $parts = parse_url(rtrim(trim($siteUrl), '/'));
        $host = strtolower((string) ($parts['host'] ?? ''));
        if (!is_array($parts) || !in_array(strtolower((string) ($parts['scheme'] ?? '')), ['http', 'https'], true)
            || !str_contains($host, '.') || filter_var($host, FILTER_VALIDATE_IP) !== false
            || preg_match('/\.(?:test|local|localhost|invalid|example)$/', $host) === 1) {
            return '';
        }
        return rtrim(trim($siteUrl), '/');
    }

    /** Clé du site : celle de la configuration, créée avec son fichier à la racine si besoin. */
    public static function ensureKey(string $root, SiteConfiguration $configuration): string
    {
        $key = (string) $configuration->get('seo_indexnow_key', '');
        if (preg_match('/^[a-f0-9]{32}$/D', $key) !== 1) {
            $key = bin2hex(random_bytes(16));
            $configuration->update(['seo_indexnow_key' => $key]);
        }
        $file = rtrim($root, '/\\') . '/' . $key . '.txt';
        if (!is_file($file) || trim((string) @file_get_contents($file)) !== $key) {
            if (@file_put_contents($file, $key, LOCK_EX) === false) {
                return '';
            }
        }
        return $key;
    }

    /**
     * Branche IndexNow sur les annonces de contenu si le réglage est actif.
     * La file est envoyée après la réponse (PHP-FPM) ; sans PHP-FPM, à la requête d'administration suivante.
     */
    public static function register(string $root, SiteConfiguration $configuration, PDO $pdo, string $siteUrl, bool $adminRequest): void
    {
        if (!(bool) $configuration->get('seo_indexnow', false)) {
            return;
        }
        $siteUrl = self::usableSiteUrl($siteUrl);
        if ($siteUrl === '') {
            return;
        }
        $notifier = null;
        $announced = false;
        $build = static function () use (&$notifier, $root, $configuration, $pdo, $siteUrl): ?self {
            if ($notifier === null) {
                $key = self::ensureKey($root, $configuration);
                if ($key === '') {
                    return null;
                }
                $notifier = new self($pdo, $siteUrl, $key, null, new EventLogger($pdo));
            }
            return $notifier;
        };
        PublishedContentEvents::listen(static function (string $path) use ($build, &$announced): void {
            $instance = $build();
            if ($instance !== null) {
                $instance->queue($path);
                $announced = true;
            }
        });
        register_shutdown_function(static function () use ($build, &$announced, $adminRequest): void {
            $canFinish = function_exists('fastcgi_finish_request');
            if (!$canFinish && (!$adminRequest || $announced)) {
                return;
            }
            if (!$announced && !$adminRequest) {
                return;
            }
            try {
                $instance = $build();
                if ($instance === null) {
                    return;
                }
                if ($canFinish) {
                    @fastcgi_finish_request();
                }
                ignore_user_abort(true);
                $instance->flush();
            } catch (Throwable) {
                // L'envoi est facultatif : jamais d'erreur visible.
            }
        });
    }

    public function queue(string $path, ?int $now = null): void
    {
        $now ??= time();
        $path = ltrim(trim($path), '/');
        $url = $this->siteUrl . '/' . $path;
        $this->pdo->prepare(
            "INSERT INTO indexnow_queue (url, state, queued_at, attempts) VALUES (:url, 'pending', :now, 0) "
            . "ON CONFLICT(url) DO UPDATE SET state = 'pending', queued_at = excluded.queued_at, attempts = 0 "
            . "WHERE indexnow_queue.state <> 'pending'"
        )->execute(['url' => $url, 'now' => $now]);
    }

    /**
     * Envoie les adresses en attente (au plus 100, toutes du même site) et note le résultat.
     *
     * @return int nombre d'adresses envoyées avec succès
     */
    public function flush(?int $now = null): int
    {
        $now ??= time();
        $this->pdo->prepare(
            "DELETE FROM indexnow_queue WHERE state <> 'pending' AND last_at IS NOT NULL AND last_at < :limit"
        )->execute(['limit' => $now - self::KEEP_DAYS * 86400]);

        $select = $this->pdo->prepare(
            "SELECT url, attempts FROM indexnow_queue WHERE state = 'pending' "
            . 'AND (last_at IS NULL OR last_at <= :cutoff) ORDER BY queued_at, url LIMIT ' . self::BATCH
        );
        $select->execute(['cutoff' => $now - self::RESEND_AFTER]);
        $rows = $select->fetchAll(PDO::FETCH_ASSOC);
        if ($rows === []) {
            return 0;
        }
        $urls = array_column($rows, 'url');
        $host = (string) parse_url($this->siteUrl, PHP_URL_HOST);
        $body = json_encode([
            'host' => $host,
            'key' => $this->key,
            'keyLocation' => $this->siteUrl . '/' . $this->key . '.txt',
            'urlList' => $urls,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $status = (int) ($this->transport)(self::ENDPOINT, (string) $body);
        $success = $status === 200 || $status === 202;

        $update = $this->pdo->prepare(
            'UPDATE indexnow_queue SET state = :state, attempts = attempts + 1, last_status = :status, last_at = :now WHERE url = :url'
        );
        foreach ($rows as $row) {
            $attempts = (int) $row['attempts'] + 1;
            $update->execute([
                'state' => $success ? 'sent' : ($attempts >= self::MAX_ATTEMPTS ? 'failed' : 'pending'),
                'status' => $status,
                'now' => $now,
                'url' => $row['url'],
            ]);
        }
        $this->logger?->application(
            $success ? 'info' : 'warning',
            $success ? 'seo.indexnow.sent' : 'seo.indexnow.failed',
            $success ? 'IndexNow : ' . count($urls) . ' adresse(s) signalée(s).' : 'IndexNow : envoi refusé ou impossible (code ' . $status . ').',
            ['count' => count($urls), 'status' => $status, 'urls' => array_slice($urls, 0, 20)]
        );
        return $success ? count($urls) : 0;
    }

    /** Dernières adresses signalées, pour l'affichage du journal. @return list<array<string, mixed>> */
    public function recent(int $limit = 20): array
    {
        return $this->pdo->query(
            'SELECT url, state, attempts, last_status, last_at FROM indexnow_queue '
            . 'ORDER BY COALESCE(last_at, queued_at) DESC LIMIT ' . max(1, min(100, $limit))
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function post(string $endpoint, string $body): int
    {
        if (function_exists('curl_init')) {
            $curl = curl_init($endpoint);
            curl_setopt_array($curl, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $body,
                CURLOPT_HTTPHEADER => ['Content-Type: application/json; charset=utf-8'],
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => self::TIMEOUT,
                CURLOPT_TIMEOUT => self::TIMEOUT,
                CURLOPT_FOLLOWLOCATION => false,
            ]);
            curl_exec($curl);
            $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
            curl_close($curl);
            return $status;
        }
        $context = stream_context_create(['http' => [
            'method' => 'POST',
            'header' => "Content-Type: application/json; charset=utf-8\r\n",
            'content' => $body,
            'timeout' => self::TIMEOUT,
            'ignore_errors' => true,
        ]]);
        @file_get_contents($endpoint, false, $context);
        $headers = $http_response_header ?? [];
        return isset($headers[0]) && preg_match('#HTTP/\S+\s+(\d{3})#', $headers[0], $match) === 1 ? (int) $match[1] : 0;
    }
}
