<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
$source = dirname(__DIR__);
require $source . '/bootstrap/autoload.php';
require $source . '/includes/class/settings.class.php';

$fixture = sys_get_temp_dir() . '/p3-profile-password-' . bin2hex(random_bytes(6));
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

    // Changement du mot de passe depuis « Mon compte », puis reconnexion (incident signalé par Marc, 11 décembre 2026).
    $good = 'un-mot-de-passe-solide';
    $cookieOf = static function (array $headers): string { return preg_match('/^Set-Cookie: (P3SID[a-f0-9]{24}=[^;]+)/mi', implode("\n", $headers), $m) ? $m[1] : ''; };
    $tokenOf = static function (string $html): string { return preg_match('/name="csrf_token" value="([^"]+)"/', $html, $m) ? $m[1] : ''; };
    $form = ['Content-Type: application/x-www-form-urlencoded'];
    $login = static function (string $pseudo, string $password) use ($request, $cookieOf, $tokenOf, $form, &$db): array {
        $db->connection()->exec('DELETE FROM rate_limits');
        $page = $request('/login.html');
        $auth = array_merge($form, ['Cookie: ' . $cookieOf($page[2])]);
        $logged = $request('/login.html', 'POST', http_build_query(['pseudo' => $pseudo, 'pass' => $password, 'csrf_token' => $tokenOf($page[1])]), $auth);
        $auth[1] = 'Cookie: ' . ($cookieOf($logged[2]) ?: substr($auth[1], 8));
        return [$logged[0], $auth];
    };
    [$code, $auth] = $login('alice', $good);
    $check($code === 302, 'connexion avec le premier mot de passe');
    foreach (['nouveau-mot-de-passe-2026', 'Été à Liège: 4 cordes & 1 accent!'] as $new) {
        $profile = $request('/personnal.html', 'GET', '', $auth);
        $check($profile[0] === 200 && str_contains($profile[1], 'name="pass1"'), 'page « Espace personnel »');
        $check(preg_match('/<h1>[^<]+<\/h1>/', $profile[1]) === 1, 'la page « Espace personnel » a un titre principal');
        $db->connection()->exec('DELETE FROM rate_limits');
        $saved = $request('/personnal.html', 'POST', http_build_query([
            'csrf_token' => $tokenOf($profile[1]), 'name' => 'Durand', 'firstname' => 'Alice', 'mail' => 'alice@example.test',
            'oldpass' => $good, 'pass1' => $new, 'pass2' => $new,
        ]), $auth);
        $check($saved[0] === 200, 'enregistrement du profil (code ' . $saved[0] . ')');
        $check($repos->users()->find('alice')->verifyPassword($new), 'nouveau mot de passe enregistré');
        $auth[1] = 'Cookie: ' . ($cookieOf($saved[2]) ?: substr($auth[1], 8));
        $request('/disconnect.html', 'GET', '', $auth);
        [$code] = $login('alice', $good);
        $check($code !== 302, 'l’ancien mot de passe ne marche plus');
        [$code, $auth] = $login('alice', $new);
        $check($code === 302, 'reconnexion avec le nouveau mot de passe : ' . $new);
        [$code, $auth] = $login('ALICE', $new);
        $check($code === 302, 'reconnexion insensible à la casse de l’identifiant (code ' . $code . ')');
        $good = $new;
    }
    echo "Mon compte : changement du mot de passe puis reconnexion OK\n";
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    $status = 1;
} finally {
    if (is_resource($server)) { proc_terminate($server); proc_close($server); }
}
exit($status);
