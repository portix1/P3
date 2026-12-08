<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}

$source = dirname(__DIR__);
require $source . '/bootstrap/autoload.php';
require $source . '/var/modules/articles/src/ArticleRepository.php';
$temporary = sys_get_temp_dir() . '/p3-install-routes-' . bin2hex(random_bytes(6));
mkdir($temporary, 0770, true);
$server = null;

function installRouteCheck(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function copyInstallSource(string $source, string $target, string $relative = ''): void
{
    $excluded = ['.git', 'dist', 'database', 'sessions', 'tmp', 'var/private', 'var/sys', 'var/uploads', 'var/cache'];
    foreach (scandir($source) ?: [] as $name) {
        $path = ltrim($relative . '/' . $name, '/');
        if ($name === '.' || $name === '..' || in_array($path, $excluded, true) || is_link($source . '/' . $name)) {
            continue;
        }
        if (is_dir($source . '/' . $name)) {
            mkdir($target . '/' . $name, 0770, true);
            copyInstallSource($source . '/' . $name, $target . '/' . $name, $path);
        } else {
            copy($source . '/' . $name, $target . '/' . $name);
        }
    }
}

try {
    foreach (['', '/nested/site'] as $prefix) {
        $documentRoot = $temporary . ($prefix === '' ? '/root' : '/subdirectory');
        $site = $documentRoot . $prefix;
        mkdir($site, 0770, true);
        copyInstallSource($source, $site);
        // Apache rewrite rules are tested independently by test_private_http.sh.
        // This router supplies the script path a web server passes to PHP.
        $router = $documentRoot . '/test-router.php';
        file_put_contents($router, '<?php $path = parse_url($_SERVER["REQUEST_URI"], PHP_URL_PATH); '
            . 'if ($path !== ' . var_export($prefix . '/', true) . ' && is_file(__DIR__ . $path)) { return false; } '
            . '$_SERVER["SCRIPT_NAME"] = ' . var_export($prefix . '/index.php', true) . '; '
            . 'require ' . var_export($site . '/index.php', true) . ';');
        $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
        if ($socket === false) {
            throw new RuntimeException($error);
        }
        $address = stream_socket_get_name($socket, false);
        fclose($socket);
        $server = proc_open([PHP_BINARY, '-S', $address, '-t', $documentRoot, $router],
            [['pipe', 'r'], ['file', $temporary . '/server.log', 'a'], ['file', $temporary . '/server.log', 'a']],
            $pipes, $site);
        if (!is_resource($server)) {
            throw new RuntimeException('Cannot start the isolated PHP server.');
        }
        fclose($pipes[0]);
        $cookies = [];
        $request = static function (string $path, ?array $post = null) use ($address, $prefix, &$cookies): array {
            $headers = ['User-Agent: P3-Installation-Test/1.0', 'DNT: 1'];
            if ($cookies !== []) {
                $headers[] = 'Cookie: ' . implode('; ', $cookies);
            }
            $headers[] = 'Content-Type: application/x-www-form-urlencoded';
            $context = stream_context_create(['http' => [
                'method' => $post === null ? 'GET' : 'POST',
                'header' => implode("\r\n", $headers),
                'content' => $post === null ? '' : http_build_query($post),
                'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 15,
            ]]);
            $body = @file_get_contents('http://' . $address . $prefix . $path, false, $context);
            $responseHeaders = $http_response_header ?? [];
            foreach ($responseHeaders as $header) {
                if (preg_match('/^Set-Cookie: ([^=]+)=([^;]*)/i', $header, $match)) {
                    $cookies[$match[1]] = $match[1] . '=' . $match[2];
                }
            }
            preg_match('~HTTP/\S+ (\d+)~', $responseHeaders[0] ?? '', $match);
            return [(int) ($match[1] ?? 0), $body === false ? '' : $body, implode("\n", $responseHeaders)];
        };
        for ($attempt = 0; $attempt < 40; $attempt++) {
            $form = $request('/install.php');
            if ($form[0] !== 0) {
                break;
            }
            usleep(100000);
        }
        installRouteCheck($form[0] === 200, 'Installer is accessible at ' . $prefix);
        preg_match('/name="token" value="([^"]+)"/', $form[1], $token);
        installRouteCheck(isset($token[1]), 'Installer token is present.');
        $installed = $request('/install.php', [
            'token' => $token[1], 'title' => 'Installation test', 'admin_pseudo' => 'admin',
            'admin_email' => 'admin@example.test', 'admin_password' => 'test-install-password',
            'database_name' => $prefix === '' ? '' : 'custom-site',
        ]);
        installRouteCheck($installed[0] === 200 && str_contains($installed[1], 'href="./">Ouvrir P3'),
            'Installation completes with a link to the site root.');
        installRouteCheck($request('/')[0] === 200, 'Fresh home page is accessible.');
        $alias = $request('/accueil.html');
        installRouteCheck($alias[0] === 301 && preg_match('~^Location: ' . preg_quote($prefix . '/', '~') . '$~mi', $alias[2]) === 1,
            'Legacy home redirects inside its own installation.');
        $login = $request('/login.html');
        installRouteCheck($login[0] === 200, 'Login form is accessible.');
        installRouteCheck($request('/Admin.html')[0] === 403, 'Anonymous administration remains forbidden.');
        preg_match('/name="csrf_token" value="([^"]+)"/', $login[1], $token);
        installRouteCheck(isset($token[1]), 'Login token is present.');
        $authenticated = $request('/login.html', [
            'csrf_token' => $token[1], 'pseudo' => 'admin', 'pass' => 'test-install-password',
        ]);
        installRouteCheck($authenticated[0] === 302, 'Administrator can log in.');
        foreach (['Admin.html', 'Admin-writing.html', 'Admin-management.html'] as $route) {
            installRouteCheck($request('/' . $route)[0] === 200, 'Administrator can open ' . $route);
        }
        // The Configuration menus only list links and stay open (the assistant is reached from them);
        // every page they lead to needs the intervention mode (P3 1.4.0): sent to the password screen first.
        foreach (['Admin-configuration.html', 'Admin-configuration-site.html', 'Admin-assistant.html'] as $route) {
            installRouteCheck($request('/' . $route)[0] === 200, 'Configuration menu ' . $route . ' opens without the intervention mode.');
        }
        foreach (['Admin-config.html', 'Admin-config-modules.html', 'Admin-config-themes.html'] as $route) {
            $gate = $request('/' . $route);
            installRouteCheck($gate[0] === 303 && str_contains($gate[2], 'Location: Admin-intervention.html?retour=' . rawurlencode($route)),
                'Configuration page ' . $route . ' needs the intervention mode.');
        }
        $interventionForm = $request('/Admin-intervention.html');
        installRouteCheck($interventionForm[0] === 200, 'The intervention screen itself stays reachable.');
        preg_match('/name="csrf_token" value="([^"]+)"/', $interventionForm[1], $interventionToken);
        $opened = $request('/Admin-intervention.html', [
            'csrf_token' => $interventionToken[1] ?? '', 'intervention_action' => 'open',
            'pass' => 'test-install-password', 'retour' => 'Admin-configuration.html',
        ]);
        installRouteCheck($opened[0] === 303, 'Administrator opens the intervention mode.');
        foreach (['Admin-configuration.html', 'Admin-configuration-site.html', 'Admin-configuration-module-safety.html'] as $route) {
            installRouteCheck($request('/' . $route)[0] === 200, 'Administrator can open ' . $route . ' in intervention mode');
        }
        // Audit du 1er décembre 2026 : changer l'adresse e-mail exige le mot de passe actuel.
        $profile = static function (array $fields) use ($request): string {
            $page = $request('/personnal.html');
            preg_match('/name="csrf_token" value="([^"]+)"/', $page[1], $profileToken);
            installRouteCheck(isset($profileToken[1]), 'Profile token is present.');
            return $request('/personnal.html', ['csrf_token' => $profileToken[1], 'name' => 'Admin', 'firstname' => 'Site'] + $fields)[1];
        };
        $profileDatabase = static function () use ($site): PDO {
            $config = json_decode((string) file_get_contents($site . '/var/sys/config.json'), true, 512, JSON_THROW_ON_ERROR);
            return new PDO('sqlite:' . $site . '/database/' . $config['database_file']);
        };
        $storedEmail = static fn (): string => (string) $profileDatabase()->query("SELECT email FROM users WHERE pseudo = 'admin'")->fetchColumn();
        $profile(['mail' => 'voleur@example.test']);
        installRouteCheck($storedEmail() === 'admin@example.test', 'Email cannot change without the current password.');
        sleep(2);
        $profile(['mail' => 'voleur@example.test', 'oldpass' => 'mauvais-mot-de-passe']);
        installRouteCheck($storedEmail() === 'admin@example.test', 'Email cannot change with a wrong password.');
        sleep(3);
        $profile(['mail' => 'nouvelle@example.test', 'oldpass' => 'test-install-password']);
        installRouteCheck($storedEmail() === 'nouvelle@example.test', 'Email changes with the current password.');
        installRouteCheck((int) $profileDatabase()->query("SELECT COUNT(*) FROM audit_logs WHERE action = 'user.email_changed' AND actor = 'admin'")->fetchColumn() === 1,
            'An email change is written to the audit log.');
        $profileDatabase()->exec("INSERT INTO users (pseudo, password_hash, email, last_name, first_name, is_admin, is_redactor) VALUES ('redac', '', 'redac@example.test', 'R', 'R', 0, 1)");
        sleep(2);
        $profile(['mail' => 'REDAC@example.test', 'oldpass' => 'test-install-password']);
        installRouteCheck($storedEmail() === 'nouvelle@example.test', 'An email already used by another account is refused.');
        // Gestion des comptes : une adresse déjà utilisée est refusée (sinon « mot de passe oublié » bloque les deux comptes).
        $adminForm = static function (string $path, array $fields) use ($request): string {
            $page = $request('/' . $path);
            preg_match('/name="csrf_token" value="([^"]+)"/', $page[1], $formToken);
            installRouteCheck(isset($formToken[1]), 'Account form token is present on ' . $path);
            return $request('/' . $path, ['csrf_token' => $formToken[1], 'first_name' => 'Double', 'last_name' => 'Adresse', 'is_redactor' => '1'] + $fields)[1];
        };
        $adminForm('Admin-users-new.html', ['pseudo' => 'doublon', 'email' => 'Redac@Example.test',
            'password' => 'doublon-password-1', 'password_confirm' => 'doublon-password-1']);
        installRouteCheck($profileDatabase()->query("SELECT COUNT(*) FROM users WHERE pseudo = 'doublon'")->fetchColumn() == 0,
            'Creating an account with an address already in use is refused.');
        $profileDatabase()->exec("INSERT INTO users (pseudo, password_hash, email, last_name, first_name, is_admin, is_redactor) VALUES ('autre', '', 'autre@example.test', 'A', 'A', 0, 1)");
        $adminForm('Admin-users-edit-autre.html', ['email' => 'redac@example.test']);
        installRouteCheck($profileDatabase()->query("SELECT email FROM users WHERE pseudo = 'autre'")->fetchColumn() === 'autre@example.test',
            'Giving an account an address already in use is refused.');
        $adminForm('Admin-users-edit-autre.html', ['email' => 'autre-nouvelle@example.test']);
        installRouteCheck($profileDatabase()->query("SELECT email FROM users WHERE pseudo = 'autre'")->fetchColumn() === 'autre-nouvelle@example.test',
            'A free address is still accepted.');
        $profileDatabase()->exec("DELETE FROM users WHERE pseudo = 'autre'");
        $profileDatabase()->exec("DELETE FROM users WHERE pseudo = 'redac'");
        $profileDatabase()->exec("UPDATE users SET email = 'admin@example.test' WHERE pseudo = 'admin'");
        $configuration = json_decode((string) file_get_contents($site . '/var/sys/config.json'), true, 512, JSON_THROW_ON_ERROR);
        $database = new Portix\Infrastructure\Database($site . '/database/' . $configuration['database_file']);
        $articles = new PortixModule\Articles\ArticleRepository($database->connection());
        $now = gmdate('Y-m-d H:i:s');
        $articleId = $articles->createArticle(null, 'Review regression', 'review-regression', '<p>Original text</p>',
            'pending', 'admin', null, $now);
        $reviewForm = static function () use ($request, $articleId): array {
            $page = $request('/Admin-articles.html?state=pending');
            installRouteCheck($page[0] === 200, 'Pending review list is accessible.');
            $document = new DOMDocument();
            @$document->loadHTML($page[1]);
            $xpath = new DOMXPath($document);
            $inputs = $xpath->query('//form[@action="Admin-articles-status-' . $articleId . '.html"]//input');
            $values = [];
            foreach ($inputs as $input) {
                $values[$input->getAttribute('name')] = $input->getAttribute('value');
            }
            installRouteCheck(isset($values['csrf_token'], $values['article_version']), 'Review form identifies its article version.');
            return $values;
        };
        $stale = $reviewForm();
        // Change and resubmit within the same timestamp, which defeats date-only checks.
        $articles->updateArticle($articleId, null, 'Review regression', 'review-regression', '<p>Changed text</p>',
            'draft', null, $now);
        $articles->updateArticleStatus($articleId, 'pending', $now);
        $currentArticle = $articles->find($articleId);
        $statusPath = '/Admin-articles-status-' . $articleId . '.html';
        $conflict = $request($statusPath, [...$stale, 'status' => 'published']);
        installRouteCheck($conflict[0] === 409 && str_contains($conflict[1], 'Relecture à actualiser'),
            'Stale approval is refused after modification and resubmission.');
        installRouteCheck($articles->find($articleId) === $currentArticle, 'Stale approval preserves every article field.');
        installRouteCheck($request('/review-regression.html')[0] === 404, 'Changed article remains private.');
        installRouteCheck($request($statusPath, [...$stale, 'status' => 'draft', 'review_note' => 'Old feedback'])[0] === 409,
            'Stale return for correction is refused too.');
        $fresh = $reviewForm();
        $withoutVersion = $fresh;
        unset($withoutVersion['article_version']);
        installRouteCheck($request($statusPath, [...$withoutVersion, 'status' => 'published'])[0] === 409,
            'An older form without a version must be reloaded.');
        installRouteCheck($request($statusPath, [...$fresh, 'article_version' => 'forged', 'status' => 'published'])[0] === 409,
            'An invalid version is refused.');
        installRouteCheck($articles->find($articleId) === $currentArticle, 'Refused actions preserve pending content and feedback.');
        if ($prefix === '') {
            $connection = $database->connection();
            $connection->beginTransaction();
            $connection->exec("UPDATE articles SET title = title WHERE id = " . $articleId);
            try {
                installRouteCheck($request($statusPath, [...$fresh, 'status' => 'published'])[0] === 409,
                    'A concurrent SQLite writer prevents publication without a server error.');
            } finally {
                $connection->rollBack();
            }
            installRouteCheck($articles->find($articleId) === $currentArticle, 'A lock conflict preserves the pending article.');
            $connection = null;
        }
        installRouteCheck($request($statusPath, [...$fresh, 'status' => 'published'])[0] === 302,
            'Fresh approval publishes the current article.');
        installRouteCheck($articles->find($articleId)['status'] === 'published' && $request('/review-regression.html')[0] === 200,
            'The approved version is public.');
        installRouteCheck($request($statusPath, [...$fresh, 'status' => 'published'])[0] === 409,
            'A repeated approval is refused.');
        $articles = null;
        $database = null;
        installRouteCheck($request('/var/templates/modern/style.min.css')[0] === 200, 'Public CSS is accessible.');
        installRouteCheck($request('/unknown-install-test.html')[0] === 404, 'Unknown page returns 404.');
        installRouteCheck($request('/install.php')[0] === 200, 'Installed site refuses a new installation gracefully.');
        // Audit du 1er décembre 2026 : si la configuration disparaît (transfert FTP, mise à jour ratée),
        // l'installeur ne doit pas se rouvrir au public tant qu'une base contient des comptes, quel que soit son nom.
        rename($site . '/var/sys/config.json', $site . '/var/sys/config.json.disparu');
        $orphan = $request('/install.php');
        installRouteCheck(!str_contains($orphan[1], 'name="token"') && str_contains($orphan[1], 'installation est bloquée'),
            'Installer stays closed when the configuration is missing but a site database exists.');
        installRouteCheck(!str_contains($orphan[1], (string) $configuration['database_file']),
            'The blocked installer does not reveal the database name.');
        $takeover = $request('/install.php', [
            'token' => $token[1] ?? 'x', 'title' => 'Prise de contrôle', 'admin_pseudo' => 'intrus',
            'admin_email' => 'intrus@example.test', 'admin_password' => 'intrusion-password',
        ]);
        installRouteCheck(!is_file($site . '/var/sys/config.json') && !str_contains($takeover[1], 'Installation terminée'),
            'A POST to the installer cannot create a new site over an existing one.');
        rename($site . '/var/sys/config.json.disparu', $site . '/var/sys/config.json');
        proc_terminate($server);
        proc_close($server);
        $server = null;
        echo 'Installation HTTP, home, login and administration verified at ' . ($prefix ?: '/') . PHP_EOL;
    }
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    if (is_file($temporary . '/server.log')) {
        fwrite(STDERR, substr((string) file_get_contents($temporary . '/server.log'), -3000));
    }
    $failed = true;
} finally {
    if (is_resource($server)) {
        proc_terminate($server);
        proc_close($server);
    }
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($temporary, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($files as $file) {
        $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
    }
    rmdir($temporary);
}
exit(isset($failed) ? 1 : 0);
