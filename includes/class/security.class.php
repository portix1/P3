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

    /** Validity of a password confirmation that was given in the background (single use). */
    public const CONFIRMATION_SECONDS = 120;
    /** Validity of the follow-up of a two-step gesture (analyse then install, remove then confirm). */
    public const FOLLOW_UP_SECONDS = 600;

    /**
     * Password confirmation (P3 1.5.0, replaces the intervention mode of 1.4.0): a sensitive action is
     * run only if the password was typed for this very action. Two ways to prove it, both single use:
     * - p3_confirm: a token delivered by Admin-confirm.html after a correct password (the window of
     *   var/admin/confirm.js asks it in the background, then sends the form unchanged);
     * - p3_confirm_password: the password itself, sent with the form (tests, scripts).
     * Nothing stays open afterwards: the next sensitive action asks again.
     */
    public static function verifyPassword($user, string $password): bool
    {
        if ($password === '' || !is_object($user) || !method_exists($user, 'verifyPassword')) {
            return false;
        }
        return (bool) $user->verifyPassword($password);
    }

    /**
     * Checks the password with the attempt limiter shared with the login screen.
     *
     * @throws \RuntimeException confirmation_wait:<seconds> or confirmation_bad_password
     */
    public static function checkPasswordLimited($user, string $password): void
    {
        $scope = 'confirm:' . (is_object($user) && method_exists($user, 'pseudo') ? $user->pseudo() : '');
        $wait = self::reserveLoginAttempt($scope);
        if ($wait > 0) {
            throw new \RuntimeException('confirmation_wait:' . $wait);
        }
        if (!self::verifyPassword($user, $password)) {
            self::recordLoginFailure($scope);
            throw new \RuntimeException('confirmation_bad_password');
        }
        self::clearLoginFailures($scope);
    }

    /** Gives a single-use authorization for $action; returns its token. Call only after the password was checked. */
    public static function issueConfirmation($user, string $action): string
    {
        $token = bin2hex(random_bytes(24));
        $now = time();
        $kept = [];
        foreach ((array) ($_SESSION['confirmations'] ?? []) as $key => $entry) {
            if (is_array($entry) && (int) ($entry['until'] ?? 0) > $now) { $kept[$key] = $entry; }
        }
        $kept[$token] = [
            'pseudo' => $user->pseudo(), 'auth_version' => $user->authVersion(), 'action' => $action,
            'until' => $now + self::CONFIRMATION_SECONDS,
        ];
        $_SESSION['confirmations'] = array_slice($kept, -20, null, true);
        return $token;
    }

    private static function consumeToken($user, string $action, string $token): bool
    {
        $entry = $_SESSION['confirmations'][$token] ?? null;
        unset($_SESSION['confirmations'][$token]);
        return is_array($entry) && $entry['action'] === $action && (int) $entry['until'] >= time()
            && $entry['pseudo'] === $user->pseudo() && (int) $entry['auth_version'] === $user->authVersion();
    }

    /**
     * Second step of a gesture whose first step was confirmed (theme: analysis, then installation): the
     * next POST of this page that carries $field = $value passes the gate without a new password, once,
     * within ten minutes.
     */
    public static function grantFollowUp($user, string $routeId, string $field, string $value): void
    {
        $_SESSION['confirm_follow_up'] = [[
            'route' => $routeId, 'field' => $field, 'value' => $value,
            'pseudo' => $user->pseudo(), 'auth_version' => $user->authVersion(),
            'until' => time() + self::FOLLOW_UP_SECONDS,
        ]];
    }

    private static function consumeFollowUp($user, string $routeId): bool
    {
        foreach ((array) ($_SESSION['confirm_follow_up'] ?? []) as $index => $entry) {
            if (is_array($entry) && ($entry['route'] ?? '') === $routeId && (int) ($entry['until'] ?? 0) >= time()
                && ($_POST[(string) $entry['field']] ?? null) === $entry['value']
                && $entry['pseudo'] === $user->pseudo() && (int) $entry['auth_version'] === $user->authVersion()) {
                unset($_SESSION['confirm_follow_up'][$index]);
                return true;
            }
        }
        return false;
    }

    /**
     * Stops a sensitive action unless the password was confirmed for it.
     *
     * @throws \RuntimeException confirmation_required, confirmation_bad_password or confirmation_wait:<seconds>
     */
    /** P3 1.5.1 : rejeu d'une tâche validée (mot de passe déjà saisi au récapitulatif). */
    private static bool $replaying = false;

    /** @var (callable(string): void)|null mise en file d'une action protégée (posée par le moteur) */
    private static $taskQueue = null;

    public static function beginReplay(): void
    {
        self::$replaying = true;
    }

    public static function isReplaying(): bool
    {
        return self::$replaying;
    }

    public static function setTaskQueue(?callable $queue): void
    {
        self::$taskQueue = $queue;
    }

    /**
     * Met en file l'action protégée en cours, au lieu de l'exécuter (P3 1.5.1). Le gestionnaire posé par le
     * moteur garde la requête puis, sur le site, renvoie la personne vers sa page avec un message ; sans
     * gestionnaire (tests), rien n'est gardé.
     *
     * @throws \RuntimeException task_queued
     */
    public static function queueTask(string $action): void
    {
        if (self::$taskQueue !== null) {
            (self::$taskQueue)($action);
        }
        throw new \RuntimeException('task_queued');
    }

    public static function requireConfirmation($user, string $action = 'config.post'): void
    {
        if (self::$replaying) {
            return;
        }
        $granted = false;
        $token = $_POST['p3_confirm'] ?? '';
        if (is_object($user) && method_exists($user, 'authVersion')) {
            if (is_string($token) && $token !== '') {
                $granted = self::consumeToken($user, $action, $token);
            } elseif (is_string($_POST['p3_confirm_password'] ?? null) && $_POST['p3_confirm_password'] !== '') {
                self::checkPasswordLimited($user, (string) $_POST['p3_confirm_password']);
                $granted = true;
            }
        }
        if (!$granted) {
            // P3 1.5.1 : la validation elle-même n'entre pas dans la file ; toute autre action protégée y entre.
            if ($action !== 'settings.apply' && self::$taskQueue !== null) {
                self::queueTask($action);
            }
            throw new \RuntimeException('confirmation_required');
        }
    }

    /**
     * Gate of the engine for a POST on a Configuration page. A page that confirms by itself (module,
     * theme, safety...) names its action: its token or follow-up is left for it and checked there. Any other
     * page is a sensitive action named "config.post", confirmed here (single use).
     *
     * @throws \RuntimeException when nothing proves that the password was typed
     */
    public static function requireGate($user, string $routeId = ''): void
    {
        if (self::$replaying) {
            return;
        }
        if (!is_object($user) || !method_exists($user, 'authVersion')) {
            throw new \RuntimeException('confirmation_required');
        }
        $token = $_POST['p3_confirm'] ?? '';
        if (is_string($token) && $token !== '') {
            $entry = $_SESSION['confirmations'][$token] ?? null;
            if (is_array($entry) && ($entry['action'] ?? '') !== 'config.post' && (int) ($entry['until'] ?? 0) >= time()
                && $entry['pseudo'] === $user->pseudo() && (int) $entry['auth_version'] === $user->authVersion()) {
                return;
            }
            self::requireConfirmation($user, 'config.post');
            return;
        }
        if (self::consumeFollowUp($user, $routeId)) {
            return;
        }
        self::requireConfirmation($user, 'config.post');
    }

    /** @deprecated 1.5.0: kept one version for third-party modules; asks the password for every call. */
    public static function requireIntervention($user, $returnUrl = '')
    {
        self::requireConfirmation($user, 'config.post');
    }

    /** @deprecated 1.5.0: there is no intervention mode any more. */
    public static function interventionIsOpen($user): bool
    {
        return false;
    }

    /** @deprecated 1.5.0 */
    public static function interventionRemaining($user): int
    {
        return 0;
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

    /** 1.5.9 : un e-mail d'essai par minute et par compte. */
    public static function consumeMailTestRateLimit($pseudo)
    {
        return self::rateLimiter()->consumeMany([self::rateKey('mail-test', strtolower((string) $pseudo))], 60, 1);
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
        header(self::contentSecurityPolicy());
        if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
            header('Strict-Transport-Security: max-age=31536000');
        }
    }

    /**
     * 1.7.0 : l'éditeur de thème affiche le site dans un cadre du même site. $framed : la page d'aperçu
     * accepte d'être encadrée ; $frames : la page de l'éditeur accepte d'encadrer. Partout ailleurs,
     * le cadre reste interdit.
     */
    public static function allowSameOriginFrame(bool $framed, bool $frames = false): void
    {
        if (headers_sent()) {
            return;
        }
        header('X-Frame-Options: ' . ($framed ? 'SAMEORIGIN' : 'DENY'));
        header(self::contentSecurityPolicy($framed, $frames));
    }

    public static function contentSecurityPolicy(bool $framed = false, bool $frames = false): string
    {
        return "Content-Security-Policy: default-src 'self'; img-src 'self' data:; "
            . "style-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net/npm/katex@0.18.9/dist/katex.min.css https://fonts.googleapis.com; "
            . "font-src 'self' https://fonts.gstatic.com https://cdn.jsdelivr.net/npm/katex@0.18.9/dist/fonts/; "
            . "script-src 'self' https://cdn.jsdelivr.net/npm/katex@0.18.9/dist/katex.min.js; "
            . "frame-src " . ($frames ? "'self' " : '') . "https://www.youtube-nocookie.com https://player.vimeo.com https://www.dailymotion.com; "
            . "object-src 'none'; base-uri 'self'; frame-ancestors " . ($framed ? "'self'" : "'none'") . "; form-action 'self'";
    }
}
