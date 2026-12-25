<?php
declare(strict_types=1);

/**
 * The stand-alone installer (installer/p3-installer.php) against a local stand-in for GitHub and a
 * local web server which denies and rewrites like the P3 .htaccess. The published file is never
 * changed: the test works on a copy with its own key and addresses.
 *
 * With P3_BROWSER=1 the journey is also driven in Chromium (node and Playwright needed);
 * P3_SCREENSHOTS names a folder for the pictures.
 *
 * With P3_APACHE=1 the sites run under a real Apache (mod_php, Linux), so that the .htaccess files
 * of P3 are really applied; "unprotected" then means a host which ignores them.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}

$source = dirname(__DIR__);
$temporary = sys_get_temp_dir() . '/p3-standalone-' . bin2hex(random_bytes(6));
mkdir($temporary . '/hub/releases', 0770, true);
mkdir($temporary . '/hub/ext/archives', 0770, true);
$servers = [];

function standCheck(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

// The page asks how far a step is while that step runs: the browser journey needs several workers.
if (getenv('P3_BROWSER') === '1') {
    putenv('PHP_CLI_SERVER_WORKERS=4');
}

function standServer(array $command, string $log): array
{
    $socket = stream_socket_server('tcp://127.0.0.1:0');
    $address = stream_socket_get_name($socket, false);
    fclose($socket);
    $process = proc_open(array_merge([PHP_BINARY, '-S', $address], $command), [['pipe', 'r'], ['file', $log, 'a'], ['file', $log, 'a']], $pipes);
    for ($attempt = 0; $attempt < 100; $attempt++) {
        $probe = @stream_socket_client('tcp://' . $address, $code, $error, 0.2);
        if ($probe !== false) {
            fclose($probe);
            return [$process, $address];
        }
        usleep(50000);
    }
    throw new RuntimeException('Test server did not start.');
}

/** A browser: keeps cookies, never follows redirections by itself. */
final class StandBrowser
{
    public array $cookies = [];

    public function __construct(private readonly string $base)
    {
    }

    public function request(string $path, ?array $post = null): array
    {
        $headers = ['User-Agent: P3-Installer-Test', 'Accept-Language: fr', 'Content-Type: application/x-www-form-urlencoded'];
        if ($this->cookies !== []) {
            $headers[] = 'Cookie: ' . implode('; ', $this->cookies);
        }
        $context = stream_context_create(['http' => [
            'method' => $post === null ? 'GET' : 'POST', 'header' => implode("\r\n", $headers),
            'content' => $post === null ? '' : http_build_query($post), 'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 90,
        ]]);
        $handle = fopen($this->base . $path, 'rb', false, $context);
        $lines = stream_get_meta_data($handle)['wrapper_data'];
        $body = (string) stream_get_contents($handle);
        fclose($handle);
        foreach ($lines as $line) {
            if (preg_match('/^Set-Cookie: ([^=]+)=([^;]*)/i', $line, $match)) {
                $this->cookies[$match[1]] = $match[1] . '=' . $match[2];
            }
        }
        preg_match('~HTTP/\S+ (\d+)~', $lines[0], $match);
        return [(int) $match[1], $body];
    }

    /** Sends a form of the installer, then shows the screen it leads to. */
    public function send(array $post): string
    {
        $page = $this->request('/p3-installer.php')[1];
        standCheck(preg_match('/name="k" value="([a-f0-9]{64})"/', $page, $match) === 1, 'Form token present: ' . strip_tags($page));
        $answer = $this->request('/p3-installer.php', ['k' => $match[1]] + $post);
        return $answer[0] === 303 ? $this->request('/p3-installer.php')[1] : $answer[1];
    }

    private string $token = '';

    public function step(string $action, array $post = []): array
    {
        if ($this->token === '') {
            preg_match('/K="([a-f0-9]{64})"/', $this->request('/p3-installer.php')[1], $match);
            $this->token = $match[1] ?? '';
        }
        $answer = $this->request('/p3-installer.php', ['a' => $action, 'k' => $this->token] + $post)[1];
        $json = json_decode($answer, true);
        standCheck(is_array($json), 'Step ' . $action . ' answered: ' . $answer);
        return $json;
    }

    public function forgetToken(): void
    {
        $this->token = '';
    }

    /** What the page's script does, one step after the other. */
    public function run(array $site): array
    {
        foreach (['packages', 'extract', 'place'] as $action) {
            $answer = $this->step($action);
            standCheck($answer['ok'], $action . ': ' . ($answer['error'] ?? ''));
        }
        $urls = $this->step('probe')['urls'];
        $answers = $codes = [];
        foreach ($urls as $key => $url) {
            [$status, $body] = $this->request('/' . $url);
            $answers[$key] = $status === 200 ? substr($body, 0, 200) : '';
            $codes[$key] = $status;
        }
        $probed = $this->step('probed', ['answers' => $answers, 'codes' => $codes]);
        return $probed['ok'] ? $this->step('create', $site) : $probed;
    }
}

/** A private Apache for one web folder, run by the web server's user. */
function standApache(string $documentRoot, bool $protect, string $top = '', bool $aliased = false): array
{
    $socket = stream_socket_server('tcp://127.0.0.1:0');
    $address = stream_socket_get_name($socket, false);
    fclose($socket);
    // The web server user must own what it installs into.
    $folders = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($documentRoot, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
    foreach ($folders as $entry) {
        @chmod($entry->getPathname(), $entry->isDir() ? 0777 : 0666);
    }
    chmod($documentRoot, 0777);
    chmod(dirname($documentRoot), 0755);
    $modules = '/usr/lib/apache2/modules';
    $config = $documentRoot . '-apache.conf';
    $lines = ['ServerRoot /etc/apache2', 'ServerName 127.0.0.1', 'Listen ' . $address, 'PidFile ' . $documentRoot . '.pid',
        'ErrorLog ' . $documentRoot . '-error.log', 'User www-data', 'Group www-data', 'DefaultRuntimeDir ' . dirname($documentRoot)];
    foreach (['mpm_prefork', 'authz_core', 'mime', 'dir', 'rewrite', 'alias'] as $module) {
        $lines[] = "LoadModule {$module}_module $modules/mod_$module.so";
    }
    $php = glob($modules . '/libphp*.so')[0] ?? '';
    standCheck($php !== '', 'Apache has its PHP module.');
    array_push($lines, 'LoadModule php_module ' . $php, '<FilesMatch "\.php$">', 'SetHandler application/x-httpd-php', '</FilesMatch>',
        'TypesConfig /etc/mime.types', 'DirectoryIndex index.php',
        // "aliased" is a shared host: the document root of the server is not the folder of the site.
        $aliased ? 'DocumentRoot /usr/share/apache2/error' . "\n" . 'AliasMatch ^/(.*)$ ' . $documentRoot . '/$1' : 'DocumentRoot ' . $documentRoot,
        '<Directory ' . ($top !== '' ? $top : $documentRoot) . '>', 'AllowOverride ' . ($protect ? 'All' : 'None'), 'Require all granted', '</Directory>');
    file_put_contents($config, implode("\n", $lines) . "\n");
    $process = proc_open(['setsid', 'apache2', '-f', $config, '-DFOREGROUND'], [['pipe', 'r'], ['file', $documentRoot . '.log', 'a'], ['file', $documentRoot . '.log', 'a']], $pipes);
    for ($attempt = 0; $attempt < 100; $attempt++) {
        $probe = @stream_socket_client('tcp://' . $address, $code, $error, 0.2);
        if ($probe !== false) {
            fclose($probe);
            return [$process, $address];
        }
        usleep(50000);
    }
    throw new RuntimeException('Apache did not start: ' . file_get_contents($documentRoot . '.log'));
}

/** @return array{0:string,1:StandBrowser} an empty web folder behind its own server */
function standSite(string $temporary, string $installer, array &$servers, string $prefix = '', bool $protect = true): array
{
    $documentRoot = $temporary . '/web-' . bin2hex(random_bytes(4));
    $root = $documentRoot . $prefix;
    mkdir($root, 0770, true);
    copy($installer, $root . '/p3-installer.php');
    if (getenv('P3_APACHE') === '1') {
        [$process, $address] = standApache($documentRoot, $protect);
        $servers[] = $process;
        return [$root, new StandBrowser('http://' . $address . $prefix)];
    }
    $router = $documentRoot . '-router.php';
    file_put_contents($router, '<?php
        $path = parse_url($_SERVER["REQUEST_URI"], PHP_URL_PATH);
        $file = ' . var_export($documentRoot, true) . ' . $path;
        if (' . ($protect ? 'true' : 'false') . ' && preg_match("~/(database|sessions|tmp|src|tools|var/sys|var/private|p3-install-work)/~", $path)) { http_response_code(403); return true; }
        if (is_file($file) && !is_dir($file)) { return false; }
        $folder = preg_match("~^(.*/p3-probe-[a-f0-9]+)/~", $path, $m) ? ' . var_export($documentRoot, true) . ' . $m[1] : ' . var_export($root, true) . ';
        if (!is_file($folder . "/index.php")) { http_response_code(404); return true; }
        $_SERVER["SCRIPT_NAME"] = ' . var_export($prefix . '/index.php', true) . ';
        require $folder . "/index.php";');
    [$process, $address] = standServer(['-t', $documentRoot, $router], $temporary . '/site.log');
    $servers[] = $process;
    return [$root, new StandBrowser('http://' . $address . $prefix)];
}

function standZip(string $directory, string $archive): string
{
    $zip = new ZipArchive();
    standCheck($zip->open($archive, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true, 'zip');
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)) as $file) {
        $zip->addFile($file->getPathname(), basename($directory) . '/' . str_replace('\\', '/', substr($file->getPathname(), strlen($directory) + 1)));
    }
    $zip->close();
    return (string) file_get_contents($archive);
}

function standRemove(string $path): void
{
    if (is_link($path) || is_file($path)) {
        @unlink($path);
    } elseif (is_dir($path)) {
        foreach (array_diff(scandir($path), ['.', '..']) as $name) {
            standRemove($path . '/' . $name);
        }
        @rmdir($path);
    }
}

$status = 0;
try {
    // The complete archive as published, from the tracked files.
    $build = proc_open([PHP_OS_FAMILY === 'Windows' ? 'python' : 'python3', 'tools/build_distribution.py'], [1 => ['pipe', 'w']], $pipes, $source);
    stream_get_contents($pipes[1]);
    standCheck(proc_close($build) === 0, 'Distribution builds.');
    $version = trim((string) file_get_contents($source . '/VERSION'));
    $name = 'P3-' . $version;
    $hub = $temporary . '/hub';
    $key = openssl_pkey_new(['private_key_bits' => 3072, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    $public = openssl_pkey_get_details($key)['key'];
    $sign = static function (string $line) use ($key): string {
        openssl_sign($line, $signature, $key, OPENSSL_ALGO_SHA256);
        return $signature;
    };
    $archive = (string) file_get_contents($source . '/dist/' . $name . '.zip');
    $sha = hash('sha256', $archive);
    $release = [$name . '.zip' => $archive, $name . '.sha256' => $sha . '  ' . $name . ".zip\n",
        $name . '.sig' => $sign($sha . '  ' . $name . ".zip\n")];
    foreach ($release as $file => $bytes) {
        file_put_contents($hub . '/releases/' . $file, $bytes);
    }

    $packages = [];
    $add = static function (string $kind, string $id, string $version, string $directory, string $label) use ($hub, $temporary, &$packages): void {
        $bytes = standZip($directory, $temporary . '/package.zip');
        $file = 'P3-' . $kind . '-' . $id . '-' . $version . '.zip';
        file_put_contents($hub . '/ext/archives/' . $file, $bytes);
        $packages[] = ['kind' => $kind, 'id' => $id, 'name' => $label, 'version' => $version, 'file' => $file,
            'size' => strlen($bytes), 'sha256' => hash('sha256', $bytes), 'p3_min' => '1.6.0', 'php_min' => '8.2', 'notes' => ''];
    };
    foreach (['affiliation' => 'affiliation', 'contact' => 'contact', 'download' => 'dwl', 'insights' => 'insights', 'share' => 'share'] as $folder => $id) {
        $add('module', $id, trim((string) simplexml_load_file("$source/var/modules/$folder/desc.xml")->Version), "$source/var/modules/$folder", ucfirst($folder));
    }
    foreach (array_map(static fn (string $file) => basename(dirname($file)), array_values(array_filter(glob("$source/var/templates/*/theme.json"), static fn (string $file) => basename(dirname($file)) !== "shared"))) as $theme) {
        $add('theme', $theme, json_decode((string) file_get_contents("$source/var/templates/$theme/theme.json"), true)['version'], "$source/var/templates/$theme", ucfirst($theme));
        $picture = "$source/var/admin/theme-previews/$theme.webp";
        if (is_file($picture)) {
            $packages[count($packages) - 1]['preview'] = base64_encode((string) file_get_contents($picture));
        }
    }
    $payload = json_encode(['schema' => 2, 'serial' => 7, 'published_at' => '2026-12-23', 'packages' => $packages], JSON_THROW_ON_ERROR);
    file_put_contents($hub . '/ext/catalogue.json', json_encode(['format' => 1, 'payload' => $payload,
        'signature' => base64_encode($sign(hash('sha256', $payload) . "  P3-catalogue-7.json\n"))]));

    // "slow" makes the fake publisher trickle its files, so that the progress bars can be seen.
    file_put_contents($temporary . '/hub-router.php', '<?php
        $path = parse_url($_SERVER["REQUEST_URI"], PHP_URL_PATH);
        $send = static function (string $file): void {
            header("Content-Length: " . filesize($file));
            if (!is_file(' . var_export($temporary . '/slow', true) . ')) { readfile($file); return; }
            foreach (str_split(file_get_contents($file), max(512, intdiv(filesize($file), 30))) as $chunk) {
                echo $chunk; flush(); usleep(120000);
            }
        };
        if ($path === "/releases/latest") { header("Location: http://" . $_SERVER["HTTP_HOST"] . "/releases/tag/v' . $version . '", true, 302); return true; }
        if (preg_match("~^/releases/download/v[0-9.]+/(.+)$~", $path, $m)) { $send(' . var_export($hub . '/releases/', true) . ' . basename($m[1])); return true; }
        if (preg_match("~^/ext/archives/(.+)$~", $path, $m)) { $send(' . var_export($hub . '/ext/archives/', true) . ' . basename($m[1])); return true; }
        return false;');
    [$process, $hubAddress] = standServer(['-t', $hub, $temporary . '/hub-router.php'], $temporary . '/hub.log');
    $servers[] = $process;

    $published = (string) file_get_contents($source . '/installer/p3-installer.php');
    standCheck(str_contains($published, trim((string) file_get_contents($source . '/src/Maintenance/core-release-public.pem'))),
        'The installer carries the publisher key of the engine.');
    $copy = static function (array $changes) use ($published, $temporary, $hubAddress, $public): string {
        $code = $published;
        $changes += [
            "const P3I_SCHEME = 'https';" => "const P3I_SCHEME = 'http';",
            "const P3I_HOSTS = array('github.com', '.githubusercontent.com');" => "const P3I_HOSTS = array('127.0.0.1');",
            'https://github.com/portix1/P3/releases/' => 'http://' . $hubAddress . '/releases/',
            'https://raw.githubusercontent.com/portix1/P3-Extensions/main/' => 'http://' . $hubAddress . '/ext/',
        ];
        foreach ($changes as $from => $to) {
            standCheck(str_contains($code, $from), 'Test substitution applies: ' . $from);
            $code = str_replace($from, $to, $code);
        }
        $code = preg_replace('/const P3I_KEY = ".*?";/s', 'const P3I_KEY = ' . var_export($public, true) . ';', $code);
        $file = $temporary . '/installer-' . bin2hex(random_bytes(4)) . '.php';
        file_put_contents($file, $code);
        return $file;
    };
    $installer = $copy([]);
    $siteFields = ['title' => 'Essai', 'admin_pseudo' => 'admin', 'admin_email' => 'admin@example.test', 'admin_password' => 'essai-installation-12'];
    $logIn = static function (StandBrowser $browser): bool {
        preg_match('/name="csrf_token" value="([^"]+)"/', $browser->request('/login.html')[1], $token);
        return $browser->request('/login.html', ['csrf_token' => $token[1] ?? '', 'pseudo' => 'admin', 'pass' => 'essai-installation-12'])[0] === 302
            // Un site neuf propose d'abord son site de départ (303), puis ouvre le tableau de bord.
            && in_array($browser->request('/Admin.html')[0], [200, 303], true) && $browser->request('/Admin.html')[0] === 200;
    };

    // Full path in French, at the root of a domain, with one feature and another theme.
    [$root, $browser] = standSite($temporary, $installer, $servers);
    standCheck(str_contains($browser->request('/p3-installer.php')[1], 'Choose your language'), 'Language comes first.');
    $stranger = new StandBrowser((fn () => $this->base)->call($browser));
    standCheck($stranger->request('/p3-installer.php')[0] === 403, 'A second browser is refused.');
    $page = $browser->send(['a' => 'language', 'language' => 'fr']);
    standCheck(str_contains($page, 'value="prepare"'), 'All checks pass: ' . strip_tags($page));
    $page = $browser->send(['a' => 'prepare']);
    standCheck(str_contains($page, 'value="contact" checked') && !str_contains($page, 'value="share" checked'), 'Contact only is preselected: ' . strip_tags($page));
    $progress = json_decode($browser->request('/p3-installer.php?progress=1')[1], true);
    standCheck(($progress['p'] ?? '') === 'download' && $progress['d'] === strlen($archive) && $progress['t'] === strlen($archive), 'The download is measured.');
    standCheck(json_decode($stranger->request('/p3-installer.php?progress=1')[1], true) === ['p' => ''], 'Progress is for the first browser only.');
    standCheck(str_contains($page, 'data:image/webp;base64,') === (bool) array_filter(array_column($packages, 'preview')), 'Theme pictures are shown.');
    standCheck(str_contains($page, 'value="modern" checked') && !str_contains($page, 'univers-guitare'), 'Modern preselected, site themes hidden.');
    $page = $browser->send(['a' => 'choose', 'modules' => ['contact'], 'theme' => 'valve']);
    standCheck(str_contains($page, 'id="site"'), 'Site screen.');
    $created = $browser->run($siteFields);
    standCheck($created['ok'] && $created['removed'], 'Site created and installer removed: ' . ($created['error'] ?? ''));
    clearstatcache(); // Changed by another process.
    standCheck(!is_file("$root/p3-installer.php") && !is_dir("$root/p3-install-work") && (glob("$root/p3-probe-*") ?: []) === []
        && (glob("$root/database/p3-witness-*") ?: []) === [], 'Nothing of the installer is left.');
    standCheck(is_file("$root/.htaccess") && is_file("$root/install.php"), 'P3 rules and installer are in place.');
    standCheck(is_dir("$root/var/modules/contact") && !is_dir("$root/var/modules/share") && is_dir("$root/var/templates/valve")
        && !is_dir("$root/var/templates/modern"), 'Only the chosen feature and theme.');
    standCheck($browser->request('/')[0] === 200 && $logIn($browser), 'Home, sign-in and administration work. ' . $browser->request('/')[0] . ' ' . $browser->request('/Admin.html')[0] . substr(implode('', array_filter(explode("\n", (string) @file_get_contents($root . '/server.log')), static fn ($l) => !str_contains($l, '[200]'))), -900) . substr((string) shell_exec('cat ' . escapeshellarg($root) . '/var/private/*.log ' . escapeshellarg($root) . '/tmp/*.log 2>&1; ls -R ' . escapeshellarg($root . '/var/private')), -1500));

    // The site created above takes the next version: what was not chosen does not come back.
    if (getenv('P3_APACHE') !== '1') {
        require_once $source . '/bootstrap/autoload.php';
        $next = $version . '1';
        $work = $root . '/var/private/next-version';
        mkdir($work, 0700, true);
        copy($source . '/dist/' . $name . '.zip', $work . '/next.zip');
        $zip = new ZipArchive();
        standCheck($zip->open($work . '/next.zip') === true && $zip->addFromString('P3/VERSION', $next . "\n") && $zip->close(), 'Next version builds.');
        $report = [];
        \Portix\Maintenance\CoreUpdater::applyVerifiedArchive($root, $work . '/next.zip', $next, $work, $report);
        clearstatcache();
        standCheck(trim((string) file_get_contents("$root/VERSION")) === $next, 'Next version is in place.');
        standCheck(is_dir("$root/var/modules/contact") && !is_dir("$root/var/modules/share") && !is_dir("$root/var/modules/affiliation")
            && !is_dir("$root/var/templates/modern") && is_dir("$root/var/templates/valve"), 'The update brings nothing back.');
        standCheck($browser->request('/')[0] === 200 && $browser->request('/Admin.html')[0] === 200, 'The updated site and its administration work.');
    }

    if (getenv('P3_BROWSER') === '1') {
        [, $computer] = standSite($temporary, $installer, $servers);
        [, $phone] = standSite($temporary, $installer, $servers);
        $address = static fn (StandBrowser $site): string => (fn () => $this->base)->call($site) . '/p3-installer.php';
        touch($temporary . '/slow');
        $driver = proc_open(['node', __DIR__ . '/test_installer_browser.cjs', $address($computer), $address($phone)], [], $pipes, $source);
        standCheck(proc_close($driver) === 0, 'Browser journey.');
        unlink($temporary . '/slow');
    }

    // A host which disables these functions must not answer with "error 500"; any other stop says why.
    foreach (['set_time_limit,ignore_user_abort,disk_free_space' => 'name="k"', 'random_bytes' => 'random_bytes()'] as $disabled => $expected) {
        $folder = $temporary . '/limited-' . bin2hex(random_bytes(3));
        mkdir($folder);
        copy($installer, $folder . '/p3-installer.php');
        [$process, $address] = standServer(['-d', 'disable_functions=' . $disabled, '-t', $folder], $temporary . '/limited.log');
        $servers[] = $process;
        standCheck(str_contains((new StandBrowser('http://' . $address))->request('/p3-installer.php')[1], $expected), 'Readable with ' . $disabled . ' disabled.');
    }

    // English, in a sub-folder, without any feature, next to the host's waiting page and rules.
    [$root, $browser] = standSite($temporary, $installer, $servers, '/nested/site');
    file_put_contents("$root/index.html", 'waiting page');
    file_put_contents("$root/default_index.html", 'LWS waiting page');
    file_put_contents("$root/default.php", '<?php // Hostinger waiting page');
    file_put_contents("$root/.htaccess", "AddDefaultCharset UTF-8\n");
    chmod("$root/index.html", 0666);
    chmod("$root/.htaccess", 0666); // The web server user owns its files, as on a real host.
    $browser->request('/p3-installer.php');
    $browser->send(['a' => 'language', 'language' => 'en']);
    $browser->send(['a' => 'prepare']);
    $browser->send(['a' => 'choose', 'theme' => 'modern']);
    // Starting over removes only what the installer placed.
    foreach (['packages', 'extract', 'place'] as $action) {
        standCheck($browser->step($action)['ok'], $action);
    }
    standCheck(is_file("$root/index.php") && is_file("$root/index.html.avant-p3")
        && is_file("$root/default_index.html.avant-p3") && is_file("$root/default.php.avant-p3"), 'Files placed, waiting pages set aside.');
    $browser->send(['a' => 'restart']);
    standCheck(!is_file("$root/index.php") && is_file("$root/index.html") && is_file("$root/default_index.html") && !is_dir("$root/var"), 'Start over restores the folder.');
    $browser->forgetToken();
    $browser->send(['a' => 'language', 'language' => 'en']);
    $browser->send(['a' => 'prepare']);
    $browser->send(['a' => 'choose', 'theme' => 'modern']);
    $refused = $browser->run(['admin_password' => 'short'] + $siteFields);
    standCheck(!$refused['ok'] && str_contains($refused['error'], 'password'), 'A refused creation is explained.');
    $second = $browser->step('create', $siteFields);
    standCheck($second['ok'], 'Second attempt succeeds: ' . ($second['error'] ?? ''));
    standCheck(str_starts_with((string) file_get_contents("$root/.htaccess"), 'AddDefaultCharset'), 'Host rules are kept first.');
    standCheck(is_file("$root/index.html.avant-p3") && $logIn($browser), 'English site works in a sub-folder.');

    // Folder not empty, then a site already there.
    [$root, $browser] = standSite($temporary, $installer, $servers);
    file_put_contents("$root/wp-config.php", '<?php');
    $browser->request('/p3-installer.php');
    $page = $browser->send(['a' => 'language', 'language' => 'fr']);
    standCheck(str_contains($page, 'wp-config.php') && !str_contains($page, 'value="prepare"'), 'Unexpected files are named and block.');
    unlink("$root/wp-config.php");
    mkdir("$root/var/sys", 0770, true);
    file_put_contents("$root/var/sys/config.json", '{}');
    array_map(static fn (string $path) => chmod("$root/$path", 0755), ['var', 'var/sys']);
    standCheck($browser->request('/p3-installer.php')[0] === 403, 'An existing site closes the installer.');

    // Private files readable: nothing is created.
    [$root, $browser] = standSite($temporary, $installer, $servers, '', false);
    $browser->request('/p3-installer.php');
    $browser->send(['a' => 'language', 'language' => 'fr']);
    $browser->send(['a' => 'prepare']);
    $browser->send(['a' => 'choose', 'theme' => 'modern']);
    $answer = $browser->run($siteFields);
    standCheck(!$answer['ok'] && str_contains($answer['error'], 'protégés'), 'An unprotected server blocks installation.');
    standCheck(!$browser->step('create', $siteFields)['ok'] && !is_file("$root/var/sys/config.json"), 'Creation stays closed.');
    // The next upload removes what that attempt had put in place, and starts from the checks.
    standCheck(is_file("$root/index.php"), 'The refused attempt left P3 files.');
    sleep(2);
    unlink("$root/p3-installer.php");
    copy($installer, "$root/p3-installer.php");
    $browser->forgetToken();
    $browser->request('/p3-installer.php');
    $page = $browser->send(['a' => 'language', 'language' => 'fr']);
    clearstatcache();
    standCheck(!is_file("$root/index.php") && str_contains($page, 'value="prepare"'), 'A new upload resumes cleanly.');

    // Closed after its lifetime; a new upload opens it again.
    [$root, $browser] = standSite($temporary, $copy(['const P3I_LIFETIME = 3600;' => 'const P3I_LIFETIME = 2;']), $servers);
    $browser->request('/p3-installer.php');
    sleep(4);
    standCheck($browser->request('/p3-installer.php')[0] === 403, 'Closed after the delay.');
    touch("$root/p3-installer.php");
    clearstatcache();
    $other = new StandBrowser((fn () => $this->base)->call($browser));
    standCheck($other->request('/p3-installer.php')[0] === 200, 'A new upload starts again, for a new browser.');

    // Offline: the three files beside the installer, GitHub unreachable.
    [$root, $browser] = standSite($temporary, $copy(['https://github.com/portix1/P3/releases/' => 'http://127.0.0.1:1/releases/']), $servers);
    foreach ($release as $file => $bytes) {
        file_put_contents("$root/$file", $bytes);
    }
    $browser->request('/p3-installer.php');
    $browser->send(['a' => 'language', 'language' => 'fr']);
    $page = $browser->send(['a' => 'prepare']);
    standCheck(str_contains($page, 'sans Internet') && str_contains($page, 'value="contact" checked'), 'Offline offers the archive content: ' . strip_tags($page));
    $browser->send(['a' => 'choose', 'modules' => ['contact', 'share'], 'theme' => 'valve']);
    $created = $browser->run($siteFields);
    standCheck($created['ok'] && is_dir("$root/var/modules/share") && !is_dir("$root/var/modules/insights") && $logIn($browser), 'Offline installation: ' . ($created['error'] ?? ''));

    // Forged files: nothing is installed.
    file_put_contents("$hub/releases/$name.zip", $archive . 'x');
    [$root, $browser] = standSite($temporary, $installer, $servers);
    $browser->request('/p3-installer.php');
    $browser->send(['a' => 'language', 'language' => 'fr']);
    standCheck(str_contains($browser->send(['a' => 'prepare']), 'origine des fichiers'), 'A modified archive is refused.');
    file_put_contents("$hub/releases/$name.zip", $archive);
    file_put_contents("$hub/releases/$name.sig", str_repeat('0', 384));
    standCheck(str_contains($browser->send(['a' => 'prepare']), 'origine des fichiers'), 'A wrong signature is refused.');
    file_put_contents("$hub/releases/$name.sig", $release[$name . '.sig']);
    $envelope = json_decode((string) file_get_contents("$hub/ext/catalogue.json"), true);
    $envelope['payload'] = str_replace('Valve', 'Forged', $envelope['payload']);
    file_put_contents("$hub/ext/catalogue.json", json_encode($envelope));
    $page = $browser->send(['a' => 'prepare']);
    standCheck(!str_contains($page, 'Forged') && str_contains($page, 'sans Internet'), 'A modified list is ignored.');
    standCheck(!is_file("$root/index.php"), 'Nothing placed.');

    if (getenv('P3_APACHE') === '1') {
        [$root, $browser] = standSite($temporary, $installer, $servers);
        $browser->request('/p3-installer.php');
        $browser->send(['a' => 'language', 'language' => 'fr']);
        file_put_contents("$hub/releases/$name.sig", $release[$name . '.sig']);
        $browser->send(['a' => 'prepare']);
        $browser->send(['a' => 'choose', 'theme' => 'modern']);
        standCheck($browser->run($siteFields)['ok'], 'Apache installation.');
        $database = basename((glob("$root/database/*.sqlite") ?: [''])[0]);
        foreach (["/database/$database", '/var/sys/config.json', '/var/private/', '/src/Core/Application.php'] as $private) {
            standCheck($browser->request($private)[0] === 403, 'Private under Apache: ' . $private);
        }
        standCheck($browser->request('/login.html')[0] === 200 && $browser->request('/p3-installer.php')[0] !== 200, 'Rewriting works, installer is gone.');
    }

    if (getenv('P3_APACHE') === '1') {
        // A folder inside another P3 site inherits its rules: the server answers 500 before PHP
        // runs, until the folder has its own "RewriteEngine On".
        $parent = $temporary . '/parent-site';
        mkdir($parent . '/child', 0777, true);
        chmod($parent, 0755);
        chmod($parent . '/child', 0777);
        copy($source . '/.htaccess', $parent . '/.htaccess');
        copy($installer, $parent . '/child/p3-installer.php');
        [$process, $address] = standApache($parent . '/child', true, $parent);
        $servers[] = $process;
        $browser = new StandBrowser('http://' . $address);
        standCheck($browser->request('/p3-installer.php')[0] === 500, 'The inherited rules are reproduced.');
        file_put_contents($parent . '/child/.htaccess', "RewriteEngine On\n");
        chmod($parent . '/child/.htaccess', 0666);
        $browser->send(['a' => 'language', 'language' => 'fr']);
        $browser->send(['a' => 'prepare']);
        $browser->send(['a' => 'choose', 'theme' => 'modern']);
        standCheck($browser->run($siteFields)['ok'], 'Installation inside another P3 site.');
        standCheck($browser->request('/')[0] === 200 && $logIn($browser), 'The nested site works.');
        standCheck($browser->request('/var/sys/config.json')[0] === 403, 'The nested site is protected.');

        // Same folder on a host where relative rewrite targets lead nowhere (LWS sub-domains).
        $parent = $temporary . '/aliased-site';
        mkdir($parent . '/child', 0777, true);
        chmod($parent, 0755);
        chmod($parent . '/child', 0777);
        copy($source . '/.htaccess', $parent . '/.htaccess');
        copy($installer, $parent . '/child/p3-installer.php');
        file_put_contents($parent . '/child/.htaccess', "RewriteEngine On\n");
        chmod($parent . '/child/.htaccess', 0666);
        [$process, $address] = standApache($parent . '/child', true, $parent, true);
        $servers[] = $process;
        $browser = new StandBrowser('http://' . $address);
        $browser->request('/p3-installer.php');
        $browser->send(['a' => 'language', 'language' => 'fr']);
        $browser->send(['a' => 'prepare']);
        $browser->send(['a' => 'choose', 'theme' => 'modern']);
        $installed = $browser->run($siteFields);
        standCheck($installed['ok'], 'Installation on a sub-domain of a shared host: ' . ($installed['error'] ?? ''));
        standCheck($browser->request('/')[0] === 200 && $logIn($browser), 'Its pages work.');
        foreach (['/sitemap.xml', '/robots.txt', '/feed.xml'] as $path) {
            standCheck($browser->request($path)[0] === 200, 'Its ' . $path . ' works.');
        }
        foreach (['/var/sys/config.json', '/src/Core/Application.php', '/database/'] as $private) {
            standCheck($browser->request($private)[0] === 403, 'Private on that host: ' . $private);
        }

        // 1.7.1: the delivered .htaccess alone, copied by hand, on both kinds of host, at the root and in a folder.
        foreach ([false, true] as $aliased) {
            $manual = $temporary . '/manual-' . ($aliased ? 'aliased' : 'plain');
            mkdir($manual . '/blog/src', 0777, true);
            mkdir($manual . '/src');
            foreach (['', '/blog'] as $folder) {
                copy($source . '/.htaccess', $manual . $folder . '/.htaccess');
                file_put_contents($manual . $folder . '/index.php', "<?php echo 'p3" . $folder . " ' . \$_SERVER['REQUEST_URI'];");
                file_put_contents($manual . $folder . '/robots.txt', 'old file');
                file_put_contents($manual . $folder . '/src/secret.txt', 'secret');
            }
            [$process, $address] = standApache($manual, true, '', $aliased);
            $servers[] = $process;
            $browser = new StandBrowser('http://' . $address);
            foreach (['', '/blog'] as $folder) {
                foreach (['robots.txt', 'sitemap.xml', 'feed.xml', 'llms.txt', 'login.html', 'unknown.php', 'search.html?q=a%20b'] as $path) {
                    $answer = $browser->request($folder . '/' . $path);
                    standCheck($answer[0] === 200 && $answer[1] === 'p3' . $folder . ' ' . $folder . '/' . $path,
                        'Manual copy, ' . ($aliased ? 'shared host' : 'plain host') . ': ' . $folder . '/' . $path . ' gives ' . $answer[0]);
                }
                standCheck($browser->request($folder . '/src/secret.txt')[0] === 403, 'Manual copy stays protected: ' . $folder);
            }
        }
    }

    echo "Installeur autonome : parcours, refus, reprise et hors ligne : OK\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'Installeur autonome : ÉCHEC - ' . $error->getMessage() . ' (ligne ' . $error->getLine() . ")\n");
    fwrite(STDERR, implode('', array_slice(preg_grep('/Warning|Fatal|installer|P3 :/', array_merge(...array_map("file", glob($temporary . "/*.log") ?: [] ?: [__FILE__]))), -8)));
    $status = 1;
} finally {
    foreach ($servers as $server) {
        proc_terminate($server);
    }
    standRemove($temporary);
}
exit($status);
