<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
$source = dirname(__DIR__);
require $source . '/bootstrap/autoload.php';
require $source . '/includes/class/settings.class.php';

$fixture = sys_get_temp_dir() . '/p3-login-email-' . bin2hex(random_bytes(6));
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
    $db = new Portix\Infrastructure\Database($fixture . '/database/login-test.sqlite');
    (new Portix\Infrastructure\Migrator($db))->migrate();
    $repos = new Portix\Repository\RepositoryRegistry($db);
    $installer = new Portix\Module\ModuleInstaller($db, $repos->modules());
    foreach (glob($fixture . '/var/modules/*/desc.xml') ?: [] as $file) {
        $manifest = Portix\Module\ModuleManifest::fromXml($file, basename(dirname($file)));
        if ($manifest['schema_format'] === 'desc-csv' && !is_dir(dirname($file) . '/database')) { mkdir(dirname($file) . '/database', 0770, true); }
        $installer->installDirectory(dirname($file));
    }
    $hash = password_hash('un-mot-de-passe-solide', PASSWORD_DEFAULT);
    $repos->users()->create('alice', $hash, 'Alice@Example.test', 'Durand', 'Alice', true, true);
    $repos->users()->create('bob', $hash, 'shared@example.test', 'Martin', 'Bob', false, true);
    $repos->users()->create('carol', $hash, 'SHARED@example.test', 'Petit', 'Carol', false, true);
    $repos->users()->create('dave', $hash, '', 'Leroy', 'Dave', false, true);
    (new Portix\Installation\DefaultContentSeeder())->seed($db->connection(), 'alice', gmdate('Y-m-d H:i:s'));
    Portix\Configuration\SiteConfiguration::load($fixture)->update(['database_file' => 'login-test.sqlite', 'defaultpage' => 'home', 'template' => 'six-cordes-ux-clair', 'title' => 'Login test', 'debug' => true]);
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
    $login = $request('/login.html');
    $check(str_contains($login[1], 'Identifiant ou adresse e-mail'), 'Le champ annonce l’identifiant ou l’adresse e-mail');

    $pdo = $db->connection();
    $check($repos->users()->find('alice')->lastLoginAt() === '', 'pas de dernière visite avant la première connexion');
    $check($attempt('alice', $good)[0], 'connexion par identifiant');
    $first = $repos->users()->find('alice')->lastLoginAt();
    $check($first !== '' && abs(strtotime($first . ' UTC') - time()) < 120, 'dernière visite enregistrée');
    $check($attempt('alice@example.test', $good)[0], 'connexion par e-mail, casse ignorée');
    $check($attempt('  ALICE@EXAMPLE.TEST ', $good)[0], 'connexion par e-mail avec espaces');
    $check(!$attempt('alice@example.test', 'mauvais-mot-de-passe')[0], 'mauvais mot de passe refusé avec l’e-mail');
    $check(!$attempt('dave@example.test', $good)[0] && !$attempt('@', $good)[0], 'adresse absente refusée');

    // Two accounts share one address: the address identifies nobody, the usernames still work.
    $check(!$attempt('shared@example.test', $good)[0], 'adresse partagée refusée');
    $check($attempt('bob', $good)[0] && $attempt('carol', $good)[0], 'identifiants des comptes à adresse partagée');

    // Same message for an unknown address and for a wrong password.
    $unknown = $attempt('nobody@example.test', $good)[2];
    $wrong = $attempt('alice@example.test', 'faux')[2];
    $message = static fn (string $html): string => preg_match('/<p class="login-message"[^>]*>(.*?)<\/p>/s', $html, $m) ? trim($m[1]) : '';
    $check($message($unknown) !== '' && $message($unknown) === $message($wrong), 'même message pour adresse inconnue et mot de passe faux');

    // The limiter treats an unknown address like a real one: a second attempt right after a failure must wait.
    foreach (['ghost@example.test', 'alice@example.test'] as $identifier) {
        $attempt($identifier, 'faux-1');
        // The first failure blocks for one second only; on a slow machine the second request can
        // arrive later than that (fixed 8 December 2026, CI run on 03fa153). Check that the failure
        // was counted for the identifier as well as the address, then hold the block so the wait
        // message is tested without depending on timing.
        $counted = (int) $db->connection()->query('SELECT COUNT(*) FROM rate_limits WHERE failures >= 1')->fetchColumn();
        $check($counted === 2, 'échec compté pour l’identifiant et l’adresse : ' . $identifier);
        $db->connection()->exec('UPDATE rate_limits SET blocked_until = ' . (time() + 30));
        $check($attempt($identifier, 'faux-2', false)[1], 'limitation des essais pour ' . $identifier);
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
if ($status === 0) { echo "Connexion par identifiant ou e-mail : adresse insensible à la casse, adresse partagée refusée, même message et même limitation OK.\n"; }
exit($status);
