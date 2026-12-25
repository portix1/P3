<?php
declare(strict_types=1);

namespace PortixModule\Nouveautes;

/** Lit les nouvelles publiques des dépôts de P3 et les garde en mémoire dans var/sys/nouveautes.json. */
final class GithubNews
{
    private const TTL = 900;
    private const MANUAL_DELAY = 60;
    private const LIMIT = 60;

    public function __construct(private readonly string $moduleDirectory)
    {
    }

    /** @return list<array{kind:string,title:string,version:string,date:string,text:string,url:string}> */
    public function items(int $limit = self::LIMIT, string $kind = ''): array
    {
        $state = $this->state();
        $items = $state['items'];
        $seed = json_decode((string) @file_get_contents($this->moduleDirectory . '/seed.json'), true);
        $seed = self::valid(is_array($seed) ? $seed : []);
        if ($items === []) {
            $items = $seed;
        } else {
            // Les résumés réécrits pour le public, livrés avec le module, passent avant le texte technique.
            $texts = [];
            foreach ($seed as $item) {
                $texts[$item['kind'] . ' ' . $item['title']] = $item['text'];
            }
            foreach ($items as &$item) {
                $text = $texts[$item['kind'] . ' ' . $item['title']] ?? '';
                $item['text'] = $text !== '' ? $text : $item['text'];
            }
            unset($item);
        }
        if ($kind !== '') {
            $items = array_values(array_filter($items, static fn (array $item): bool => $item['kind'] === $kind));
        }
        return array_slice($items, 0, max(0, $limit));
    }

    public function latestVersion(): string
    {
        return $this->items(1, 'p3')[0]['version'] ?? '';
    }

    /** Programme une vérification après l'envoi de la page, au plus une fois par quart d'heure pour tout le site. */
    public function refreshLater(): void
    {
        if (PHP_SAPI === 'cli' || $this->state()['next'] > time()) {
            return;
        }
        register_shutdown_function(function (): void {
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }
            foreach (['fastcgi_finish_request', 'litespeed_finish_request'] as $finish) {
                if (function_exists($finish)) {
                    $finish();
                    break;
                }
            }
            try {
                $this->refresh();
            } catch (\Throwable $error) {
                error_log('Nouvelles de GitHub : ' . $error->getMessage());
            }
        });
    }

    /**
     * Interroge GitHub si le délai est passé. Le bouton « Actualiser » n'attend qu'une minute depuis la dernière demande.
     * Renvoie « fresh », « recent » (rien demandé) ou « failed ».
     */
    public function refresh(bool $manual = false): string
    {
        $state = $this->state();
        $now = time();
        if ($manual ? $state['checked'] > $now - self::MANUAL_DELAY : $state['next'] > $now) {
            return 'recent';
        }
        $slot = ['next' => $now + self::TTL, 'checked' => $now];
        // Réserve le créneau avant l'appel : les visites simultanées n'interrogent pas GitHub à leur tour.
        \PortixSettings::write('nouveautes', $slot + ['items' => $state['items']], $this->root());
        $engine = self::get('https://api.github.com/repos/portix1/P3/releases?per_page=30', 2_000_000);
        $installer = self::get('https://api.github.com/repos/portix1/P3-Installer/releases?per_page=10', 1_000_000);
        $catalogue = self::get('https://raw.githubusercontent.com/portix1/P3-Extensions/main/catalogue.json', 8_000_000);
        if ($engine === null && $installer === null && $catalogue === null) {
            return 'failed';
        }
        $kept = static fn (array $kinds): array => array_values(array_filter(
            $state['items'], static fn (array $item): bool => in_array($item['kind'], $kinds, true)
        ));
        $items = array_merge(
            $engine === null ? $kept(['p3']) : self::releases($engine, 'p3', 'P3'),
            $installer === null ? $kept(['installeur']) : self::releases($installer, 'installeur', 'Installeur'),
            $catalogue === null ? $kept(['fonction', 'theme']) : self::extensions($catalogue)
        );
        usort($items, static fn (array $a, array $b): int => [$b['date'], $b['version']] <=> [$a['date'], $a['version']]);
        $items = array_slice(self::valid($items), 0, self::LIMIT);
        if ($items === []) {
            return 'failed';
        }
        \PortixSettings::write('nouveautes', $slot + ['items' => $items], $this->root());
        return $engine === null || $installer === null || $catalogue === null ? 'failed' : 'fresh';
    }

    /** @return array{next:int,checked:int,items:list<array<string,string>>} */
    private function state(): array
    {
        $state = \PortixSettings::read('nouveautes', ['next' => 0, 'checked' => 0, 'items' => []], $this->root());
        return ['next' => (int) $state['next'], 'checked' => (int) ($state['checked'] ?? 0), 'items' => self::valid(is_array($state['items']) ? $state['items'] : [])];
    }

    /** Chemin absolu : après l'envoi de la page, PHP peut avoir changé de dossier courant. */
    private function root(): string
    {
        return dirname($this->moduleDirectory, 3);
    }

    /** @return list<array<string,string>> Les versions de P3 et les ajouts récents, à parts égales. */
    public function highlights(int $each = 3): array
    {
        $extras = array_filter($this->items(), static fn (array $item): bool => $item['kind'] !== 'p3');
        $chosen = array_merge($this->items($each, 'p3'), array_slice(array_values($extras), 0, $each));
        usort($chosen, static fn (array $a, array $b): int => $b['date'] <=> $a['date']);
        return $chosen;
    }

    private static function get(string $url, int $limit): ?array
    {
        $body = null;
        if (function_exists('curl_init')) {
            $handle = curl_init($url);
            curl_setopt_array($handle, [
                CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8, CURLOPT_CONNECTTIMEOUT => 4,
                CURLOPT_USERAGENT => 'P3-Nouveautes', CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
                CURLOPT_HTTPHEADER => ['Accept: application/vnd.github+json'],
            ]);
            $answer = curl_exec($handle);
            if (is_string($answer) && (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE) === 200) {
                $body = $answer;
            }
        } else {
            $context = stream_context_create(['http' => [
                'timeout' => 8, 'follow_location' => 0, 'header' => "User-Agent: P3-Nouveautes\r\nAccept: application/vnd.github+json\r\n",
            ]]);
            $answer = @file_get_contents($url, false, $context, 0, $limit + 1);
            $body = is_string($answer) ? $answer : null;
        }
        if ($body === null || strlen($body) > $limit) {
            return null;
        }
        $data = json_decode($body, true);
        return is_array($data) ? $data : null;
    }

    private static function releases(array $releases, string $kind, string $name): array
    {
        $items = [];
        foreach ($releases as $release) {
            if (!is_array($release) || !empty($release['draft']) || !empty($release['prerelease'])
                || preg_match('/^v(\d+\.\d+\.\d+)$/D', (string) ($release['tag_name'] ?? ''), $tag) !== 1) {
                continue;
            }
            $items[] = [
                'kind' => $kind, 'title' => $name . ' ' . $tag[1], 'version' => $tag[1],
                'date' => substr((string) ($release['published_at'] ?? ''), 0, 10),
                'text' => self::summary((string) ($release['body'] ?? '')),
                'url' => (string) ($release['html_url'] ?? ''),
            ];
        }
        return $items;
    }

    /** Le texte écrit à la main d'abord ; à défaut, les intitulés des changements fusionnés. */
    public static function summary(string $body): string
    {
        $body = str_replace("\r", '', $body);
        $body = (string) preg_replace('/^\W*Full Changelog\W.*$/mi', '', $body);
        $parts = preg_split('/^#+\s*What.s Changed.*$/mi', $body, 2) ?: [$body];
        $written = self::plain($parts[0]);
        $written = (string) preg_replace('/^P3 \d+\.\d+\.\d+\s*[:,–—-]\s*/u', '', $written);
        $written = mb_strtoupper(mb_substr($written, 0, 1)) . mb_substr($written, 1);
        if (mb_strlen($written) > 20) {
            return self::shorten($written);
        }
        $changes = [];
        preg_match_all('/^\*\s+(.+?)\s+by\s+@\S+\s+in\s+\S+$/m', $parts[1] ?? '', $found);
        foreach ($found[1] as $title) {
            $title = self::plain($title);
            if (preg_match('/^(documentation|plan technique|docs?)\b/iu', $title) === 1) {
                continue;
            }
            $title = (string) preg_replace('/^P3 \d+\.\d+\.\d+\s*[:,–—-]\s*/u', '', $title);
            $changes[] = mb_strtoupper(mb_substr($title, 0, 1)) . mb_substr($title, 1);
        }
        return self::shorten(implode('. ', $changes) . ($changes === [] ? '' : '.'));
    }

    private static function plain(string $markdown): string
    {
        $text = (string) preg_replace(['/!\[[^\]]*\]\([^)]*\)/', '/\[([^\]]+)\]\([^)]*\)/', '/^\s*#+\s.*$/m', '/^\s*[*-]\s+/m', '/[*_`]{1,3}/', '/<[^>]*>/'], ['', '$1', '', '', '', ''], $markdown);
        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    private static function shorten(string $text, int $limit = 200): string
    {
        if (mb_strlen($text) <= $limit) {
            return $text;
        }
        $cut = mb_substr($text, 0, $limit);
        if (preg_match('/^.{60,}[.!?](?=\s)/su', $cut, $sentences) === 1) {
            return $sentences[0];
        }
        $space = mb_strrpos($cut, ' ');
        return rtrim($space === false ? $cut : mb_substr($cut, 0, $space), ' ,;:.') . '…';
    }

    /** Une entrée par fonction ou thème : sa version la plus récente dans la liste officielle. */
    private static function extensions(array $catalogue): array
    {
        $payload = $catalogue['payload'] ?? null;
        if (is_string($payload)) {
            $decoded = base64_decode($payload, true);
            $payload = json_decode($decoded === false ? $payload : $decoded, true);
        }
        $latest = [];
        foreach (is_array($payload) && is_array($payload['packages'] ?? null) ? $payload['packages'] : [] as $package) {
            $kind = ['module' => 'fonction', 'theme' => 'theme'][$package['kind'] ?? ''] ?? '';
            $version = (string) ($package['version'] ?? '');
            if ($kind === '' || $version === '') {
                continue;
            }
            $key = $kind . ':' . ($package['id'] ?? '');
            if (isset($latest[$key]) && version_compare($latest[$key]['version'], $version, '>=')) {
                continue;
            }
            $latest[$key] = [
                'kind' => $kind, 'title' => (string) ($package['name'] ?? '') . ' ' . $version, 'version' => $version,
                'date' => (string) ($package['released_at'] ?? ''), 'text' => self::shorten(self::plain((string) ($package['notes'] ?? ''))),
                'url' => 'https://github.com/portix1/P3-Extensions',
            ];
        }
        return array_values($latest);
    }

    private static function valid(array $items): array
    {
        $valid = [];
        foreach ($items as $item) {
            if (!is_array($item) || !in_array($item['kind'] ?? '', ['p3', 'installeur', 'fonction', 'theme'], true)
                || preg_match('/^\d{4}-\d{2}-\d{2}$/D', (string) ($item['date'] ?? '')) !== 1 || trim((string) ($item['title'] ?? '')) === '') {
                continue;
            }
            $url = (string) ($item['url'] ?? '');
            $valid[] = [
                'kind' => (string) $item['kind'], 'title' => mb_substr((string) $item['title'], 0, 120),
                'version' => mb_substr((string) ($item['version'] ?? ''), 0, 20), 'date' => (string) $item['date'],
                'text' => mb_substr((string) ($item['text'] ?? ''), 0, 400),
                'url' => preg_match('~^https://github\.com/portix1/[A-Za-z0-9._/-]*$~D', $url) === 1 ? $url : 'https://github.com/portix1/P3',
            ];
        }
        return $valid;
    }
}
