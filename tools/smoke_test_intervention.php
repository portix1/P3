<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
$source = dirname(__DIR__);
require $source . '/bootstrap/autoload.php';
require $source . '/includes/class/settings.class.php';

$fixture = sys_get_temp_dir() . '/p3-intervention-' . bin2hex(random_bytes(6));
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
    $db = new Portix\Infrastructure\Database($fixture . '/database/intervention-test.sqlite');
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
    Portix\Configuration\SiteConfiguration::load($fixture)->update(['database_file' => 'intervention-test.sqlite', 'defaultpage' => 'home', 'template' => 'six-cordes-ux-clair', 'title' => 'Intervention test', 'debug' => true]);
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
    $sentToIntervention = static function (array $response, string $returnTo) use ($locationOf): bool {
        return $response[0] === 303 && $locationOf($response) === 'Admin-intervention.html?retour=' . rawurlencode($returnTo);
    };

    $auth = $signIn('alice');
    $check(!str_contains($request('/Admin.html', 'GET', '', $auth)[1], 'intervention-banner'), 'pas de bandeau avant ouverture');

    // 1. Without the mode: nothing happens, the person is sent to the opening screen.
    $answer = $post('/Admin-users-delete-bob.html', [], $auth);
    $check($sentToIntervention($answer, 'Admin-users.html') && $exists('bob'), 'suppression d’un compte refusée sans le mode');
    $answer = $post('/Admin-users-edit-carol.html', ['first_name' => 'Carol', 'last_name' => 'Petit', 'email' => 'carol@example.test', 'is_redactor' => '1'], $auth);
    $check($sentToIntervention($answer, 'Admin-users-edit-carol.html') && $repos->users()->find('carol')->isAdmin(), 'retrait du rôle d’administrateur refusé sans le mode');
    $answer = $post('/Admin-config-modules.html', ['module_action' => 'uninstall', 'prefix' => 'dwl'], $auth);
    $check($sentToIntervention($answer, 'Admin-config-modules.html'), 'désinstallation refusée sans le mode');
    $answer = $post('/Admin-config-modules.html', ['module_action' => 'upload'], $auth);
    $check($sentToIntervention($answer, 'Admin-config-modules.html'), 'envoi d’un module refusé sans le mode');
    $answer = $post('/Admin-config-modules.html', ['module_action' => 'purge', 'prefix' => 'dwl', 'confirmation' => 'x'], $auth);
    $check($sentToIntervention($answer, 'Admin-config-modules.html'), 'effacement des données refusé sans le mode');
    $answer = $post('/Admin-config-themes.html', ['themes_action' => 'analyse'], $auth);
    $check($sentToIntervention($answer, 'Admin-config-themes.html'), 'envoi d’un thème refusé sans le mode');
    $answer = $post('/Admin-safety-trash.html', ['safety_action' => 'delete_trash', 'id' => '1'], $auth);
    $check($sentToIntervention($answer, 'Admin-safety-trash.html'), 'vidage de la corbeille refusé sans le mode');
    $answer = $post('/Admin-safety-rollback.html', ['safety_action' => 'restore_point', 'name' => 'x'], $auth);
    $check($sentToIntervention($answer, 'Admin-safety-rollback.html'), 'restauration d’un point refusée sans le mode');
    $answer = $post('/Admin-safety-rollback.html', ['safety_action' => 'delete_point', 'name' => 'x', 'confirm_delete_point' => 'yes'], $auth);
    $check($sentToIntervention($answer, 'Admin-safety-rollback.html'), 'suppression d’un point refusée sans le mode');
    $answer = $post('/Admin-config-mail.html', ['ux_section' => 'mail', 'langage' => 'fr', 'mail_sender_name' => 'Pirate', 'mail_sender_email' => 'pirate@example.test'], $auth);
    $check($sentToIntervention($answer, 'Admin-config-mail.html'), 'réglage des e-mails refusé sans le mode');
    $check(Portix\Configuration\SiteConfiguration::load($fixture)->get('mail_sender_email', '') !== 'pirate@example.test', 'réglage des e-mails inchangé');
    $answer = $post('/Admin-config-modules.html', ['module_action' => 'enable', 'prefix' => 'dwl'], $auth);
    $check($sentToIntervention($answer, 'Admin-config-modules.html'), 'toute la Configuration exige le mode, activer ou désactiver comprises');
    $configurationPages = ['Admin-config.html', 'Admin-config-modules.html', 'Admin-config-themes.html',
        'Admin-config-seo.html', 'Admin-config-mail.html', 'Admin-modmgr.html',
        'Admin-safety-trash.html', 'Admin-safety-rollback.html', 'Admin-articles-menu.html', 'Admin-menu.html'];
    foreach ($configurationPages as $page) {
        $get = $request('/' . $page, 'GET', '', $auth);
        $check($sentToIntervention($get, $page), 'page de Configuration fermée sans le mode : ' . $page);
    }
    foreach (['Admin.html', 'Admin-writing.html', 'Admin-management.html', 'Admin-users.html', 'Admin-intervention.html',
        'Admin-configuration.html', 'Admin-configuration-site.html', 'Admin-configuration-services.html', 'Admin-assistant.html',
        'Admin-diagnostics.html', 'Admin-config-updates.html'] as $page) {
        $get = $request('/' . $page, 'GET', '', $auth);
        $check($get[0] === 200, 'page hors Configuration ouverte sans le mode : ' . $page);
    }
    // 1.4.3 : santé du site et mises à jour se consultent sans le mode, mais leurs actions le demandent.
    $answer = $post('/Admin-diagnostics.html', ['diagnostic_mode' => 'quick'], $auth);
    $check($sentToIntervention($answer, 'Admin-diagnostics.html'), 'contrôle de la santé du site refusé sans le mode');
    $answer = $post('/Admin-config-updates.html', ['check_extension_updates' => '1'], $auth);
    $check($sentToIntervention($answer, 'Admin-config-updates.html'), 'action sur les mises à jour refusée sans le mode');
    $answer = $post('/Admin-config-updates.html', ['install_core_update' => '1', 'confirm_core_update' => '1', 'core_target_version' => '9.9.9'], $auth);
    $check($sentToIntervention($answer, 'Admin-config-updates.html'), 'installation d’une mise à jour refusée sans le mode');
    $check($db_count('intervention.open') === 0, 'rien dans le journal avant ouverture');

    // 2. Opening: wrong password, outside address, right password.
    $answer = $post('/Admin-intervention.html', ['intervention_action' => 'open', 'pass' => 'faux', 'retour' => 'Admin.html'], $auth);
    $check($answer[0] === 200 && str_contains($answer[1], 'Mot de passe incorrect') && $db_count('intervention.failed') === 1, 'mauvais mot de passe refusé et journalisé');
    $check($post('/Admin-users-delete-bob.html', [], $auth)[0] === 303 && $exists('bob'), 'toujours refusé après un mauvais mot de passe');
    $pdo->exec('DELETE FROM rate_limits');
    $answer = $post('/Admin-intervention.html', ['intervention_action' => 'open', 'pass' => $good, 'retour' => 'https://evil.example/piege'], $auth);
    $check($answer[0] === 303 && $locationOf($answer) === 'Admin.html', 'adresse de retour externe écartée');
    $check($db_count('intervention.open') === 1, 'ouverture journalisée');
    $banner = $request('/Admin.html', 'GET', '', $auth);
    $check(str_contains($banner[1], 'intervention-banner'), 'bandeau rouge affiché ' . $banner[0] . ' ' . substr(preg_replace('/\s+/', ' ', strip_tags($banner[1])), 0, 300));
    $check(!str_contains($request('/Admin.html')[1], 'intervention-banner'), 'bandeau absent hors de la session');

    // 3. With the mode: the same actions go through.
    $answer = $post('/Admin-users-edit-carol.html', ['first_name' => 'Carol', 'last_name' => 'Petit', 'email' => 'carol@example.test', 'is_redactor' => '1'], $auth);
    $check(in_array($answer[0], [302, 303], true) && !$repos->users()->find('carol')->isAdmin(), 'retrait du rôle d’administrateur accepté avec le mode');
    $answer = $post('/Admin-users-delete-bob.html', [], $auth);
    $check(in_array($answer[0], [302, 303], true) && str_contains($locationOf($answer), 'status=deleted') && !$exists('bob'), 'suppression d’un compte acceptée avec le mode');
    $answer = $post('/Admin-config-mail.html', ['ux_section' => 'mail', 'langage' => 'fr', 'mail_sender_name' => 'Association', 'mail_sender_email' => 'asso@example.test'], $auth);
    $check(Portix\Configuration\SiteConfiguration::load($fixture)->get('mail_sender_email', '') === 'asso@example.test', 'réglage des e-mails accepté avec le mode');

    // 4. Closing, from the banner.
    $answer = $post('/Admin.html', ['intervention_action' => 'close'], $auth);
    $answer = $post('/Admin-intervention.html', ['intervention_action' => 'close'], $auth);
    $check($answer[0] === 303 && $db_count('intervention.close') === 1, 'fermeture journalisée');
    $check(!str_contains($request('/Admin.html', 'GET', '', $auth)[1], 'intervention-banner'), 'bandeau retiré après fermeture');
    $check($post('/Admin-users-delete-dave.html', [], $auth)[0] === 303 && $exists('dave'), 'refusé de nouveau après fermeture');

    // 5. A new sign-in starts without the mode; signing out and a password change close it.
    $post('/Admin-intervention.html', ['intervention_action' => 'open', 'pass' => $good, 'retour' => 'Admin.html'], $auth);
    $other = $signIn('alice');
    $check($post('/Admin-users-delete-dave.html', [], $other)[0] === 303 && $exists('dave'), 'une autre session ne reçoit pas le mode');
    $pdo->exec("UPDATE users SET auth_version = auth_version + 1 WHERE pseudo = 'alice'");
    $check(!str_contains($request('/Admin.html', 'GET', '', $auth)[1], 'intervention-banner'), 'changement de mot de passe : le mode est invalide');
    $pdo->exec("UPDATE users SET auth_version = auth_version - 1 WHERE pseudo = 'alice'");

    // 6. Expiry and ownership, without the server: the session state is what counts.
    require_once $source . '/includes/class/security.class.php';
    $account = new Portix\Domain\UserAccount(['pseudo' => 'alice', 'auth_version' => 4, 'is_admin' => 1, 'is_redactor' => 0]);
    $_SESSION = ['intervention' => ['pseudo' => 'alice', 'auth_version' => 4, 'until' => time() + 899]];
    $check(PortixSecurity::interventionIsOpen($account) && PortixSecurity::interventionRemaining($account) <= 899, 'ouvert');
    $_SESSION['intervention']['until'] = time() - 1;
    $check(!PortixSecurity::interventionIsOpen($account), 'expiré après 15 minutes');
    $_SESSION['intervention'] = ['pseudo' => 'carol', 'auth_version' => 4, 'until' => time() + 600];
    $check(!PortixSecurity::interventionIsOpen($account), 'lié au compte');
    $_SESSION['intervention'] = ['pseudo' => 'alice', 'auth_version' => 3, 'until' => time() + 600];
    $check(!PortixSecurity::interventionIsOpen($account), 'lié à la version d’authentification');
    $_SESSION = [];
    PortixSecurity::openIntervention($account);
    $left = PortixSecurity::interventionRemaining($account);
    $check($left > 890 && $left <= 900, 'durée de 15 minutes');
    PortixSecurity::closeIntervention();
    $check(!PortixSecurity::interventionIsOpen($account), 'fermé');
    $thrown = false;
    try { PortixSecurity::requireIntervention($account); } catch (RuntimeException $e) { $thrown = $e->getMessage() === 'intervention_required'; }
    $check($thrown, 'garde sans le mode');
    foreach (['https://evil.example/', '//evil.example/', 'javascript:alert(1)', '../Admin.html', 'Admin.html?x=<script>', "Admin.html\r\nSet-Cookie: a=b", 'login.html', ''] as $bad) {
        $check(PortixSecurity::safeInterventionReturn($bad) === 'Admin.html', 'retour refusé : ' . $bad);
    }
    foreach (['Admin-users.html', 'Admin-config-modules.html', 'Admin-users-edit-jean%20dupont.html', 'Admin-safety-trash.html?page=2'] as $good_url) {
        $check(PortixSecurity::safeInterventionReturn($good_url) === $good_url, 'retour accepté : ' . $good_url);
    }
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
if ($status === 0) { echo "Mode intervention : actions sensibles refusées sans le mode et acceptées avec, 15 minutes, session et compte, retour sûr, journal OK.\n"; }
exit($status);
