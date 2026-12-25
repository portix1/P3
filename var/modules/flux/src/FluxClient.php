<?php
declare(strict_types=1);

namespace PortixModule\Flux;

/**
 * Lit une adresse saisie par une personne, sans jamais laisser cette adresse atteindre le réseau interne
 * de l'hébergeur : HTTPS seulement, port 443, adresses IP publiques seulement. L'IP contrôlée est celle
 * que cURL utilise ensuite (CURLOPT_RESOLVE), et chaque redirection repasse par les mêmes contrôles.
 */
final class FluxClient
{
    public const MAX_BYTES = 3_000_000;
    private const MAX_REDIRECTS = 4;

    private readonly \Closure $resolver;
    private readonly \Closure $transport;

    /**
     * @param (\Closure(string): list<string>)|null $resolver nom de domaine => adresses IP
     * @param (\Closure(string, string, list<string>, list<string>, int): array{status:int,headers:array<string,string>,body:string})|null $transport
     */
    public function __construct(?\Closure $resolver = null, ?\Closure $transport = null)
    {
        $this->resolver = $resolver ?? self::resolve(...);
        $this->transport = $transport ?? self::curl(...);
    }

    /** Adresse complète et acceptable, ou refus. « www.exemple.org » et « http:// » deviennent « https:// ». */
    public static function normalize(string $address): string
    {
        $address = trim($address);
        // « feed:// » est parfois donné par les navigateurs et les lecteurs de flux.
        $address = (string) preg_replace('~^feed:(//)?(?=https?:)~i', '', $address);
        $address = (string) preg_replace('~^(http|feed)://~i', 'https://', $address);
        if (preg_match('~^[a-z][a-z0-9+.-]*:(?!\d)~i', $address) !== 1) {
            $address = 'https://' . ltrim($address, '/');
        }
        $parts = parse_url($address);
        if (strlen($address) > 1000 || preg_match('/[\x00-\x20\x7f\\\\]/', $address) === 1 || !is_array($parts)
            || strtolower((string) ($parts['scheme'] ?? '')) !== 'https' || isset($parts['user']) || isset($parts['pass'])
            || ($parts['port'] ?? 443) !== 443) {
            throw new FluxException('flux_error_address');
        }
        $host = strtolower((string) ($parts['host'] ?? ''));
        if (preg_match('/[^\x20-\x7e]/', $host) === 1) {
            $host = function_exists('idn_to_ascii') ? (string) idn_to_ascii($host) : '';
        }
        if (strlen($host) > 253 || preg_match('/^(?:[a-z0-9_](?:[a-z0-9_-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]*[a-z0-9]$/D', $host) !== 1) {
            throw new FluxException('flux_error_address');
        }
        // Les lettres accentuées du chemin sont codées ; ce qui l'est déjà ne change pas.
        $encode = static fn (string $text): string => (string) preg_replace_callback(
            '/[^\x21-\x7e]|["<>`{}|^]/', static fn (array $match): string => rawurlencode($match[0]), $text
        );
        return 'https://' . $host . $encode((string) ($parts['path'] ?? '/'))
            . (isset($parts['query']) ? '?' . $encode($parts['query']) : '');
    }

    /**
     * @return array{status:int,url:string,body:string,etag:string,modified:string} status vaut 200 ou 304
     */
    public function get(string $url, string $etag = '', string $modified = '', int $timeout = 8): array
    {
        $deadline = microtime(true) + $timeout;
        $url = self::normalize($url);
        $headers = ['Accept: application/rss+xml, application/atom+xml, application/xml;q=0.9, text/html;q=0.8, */*;q=0.5'];
        if ($etag !== '') {
            $headers[] = 'If-None-Match: ' . $etag;
        }
        if ($modified !== '') {
            $headers[] = 'If-Modified-Since: ' . $modified;
        }
        for ($step = 0; $step <= self::MAX_REDIRECTS; $step++) {
            $left = (int) ceil($deadline - microtime(true));
            if ($left < 1) {
                break;
            }
            $host = (string) parse_url($url, PHP_URL_HOST);
            $addresses = array_slice(($this->resolver)($host), 0, 4);
            if ($addresses === []) {
                throw new FluxException('flux_error_unreachable');
            }
            foreach ($addresses as $address) {
                if (!self::isPublicAddress($address)) {
                    throw new FluxException('flux_error_address');
                }
            }
            $answer = ($this->transport)($url, $host, $addresses, $headers, $left);
            $status = $answer['status'];
            if (in_array($status, [301, 302, 303, 307, 308], true) && ($answer['headers']['location'] ?? '') !== '') {
                $url = self::normalize(self::absolute($answer['headers']['location'], $url));
                continue;
            }
            if ($status === 200 || ($status === 304 && ($etag !== '' || $modified !== ''))) {
                return [
                    'status' => $status, 'url' => $url, 'body' => $answer['body'],
                    'etag' => self::validator($answer['headers']['etag'] ?? ''),
                    'modified' => self::validator($answer['headers']['last-modified'] ?? ''),
                ];
            }
            throw new FluxException($status === 404 || $status === 410 ? 'flux_error_gone' : 'flux_error_refused');
        }
        throw new FluxException('flux_error_unreachable');
    }

    /** Adresse d'un lien, complétée d'après la page qui le contient. */
    public static function absolute(string $link, string $base): string
    {
        $link = trim($link);
        if (preg_match('~^[a-z][a-z0-9+.-]*:~i', $link) === 1) {
            return $link;
        }
        $parts = parse_url($base);
        $origin = ($parts['scheme'] ?? 'https') . '://' . ($parts['host'] ?? '');
        $path = (string) ($parts['path'] ?? '/');
        return match (true) {
            str_starts_with($link, '//') => 'https:' . $link,
            str_starts_with($link, '/') => $origin . $link,
            str_starts_with($link, '?') => $origin . $path . $link,
            default => $origin . substr($path, 0, (int) strrpos($path, '/') + 1) . $link,
        };
    }

    public static function isPublicAddress(string $address): bool
    {
        $packed = @inet_pton($address);
        if ($packed === false) {
            return false;
        }
        if (strlen($packed) === 16) {
            // Seul l'espace public 2000::/3, sans les adresses qui cachent une adresse IPv4 (6to4, Teredo)
            // ni la plage de documentation.
            $first = ord($packed[0]);
            return $first >= 0x20 && $first <= 0x3f && !str_starts_with($packed, "\x20\x02")
                && !str_starts_with($packed, "\x20\x01\x00\x00") && !str_starts_with($packed, "\x20\x01\x0d\xb8")
                && filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
        }
        $number = (int) sprintf('%u', ip2long($address));
        foreach ([['100.64.0.0', 10], ['192.0.0.0', 24], ['192.0.2.0', 24], ['198.18.0.0', 15], ['198.51.100.0', 24], ['203.0.113.0', 24], ['224.0.0.0', 3]] as [$network, $bits]) {
            $shift = 32 - $bits;
            if ($number >> $shift === (int) sprintf('%u', ip2long($network)) >> $shift) {
                return false;
            }
        }
        return filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
    }

    /** @return list<string> */
    private static function resolve(string $host): array
    {
        $addresses = @gethostbynamel($host) ?: [];
        if ($addresses === [] && function_exists('dns_get_record')) {
            $addresses = array_column(@dns_get_record($host, DNS_AAAA) ?: [], 'ipv6');
        }
        return array_values(array_filter($addresses, 'is_string'));
    }

    /** Un en-tête renvoyé plus tard au site : une seule ligne, courte. */
    private static function validator(string $value): string
    {
        return strlen($value) <= 200 && preg_match('/^[\x20-\x7e]*$/D', $value) === 1 ? $value : '';
    }

    /** @return array{status:int,headers:array<string,string>,body:string} */
    private static function curl(string $url, string $host, array $addresses, array $headers, int $timeout): array
    {
        if (!function_exists('curl_init')) {
            throw new FluxException('flux_error_curl');
        }
        $body = '';
        $received = [];
        $tooLarge = false;
        $pinned = array_map(static fn (string $address): string => str_contains($address, ':') ? '[' . $address . ']' : $address, $addresses);
        $handle = curl_init($url);
        curl_setopt_array($handle, [
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_RESOLVE => [$host . ':443:' . implode(',', $pinned)],
            // Un intermédiaire résoudrait lui-même le nom : l'adresse contrôlée ne serait plus celle utilisée.
            CURLOPT_PROXY => '',
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_CONNECTTIMEOUT => min(4, $timeout),
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_ENCODING => '',
            CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; P3-Flux/1.0; +https://github.com/portix1/P3)',
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_HEADERFUNCTION => static function ($handle, string $line) use (&$received): int {
                if (str_contains($line, ':') && count($received) < 100) {
                    [$name, $value] = explode(':', $line, 2);
                    $received[strtolower(trim($name))] = trim($value);
                }
                return strlen($line);
            },
            // Compte les octets une fois décompressés : une petite réponse ne peut pas remplir la mémoire.
            CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$body, &$tooLarge): int {
                if (strlen($body) + strlen($chunk) > self::MAX_BYTES) {
                    $tooLarge = true;
                    return 0;
                }
                $body .= $chunk;
                return strlen($chunk);
            },
        ]);
        $done = curl_exec($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        if ($tooLarge) {
            throw new FluxException('flux_error_large');
        }
        if ($done === false) {
            throw new FluxException('flux_error_unreachable');
        }
        return ['status' => $status, 'headers' => $received, 'body' => $body];
    }
}
