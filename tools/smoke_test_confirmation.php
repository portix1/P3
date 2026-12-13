<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
$source = dirname(__DIR__);
require $source . '/bootstrap/autoload.php';
require $source . '/includes/class/settings.class.php';

$fixture = sys_get_temp_dir() . '/p3-confirmation-' . bin2hex(random_bytes(6));
mkdir($fixture, 0770, true);
$skip = ['.git', 'database', 'sessions', 'tmp', 'dist', 'var/private', 'var/sys', 'var/uploads', 'var/cache', 'var/modules/home'];
$copy = static function (string $from, string $to, string $relative = '') use (&$copy, $skip): void {
    foreach (scandir($from) ?: [] as $name) {
        if ($name === '.' || $name === '..') { continue; }
        $rel = ltrim($relative . '/' . $name, '/');
        if (in_array($rel, $skip, true) || is_link($from . '/' . $name)) { continue; }
        if (is_dir($from . '/' . $name)) { @mkdir($to . '/' . $name, 0770, true); $copy($from . '/' . $name, $to . '/' . $name, $rel); }
        else { copy($from . '/' . $name, $to . '/' . $name); }
    }
};
$check = static function (bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } };
$server = null; $db = null; $repos = null; $status = 0;
try {
    $copy($source, $fixture);
    $db = new Portix\Infrastructure\Database($fixture . '/database/confirmation-test.sqlite');
    (new Portix\Infrastructure\Migrator($db))->migrate();
    $repos = new Portix\Repository\RepositoryRegistry($db);
    $installer = new Portix\Module\ModuleInstaller($db, $repos->modules());
    foreach (glob($fixture . '/var/modules/*/desc.xml') ?: [] as $file) {
        $manifest = Portix\Module\ModuleManifest::fromXml($file, basename(dirname($file)));
        if ($manifest['schema_format'] === 'desc-csv' && !is_dir(dirname($file) . '/database')) { mkdir(dirname($file) . '/database', 0770, true); }
        $installer->installDirectory(dirname($file));
    }
    $hash = password_hash('un-mot-de-passe-solide', PASSWORD_DEFAULT);
    $repos->users()->create('alice', $hash, 'alice@example.test', 'Durand', 'Alice', true, true);
    $repos->users()->create('carol', $hash, 'carol@example.test', 'Petit', 'Carol', true, true);
    $repos->users()->create('bob', $hash, 'bob@example.test', 'Martin', 'Bob', false, true);
    $repos->users()->create('dave', $hash, 'dave@example.test', 'Leroy', 'Dave', false, true);
    (new Portix\Installation\DefaultContentSeeder())->seed($db->connection(), 'alice', gmdate('Y-m-d H:i:s'));
    Portix\Configuration\SiteConfiguration::load($fixture)->update(['database_file' => 'confirmation-test.sqlite', 'defaultpage' => 'home', 'template' => 'six-cordes-ux-clair', 'title' => 'Confirmation test', 'debug' => true]);
    file_put_contents($fixture . '/router.php', '<?php $p=parse_url($_SERVER["REQUEST_URI"],PHP_URL_PATH); if($p!=="/" && is_file(__DIR__.$p)) { return false; } require __DIR__."/index.php";');
    $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
    if (!$socket) { throw new RuntimeException($error); }
    $address = stream_socket_get_name($socket, false); fclose($socket);
    $base = 'http://' . $address;
    $server = proc_open([PHP_BINARY, '-S', $address, '-t', $fixture, $fixture . '/router.php'],
        [['pipe', 'r'], ['file', $fixture . '/server.log', 'a'], ['file', $fixture . '/server.log', 'a']], $pipes, $fixture);
    if (!is_resource($server)) { throw new RuntimeException('Test server unavailable'); }
    fclose($pipes[0]);
    $request = static function (string $path, string $method = 'GET', string $body = '', array $headers = []) use ($base): array {
        $context = stream_context_create(['http' => ['method' => $method, 'header' => implode("\r\n", $headers), 'content' => $body, 'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 10]]);
        for ($attempt = 0; $attempt < 3; $attempt++) {
            $text = @file_get_contents($base . $path, false, $context);
            $responseHeaders = $http_response_header ?? [];
            preg_match('~HTTP/\S+ (\d+)~', $responseHeaders[0] ?? '', $match);
            $code = (int) ($match[1] ?? 0);
            if ($code !== 0 || $method !== 'GET' || $attempt === 2) { return [$code, $text === false ? '' : $text, $responseHeaders]; }
            usleep(150000 * ($attempt + 1));
        }
        throw new RuntimeException('Réponse HTTP absente.');
    };
    for ($i = 0; $i < 40; $i++) { if ($request('/')[0] !== 0) { break; } usleep(100000); }

    /** One sign-in attempt in a fresh session. Returns [signedIn, wait message shown, page]. */
    $attempt = static function (string $identifier, string $password, bool $fresh = true) use ($request, &$db): array {
        if ($fresh) { $db->connection()->exec('DELETE FROM rate_limits'); }
        $page = $request('/login.html');
        preg_match('/^Set-Cookie: (P3SID[a-f0-9]{24}=[^;]+)/mi', implode("\n", $page[2]), $cookie);
        preg_match('/name="csrf_token" value="([^"]+)"/', $page[1], $token);
        $answer = $request('/login.html', 'POST', http_build_query(['pseudo' => $identifier, 'pass' => $password, 'csrf_token' => $token[1] ?? '']),
            ['Content-Type: application/x-www-form-urlencoded', 'Cookie: ' . ($cookie[1] ?? '')]);
        return [$answer[0] === 302, str_contains($answer[1], 'Patientez'), $answer[1]];
    };
    $good = 'un-mot-de-passe-solide';
    $pdo = $db->connection();
    $pdo->exec('DELETE FROM rate_limits');
    $cookieOf = static function (array $response, string $fallback): string {
        return preg_match('/^Set-Cookie: (P3SID[a-f0-9]{24}=[^;]+)/mi', implode("\n", $response[2]), $m) ? $m[1] : $fallback;
    };
    $tokenOf = static function (string $html): string { preg_match('/name="csrf_token" value="([^"]+)"/', $html, $m); return $m[1] ?? ''; };
    $locationOf = static function (array $response): string {
        foreach ($response[2] as $header) { if (stripos($header, 'Location:') === 0) { return trim(substr($header, 9)); } }
        return '';
    };
    $signIn = static function (string $pseudo) use ($request, $good, $cookieOf, $tokenOf): array {
        $page = $request('/login.html');
        $cookie = $cookieOf($page, '');
        $answer = $request('/login.html', 'POST', http_build_query(['pseudo' => $pseudo, 'pass' => $good, 'csrf_token' => $tokenOf($page[1])]),
            ['Content-Type: application/x-www-form-urlencoded', 'Cookie: ' . $cookie]);
        return ['Content-Type: application/x-www-form-urlencoded', 'Cookie: ' . $cookieOf($answer, $cookie)];
    };
    $post = static function (string $path, array $fields, array &$auth) use ($request, $tokenOf, $cookieOf): array {
        $page = $request($path, 'GET', '', $auth);
        $answer = $request($path, 'POST', http_build_query(['csrf_token' => $tokenOf($page[1])] + $fields), $auth);
        $auth[1] = 'Cookie: ' . $cookieOf($answer, substr($auth[1], 8));
        return $answer;
    };
    $db_count = static function (string $action) use ($pdo): int {
        $statement = $pdo->prepare('SELECT COUNT(*) FROM audit_logs WHERE action = :action');
        $statement->execute(['action' => $action]);
        return (int) $statement->fetchColumn();
    };
    $exists = static function (string $pseudo) use ($pdo): bool {
        $statement = $pdo->prepare('SELECT 1 FROM users WHERE pseudo = :pseudo');
        $statement->execute(['pseudo' => $pseudo]);
        return $statement->fetchColumn() !== false;
    };
    $refused = static function (array $response): bool {
        return !in_array($response[0], [302, 303], true) && str_contains($response[1], 'exige votre mot de passe');
    };
    /** Confirms the password in the background, like var/admin/confirm.js. Returns the decoded answer and the status. */
    $confirm = static function (string $action, string $password, array &$auth) use ($request, $tokenOf): array {
        $page = $request('/Admin.html', 'GET', '', $auth);
        $answer = $request('/Admin-confirm.html', 'POST', http_build_query(['csrf_token' => $tokenOf($page[1]), 'confirm_action' => $action, 'pass' => $password]), $auth);
        return [$answer[0], (array) json_decode($answer[1], true), $answer];
    };

    $auth = $signIn('alice');
    $home = $request('/Admin.html', 'GET', '', $auth);
    $check(!str_contains($home[1], 'intervention-banner') && !str_contains($home[1], 'Admin-intervention'), 'plus de bandeau ni de lien du mode intervention');
    $check(str_contains($home[1], 'p3-confirm-dialog') && str_contains($home[1], 'confirm.js'), 'fenêtre et script de confirmation présents');

    // 1. Consulter est libre : toutes les pages de la Configuration s'ouvrent sans rien.
    foreach (['Admin-config.html', 'Admin-config-modules.html', 'Admin-config-themes.html', 'Admin-config-seo.html', 'Admin-config-mail.html',
        'Admin-modmgr.html', 'Admin-safety-trash.html', 'Admin-safety-rollback.html', 'Admin-articles-menu.html', 'Admin-menu.html',
        'Admin-config-updates.html', 'Admin-diagnostics.html', 'Admin-assistant.html', 'Admin-configuration.html',
        'Admin-configuration-site.html', 'Admin-configuration-services.html', 'Admin.html', 'Admin-users.html'] as $page) {
        $get = $request('/' . $page, 'GET', '', $auth);
        $check($get[0] === 200, 'consultation libre : ' . $page . ' (code ' . $get[0] . ')');
    }
    $configPage = $request('/Admin-config.html', 'GET', '', $auth);
    $check(str_contains($configPage[1], 'data-p3-protected="1"'), 'les pages de la Configuration sont marquées pour la fenêtre');
    $check(str_contains($request('/Admin-users.html', 'GET', '', $auth)[1], 'data-p3-protected="0"'), 'les autres pages ne le sont pas');
    $check($request('/Admin-intervention.html', 'GET', '', $auth)[0] === 303, 'l’ancienne adresse du mode intervention revient au tableau de bord');

    // 2. Sans mot de passe : rien ne se passe.
    $answer = $post('/Admin-users-delete-bob.html', [], $auth);
    $check($refused($answer) && $exists('bob'), 'suppression d’un compte refusée sans mot de passe');
    $answer = $post('/Admin-users-edit-carol.html', ['first_name' => 'Carol', 'last_name' => 'Petit', 'email' => 'carol@example.test', 'is_redactor' => '1'], $auth);
    $check($refused($answer) && $repos->users()->find('carol')->isAdmin(), 'retrait du rôle d’administrateur refusé sans mot de passe');
    foreach ([
        ['/Admin-config-modules.html', ['module_action' => 'uninstall_confirm', 'prefix' => 'dwl'], 'retrait d’un module'],
        ['/Admin-config-modules.html', ['module_action' => 'upload'], 'envoi d’un module'],
        ['/Admin-config-modules.html', ['module_action' => 'purge', 'prefix' => 'dwl', 'confirmation' => 'x'], 'effacement des données'],
        ['/Admin-config-modules.html', ['module_action' => 'enable', 'prefix' => 'dwl'], 'activation d’un module'],
        ['/Admin-config-themes.html', ['themes_action' => 'analyse'], 'envoi d’un thème'],
        ['/Admin-config-themes.html', ['themes_action' => 'install', 'theme_token' => 'x', 'themes_confirm' => 'yes'], 'installation d’un thème sans analyse'],
        ['/Admin-safety-trash.html', ['safety_action' => 'delete_trash', 'id' => '1'], 'vidage de la corbeille'],
        ['/Admin-safety-rollback.html', ['safety_action' => 'restore_point', 'name' => 'x'], 'restauration d’un point'],
        ['/Admin-safety-rollback.html', ['safety_action' => 'delete_point', 'name' => 'x', 'confirm_delete_point' => 'yes'], 'suppression d’un point'],
        ['/Admin-config-mail.html', ['ux_section' => 'mail', 'langage' => 'fr', 'mail_sender_name' => 'Pirate', 'mail_sender_email' => 'pirate@example.test'], 'réglage des e-mails'],
        ['/Admin-config.html', ['ux_section' => 'identity', 'conftitle' => 'Pirate'], 'identité du site'],
        ['/Admin-diagnostics.html', ['diagnostic_mode' => 'quick'], 'contrôle de la santé du site'],
        ['/Admin-config-updates.html', ['check_extension_updates' => '1'], 'vérification des mises à jour'],
        ['/Admin-config-updates.html', ['install_core_update' => '1', 'confirm_core_update' => '1', 'core_target_version' => '9.9.9'], 'installation d’une mise à jour'],
        ['/Admin-menu.html', ['menu_action' => 'save'], 'menu'],
    ] as [$path, $fields, $label]) {
        $answer = $post($path, $fields, $auth);
        $check($answer[0] === 403 && $refused($answer), $label . ' refusé sans mot de passe (code ' . $answer[0] . ')');
    }
    $check(Portix\Configuration\SiteConfiguration::load($fixture)->get('mail_sender_email', '') !== 'pirate@example.test', 'réglage des e-mails inchangé');
    $check(Portix\Configuration\SiteConfiguration::load($fixture)->get('title', '') === 'Confirmation test', 'identité inchangée');
    // Ce qui n'a aucun effet reste libre : l'écran de confirmation du retrait d'un module.
    $answer = $post('/Admin-config-modules.html', ['module_action' => 'uninstall', 'prefix' => 'dwl'], $auth);
    $check($answer[0] === 200 && !$refused($answer), 'l’écran de confirmation du retrait ne demande pas le mot de passe');
    $check($db_count('confirm.ok') === 0, 'rien dans le journal avant confirmation');

    // 3. La confirmation en arrière-plan : mauvais mot de passe, action mal formée, GET, rôle insuffisant.
    $pdo->exec('DELETE FROM rate_limits');
    [$code, $json] = $confirm('user.delete', 'faux', $auth);
    $check($code === 403 && ($json['ok'] ?? true) === false && !isset($json['token']) && str_contains((string) $json['message'], 'incorrect'), 'mauvais mot de passe refusé, sans jeton');
    $check($db_count('confirm.failed') === 1, 'échec journalisé');
    $check($exists('bob'), 'rien n’a changé après un mauvais mot de passe');
    $pdo->exec('DELETE FROM rate_limits');
    [$code] = $confirm('Nom pas valide', $good, $auth);
    $check($code === 400, 'nom d’action mal formé refusé');
    $check($request('/Admin-confirm.html', 'GET', '', $auth)[0] === 405, 'la confirmation exige POST');
    $bobAuth = $signIn('bob');
    [$code] = $confirm('user.delete', $good, $bobAuth);
    $check($code === 403, 'un rédacteur ne peut pas obtenir de jeton');
    $anonymous = $request('/Admin-confirm.html', 'POST', 'confirm_action=user.delete&pass=x', ['Content-Type: application/x-www-form-urlencoded']);
    $check(in_array($anonymous[0], [302, 303, 401, 403], true) && !str_contains($anonymous[1], '"token"'), 'un visiteur ne peut pas obtenir de jeton');

    // 4. Avec le jeton : le geste passe, une seule fois, et seulement pour son action.
    $pdo->exec('DELETE FROM rate_limits');
    [$code, $json] = $confirm('user.delete', $good, $auth);
    $check($code === 200 && !empty($json['token']) && $db_count('confirm.ok') === 1, 'bon mot de passe : jeton délivré et journalisé');
    $token = (string) $json['token'];
    $wrong = $post('/Admin-users-delete-dave.html', ['p3_confirm' => 'x' . $token], $auth);
    $check($refused($wrong) && $exists('dave'), 'un jeton inventé est refusé');
    [, $roleJson] = $confirm('user.role', $good, $auth);
    $wrong = $post('/Admin-users-delete-dave.html', ['p3_confirm' => (string) $roleJson['token']], $auth);
    $check($refused($wrong) && $exists('dave'), 'le jeton d’une autre action est refusé');
    $answer = $post('/Admin-users-delete-bob.html', ['p3_confirm' => $token], $auth);
    $check(in_array($answer[0], [302, 303], true) && str_contains($locationOf($answer), 'status=deleted') && !$exists('bob'), 'suppression d’un compte acceptée avec le jeton');
    $again = $post('/Admin-users-delete-dave.html', ['p3_confirm' => $token], $auth);
    $check($refused($again) && $exists('dave'), 'le jeton ne sert qu’une fois');
    $check($refused($post('/Admin-users-delete-dave.html', ['p3_confirm' => (string) $roleJson['token']], $auth)) && $exists('dave'), 'un jeton employé pour une autre action est brûlé');
    [, $roleJson] = $confirm('user.role', $good, $auth);
    $answer = $post('/Admin-users-edit-carol.html', ['first_name' => 'Carol', 'last_name' => 'Petit', 'email' => 'carol@example.test', 'is_redactor' => '1', 'p3_confirm' => (string) $roleJson['token']], $auth);
    $check(in_array($answer[0], [302, 303], true) && !$repos->users()->find('carol')->isAdmin(), 'retrait du rôle d’administrateur accepté avec le jeton');
    // Une page de la Configuration sans action propre : jeton « config.post », consommé par le moteur.
    [, $configJson] = $confirm('config.post', $good, $auth);
    $mail = ['ux_section' => 'mail', 'langage' => 'fr', 'mail_sender_name' => 'Atelier', 'mail_sender_email' => 'atelier@example.test'];
    $answer = $post('/Admin-config-mail.html', $mail + ['p3_confirm' => (string) $configJson['token']], $auth);
    $check(Portix\Configuration\SiteConfiguration::load($fixture)->get('mail_sender_email', '') === 'atelier@example.test', 'réglage des e-mails accepté avec le jeton');
    $replay = $post('/Admin-config-mail.html', ['mail_sender_email' => 'rejoue@example.test'] + $mail + ['p3_confirm' => (string) $configJson['token']], $auth);
    $check($replay[0] === 403 && Portix\Configuration\SiteConfiguration::load($fixture)->get('mail_sender_email', '') === 'atelier@example.test', 'jeton rejoué refusé sur la Configuration');
    // Le mot de passe peut aussi accompagner le formulaire (sans JavaScript, scripts).
    $pdo->exec('DELETE FROM rate_limits');
    $answer = $post('/Admin-config-mail.html', ['mail_sender_email' => 'direct@example.test'] + $mail + ['p3_confirm_password' => 'faux'], $auth);
    $check($answer[0] === 403 && Portix\Configuration\SiteConfiguration::load($fixture)->get('mail_sender_email', '') === 'atelier@example.test', 'mot de passe faux joint au formulaire refusé');
    $pdo->exec('DELETE FROM rate_limits');
    $answer = $post('/Admin-config-mail.html', ['mail_sender_email' => 'direct@example.test'] + $mail + ['p3_confirm_password' => $good], $auth);
    $check(Portix\Configuration\SiteConfiguration::load($fixture)->get('mail_sender_email', '') === 'direct@example.test', 'mot de passe joint au formulaire accepté');
    // Rien ne reste ouvert : le geste suivant demande de nouveau le mot de passe.
    $answer = $post('/Admin-config-mail.html', ['mail_sender_email' => 'encore@example.test'] + $mail, $auth);
    $check($answer[0] === 403 && Portix\Configuration\SiteConfiguration::load($fixture)->get('mail_sender_email', '') === 'direct@example.test', 'rien ne reste ouvert après un geste confirmé');

    // 5. Une autre session, ou un compte dont le mot de passe a changé, ne profite pas d'un jeton.
    [, $stolen] = $confirm('user.delete', $good, $auth);
    $other = $signIn('alice');
    $answer = $post('/Admin-users-delete-dave.html', ['p3_confirm' => (string) $stolen['token']], $other);
    $check($refused($answer) && $exists('dave'), 'le jeton est lié à la session');
    [, $late] = $confirm('user.delete', $good, $auth);
    $pdo->exec("UPDATE users SET auth_version = auth_version + 1 WHERE pseudo = 'alice'");
    $answer = $post('/Admin-users-delete-dave.html', ['p3_confirm' => (string) $late['token']], $auth);
    $check($exists('dave') && !in_array($answer[0], [302, 303], true) || $answer[0] === 302 && str_contains($locationOf($answer), 'login'), 'un changement de mot de passe invalide les jetons');
    $pdo->exec("UPDATE users SET auth_version = auth_version - 1 WHERE pseudo = 'alice'");

    // 6. Sans le serveur : durée de vie, compte et version d'authentification, retour de repli.
    require_once $source . '/includes/class/security.class.php';
    $account = new Portix\Domain\UserAccount(['pseudo' => 'alice', 'auth_version' => 4, 'is_admin' => 1, 'is_redactor' => 0]);
    $_SESSION = []; $_POST = [];
    $thrown = static function (callable $callable): string {
        try { $callable(); } catch (RuntimeException $e) { return $e->getMessage(); }
        return '';
    };
    $check($thrown(fn () => PortixSecurity::requireConfirmation($account, 'x.y')) === 'confirmation_required', 'garde sans jeton');
    $_POST = ['p3_confirm' => PortixSecurity::issueConfirmation($account, 'x.y')];
    $check($thrown(fn () => PortixSecurity::requireConfirmation($account, 'x.y')) === '' , 'jeton accepté');
    $check($thrown(fn () => PortixSecurity::requireConfirmation($account, 'x.y')) === 'confirmation_required', 'jeton à usage unique');
    $token = PortixSecurity::issueConfirmation($account, 'x.y');
    $_SESSION['confirmations'][$token]['until'] = time() - 1; $_POST = ['p3_confirm' => $token];
    $check($thrown(fn () => PortixSecurity::requireConfirmation($account, 'x.y')) === 'confirmation_required', 'jeton périmé après deux minutes');
    $_POST = ['p3_confirm' => PortixSecurity::issueConfirmation($account, 'x.y')];
    $check($thrown(fn () => PortixSecurity::requireConfirmation(new Portix\Domain\UserAccount(['pseudo' => 'carol', 'auth_version' => 4]), 'x.y')) === 'confirmation_required', 'jeton lié au compte');
    $_POST = ['p3_confirm' => PortixSecurity::issueConfirmation($account, 'x.y')];
    $check($thrown(fn () => PortixSecurity::requireConfirmation(new Portix\Domain\UserAccount(['pseudo' => 'alice', 'auth_version' => 5]), 'x.y')) === 'confirmation_required', 'jeton lié à la version d’authentification');
    $_POST = ['p3_confirm' => PortixSecurity::issueConfirmation($account, 'x.y')];
    $check($thrown(fn () => PortixSecurity::requireConfirmation($account, 'x.z')) === 'confirmation_required', 'jeton lié à l’action');
    $check(PortixSecurity::interventionIsOpen($account) === false && PortixSecurity::interventionRemaining($account) === 0, 'plus de mode intervention');
    $_POST = []; $_SESSION = [];
    PortixSecurity::grantFollowUp($account, 'Admin-config-themes', 'themes_action', 'install');
    $_POST = ['themes_action' => 'install'];
    $check($thrown(fn () => PortixSecurity::requireGate($account, 'Admin-config-mail')) === 'confirmation_required', 'la suite d’un geste ne vaut que pour sa page');
    $check($thrown(fn () => PortixSecurity::requireGate($account, 'Admin-config-themes')) === '', 'la suite d’un geste passe sur sa page');
    $check($thrown(fn () => PortixSecurity::requireGate($account, 'Admin-config-themes')) === 'confirmation_required', 'la suite d’un geste ne sert qu’une fois');
    PortixSecurity::grantFollowUp($account, 'Admin-config-themes', 'themes_action', 'install');
    $_POST = ['themes_action' => 'restore'];
    $check($thrown(fn () => PortixSecurity::requireGate($account, 'Admin-config-themes')) === 'confirmation_required', 'la suite d’un geste ne vaut que pour son action');
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    if ($error instanceof Portix\Module\ModuleConformityError) { fwrite(STDERR, json_encode($error->findings, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . PHP_EOL); }
    $status = 1;
} finally {
    if (is_resource($server)) { proc_terminate($server); proc_close($server); }
    $db = $repos = $pdo = null;
    $remove = static function (string $path) use (&$remove): void {
        foreach (scandir($path) ?: [] as $name) {
            if ($name === '.' || $name === '..') { continue; }
            is_dir($path . '/' . $name) && !is_link($path . '/' . $name) ? $remove($path . '/' . $name) : @unlink($path . '/' . $name);
        }
        @rmdir($path);
    };
    $remove($fixture);
}
if ($status === 0) { echo "Confirmation par mot de passe : consultation libre, actions sensibles refusées sans mot de passe et acceptées avec un jeton à usage unique, lié au compte, à la session et à l’action, journal OK.\n"; }
exit($status);
