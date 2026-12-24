<?php
declare(strict_types=1);

namespace Portix\Maintenance;

use Closure;
use RuntimeException;

/**
 * The official list of modules and themes (P3 1.6.0): one signed file, read from the extensions
 * repository, cached on disk for every administrator and never trusted without its signature.
 *
 * Addresses of archives are built by the engine, never read from the list.
 */
final class ExtensionCatalogue
{
    public const BASE_URL = 'https://raw.githubusercontent.com/portix1/P3-Extensions/main/';
    public const MAX_BYTES = 1048576;
    public const TTL = 21600;
    public const RETRY = 600;
    public const FORCED_DELAY = 60;
    /** How old an answer may be on the dashboard: an administrator expects today's news there. */
    public const DASHBOARD = 900;
    private const CACHE = 'var/private/extension-catalogue';
    private const STATE = 'var/sys/catalogue-state.json';

    private readonly string $root;
    private readonly Closure $fetch;
    private readonly Closure $latestCore;
    private readonly Closure $clock;

    public function __construct(string $root, ?Closure $fetch = null, ?Closure $latestCore = null, ?Closure $clock = null)
    {
        $this->root = rtrim($root, '/\\');
        $this->fetch = $fetch ?? static function (): string {
            $context = stream_context_create(['http' => [
                'timeout' => 3, 'follow_location' => 0, 'header' => "User-Agent: Portix-P3\r\n",
            ]]);
            $bytes = @file_get_contents(self::BASE_URL . 'catalogue.json', false, $context, 0, self::MAX_BYTES + 1);
            if (!is_string($bytes)) {
                throw new RuntimeException('extension_updates_failed');
            }
            return $bytes;
        };
        $this->latestCore = $latestCore ?? static fn (): string => CoreUpdater::latest(4);
        $this->clock = $clock ?? static fn (): int => time();
    }

    /**
     * Signature first: nothing inside the list is read before it is proven to come from the publisher.
     *
     * @return array{serial:int,published_at:string,sha256:string,packages:list<array<string, mixed>>}
     */
    public static function open(string $envelope, string $publicKey): array
    {
        $untrusted = 'extension_updates_catalogue_untrusted';
        if (strlen($envelope) > self::MAX_BYTES) {
            throw new RuntimeException($untrusted);
        }
        $outer = json_decode($envelope, true, 4);
        $payload = is_array($outer) ? ($outer['payload'] ?? null) : null;
        $signature = is_array($outer) && is_string($outer['signature'] ?? null)
            ? base64_decode($outer['signature'], true) : false;
        if (($outer['format'] ?? null) !== 1 || !is_string($payload) || !is_string($signature)) {
            throw new RuntimeException($untrusted);
        }
        // The serial is part of the signed line, so it is read from the payload, then proven by the signature.
        $list = json_decode($payload, true, 32);
        $serial = is_array($list) ? ($list['serial'] ?? null) : null;
        if (!is_int($serial) || $serial < 1) {
            throw new RuntimeException($untrusted);
        }
        $sha256 = hash('sha256', $payload);
        try {
            ReleaseSignature::verifyCatalogue($publicKey, $serial, $sha256, $signature);
        } catch (RuntimeException) {
            throw new RuntimeException($untrusted);
        }
        if (($list['schema'] ?? null) !== 2 || !is_string($list['published_at'] ?? null)
            || !is_array($list['packages'] ?? null) || !array_is_list($list['packages'])) {
            throw new RuntimeException($untrusted);
        }
        $seen = [];
        foreach ($list['packages'] as $package) {
            if (!self::validPackage($package) || isset($seen[$package['file']])) {
                throw new RuntimeException($untrusted);
            }
            $seen[$package['file']] = true;
        }
        return ['serial' => $serial, 'published_at' => $list['published_at'], 'sha256' => $sha256,
            'packages' => $list['packages']];
    }

    public static function fileName(string $kind, string $id, string $version): string
    {
        return 'P3-' . $kind . '-' . $id . '-' . $version . '.zip';
    }

    public static function url(array $package): string
    {
        return self::BASE_URL . 'archives/' . rawurlencode((string) $package['file']);
    }

    /**
     * @return array{catalogue:?array<string, mixed>,fetched_at:int,fresh:bool,error:string}
     *         "fresh" alone allows saying that something is up to date; an older copy is only for display.
     */
    public function read(bool $force = false, int $maxAge = self::TTL): array
    {
        $now = ($this->clock)();
        $meta = $this->meta('catalogue');
        $cached = null;
        $error = (string) ($meta['error'] ?? '');
        try {
            $key = ReleaseSignature::trustedKey($this->root);
        } catch (RuntimeException) {
            return ['catalogue' => null, 'fetched_at' => 0, 'fresh' => false,
                'error' => function_exists('openssl_verify') ? 'extension_updates_key_unavailable' : 'extension_updates_openssl_missing'];
        }
        $file = $this->root . '/' . self::CACHE . '/catalogue.json';
        $fetchedAt = (int) ($meta['fetched_at'] ?? 0);
        if (is_file($file) && !is_link($file)) {
            try {
                $cached = self::open((string) file_get_contents($file, false, null, 0, self::MAX_BYTES + 1), $key);
                $this->assertNotOlder($cached);
            } catch (RuntimeException) {
                $cached = null;
                $fetchedAt = 0;
            }
        }
        // A list fetched by another engine version is asked again: an update must not need a click.
        $engine = $this->engine();
        if ((($meta['engine'] ?? '') !== $engine) || $this->due($meta, $cached !== null ? $fetchedAt : 0, $now, $force, $maxAge)) {
            try {
                $envelope = ($this->fetch)();
                $downloaded = self::open($envelope, $key);
                $this->assertNotOlder($downloaded);
                $this->remember($downloaded);
                $this->write('catalogue.json', $envelope);
                $cached = $downloaded;
                $fetchedAt = $now;
                $error = '';
            } catch (RuntimeException $failure) {
                $error = $failure->getMessage() === 'extension_updates_catalogue_untrusted'
                    ? 'extension_updates_catalogue_untrusted' : 'extension_updates_failed';
            }
            $this->write('catalogue-meta.json', (string) json_encode(
                ['fetched_at' => $fetchedAt, 'checked_at' => $now, 'error' => $error, 'engine' => $engine]
            ));
        }
        return ['catalogue' => $cached, 'fetched_at' => $cached === null ? 0 : $fetchedAt,
            'fresh' => $cached !== null && $error === '' && $now - $fetchedAt < self::TTL, 'error' => $error];
    }

    /** @return array{version:string,fresh:bool,error:string} Latest engine version, same delays as the list. */
    public function coreVersion(bool $force = false, int $maxAge = self::TTL): array
    {
        $now = ($this->clock)();
        $meta = $this->meta('core');
        $version = is_string($meta['version'] ?? null) && preg_match('/\A[0-9]+\.[0-9]+\.[0-9]+\z/D', $meta['version']) === 1
            ? $meta['version'] : '';
        $fetchedAt = $version === '' ? 0 : (int) ($meta['fetched_at'] ?? 0);
        $error = (string) ($meta['error'] ?? '');
        if ($this->due($meta, $fetchedAt, $now, $force, $maxAge)) {
            try {
                $version = ($this->latestCore)();
                $fetchedAt = $now;
                $error = '';
            } catch (RuntimeException) {
                $error = 'extension_updates_failed';
            }
            $this->write('core-meta.json', (string) json_encode(
                ['version' => $version, 'fetched_at' => $fetchedAt, 'checked_at' => $now, 'error' => $error]
            ));
        }
        return ['version' => $version, 'fresh' => $version !== '' && $error === '' && $now - $fetchedAt < self::TTL,
            'error' => $error];
    }

    /** After an engine update the answer must be asked again. */
    public function forgetCoreVersion(): void
    {
        $file = $this->root . '/' . self::CACHE . '/core-meta.json';
        if (is_file($file)) {
            @unlink($file);
        }
    }

    private function engine(): string
    {
        $file = $this->root . '/VERSION';
        return is_file($file) ? trim((string) file_get_contents($file)) : '';
    }

    private function due(array $meta, int $fetchedAt, int $now, bool $force, int $maxAge): bool
    {
        $checkedAt = (int) ($meta['checked_at'] ?? 0);
        // A clock set back must not freeze the cache.
        $since = $now >= $checkedAt ? $now - $checkedAt : PHP_INT_MAX;
        if ($force) {
            return $since >= self::FORCED_DELAY;
        }
        if (($meta['error'] ?? '') !== '') {
            return $since >= self::RETRY;
        }
        return $fetchedAt === 0 || $now < $fetchedAt || $now - $fetchedAt >= $maxAge;
    }

    private function meta(string $name): array
    {
        $file = $this->root . '/' . self::CACHE . '/' . $name . '-meta.json';
        $meta = is_file($file) && !is_link($file) ? json_decode((string) file_get_contents($file), true) : null;
        return is_array($meta) ? $meta : [];
    }

    /** A list older than one already accepted, or another list under the same number, is refused. */
    private function assertNotOlder(array $catalogue): void
    {
        $file = $this->root . '/' . self::STATE;
        $state = is_file($file) && !is_link($file) ? json_decode((string) file_get_contents($file), true) : null;
        if (!is_array($state)) {
            return;
        }
        $serial = (int) ($state['serial'] ?? 0);
        if ($catalogue['serial'] < $serial
            || ($catalogue['serial'] === $serial && $catalogue['sha256'] !== ($state['sha256'] ?? ''))) {
            throw new RuntimeException('extension_updates_catalogue_untrusted');
        }
    }

    private function remember(array $catalogue): void
    {
        $file = $this->root . '/' . self::STATE;
        if (is_link($file)) {
            throw new RuntimeException('extension_updates_failed');
        }
        if (!is_dir(dirname($file))) {
            mkdir(dirname($file), 0770, true);
        }
        $json = (string) json_encode(['serial' => $catalogue['serial'], 'sha256' => $catalogue['sha256']]);
        if (file_put_contents($file, $json, LOCK_EX) !== strlen($json)) {
            throw new RuntimeException('extension_updates_failed');
        }
    }

    /** A cache that cannot be written only means asking again: it never stops the page. */
    private function write(string $name, string $bytes): void
    {
        $directory = $this->root . '/' . self::CACHE;
        if (is_link($directory) || (!is_dir($directory) && !@mkdir($directory, 0770, true) && !is_dir($directory))) {
            return;
        }
        $temporary = $directory . '/.' . bin2hex(random_bytes(6));
        if (@file_put_contents($temporary, $bytes) !== strlen($bytes) || !@rename($temporary, $directory . '/' . $name)) {
            @unlink($temporary);
        }
    }

    private static function validPackage(mixed $package): bool
    {
        if (!is_array($package)) {
            return false;
        }
        $version = '/\A[0-9]+(?:\.[0-9]+){1,3}\z/D';
        $kind = $package['kind'] ?? null;
        $id = $package['id'] ?? null;
        foreach (['version', 'p3_min', 'php_min'] as $key) {
            if (!is_string($package[$key] ?? null) || preg_match($version, $package[$key]) !== 1) {
                return false;
            }
        }
        if (isset($package['p3_max']) && (!is_string($package['p3_max']) || preg_match($version, $package['p3_max']) !== 1)) {
            return false;
        }
        return in_array($kind, ['module', 'theme'], true)
            && is_string($id) && preg_match('/\A[A-Za-z0-9_-]+\z/D', $id) === 1
            && ($package['file'] ?? null) === self::fileName($kind, $id, $package['version'])
            && is_int($package['size'] ?? null) && $package['size'] > 0
            && is_string($package['sha256'] ?? null) && preg_match('/\A[a-f0-9]{64}\z/D', $package['sha256']) === 1
            && is_string($package['name'] ?? null) && $package['name'] !== ''
            && is_string($package['notes'] ?? '')
            && (!isset($package['preview']) || self::preview($package) !== '');
    }

    /** Picture of a theme not yet installed, ready for an img tag: the site only loads its own images. */
    public static function preview(array $package): string
    {
        $encoded = $package['preview'] ?? null;
        if (!is_string($encoded) || strlen($encoded) > 100000) {
            return '';
        }
        $bytes = base64_decode($encoded, true);
        return is_string($bytes) && str_starts_with($bytes, 'RIFF') && substr($bytes, 8, 4) === 'WEBP'
            ? 'data:image/webp;base64,' . $encoded : '';
    }
}
