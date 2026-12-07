<?php
/** Shared HTTP security rules for Portix. */
final class PortixSecurity
{
    private static ?\Portix\Security\RateLimiter $rateLimiter = null;

    public static function configureRateLimiter(\PDO $pdo)
    {
        self::$rateLimiter = new \Portix\Security\RateLimiter($pdo);
        if (mt_rand(1, 1000) === 1) {
            self::$rateLimiter->purge();
        }
    }

    private static function rateLimiter()
    {
        if (!self::$rateLimiter instanceof \Portix\Security\RateLimiter) {
            throw new \RuntimeException('Le limiteur de requêtes Portix n’est pas initialisé.');
        }
        return self::$rateLimiter;
    }

    private static function clientIp()
    {
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
        return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : 'unknown';
    }

    private static function rateKey($scope, $value)
    {
        return (string) $scope . ':' . hash('sha256', (string) $value);
    }

    /** How long the intervention mode stays open, with no automatic extension. */
    public const INTERVENTION_SECONDS = 900;

    /**
     * Intervention mode (like "sudo"): risky actions need the password to have been typed again
     * in the last 15 minutes. The state lives in the session and is tied to the account and to
     * its auth_version, so signing out or changing the password closes it.
     */
    public static function interventionRemaining($user): int
    {
        $state = $_SESSION['intervention'] ?? null;
        if (!is_array($state) || !is_object($user) || !method_exists($user, 'pseudo') || !method_exists($user, 'authVersion')) {
            return 0;
        }
        if (($state['pseudo'] ?? null) !== $user->pseudo() || (int) ($state['auth_version'] ?? 0) !== $user->authVersion()) {
            return 0;
        }
        return max(0, (int) ($state['until'] ?? 0) - time());
    }

    public static function interventionIsOpen($user): bool
    {
        return self::interventionRemaining($user) > 0;
    }

    /** Call only after the password has been checked. */
    public static function openIntervention($user): void
    {
        if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
            session_regenerate_id(true);
        }
        $_SESSION['intervention'] = [
            'pseudo' => $user->pseudo(),
            'auth_version' => $user->authVersion(),
            'until' => time() + self::INTERVENTION_SECONDS,
        ];
        if (session_status() === PHP_SESSION_ACTIVE) {
            self::rotateCsrfToken();
        }
    }

    public static function closeIntervention(): void
    {
        unset($_SESSION['intervention']);
    }

    /** Back-office addresses only (relative, never an external site). */
    public static function safeInterventionReturn($url): string
    {
        $url = is_string($url) ? trim($url) : '';
        if (preg_match('/^Admin(?:-[A-Za-z0-9_%.]+)*\.html(?:\?[A-Za-z0-9_=&.%-]*)?(?:#[A-Za-z0-9_-]*)?$/D', $url) !== 1) {
            return 'Admin.html';
        }
        return $url;
    }

    public static function interventionUrl($returnUrl = ''): string
    {
        return 'Admin-intervention.html?retour=' . rawurlencode(self::safeInterventionReturn($returnUrl));
    }

    /**
     * Stops a risky action unless the intervention mode is open. On the web the person is sent to
     * the opening screen (the action is not run and is to be started again afterwards); in tests
     * (CLI) an exception is thrown instead.
     */
    public static function requireIntervention($user, $returnUrl = '')
    {
        if (self::interventionIsOpen($user)) {
            return;
        }
        if (PHP_SAPI === 'cli') {
            throw new \RuntimeException('intervention_required');
        }
        if ($returnUrl === '') {
            $returnUrl = basename((string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH));
        }
        header('Location: ' . self::interventionUrl((string) $returnUrl), true, 303);
        exit;
    }

    public static function csrfToken()
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return '';
        }
        if (!is_string($_SESSION['csrf_token'] ?? null) || $_SESSION['csrf_token'] === '') {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return (string) $_SESSION['csrf_token'];
    }

    public static function rotateCsrfToken(): string
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            throw new RuntimeException('Session inactive.');
        }
        return $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    public static function csrfIsValid($token = null)
    {
        if ($token === null) {
            $token = isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '';
        }
        return isset($_SESSION['csrf_token'])
            && is_string($_SESSION['csrf_token']) && $_SESSION['csrf_token'] !== ''
            && is_string($token)
            && hash_equals($_SESSION['csrf_token'], $token);
    }

    public static function requirePostWithCsrf()
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            throw new RuntimeException('Cette action exige une requête POST.');
        }
        if (!self::csrfIsValid()) {
            throw new RuntimeException('Jeton de formulaire invalide. Rechargez la page.');
        }
    }

    public static function hasRole($user, $role)
    {
        if (!is_object($user)) {
            return false;
        }
        $methods = array(
            'admin' => 'isAdmin',
            'redactor' => 'isRedactor',
        );
        if (!isset($methods[$role]) || !method_exists($user, $methods[$role])) {
            return false;
        }
        return (bool) $user->{$methods[$role]}();
    }

    public static function requireRole($user, $role)
    {
        if (!self::hasRole($user, $role)) {
            throw new RuntimeException('Accès refusé.');
        }
    }

    /**
     * Checks the waiting time and, when there is none, reserves the attempt in the same transaction.
     * Without the reservation, simultaneous requests all passed the check before the first failure
     * was recorded. Returns the number of seconds to wait, zero when the attempt may proceed.
     */
    public static function reserveLoginAttempt($pseudo = '')
    {
        return self::rateLimiter()->reserve([
            self::rateKey('login-account', strtolower(trim((string) $pseudo))),
            self::rateKey('login-ip', self::clientIp()),
        ]);
    }

    /**
     * Does the same work as checking a real password, so that the response time does not tell
     * whether an account exists (or still has an old MD5 password). A random delay would be averaged
     * away over repeated requests; equal work is not.
     */
    public static function equalizePasswordWork($password)
    {
        password_hash((string) $password, PASSWORD_DEFAULT);
    }

    public static function recordLoginFailure($pseudo = '')
    {
        return self::rateLimiter()->recordFailures([
            self::rateKey('login-account', strtolower(trim((string) $pseudo))),
            self::rateKey('login-ip', self::clientIp()),
        ], 10, 1, 30, 900);
    }

    public static function clearLoginFailures($pseudo = '')
    {
        self::rateLimiter()->clear(
            self::rateKey('login-account', strtolower(trim((string) $pseudo)))
        );
        // The address keeps its failure history but is no longer held by this successful attempt.
        self::rateLimiter()->release([self::rateKey('login-ip', self::clientIp())]);
    }

    public static function consumeContactRateLimit()
    {
        return self::rateLimiter()->consumeMany([
            self::rateKey('contact-ip', self::clientIp()),
        ], 60, 1);
    }

    /** Page of an invitation: one attempt per second per address, and a growing delay after wrong links. */
    public static function reserveInvitationAttempt()
    {
        return self::rateLimiter()->reserve([self::rateKey('invitation-ip', self::clientIp())]);
    }

    public static function recordInvitationFailure()
    {
        return self::rateLimiter()->recordFailures([self::rateKey('invitation-ip', self::clientIp())], 10, 1, 30, 900);
    }

    public static function consumePasswordResetRateLimit($email)
    {
        return self::rateLimiter()->consumeMany([
            self::rateKey('reset-email', strtolower(trim((string) $email))),
            self::rateKey('reset-ip', self::clientIp()),
        ], 60, 1);
    }

    public static function safeFilename($name)
    {
        $name = trim(str_replace('\\', '/', (string) $name));
        if ($name === '' || basename($name) !== $name || strpos($name, "\0") !== false) {
            throw new InvalidArgumentException('Nom de fichier invalide.');
        }
        return $name;
    }

    public static function sendHeaders()
    {
        if (headers_sent()) {
            return;
        }
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('X-Frame-Options: DENY');
        header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
        header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; "
            . "style-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net/npm/katex@0.18.9/dist/katex.min.css https://fonts.googleapis.com; "
            . "font-src 'self' https://fonts.gstatic.com https://cdn.jsdelivr.net/npm/katex@0.18.9/dist/fonts/; "
            . "script-src 'self' https://cdn.jsdelivr.net/npm/katex@0.18.9/dist/katex.min.js; "
            . "frame-src https://www.youtube-nocookie.com https://player.vimeo.com https://www.dailymotion.com; "
            . "object-src 'none'; base-uri 'self'; frame-ancestors 'none'; form-action 'self'");
        if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
            header('Strict-Transport-Security: max-age=31536000');
        }
    }
}
