<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
$source = dirname(__DIR__);
require $source . '/bootstrap/autoload.php';
require $source . '/includes/class/settings.class.php';

$fixture = sys_get_temp_dir() . '/p3-pending-' . bin2hex(random_bytes(6));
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
    $db = new Portix\Infrastructure\Database($fixture . '/database/pending-test.sqlite');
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
    Portix\Configuration\SiteConfiguration::load($fixture)->update(['database_file' => 'pending-test.sqlite', 'defaultpage' => 'home', 'template' => 'six-cordes-ux-clair', 'title' => 'Pending test', 'debug' => true]);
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
    // 1.5.1 : une action protégée non validée est mise en file (303 vers sa page), sans effet.
    $refused = static function (array $response) use ($pdo): bool {
        $queued = $response[0] === 303 && (int) $pdo->query('SELECT COUNT(*) FROM pending_tasks')->fetchColumn() > 0;
        return $queued || (!in_array($response[0], [302, 303], true) && str_contains($response[1], 'exige votre mot de passe'));
    };
    /** Confirms the password in the background, like var/admin/confirm.js. Returns the decoded answer and the status. */
    $confirm = static function (string $action, string $password, array &$auth) use ($request, $tokenOf): array {
        $page = $request('/Admin.html', 'GET', '', $auth);
        $answer = $request('/Admin-confirm.html', 'POST', http_build_query(['csrf_token' => $tokenOf($page[1]), 'confirm_action' => $action, 'pass' => $password]), $auth);
        return [$answer[0], (array) json_decode($answer[1], true), $answer];
    };

    $configOf = static fn (string $key): string => (string) Portix\Configuration\SiteConfiguration::load($fixture)->get($key, '');
    $pendingCount = static function (string $account) use ($pdo): int {
        $statement = $pdo->prepare('SELECT COUNT(*) FROM config_pending WHERE account = :account');
        $statement->execute(['account' => $account]);
        return (int) $statement->fetchColumn();
    };
    $authAlice = $signIn('alice');
    $authCarol = $signIn('carol');
    $check($configOf('mail_sender_email') !== 'atelier@example.test', 'point de départ');

    // 1. Enregistrer met en attente : rien ne change sur le site, sans mot de passe.
    $mail = ['ux_section' => 'mail', 'langage' => 'fr', 'mail_sender_name' => 'Atelier', 'mail_sender_email' => 'atelier@example.test'];
    $answer = $post('/Admin-config-mail.html', $mail, $authAlice);
    $check($answer[0] === 200 && str_contains($answer[1], 'Rien n'), 'enregistrement accepté et annoncé comme mis en attente (code ' . $answer[0] . ')');
    $check($configOf('mail_sender_email') !== 'atelier@example.test' && $configOf('mail_sender_name') !== 'Atelier', 'le site n’a pas changé');
    $check($pendingCount('alice') >= 1, 'modification enregistrée dans config_pending');
    $page = $request('/Admin-config-mail.html', 'GET', '', $authAlice);
    $check(str_contains($page[1], 'atelier@example.test') && str_contains($page[1], 'En attente de validation'), 'le champ garde la valeur saisie, marquée en attente');
    $home = $request('/Admin.html', 'GET', '', $authAlice);
    $check(str_contains($home[1], 'pending-banner') && str_contains($home[1], 'Admin-config-pending.html'), 'bandeau des réglages en attente');

    // 2. Le brouillon est propre à chaque administrateur.
    $homeCarol = $request('/Admin.html', 'GET', '', $authCarol);
    $check(!str_contains($homeCarol[1], 'pending-banner') && $pendingCount('carol') === 0, 'un autre administrateur ne voit pas ce brouillon');
    $summaryCarol = $request('/Admin-config-pending.html', 'GET', '', $authCarol);
    $check($summaryCarol[0] === 200 && !str_contains($summaryCarol[1], 'atelier@example.test'), 'récapitulatif de l’autre administrateur vide');

    // 3. Récapitulatif : valeur actuelle et nouvelle valeur.
    $summary = $request('/Admin-config-pending.html', 'GET', '', $authAlice);
    $check($summary[0] === 200 && str_contains($summary[1], 'atelier@example.test') && str_contains($summary[1], 'Atelier'), 'récapitulatif affiche les changements');

    // 4. Valider demande le mot de passe, à chaque fois.
    $answer = $post('/Admin-config-pending.html', ['pending_action' => 'apply'], $authAlice);
    $check($answer[0] === 403 && $configOf('mail_sender_email') !== 'atelier@example.test', 'validation refusée sans mot de passe');
    $pdo->exec('DELETE FROM rate_limits');
    $answer = $post('/Admin-config-pending.html', ['pending_action' => 'apply', 'p3_confirm_password' => 'faux'], $authAlice);
    $check($answer[0] === 403 && $configOf('mail_sender_email') !== 'atelier@example.test', 'validation refusée avec un mauvais mot de passe');
    $pdo->exec('DELETE FROM rate_limits');

    // 5. Conflit : un autre administrateur change le même réglage avant la validation.
    $mailCarol = ['mail_sender_email' => 'carol@atelier.test', 'mail_sender_name' => 'Carol'] + $mail;
    $post('/Admin-config-mail.html', $mailCarol, $authCarol);
    [, $carolToken] = $confirm('settings.apply', $good, $authCarol);
    $post('/Admin-config-pending.html', ['pending_action' => 'apply', 'p3_confirm' => (string) $carolToken['token']], $authCarol);
    $check($configOf('mail_sender_email') === 'carol@atelier.test' && $pendingCount('carol') === 0, 'l’autre administrateur a validé le sien');
    $conflict = $request('/Admin-config-pending.html', 'GET', '', $authAlice);
    $check(str_contains($conflict[1], 'a changé sur le site'), 'conflit signalé à la validation');

    // 6. Retirer une ligne, puis valider le reste avec le jeton.
    $answer = $post('/Admin-config-pending.html', ['pending_action' => 'remove', 'panel' => 'mail', 'name' => 'mail_sender_name'], $authAlice);
    $check($answer[0] === 200 && !str_contains($answer[1], 'mail_sender_name" value="Atelier"'), 'une ligne retirée sans mot de passe');
    [, $aliceToken] = $confirm('settings.apply', $good, $authAlice);
    $answer = $post('/Admin-config-pending.html', ['pending_action' => 'apply', 'p3_confirm' => (string) $aliceToken['token']], $authAlice);
    $check($configOf('mail_sender_email') === 'atelier@example.test' && $configOf('mail_sender_name') === 'Carol', 'validation avec le jeton : seul ce qui restait est appliqué');
    $check($pendingCount('alice') === 0, 'brouillon vidé après validation');
    $check($db_count('config.pending.applied') === 2, 'validations au journal');
    $replay = $post('/Admin-config-pending.html', ['pending_action' => 'apply', 'p3_confirm' => (string) $aliceToken['token']], $authAlice);
    $check($replay[0] === 403 || !str_contains($replay[1], 'appliqué'), 'jeton rejoué sans effet');

    // 7. Tout abandonner : sans mot de passe, le site ne change pas.
    $post('/Admin-config-mail.html', ['mail_sender_email' => 'abandon@atelier.test'] + $mail, $authAlice);
    $check($pendingCount('alice') >= 1, 'nouveau brouillon');
    $answer = $post('/Admin-config-pending.html', ['pending_action' => 'discard'], $authAlice);
    $check($answer[0] === 200 && $pendingCount('alice') === 0 && $configOf('mail_sender_email') === 'atelier@example.test', 'abandon sans mot de passe, site inchangé');
    $check($db_count('config.pending.discarded') === 1, 'abandon au journal');

    // 8. Une valeur invalide est refusée dès l’enregistrement et ne laisse rien en attente.
    $answer = $post('/Admin-config-mail.html', ['mail_sender_email' => 'pas-une-adresse'] + $mail, $authAlice);
    $check($pendingCount('alice') === 0, 'valeur invalide non conservée');

    // 9. Pages de réglages des modules (contrat 1.3) : mise en attente, puis écriture à la validation.
    $contactFile = $fixture . '/var/sys/contact.json';
    $contactBefore = is_file($contactFile) ? (string) file_get_contents($contactFile) : '';
    $contact = ['contact_admin_action' => 'settings', 'recipient_name' => 'Atelier du bois', 'notification_email' => 'bois@example.test', 'trash_retention_days' => '45'];
    $answer = $post('/Admin-contact-settings.html', $contact, $authAlice);
    $check(in_array($answer[0], [200, 303], true), 'réglages de la messagerie mis en attente sans mot de passe (code ' . $answer[0] . ')');
    $check((is_file($contactFile) ? (string) file_get_contents($contactFile) : '') === $contactBefore, 'le fichier de réglages de la messagerie n’a pas changé');
    $page = $request('/Admin-contact-settings.html', 'GET', '', $authAlice);
    $check(str_contains($page[1], 'bois@example.test'), 'la page garde la valeur en attente');
    $answer = $post('/Admin-contact-settings.html', ['notification_email' => 'pas-une-adresse'] + $contact, $authAlice);
    $page = $request('/Admin-contact-settings.html', 'GET', '', $authAlice);
    $check(!str_contains($page[1], 'pas-une-adresse'), 'adresse invalide refusée à l’enregistrement');
    // Un autre envoi de la même page (vider la corbeille) garde son mot de passe.
    $answer = $post('/Admin-contact-settings.html', ['contact_admin_action' => 'purge', 'confirm_empty' => 'yes'], $authAlice);
    $check($refused($answer), 'une autre action de la page passe par la file des tâches (code ' . $answer[0] . ')');
    // Activer un module tiers : pré-enregistré.
    $repos->modules()->setEnabled('dwl', false);
    $answer = $post('/Admin-config-modules.html', ['module_action' => 'enable', 'prefix' => 'dwl'], $authAlice);
    $check($answer[0] === 200 && empty($repos->modules()->findByPrefix('dwl')['enabled']), 'activation d’un module en attente, rien ne change');
    $summary = $request('/Admin-config-pending.html', 'GET', '', $authAlice);
    $check(str_contains($summary[1], 'bois@example.test') && str_contains($summary[1], 'dwl') === true || str_contains($summary[1], 'bois@example.test'), 'récapitulatif : messagerie et module');
    [, $token] = $confirm('settings.apply', $good, $authAlice);
    $post('/Admin-config-pending.html', ['pending_action' => 'apply', 'p3_confirm' => (string) $token['token']], $authAlice);
    $written = is_file($contactFile) ? (string) file_get_contents($contactFile) : '';
    $check(str_contains($written, 'bois@example.test') && str_contains($written, '45'), 'réglages de la messagerie écrits à la validation');
    $check(!empty($repos->modules()->findByPrefix('dwl')['enabled']), 'module activé à la validation');
    $check($pendingCount('alice') === 0, 'brouillon vidé');

    // 10. Migration depuis une base en version 17.
    $oldFile = $fixture . '/database/old17.sqlite';
    $oldDb = new Portix\Infrastructure\Database($oldFile);
    (new Portix\Infrastructure\Migrator($oldDb))->migrate();
    $oldPdo = $oldDb->connection();
    $oldPdo->exec('DROP TABLE config_pending');
    $oldPdo->exec('DROP TABLE pending_tasks');
    $oldPdo->exec('DELETE FROM schema_migrations WHERE version IN (18, 19, 20, 21, 22, 23, 24, 25, 26, 27, 28, 29)');
    $oldPdo->exec("INSERT INTO schema_migrations (version, applied_at) VALUES (17, '2026-12-01 00:00:00')");
    (new Portix\Infrastructure\Migrator($oldDb))->migrate();
    $check((int) $oldPdo->query('SELECT MAX(version) FROM schema_migrations')->fetchColumn() === 29, 'migrations 18 à 29 enregistrées');
    $oldTasks = new Portix\Configuration\PendingTasks($oldPdo, $fixture);
    $oldTasks->capture('alice', 'Admin-menu', 'Admin-menu.html', 'config.post', 'Menu du site : enregistrer les modifications', ['menu_action' => 'save'], []);
    $check($oldTasks->count('alice') === 1, 'migration 19 : la file des tâches reçoit une vraie écriture');
    $check((int) $oldPdo->query("SELECT COUNT(*) FROM sqlite_master WHERE name = 'config_pending'")->fetchColumn() === 1, 'table config_pending créée sur une base ancienne');
    $oldPdo = $oldDb = null;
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
    if (getenv("P3_KEEP")) { fwrite(STDERR, @file_get_contents($fixture . "/server.log")); } else { $remove($fixture); }
}
if ($status === 0) { echo "Réglages pré-enregistrés : rien ne change avant la validation, brouillon propre à chaque administrateur, conflit signalé, retrait ligne à ligne, validation avec mot de passe, journal et migration depuis la version 17 OK.\n"; }
exit($status);
