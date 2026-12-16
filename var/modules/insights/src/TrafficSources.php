<?php
declare(strict_types=1);

namespace Portix\Insights;

final class TrafficSources
{
    public const SEARCH = 'search';
    public const AI = 'ai';
    public const SITE = 'site';
    public const INTERNAL = 'internal';
    public const DIRECT = 'direct';
    public const SOCIAL = 'social';
    public const DIRECT_APP = 'direct_app';

    /** Réseaux sociaux reconnus par l'adresse d'origine : motif => réseau. */
    private const SOCIAL_HOSTS = [
        '/(^|\.)(facebook\.com|fb\.com|fb\.me|fb\.watch)$/D' => 'facebook',
        '/(^|\.)instagram\.com$/D' => 'instagram',
        '/(^|\.)(x\.com|twitter\.com|t\.co)$/D' => 'x',
        '/(^|\.)(linkedin\.com|lnkd\.in)$/D' => 'linkedin',
        '/(^|\.)(pinterest\.[a-z.]{2,8}|pin\.it)$/D' => 'pinterest',
        '/(^|\.)reddit\.com$/D' => 'reddit',
        '/(^|\.)(youtube\.com|youtu\.be)$/D' => 'youtube',
        '/(^|\.)tiktok\.com$/D' => 'tiktok',
        '/(^|\.)threads\.(net|com)$/D' => 'threads',
        '/(^|\.)bsky\.app$/D' => 'bluesky',
        '/(^|\.)(whatsapp\.com|wa\.me)$/D' => 'whatsapp',
        '/(^|\.)snapchat\.com$/D' => 'snapchat',
        '/(^|\.)(t\.me|telegram\.org|telegram\.me)$/D' => 'telegram',
    ];

    /** utm_source qui désigne un réseau social : valeur => réseau. */
    private const SOCIAL_UTM = [
        'facebook' => 'facebook', 'fb' => 'facebook', 'instagram' => 'instagram', 'ig' => 'instagram',
        'x' => 'x', 'twitter' => 'x', 'linkedin' => 'linkedin', 'pinterest' => 'pinterest',
        'reddit' => 'reddit', 'youtube' => 'youtube', 'tiktok' => 'tiktok', 'threads' => 'threads',
        'bluesky' => 'bluesky', 'whatsapp' => 'whatsapp', 'snapchat' => 'snapchat',
        'telegram' => 'telegram', 'mastodon' => 'mastodon',
    ];

    /** Signatures des navigateurs intégrés aux applications des réseaux : motif => réseau. */
    private const SOCIAL_AGENTS = [
        '/FBAN|FBAV|FB_IAB|FBIOS|FB4A|FBSV/' => 'facebook',
        '/Instagram/i' => 'instagram',
        '/LinkedInApp/' => 'linkedin',
        '/Pinterest\//' => 'pinterest',
        '/Snapchat/i' => 'snapchat',
        '/WhatsApp/i' => 'whatsapp',
        '/TikTok|musical_ly|BytedanceWebview/i' => 'tiktok',
        '/Twitter for|TwitterAndroid/' => 'x',
    ];

    /** Navigateur intégré à une application, sans réseau identifié. */
    private const APP_AGENTS = '/; wv\)|\bLine\/|GSA\/|Messenger|\bMicroMessenger\/|\bKAKAOTALK\b|\bNAVER\(inapp'
        . '|(iPhone|iPad|iPod).*AppleWebKit(?!.*Safari)/';

    /** Assistants d'IA, examinés avant les moteurs (gemini.google.com avant google.). */
    private const AI_HOSTS = '/(^|\.)(chatgpt\.com|chat\.openai\.com|openai\.com|perplexity\.ai'
        . '|copilot\.microsoft\.com|gemini\.google\.com|bard\.google\.com|claude\.ai|chat\.mistral\.ai'
        . '|chat\.deepseek\.com|you\.com|phind\.com|meta\.ai|grok\.com)$/D';

    private const SEARCH_HOSTS = '/(^|\.)(google\.[a-z.]{2,8}|bing\.com|duckduckgo\.com|ecosia\.org|qwant\.com'
        . '|search\.yahoo\.com|yahoo\.[a-z.]{2,8}|yandex\.[a-z.]{2,8}|baidu\.com|startpage\.com'
        . '|search\.brave\.com|lilo\.org|mojeek\.com|search\.lilo\.org|yep\.com|kagi\.com|seznam\.cz)$/D';

    private static function host(string $value): string
    {
        $host = strtolower((string) parse_url('http://' . $value, PHP_URL_HOST));
        return preg_replace('/^www\./', '', rtrim($host, '.')) ?? $host;
    }

    public static function classify(string $referrer, string $siteHost): string
    {
        if ($referrer === 'internal' || (self::host($referrer) !== '' && self::host($referrer) === self::host($siteHost))) {
            return 'internal';
        }
        return $referrer;
    }

    /**
     * Range une provenance déjà classée par classify() et, s'il existe,
     * le paramètre utm_source de l'adresse d'entrée.
     */
    public static function category(string $referrer, ?string $utmSource = null): string
    {
        if ($referrer === 'internal') {
            return self::INTERNAL;
        }
        if ($referrer !== 'direct' && $referrer !== '') {
            $host = self::host($referrer);
            if (preg_match(self::AI_HOSTS, $host) === 1) {
                return self::AI;
            }
            if (preg_match(self::SEARCH_HOSTS, $host) === 1) {
                return self::SEARCH;
            }
        }
        if ($utmSource !== null && preg_match(self::AI_HOSTS, self::host($utmSource)) === 1) {
            return self::AI;
        }
        return $referrer === 'direct' || $referrer === '' ? self::DIRECT : self::SITE;
    }

    /**
     * Provenance complète d'un lecteur à sa première page vue.
     *
     * @return array{category: string, network: ?string} réseau : facebook, instagram…, ou null
     */
    public static function detect(
        string $referrer,
        ?string $utmSource = null,
        string $agent = '',
        bool $clickId = false
    ): array {
        $category = self::category($referrer, $utmSource);
        if ($category === self::INTERNAL || $category === self::SEARCH || $category === self::AI) {
            return ['category' => $category, 'network' => null];
        }
        $network = null;
        if ($referrer !== 'direct' && $referrer !== '') {
            $host = self::host($referrer);
            foreach (self::SOCIAL_HOSTS as $pattern => $name) {
                if (preg_match($pattern, $host) === 1) {
                    $network = $name;
                    break;
                }
            }
        }
        $network ??= $utmSource !== null ? (self::SOCIAL_UTM[$utmSource] ?? null) : null;
        if ($network === null && $clickId) {
            $network = 'facebook';
        }
        if ($network === null) {
            foreach (self::SOCIAL_AGENTS as $pattern => $name) {
                if (preg_match($pattern, $agent) === 1) {
                    $network = $name;
                    break;
                }
            }
        }
        if ($network !== null) {
            return ['category' => self::SOCIAL, 'network' => $network];
        }
        if ($category === self::DIRECT && preg_match(self::APP_AGENTS, $agent) === 1) {
            return ['category' => self::DIRECT_APP, 'network' => null];
        }
        return ['category' => $category, 'network' => null];
    }

    /**
     * Libellé « source / support / campagne » des paramètres utm, sans parties absentes.
     * Chaque partie doit être valide ; null si aucune utm_source valide.
     */
    public static function utmLabel(mixed $source, mixed $medium = null, mixed $campaign = null): ?string
    {
        $source = self::utmSource($source);
        if ($source === null) {
            return null;
        }
        $parts = [$source];
        foreach ([$medium, $campaign] as $value) {
            $value = self::utmSource($value);
            if ($value !== null) {
                $parts[] = $value;
            }
        }
        return implode(' / ', $parts);
    }

    /** Valeur utm_source conservée, ou null si absente ou invalide. */
    public static function utmSource(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $value = strtolower(trim($value));
        return preg_match('/^[a-z0-9._-]{1,64}$/D', $value) === 1 ? $value : null;
    }

    /** @return list<string> */
    public static function categories(): array
    {
        return [self::SEARCH, self::AI, self::SOCIAL, self::SITE, self::INTERNAL, self::DIRECT_APP, self::DIRECT];
    }
}
