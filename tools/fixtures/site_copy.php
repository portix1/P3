<?php
declare(strict_types=1);

/**
 * Copie jetable du site, avec base neuve, modules livrés installés et comptes d'essai
 * (mot de passe « test-home-password »). Le serveur PHP ne démarre qu'à la demande.
 */
function p3TestSite(string $source, string $name): object
{
    $root = sys_get_temp_dir() . '/p3-' . $name . '-' . bin2hex(random_bytes(6));
    mkdir($root, 0770, true);
    $skip = ['.git', 'database', 'sessions', 'tmp', 'dist', 'var/private', 'var/sys', 'var/uploads', 'var/cache'];
    $copy = static function (string $from, string $to, string $relative = '') use (&$copy, $skip): void {
        foreach (scandir($from) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') { continue; }
            $path = ltrim($relative . '/' . $entry, '/');
            if (in_array($path, $skip, true) || is_link($from . '/' . $entry)) { continue; }
            if (is_dir($from . '/' . $entry)) { @mkdir($to . '/' . $entry, 0770, true); $copy($from . '/' . $entry, $to . '/' . $entry, $path); }
            else { copy($from . '/' . $entry, $to . '/' . $entry); }
        }
    };
    $copy($source, $root);
    $db = new Portix\Infrastructure\Database($root . '/database/' . $name . '-test.sqlite');
    (new Portix\Infrastructure\Migrator($db))->migrate();
    $repositories = new Portix\Repository\RepositoryRegistry($db);
    $installer = new Portix\Module\ModuleInstaller($db, $repositories->modules());
    foreach (glob($root . '/var/modules/*/desc.xml') ?: [] as $file) {
        $manifest = Portix\Module\ModuleManifest::fromXml($file, basename(dirname($file)));
        if ($manifest['schema_format'] === 'desc-csv' && !is_dir(dirname($file) . '/database')) { mkdir(dirname($file) . '/database', 0770, true); }
        $installer->installDirectory(dirname($file));
    }
    foreach (['admin', 'editor', 'publisher'] as $actor) {
        $repositories->users()->create($actor, password_hash('test-home-password', PASSWORD_DEFAULT), $actor . '@example.test', 'Test', $actor, $actor === 'admin', true);
    }
    $repositories->users()->saveArticlePermissions('publisher', ['publish' => true, 'edit_published' => true]);
    Portix\Configuration\SiteConfiguration::load($root)->update(['database_file' => $name . '-test.sqlite', 'template' => 'modern', 'title' => 'Site d’essai', 'debug' => true]);

    return new class($root, $db, $repositories) {
        /** @var resource|null */
        private $server = null;
        private string $base = '';

        public function __construct(public readonly string $root, public readonly object $db, public readonly object $repositories)
        {
        }

        public function start(): void
        {
            file_put_contents($this->root . '/router.php', '<?php $p=parse_url($_SERVER["REQUEST_URI"],PHP_URL_PATH); if($p!=="/" && is_file(__DIR__.$p)) { return false; } require __DIR__."/index.php";');
            $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
            if (!$socket) { throw new RuntimeException($error); }
            $address = stream_socket_get_name($socket, false);
            fclose($socket);
            $this->base = 'http://' . $address;
            $log = $this->root . '/server.log';
            $this->server = proc_open([PHP_BINARY, '-S', $address, '-t', $this->root, $this->root . '/router.php'], [['pipe', 'r'], ['file', $log, 'a'], ['file', $log, 'a']], $pipes, $this->root);
            if (!is_resource($this->server)) { throw new RuntimeException('Serveur d’essai indisponible'); }
            fclose($pipes[0]);
            for ($attempt = 0; $attempt < 40 && $this->request('/robots.txt')[0] === 0; $attempt++) { usleep(100000); }
        }

        /** @param list<string> $headers @return array{0:int,1:string,2:list<string>} */
        public function request(string $path, string $method = 'GET', string $body = '', array $headers = []): array
        {
            $context = stream_context_create(['http' => ['method' => $method, 'header' => implode("\r\n", $headers), 'content' => $body, 'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 15]]);
            $text = @file_get_contents($this->base . $path, false, $context);
            $received = $http_response_header ?? [];
            preg_match('~HTTP/\S+ (\d+)~', $received[0] ?? '', $match);
            return [(int) ($match[1] ?? 0), $text === false ? '' : $text, $received];
        }

        /** Ouvre une session : renvoie les en-têtes à joindre aux requêtes suivantes. @return list<string> */
        public function login(string $pseudo): array
        {
            $login = $this->request('/login.html');
            preg_match('/^Set-Cookie: (P3SID[a-f0-9]{24}=[^;]+)/mi', implode("\n", $login[2]), $cookie);
            preg_match('/name="csrf_token" value="([^"]+)"/', $login[1], $token);
            $headers = ['Content-Type: application/x-www-form-urlencoded', 'Cookie: ' . ($cookie[1] ?? '')];
            $logged = $this->request('/login.html', 'POST', http_build_query(['pseudo' => $pseudo, 'pass' => 'test-home-password', 'csrf_token' => $token[1] ?? '']), $headers);
            if (preg_match('/^Set-Cookie: (P3SID[a-f0-9]{24}=[^;]+)/mi', implode("\n", $logged[2]), $cookie)) { $headers[1] = 'Cookie: ' . $cookie[1]; }
            return $headers;
        }

        public function log(): string
        {
            return is_file($this->root . '/server.log') ? substr((string) file_get_contents($this->root . '/server.log'), -3000) : '';
        }

        public function close(): void
        {
            if (is_resource($this->server)) { proc_terminate($this->server); proc_close($this->server); }
            if (!is_dir($this->root)) { return; }
            $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($files as $file) { $file->isDir() ? @rmdir($file->getPathname()) : @unlink($file->getPathname()); }
            @rmdir($this->root);
        }
    };
}
