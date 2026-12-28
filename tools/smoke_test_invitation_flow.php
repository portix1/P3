<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
$source = dirname(__DIR__);
require $source . '/bootstrap/autoload.php';
require $source . '/includes/class/settings.class.php';

$fixture = sys_get_temp_dir() . '/p3-invitation-flow-' . bin2hex(random_bytes(6));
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
    $db = new Portix\Infrastructure\Database($fixture . '/database/flow-test.sqlite');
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
    (new Portix\Installation\DefaultContentSeeder())->seed($db->connection(), 'alice', gmdate('Y-m-d H:i:s'));
    Portix\Configuration\SiteConfiguration::load($fixture)->update(['database_file' => 'flow-test.sqlite', 'defaultpage' => 'home', 'template' => 'six-cordes-ux-clair', 'title' => 'Flow test', 'debug' => true]);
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


    $good = 'un-mot-de-passe-solide';
    $cookieOf = static function (array $headers): string { return preg_match('/^Set-Cookie: (P3SID[a-f0-9]{24}=[^;]+)/mi', implode("\n", $headers), $m) ? $m[1] : ''; };
    $tokenOf = static function (string $html): string { return preg_match('/name="csrf_token" value="([^"]+)"/', $html, $m) ? $m[1] : ''; };
    $form = ['Content-Type: application/x-www-form-urlencoded'];

    // Administrator signs in.
    $pdo = $db->connection();
    $page = $request('/login.html');
    $auth = array_merge($form, ['Cookie: ' . $cookieOf($page[2])]);
    $logged = $request('/login.html', 'POST', http_build_query(['pseudo' => 'alice', 'pass' => $good, 'csrf_token' => $tokenOf($page[1])]), $auth);
    $check($logged[0] === 302, 'connexion administrateur');
    $auth[1] = 'Cookie: ' . ($cookieOf($logged[2]) ?: substr($auth[1], 8));

    $invite = static function (array $fields) use ($request, &$auth, $form, $tokenOf): array {
        $page = $request('/Admin-users-invite.html', 'GET', '', $auth);
        return $request('/Admin-users-invite.html', 'POST', http_build_query($fields + ['csrf_token' => $tokenOf($page[1])]), $auth);
    };
    $check(str_contains($request('/Admin-users-invite.html', 'GET', '', $auth)[1], 'Inviter quelqu’un'), 'écran « Inviter quelqu’un »');

    // Without sender configured, the link is shown once.
    $answer = $invite(['first_name' => 'Béa', 'email' => 'bea@example.test', 'role' => 'redactor']);
    $check($answer[0] === 303 || $answer[0] === 302, 'invitation créée (code ' . $answer[0] . ')');
    $sent = $request('/Admin-users-invited.html', 'GET', '', $auth);
    $check(preg_match('~invitation\.html\?t=([A-Za-z0-9_-]{43})~', $sent[1], $m) === 1, 'lien affiché après l’envoi');
    $linkToken = $m[1];
    $check(str_contains($sent[1], 'Aucun e-mail n’a été envoyé'), 'mail non configuré signalé');
    $again = $request('/Admin-users-invited.html', 'GET', '', $auth);
    $check(!str_contains($again[1], $linkToken), 'le lien n’est montré qu’une fois');
    $check((int) $pdo->query("SELECT COUNT(*) FROM user_invitations WHERE token_hash <> '" . $linkToken . "'")->fetchColumn() === 1, 'seul le hachage est stocké');

    // List shows the pending invitation.
    $list = $request('/Admin-users.html', 'GET', '', $auth);
    $check(str_contains($list[1], 'bea@example.test') && str_contains($list[1], 'Invitations en attente'), 'invitation en attente listée');
    // 1.4.4 (X2) : la colonne affichait « Jamais » pour tout le monde ; alice vient de se connecter.
    $check(!str_contains($list[1], 'Jamais'), 'dernière visite affichée pour une personne déjà connectée');

    // Inviting an administrator is a protected action: since 1.5.1 it waits in the task queue (1.5.0: password).
    $denied = $invite(['first_name' => 'Zoé', 'email' => 'zoe@example.test', 'role' => 'admin']);
    $check($denied[0] === 303 && (int) $pdo->query("SELECT COUNT(*) FROM pending_tasks WHERE action = 'user.invite_admin'")->fetchColumn() === 1, 'inviter un administrateur est mis en file de validation');
    $check((int) $pdo->query("SELECT COUNT(*) FROM user_invitations WHERE email='zoe@example.test'")->fetchColumn() === 0, 'aucune invitation administrateur sans mot de passe');

    // Public page: bad token, then good token.
    $pdo->exec('DELETE FROM rate_limits');
    $anon = $request('/invitation.html?t=' . str_repeat('a', 43));
    $check(str_contains($anon[1], 'invitation') && !str_contains($anon[1], 'name="pass1"'), 'lien inconnu refusé');
    $pdo->exec('DELETE FROM rate_limits');
    $public = $request('/invitation.html?t=' . $linkToken);
    $check($public[0] === 200 && str_contains($public[1], 'bea@example.test') && str_contains($public[1], 'name="pass1"'), 'page d’acceptation affichée');
    $publicCookie = ['Cookie: ' . $cookieOf($public[2])];
    $post = static function (array $fields) use ($request, $linkToken, $publicCookie, $form, $public, $tokenOf, &$db): array {
        $db->connection()->exec('DELETE FROM rate_limits');
        return $request('/invitation.html?t=' . $linkToken, 'POST', http_build_query($fields + ['csrf_token' => $tokenOf($public[1])]), array_merge($form, $publicCookie));
    };
    $mismatch = $post(['pseudo' => 'bea', 'pass1' => $good, 'pass2' => $good . 'x']);
    $check($mismatch[0] === 200 && str_contains($mismatch[1], 'name="pass1"'), 'mots de passe différents refusés');
    $short = $post(['pseudo' => 'bea', 'pass1' => 'court', 'pass2' => 'court']);
    $check($short[0] === 200 && $repos->users()->find('bea') === null, 'mot de passe trop court refusé');
    $badName = $post(['pseudo' => 'b é', 'pass1' => $good, 'pass2' => $good]);
    $check($badName[0] === 200 && $repos->users()->find('b é') === null, 'identifiant invalide refusé');
    $done = $post(['pseudo' => 'bea', 'pass1' => $good, 'pass2' => $good]);
    $check($done[0] === 302 || $done[0] === 303, 'invitation acceptée (code ' . $done[0] . ')');
    $bea = $repos->users()->find('bea');
    $check($bea !== null && Portix\Domain\UserRole::of($bea) === 'redactor' && $bea->email() === 'bea@example.test', 'compte rédacteur créé avec son e-mail');
    $beaAuth = array_merge($form, ['Cookie: ' . ($cookieOf($done[2]) ?: substr($publicCookie[0], 8))]);
    $check(!str_contains($request('/Admin.html', 'GET', '', $beaAuth)[1], 'name="pass"'), 'connexion automatique après acceptation');

    // The link is single use.
    $pdo->exec('DELETE FROM rate_limits');
    $reuse = $request('/invitation.html?t=' . $linkToken);
    $check(!str_contains($reuse[1], 'name="pass1"'), 'lien déjà utilisé refusé');

    // Resend and revoke from the list (new invitation).
    $invite(['first_name' => 'Cy', 'email' => 'cy@example.test', 'role' => 'autonomous']);
    $id = (int) $pdo->query("SELECT id FROM user_invitations WHERE email='cy@example.test'")->fetchColumn();
    $list = $request('/Admin-users.html', 'GET', '', $auth);
    $post2 = static fn (string $action, int $target) => $request('/Admin-users-' . $action . '-' . $target . '.html', 'POST', http_build_query(['csrf_token' => $tokenOf($list[1])]), $auth);
    $oldHash = (string) $pdo->query("SELECT token_hash FROM user_invitations WHERE id=$id")->fetchColumn();
    $resent = $post2('resend', $id);
    $check(in_array($resent[0], [302, 303], true), 'renvoi accepté');
    $check((int) $pdo->query("SELECT COUNT(*) FROM user_invitations WHERE token_hash='$oldHash' AND revoked_at IS NOT NULL")->fetchColumn() === 1, 'renvoi : ancien lien révoqué');
    $pending = (int) $pdo->query("SELECT id FROM user_invitations WHERE email='cy@example.test' AND revoked_at IS NULL")->fetchColumn();
    $check($pending > 0, 'renvoi : nouvelle invitation');
    $id = $pending;
    $list = $request('/Admin-users.html', 'GET', '', $auth);
    $post2('revoke', $id);
    $check((int) $pdo->query("SELECT COUNT(*) FROM user_invitations WHERE email='cy@example.test' AND revoked_at IS NULL")->fetchColumn() === 0, 'annulation prise en compte');

    // Administrator invitation accepted with the password.
    $invite(['first_name' => 'Zoé', 'email' => 'zoe@example.test', 'role' => 'admin', 'p3_confirm_password' => $good]);
    $check((int) $pdo->query("SELECT COUNT(*) FROM user_invitations WHERE email='zoe@example.test' AND role='admin'")->fetchColumn() === 1, 'invitation administrateur avec mot de passe');

    // Person sheet: role cards, reset link shown once, role change.
    $sheet = $request('/Admin-users-edit-bea.html', 'GET', '', $auth);
    $check(str_contains($sheet[1], 'name="role"') && str_contains($sheet[1], 'Réglages avancés'), 'fiche : choix du rôle et réglages avancés');
    $link = $request('/Admin-users-resetlink-bea.html', 'POST', http_build_query(['csrf_token' => $tokenOf($sheet[1])]), $auth);
    $check(in_array($link[0], [302, 303], true), 'lien de mot de passe demandé (code ' . $link[0] . ')');
    $shown = $request('/Admin-users-edit-bea.html?status=reset_link', 'GET', '', $auth);
    $check(preg_match('~reset-password\.html\?token=([a-f0-9]{64})~', $shown[1], $mm) === 1, 'lien de mot de passe affiché');
    $check((int) $pdo->query("SELECT COUNT(*) FROM password_reset_tokens WHERE pseudo='bea'")->fetchColumn() >= 1, 'jeton de réinitialisation enregistré');
    $check(!str_contains($request('/Admin-users-edit-bea.html', 'GET', '', $auth)[1], $mm[1]), 'lien de mot de passe montré une fois');
    $sheet = $request('/Admin-users-edit-bea.html', 'GET', '', $auth);
    $roleChange = $request('/Admin-users-role-bea.html', 'POST', http_build_query(['csrf_token' => $tokenOf($sheet[1]), 'role' => 'autonomous']), $auth);
    $check(in_array($roleChange[0], [302, 303], true) && Portix\Domain\UserRole::of($repos->users()->find('bea')) === 'autonomous', 'changement de rôle');

    // Un lien ouvert en étant déjà connecté s’explique et propose de se déconnecter, au lieu de renvoyer à l’accueil.
    $invite(['first_name' => 'Dan', 'email' => 'dan@example.test', 'role' => 'redactor']);
    preg_match('~invitation\.html\?t=([A-Za-z0-9_-]{43})~', $request('/Admin-users-invited.html', 'GET', '', $auth)[1], $dan);
    foreach (['reset-password.html?token=' . $mm[1], 'invitation.html?t=' . $dan[1]] as $privateLink) {
        $pdo->exec('DELETE FROM rate_limits');
        $signedIn = $request('/' . $privateLink, 'GET', '', $auth);
        $check($signedIn[0] === 200 && str_contains($signedIn[1], 'Vous êtes connecté sous le nom') && str_contains($signedIn[1], 'Alice'), 'déjà connecté : explication (code ' . $signedIn[0] . ')');
        $check(!str_contains($signedIn[1], 'name="pass1"'), 'déjà connecté : pas de formulaire de mot de passe');
        $check(preg_match('~<input type="hidden" name="link_route" value="([^"]*)" />\s*<input type="hidden" name="link_token" value="([^"]*)" />~', $signedIn[1], $hidden) === 1, 'déjà connecté : bouton de déconnexion');
        $out = $request('/disconnect.html', 'POST', http_build_query(['csrf_token' => $tokenOf($signedIn[1]), 'link_route' => $hidden[1], 'link_token' => $hidden[2]]), $auth);
        $check($out[0] === 302 && in_array('Location: ' . $privateLink, $out[2], true), 'déconnexion puis retour au lien');
        $check(str_contains($request('/' . $privateLink)[1], 'name="pass1"'), 'le lien reste utilisable après déconnexion');
        $login = $request('/login.html');
        $auth[1] = 'Cookie: ' . $cookieOf($login[2]);
        $logged = $request('/login.html', 'POST', http_build_query(['pseudo' => 'alice', 'pass' => $good, 'csrf_token' => $tokenOf($login[1])]), $auth);
        $auth[1] = 'Cookie: ' . ($cookieOf($logged[2]) ?: substr($auth[1], 8));
    }
    // Aucune autre destination n’est acceptée par la déconnexion.
    $page = $request('/Admin.html', 'GET', '', $auth);
    $out = $request('/disconnect.html', 'POST', http_build_query(['csrf_token' => $tokenOf($page[1]), 'link_route' => 'https://example.test/', 'link_token' => $mm[1]]), $auth);
    $check($out[0] === 302 && in_array('Location: ./', $out[2], true), 'déconnexion : destination étrangère refusée');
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
if ($status === 0) { echo "Parcours d’invitation : envoi, lien unique affiché une fois, acceptation, connexion automatique, renvoi, annulation, mot de passe pour administrateur OK.\n"; }
exit($status);
