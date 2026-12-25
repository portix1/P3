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
    // 1.5.1 : une action protégée non validée est mise en file (redirection 303 vers sa page, sans effet).
    $queuedResponse = static function (array $response): bool {
        foreach ($response[2] as $header) {
            if (stripos($header, 'Location:') === 0) { return $response[0] === 303 && !str_contains($header, 'status='); }
        }
        return false;
    };
    $refused = static function (array $response) use ($queuedResponse): bool {
        return $queuedResponse($response) || (!in_array($response[0], [302, 303], true) && str_contains($response[1], 'exige votre mot de passe'));
    };
    $tasks = static fn (): int => (int) $pdo->query('SELECT COUNT(*) FROM pending_tasks')->fetchColumn();
    /** Confirms the password in the background, like var/admin/confirm.js. Returns the decoded answer and the status. */
    $confirm = static function (string $action, string $password, array &$auth) use ($request, $tokenOf): array {
        $page = $request('/Admin.html', 'GET', '', $auth);
        $answer = $request('/Admin-confirm.html', 'POST', http_build_query(['csrf_token' => $tokenOf($page[1]), 'confirm_action' => $action, 'pass' => $password]), $auth);
        return [$answer[0], (array) json_decode($answer[1], true), $answer];
    };

    $auth = $signIn('alice');
    $home = $request('/Admin.html', 'GET', '', $auth);
    // 1.5.3 : la mise à jour de version n'ajoute plus sa propre case à cocher à la file de validation.
    $updatesPage = $request('/Admin-config-updates.html', 'GET', '', $auth);
    $check($updatesPage[0] === 200 && !str_contains($updatesPage[1], 'type="checkbox" name="confirm_core_update"'), 'mise à jour de version : pas de seconde confirmation en plus de la file');
    $check(!str_contains($request('/Admin-config-themes.html', 'GET', '', $auth)[1], 'type="checkbox" name="themes_confirm"'), 'thèmes : pas de case à cocher en plus de la file');
    $check(!str_contains($home[1], 'intervention-banner') && !str_contains($home[1], 'Admin-intervention'), 'plus de bandeau ni de lien du mode intervention');
    $check(str_contains($home[1], 'p3-confirm-dialog') && str_contains($home[1], 'confirm.js'), 'fenêtre et script de confirmation présents');

    // 1. Consulter est libre : toutes les pages de la Configuration s'ouvrent sans rien.
    foreach (['Admin-config.html', 'Admin-config-modules.html', 'Admin-config-themes.html', 'Admin-config-seo.html', 'Admin-config-mail.html',
        'Admin-modmgr.html', 'Admin-trash.html', 'Admin-safety-rollback.html', 'Admin-articles-menu.html', 'Admin-menu.html',
        'Admin-config-updates.html', 'Admin-diagnostics.html', 'Admin-assistant.html', 'Admin-configuration.html',
        'Admin-configuration-site.html', 'Admin-configuration-services.html', 'Admin.html', 'Admin-users.html'] as $page) {
        $get = $request('/' . $page, 'GET', '', $auth);
        $check($get[0] === 200, 'consultation libre : ' . $page . ' (code ' . $get[0] . ')');
    }
    $configPage = $request('/Admin-config.html', 'GET', '', $auth);
    $check(str_contains($configPage[1], 'data-p3-protected="1"'), 'les pages de la Configuration sont marquées pour la fenêtre');
    $check(str_contains($request('/Admin-users.html', 'GET', '', $auth)[1], 'data-p3-protected="0"'), 'les autres pages ne le sont pas');
    $check($request('/Admin-intervention.html', 'GET', '', $auth)[0] === 303, 'l’ancienne adresse du mode intervention revient au tableau de bord');

    // 1.5.9 : essai d'un thème. Immédiat, sans effet sur la configuration, visible de l'administrateur seul.
    $activeTheme = (string) Portix\Configuration\SiteConfiguration::load($fixture)->get('template');
    $tried = $activeTheme === 'brutal' ? 'valve' : 'brutal';
    $queuedBefore = $tasks();
    $answer = $post('/Admin-config-themes.html', ['themes_action' => 'try', 'theme_id' => $tried], $auth);
    $check($answer[0] === 303 && $locationOf($answer) === './' && $tasks() === $queuedBefore, 'essai d’un thème immédiat, hors file (code ' . $answer[0] . ')');
    $mine = $request('/', 'GET', '', $auth);
    $check($mine[0] === $request('/')[0] && str_contains($mine[1], 'var/templates/' . $tried . '/') && str_contains($mine[1], 'p3-theme-preview')
        && str_contains(implode("\n", $mine[2]), 'Cache-Control: private, no-store'), 'l’administrateur voit le thème essayé, avec le bandeau, en réponse privée');
    $other = $request('/');
    $check(!str_contains($other[1], 'p3-theme-preview') && !str_contains($other[1], 'var/templates/' . $tried . '/'), 'le visiteur voit le thème actif');
    $redactorAuth = $signIn('bob');
    $check(!str_contains($request('/', 'GET', '', $redactorAuth)[1], 'p3-theme-preview'), 'le rédacteur voit le thème actif');
    $post('/Admin-config-themes.html', ['themes_action' => 'try', 'theme_id' => '../shared'], $auth);
    $check(str_contains($request('/', 'GET', '', $auth)[1], 'var/templates/' . $tried . '/'), 'thème inconnu refusé, l’essai en cours ne change pas');
    $check((string) Portix\Configuration\SiteConfiguration::load($fixture)->get('template') === $activeTheme, 'configuration inchangée par l’essai');
    $post('/Admin-config-themes.html', ['themes_action' => 'stop_try'], $auth);
    $check(!str_contains($request('/', 'GET', '', $auth)[1], 'p3-theme-preview') && $tasks() === $queuedBefore, 'arrêt de l’essai');

    // 1.5.9 : publication programmée et relecture des actualités, par les vrais formulaires.
    $one = static function (string $sql) use ($pdo): array { $row = $pdo->query($sql)->fetch(PDO::FETCH_ASSOC); return is_array($row) ? $row : []; };
    $answer = $post('/Admin-articles-new.html', ['title' => 'Article programmé', 'content' => '<p>Texte.</p>', 'category_id' => '', 'status' => 'scheduled', 'publish_at' => '2099-05-01T08:00'], $auth);
    $row = $one("SELECT * FROM articles WHERE slug = 'article-programme'");
    $check($answer[0] === 303 && ($row['status'] ?? '') === 'draft' && str_starts_with((string) ($row['publish_at'] ?? ''), '2099-05-01'), 'article programmé : brouillon daté (code ' . $answer[0] . ')');
    $check(!str_contains($request('/article-programme.html')[1], 'Texte.'), 'un article programmé n’est pas public');
    $post('/Admin-articles-edit-' . $row['id'] . '.html', ['title' => 'Article programmé', 'content' => '<p>Texte.</p>', 'category_id' => '', 'status' => 'scheduled', 'publish_at' => '2020-01-01T08:00'], $auth);
    $check(str_starts_with((string) $one("SELECT publish_at FROM articles WHERE slug = 'article-programme'")['publish_at'], '2099'), 'date passée refusée');
    $pdo->exec("UPDATE articles SET publish_at = '2020-01-01 00:00:00' WHERE slug = 'article-programme'");
    $check(str_contains($request('/article-programme.html')[1], 'Texte.'), 'paru à la première visite après l’heure');
    $redactorAuth = $signIn('dave');
    $post('/Admin-news-new.html', ['title' => 'Actualité à relire', 'intro' => '', 'content' => '<p>Nouvelle.</p>', 'status' => 'scheduled', 'publish_at' => '2099-05-01T08:00'], $redactorAuth);
    $check($one("SELECT id FROM news WHERE title = 'Actualité à relire'") === [], 'programmer exige le droit de publier');
    $post('/Admin-news-new.html', ['title' => 'Actualité à relire', 'intro' => '', 'content' => '<p>Nouvelle.</p>', 'status' => 'draft', 'submit_review' => '1'], $redactorAuth);
    $news = $one("SELECT * FROM news WHERE title = 'Actualité à relire'");
    $check(($news['status'] ?? '') === 'draft' && ($news['review_requested_at'] ?? null) !== null, 'publication demandée');
    $version = static function () use ($request, &$auth): string { preg_match('/name="news_version" value="([a-f0-9]{64})"/', $request('/Admin-news.html', 'GET', '', $auth)[1], $m); return $m[1] ?? ''; };
    $decide = static function (array $fields) use ($request, $tokenOf, &$auth, $news): array {
        $page = $request('/Admin-news.html', 'GET', '', $auth);
        return $request('/Admin-news-status-' . $news['id'] . '.html', 'POST', http_build_query(['csrf_token' => $tokenOf($page[1])] + $fields), $auth);
    };
    $check(str_contains($request('/Admin.html', 'GET', '', $auth)[1], 'attend votre relecture'), '« À faire » compte l’actualité');
    $check($decide(['status' => 'draft', 'news_version' => $version(), 'review_note' => ''])[0] === 302, 'renvoi traité');
    $check($one('SELECT review_requested_at FROM news WHERE id = ' . (int) $news['id'])['review_requested_at'] !== null, 'renvoi sans explication refusé');
    $decide(['status' => 'published', 'news_version' => str_repeat('0', 64)]);
    $check($one('SELECT status FROM news WHERE id = ' . (int) $news['id'])['status'] === 'draft', 'version périmée refusée');
    $decide(['status' => 'published', 'news_version' => $version()]);
    $check($one('SELECT status FROM news WHERE id = ' . (int) $news['id'])['status'] === 'published', 'actualité acceptée et publiée');

    // 1.5.9 : e-mail d'essai, case de « Mon compte » et accueil.
    $mailPage = $request('/Admin-config-mail.html', 'GET', '', $auth);
    $check(str_contains($mailPage[1], 'name="mail_test"'), 'bouton d’essai présent');
    $answer = $post('/Admin-config-mail.html', ['mail_test' => '1'], $auth);
    $check($answer[0] === 200 && !$queuedResponse($answer) && str_contains($answer[1], 'adresse d’expéditeur'), 'essai immédiat, expéditeur demandé');
    $profile = $request('/personnal.html', 'GET', '', $auth);
    $check(str_contains($profile[1], 'name="notify_review" value="1" checked'), 'case cochée par défaut');
    $post('/personnal.html', ['name' => 'Durand', 'firstname' => 'Alice', 'mail' => 'alice@example.test', 'notify_review_present' => '1'], $auth);
    $check((int) $one("SELECT notify_review FROM users WHERE pseudo = 'alice'")['notify_review'] === 0, 'case décochée enregistrée');
    $check(!str_contains($request('/personnal.html', 'GET', '', $redactorAuth)[1], 'notify_review'), 'pas de case pour un rédacteur');
    $post('/Admin-news-new.html', ['title' => 'Actu en attente de Dave', 'intro' => '', 'content' => '<p>N.</p>', 'status' => 'draft', 'submit_review' => '1'], $redactorAuth);
    $pdo->exec("INSERT INTO articles (title, slug, summary, body, status, position, created_by, publish_at, created_at, updated_at) VALUES ('Prévu de Dave', 'prevu-de-dave', '', '<p>P.</p>', 'draft', 950, 'dave', '2099-01-01 10:00:00', '2026-01-01', '2026-01-01')");
    $home = $request('/Admin.html', 'GET', '', $redactorAuth)[1];
    $check(str_contains($home, 'Actu en attente de Dave') && str_contains($home, 'En relecture') && str_contains($home, 'Prévu de Dave') && str_contains($home, 'Programmés'), 'accueil du rédacteur : relecture et programmés');
    Portix\Configuration\SiteConfiguration::load($fixture)->update(['mail_sender_email' => 'site@example.test']);
    (new Portix\Mail\MailStatus($fixture))->record(false);
    $pdo->exec("INSERT OR REPLACE INTO analytics_daily (day, page_views, visits_estimated, bot_views) VALUES ('" . gmdate('Y-m-d') . "', 9, 4, 0)");
    $home = $request('/Admin.html', 'GET', '', $auth)[1];
    $check(str_contains($home, 'le serveur l’a refusé'), 'accueil : envoi refusé signalé');
    $check(str_contains($home, '4 visites'), 'accueil : visites de la semaine');
    Portix\Configuration\SiteConfiguration::load($fixture)->update(['mail_sender_email' => '']);

    // Règle de Marc (22 décembre 2026) : ce qu'un administrateur a supprimé, seul un administrateur le récupère,
    // même pour le rédacteur auteur qui a le droit de supprimer ; la récupération ne demande pas de mot de passe.
    $pdo->prepare('UPDATE users SET article_permissions = ? WHERE pseudo = ?')
        ->execute([json_encode(['create' => true, 'edit_own' => true, 'delete_own' => true, 'all_categories' => true]), 'bob']);
    $pdo->exec("INSERT INTO articles (title, slug, summary, body, status, position, created_by, created_at, updated_at) VALUES ('Texte de Bob', 'texte-de-bob', '', '<p>B.</p>', 'draft', 900, 'bob', '2026-01-01', '2026-01-01')");
    $bobArticle = (int) $pdo->lastInsertId();
    $post('/Admin-articles.html', [], $auth);
    $token = $tokenOf($request('/Admin-articles.html', 'GET', '', $auth)[1]);
    $request('/Admin-articles-delete-' . $bobArticle . '.html', 'POST', http_build_query(['csrf_token' => $token]), $auth);
    $trashId = (int) ($one("SELECT id FROM content_trash WHERE title = 'Texte de Bob'")['id'] ?? 0);
    $bobAuth = $signIn('bob');
    $bobTrash = $request('/Admin-trash.html', 'GET', '', $bobAuth);
    $check($trashId > 0 && $bobTrash[0] === 200 && !str_contains($bobTrash[1], 'Texte de Bob'), 'le rédacteur ne voit pas ce qu’un administrateur a supprimé');
    $request('/Admin-trash.html', 'POST', http_build_query(['csrf_token' => $tokenOf($bobTrash[1]), 'trash_action' => 'restore', 'id' => $trashId]), $bobAuth);
    $check($one('SELECT id FROM articles WHERE id = ' . $bobArticle) === [], 'ni ne le récupère par un envoi forgé');
    $token = $tokenOf($request('/Admin-trash.html', 'GET', '', $auth)[1]);
    $request('/Admin-trash.html', 'POST', http_build_query(['csrf_token' => $token, 'trash_action' => 'restore', 'id' => $trashId]), $auth);
    $check($one('SELECT id FROM articles WHERE id = ' . $bobArticle) !== [], 'l’administrateur le récupère sans mot de passe');

    // 2. Sans mot de passe : l'action est mise en file, rien ne se passe sur le site (1.5.1).
    $answer = $post('/Admin-users-delete-bob.html', [], $auth);
    $check($queuedResponse($answer) && $exists('bob'), 'suppression d’un compte mise en file sans rien changer');
    $task = $pdo->query('SELECT * FROM pending_tasks ORDER BY id DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC);
    $check(is_array($task) && $task['account'] === 'alice' && $task['route'] === 'Admin-users-delete-bob' && $task['action'] === 'user.delete'
        && str_contains((string) $task['description'], '« bob »') && !str_contains((string) $task['fields'], 'csrf_token'), 'tâche gardée avec sa description, sans le jeton de formulaire');
    $check($db_count('task.queued') === 1, 'mise en file journalisée');
    $after = $request('/' . $locationOf($answer), 'GET', '', $auth);
    $check(str_contains($after[1], 'tasks-banner') && str_contains($after[1], '1 tâche en attente de validation') && str_contains($after[1], 'Admin-config-pending.html'), 'bandeau rouge avec le lien vers le récapitulatif');
    $answer = $post('/Admin-users-edit-carol.html', ['first_name' => 'Carol', 'last_name' => 'Petit', 'email' => 'carol@example.test', 'is_redactor' => '1'], $auth);
    $check($queuedResponse($answer) && $repos->users()->find('carol')->isAdmin(), 'retrait du rôle d’administrateur mis en file');
    foreach ([
        ['/Admin-config-modules.html', ['module_action' => 'uninstall_confirm', 'prefix' => 'dwl'], 'retrait d’un module'],
        ['/Admin-config-modules.html', ['module_action' => 'upload'], 'envoi d’un module'],
        ['/Admin-config-modules.html', ['module_action' => 'purge', 'prefix' => 'dwl', 'confirmation' => 'x'], 'effacement des données'],
        ['/Admin-config-modules.html', ['module_action' => 'enable', 'prefix' => 'search'], 'réactivation d’un module du moteur'],
        ['/Admin-config-themes.html', ['themes_action' => 'analyse'], 'envoi d’un thème'],
        ['/Admin-config-themes.html', ['themes_action' => 'install', 'theme_token' => 'x', 'themes_confirm' => 'yes'], 'installation d’un thème sans analyse'],
        ['/Admin-trash.html', ['trash_action' => 'empty', 'max_id' => '0', 'trash_count' => '1'], 'vidage de la corbeille (1.5.9)'],
        ['/Admin-trash.html', ['trash_action' => 'delete', 'id' => '1', 'trash_title' => 'x'], 'effacement définitif (1.5.9)'],
        ['/Admin-safety-rollback.html', ['safety_action' => 'restore_point', 'name' => 'x'], 'restauration d’un point'],
        ['/Admin-safety-rollback.html', ['safety_action' => 'delete_point', 'name' => 'x', 'confirm_delete_point' => 'yes'], 'suppression d’un point'],
        ['/Admin-config-updates.html', ['install_core_update' => '1', 'confirm_core_update' => '1', 'core_target_version' => '9.9.9'], 'installation d’une mise à jour'],
        ['/Admin-menu.html', ['menu_action' => 'save'], 'menu'],
    ] as [$path, $fields, $label]) {
        $before = $tasks();
        $answer = $post($path, $fields, $auth);
        $check($queuedResponse($answer) && $tasks() === $before + 1, $label . ' mis en file sans mot de passe (code ' . $answer[0] . ')');
    }
    $check(str_contains((string) $pdo->query("SELECT description FROM pending_tasks WHERE route = 'Admin-menu'")->fetchColumn(), ':'), 'tâche d’une page sans geste connu décrite par sa page');
    // 1.5.3 : un écran de structure n'a qu'une version en attente, et l'écran la montre.
    $menuTasks = static fn (): int => (int) $pdo->query("SELECT COUNT(*) FROM pending_tasks WHERE route = 'Admin-menu'")->fetchColumn();
    $post('/Admin-menu.html', ['menu_action' => 'save', 'newname' => 'Premier essai'], $auth);
    $post('/Admin-menu.html', ['menu_action' => 'save', 'newname' => 'Second essai'], $auth);
    $check($menuTasks() === 1, 'deux envois du menu : une seule tâche en attente');
    $menuPage = $request('/Admin-menu.html', 'GET', '', $auth);
    $check($menuPage[0] === 200 && str_contains($menuPage[1], 'value="Second essai"') && !str_contains($menuPage[1], 'value="Premier essai"'), 'l’écran du menu montre la version en attente (le second envoi)');
    $check(str_contains($menuPage[1], 'attend votre validation'), 'l’écran du menu annonce la version en attente');
    $footerTasks = static fn (): int => (int) $pdo->query("SELECT COUNT(*) FROM pending_tasks WHERE route = 'Admin-footer'")->fetchColumn();
    $firstColumn = (int) $pdo->query('SELECT id FROM footer_menu_columns ORDER BY position LIMIT 1')->fetchColumn();
    foreach (['Premier lien de pied', 'Second lien de pied'] as $footerLabel) {
        $post('/Admin-footer.html', ['footer_action' => 'save', 'column_count' => '3', 'links' => ['link_new_1' => ['id' => '0', 'column_id' => (string) $firstColumn, 'position' => '99', 'delete' => '0', 'label' => $footerLabel, 'url' => 'contact.html', 'enabled' => '1', 'target_blank' => '0']]], $auth);
    }
    $check($footerTasks() === 1, 'deux envois du pied de page : une seule tâche en attente');
    $footerPage = $request('/Admin-footer.html', 'GET', '', $auth);
    $check($footerPage[0] === 200 && str_contains($footerPage[1], 'value="Second lien de pied"') && !str_contains($footerPage[1], 'value="Premier lien de pied"') && str_contains($footerPage[1], 'attend votre validation'), 'l’écran du pied de page montre la version en attente');
    // 1.5.3 : sélecteur de pages sur le menu, le pied de page et les réglages d'identité (page d'accueil du site).
    foreach (['/Admin-menu.html', '/Admin-footer.html'] as $pickerPage) {
        $picker = $request($pickerPage, 'GET', '', $auth);
        $check($picker[0] === 200 && str_contains($picker[1], 'id="p3-page-catalog"') && str_contains($picker[1], 'data-p3-page-picker') && str_contains($picker[1], 'page-picker.js'), 'sélecteur de pages présent : ' . $pickerPage);
        $check(str_contains($picker[1], 'contact.html') && str_contains($picker[1], 'Choisir une page'), 'le catalogue propose les fonctions du site : ' . $pickerPage);
    }
    $identity = $request('/Admin-config-identity.html', 'GET', '', $auth);
    $check($identity[0] === 200 && str_contains($identity[1], 'name="defpage"') && preg_match('/<input[^>]*name="defpage"[^>]*data-p3-page-picker|<input[^>]*data-p3-page-picker[^>]*name="defpage"/', $identity[1]) === 1, 'page d’accueil du site : champ avec sélecteur de pages');
    // 1.5.3 : un lien du menu vers une page qui n'existe plus est signalé, sans rien changer sur le site.
    $pdo->exec("DELETE FROM pending_tasks WHERE route = 'Admin-menu'");
    $pdo->exec("INSERT INTO menu_items (name, description, url, position) VALUES ('Lien orphelin', '', 'page-qui-nexiste-pas.html', 900), ('Lien contact', '', 'contact.html', 901)");
    $orphans = $request('/Admin-menu.html', 'GET', '', $auth);
    $check(substr_count($orphans[1], 'plus publiée') === 1, 'page introuvable signalée une seule fois (la fonction Contact ne l’est pas)');
    $pdo->exec("DELETE FROM menu_items WHERE name IN ('Lien orphelin', 'Lien contact')");
    // Décision de Marc du 15 décembre 2026 : les vérifications sans effet restent immédiates.
    $before = $tasks();
    $answer = $post('/Admin-diagnostics.html', ['diagnostic_mode' => 'quick'], $auth);
    $check($answer[0] === 200 && $tasks() === $before, 'contrôle de santé immédiat (code ' . $answer[0] . ')');
    $answer = $post('/Admin-config-updates.html', ['check_extension_updates' => '1'], $auth);
    $check($answer[0] === 200 && $tasks() === $before, 'vérification des mises à jour immédiate');
    $answer = $post('/Admin-config-updates.html', ['check_extension_updates' => '1', 'install_core_update' => '1', 'confirm_core_update' => '1', 'core_target_version' => '9.9.9'], $auth);
    $check($queuedResponse($answer) && $tasks() === $before + 1, 'une mise à jour cachée derrière une vérification est mise en file');
    $pdo->exec('DELETE FROM pending_tasks');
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
    // 1.6.0 : mettre à jour ou installer depuis la liste officielle est réservé aux administrateurs.
    $before = $tasks();
    foreach (['rédacteur' => $bobAuth] as $who => $actor) {
        foreach ([['catalogue_install' => '1', 'kind' => 'module', 'id' => 'share', 'version' => '9.0.0', 'sha256' => str_repeat('a', 64)], ['catalogue_update_all' => '1']] as $fields) {
            $answer = $post('/Admin-config-updates.html', $fields, $actor);
            $check(in_array($answer[0], [302, 303, 401, 403], true) && $tasks() === $before, $who . ' : mise à jour refusée (code ' . $answer[0] . ')');
        }
    }
    $visit = $request('/Admin-config-updates.html', 'POST', 'catalogue_update_all=1', ['Content-Type: application/x-www-form-urlencoded']);
    $check(in_array($visit[0], [302, 303, 401, 403], true) && $tasks() === $before, 'visiteur : mise à jour refusée (code ' . $visit[0] . ')');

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
    $setDwl = static function (bool $enabled) use ($repos): void { $repos->modules()->setEnabled('search', $enabled); };
    $dwlOn = static fn (): bool => !empty($repos->modules()->findByPrefix('search')['enabled']);
    $setDwl(false);
    $enable = ['module_action' => 'enable', 'prefix' => 'search'];
    $answer = $post('/Admin-config-modules.html', $enable + ['p3_confirm' => (string) $configJson['token']], $auth);
    $check($dwlOn(), 'activation d’un module acceptée avec le jeton');
    $setDwl(false);
    $replay = $post('/Admin-config-modules.html', $enable + ['p3_confirm' => (string) $configJson['token']], $auth);
    $check($refused($replay) && !$dwlOn(), 'jeton rejoué refusé sur la Configuration');
    // Le mot de passe peut aussi accompagner le formulaire (sans JavaScript, scripts).
    $pdo->exec('DELETE FROM rate_limits');
    $answer = $post('/Admin-config-modules.html', $enable + ['p3_confirm_password' => 'faux'], $auth);
    $check(!$dwlOn(), 'mot de passe faux joint au formulaire refusé');
    $pdo->exec('DELETE FROM rate_limits');
    $answer = $post('/Admin-config-modules.html', $enable + ['p3_confirm_password' => $good], $auth);
    $check($dwlOn(), 'mot de passe joint au formulaire accepté');
    // Rien ne reste ouvert : le geste suivant demande de nouveau le mot de passe.
    $setDwl(false);
    $answer = $post('/Admin-config-modules.html', $enable, $auth);
    $check($refused($answer) && !$dwlOn(), 'rien ne reste ouvert après un geste confirmé');
    $pdo->exec('DELETE FROM pending_tasks');
    // 1.5.0 : enregistrer un réglage d’identité, de référencement ou d’e-mail ne demande rien et ne change rien.
    $mail = ['ux_section' => 'mail', 'langage' => 'fr', 'mail_sender_name' => 'Atelier', 'mail_sender_email' => 'atelier@example.test'];
    $answer = $post('/Admin-config-mail.html', $mail, $auth);
    $check($answer[0] === 200 && Portix\Configuration\SiteConfiguration::load($fixture)->get('mail_sender_email', '') !== 'atelier@example.test', 'réglage des e-mails mis en attente sans rien changer');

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

    // 5 bis (1.5.1). File des tâches : récapitulatif, suppression d'une tâche, validation unique puis rejeu dans l'ordre.
    $pdo->exec('DELETE FROM pending_tasks');
    $repos->users()->create('erin', $hash, 'erin@example.test', 'Roux', 'Erin', false, true);
    $repos->users()->create('fred', $hash, 'fred@example.test', 'Noir', 'Fred', false, true);
    $setDwl(false);
    $auth = $signIn('alice');
    $check($queuedResponse($post('/Admin-users-delete-erin.html', [], $auth)), 'tâche 1 en file');
    $check($queuedResponse($post('/Admin-config-modules.html', $enable, $auth)), 'tâche 2 en file');
    $check($queuedResponse($post('/Admin-users-delete-fred.html', [], $auth)), 'tâche 3 en file');
    $summary = $request('/Admin-config-pending.html', 'GET', '', $auth);
    $check($summary[0] === 200 && str_contains($summary[1], 'Tâche 1 :') && str_contains($summary[1], 'Tâche 3 :')
        && str_contains($summary[1], 'Supprimer le compte « erin »') && str_contains($summary[1], 'Activer la fonction « search »')
        && str_contains($summary[1], 'Valider les tâches restantes') && str_contains($summary[1], '>supprimer<'), 'récapitulatif : tâches numérotées, décrites, supprimables');
    // 1.5.4 (Y2) : le récapitulatif ne porte plus le titre ni le fil d'Ariane de « Changer l'identité du site ».
    $check(str_contains($summary[1], '<title>Tâches en attente de validation') && !str_contains($summary[1], '<title>Changer l’identité du site'),
        'récapitulatif : titre d’onglet propre');
    $check(!str_contains($summary[1], 'tasks-banner'), 'pas de bandeau sur le récapitulatif lui-même');
    $fredTask = (int) $pdo->query("SELECT id FROM pending_tasks WHERE route = 'Admin-users-delete-fred'")->fetchColumn();
    $post('/Admin-config-pending.html', ['pending_action' => 'remove_task', 'task' => (string) $fredTask], $auth);
    $check($tasks() === 2 && $exists('fred'), 'une tâche supprimée ne sera pas exécutée');
    $ids = array_map('intval', $pdo->query('SELECT id FROM pending_tasks ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));
    $replayOne = static function (string $url, int $id, array &$auth) use ($request, $tokenOf): array {
        $page = $request('/Admin.html', 'GET', '', $auth);
        $answer = $request('/' . $url, 'POST', http_build_query(['csrf_token' => $tokenOf($page[1]), 'p3_task' => (string) $id]),
            array_merge($auth, ['Accept: application/json']));
        return [$answer[0], (array) json_decode($answer[1], true)];
    };
    [$code, $json] = $replayOne('Admin-users-delete-erin.html', $ids[0], $auth);
    $check($code === 422 && ($json['ok'] ?? true) === false && $exists('erin') && $tasks() === 2, 'rejeu refusé sans validation par mot de passe');
    $pdo->exec('DELETE FROM rate_limits');
    [, $applyJson] = $confirm('settings.apply', $good, $auth);
    $apply = $post('/Admin-config-pending.html', ['pending_action' => 'apply', 'p3_confirm' => (string) $applyJson['token']], $auth);
    $check($apply[0] === 200 && str_contains($apply[1], 'data-p3-task-replay') && substr_count($apply[1], 'data-task="') === 2 && $exists('erin'), 'validation : lot de rejeu préparé, rien d’exécuté par la page elle-même');
    [$code, $json] = $replayOne('Admin-config-modules.html', $ids[0], $auth);
    $check($code === 422 && $exists('erin') && $tasks() === 2, 'une tâche ne se rejoue que sur sa page');
    [$code, $json] = $replayOne('Admin-users-delete-erin.html', $ids[0], $auth);
    $check($code === 200 && ($json['ok'] ?? false) === true && !$exists('erin'), 'tâche 1 rejouée : compte supprimé (' . json_encode($json, JSON_UNESCAPED_UNICODE) . ')');
    [$code, $json] = $replayOne('Admin-config-modules.html', $ids[1], $auth);
    $check($code === 200 && ($json['ok'] ?? false) === true && $dwlOn(), 'tâche 2 rejouée : module activé (' . json_encode($json, JSON_UNESCAPED_UNICODE) . ')');
    $check($tasks() === 0 && $db_count('task.applied') === 2, 'file vide, rejeux journalisés');
    [$code] = $replayOne('Admin-users-delete-erin.html', $ids[0], $auth);
    $check($code === 422, 'une tâche rejouée ne se rejoue pas');
    $setDwl(false);
    $check($queuedResponse($post('/Admin-config-modules.html', $enable, $auth)) && !$dwlOn(), 'après la validation, le geste suivant repasse par la file');
    $pdo->exec('DELETE FROM pending_tasks');

    // 1.7.1 : une page qui refuse la tâche en affichant son erreur (réponse 200) n'est plus annoncée « Effectuée ».
    $badZip = $fixture . '/refuse.zip';
    $archive = new ZipArchive();
    $archive->open($badZip, ZipArchive::CREATE);
    $archive->addFromString('mauvais-theme/theme.json', '{}');
    $archive->addFromString('mauvais-theme/script.php', '<?php echo 1;');
    $archive->close();
    foreach ([['Admin-config-themes', ['themes_action' => 'analyse'], 'theme_archive'], ['Admin-config-modules', ['module_action' => 'upload'], 'userfile'],
        ['Admin-config-modules', ['module_action' => 'purge', 'prefix' => 'dwl', 'confirmation' => 'faux'], '']] as [$refusedRoute, $refusedFields, $refusedFile]) {
        $refusedId = (new Portix\Configuration\PendingTasks($pdo, $fixture))->capture('alice', $refusedRoute, $refusedRoute . '.html', 'config.post', 'Refus attendu', $refusedFields,
            $refusedFile === '' ? [] : [$refusedFile => ['name' => 'refuse.zip', 'type' => 'application/zip', 'tmp_name' => $badZip, 'error' => UPLOAD_ERR_OK, 'size' => filesize($badZip)]]);
        [, $refusedJson] = $confirm('settings.apply', $good, $auth);
        $post('/Admin-config-pending.html', ['pending_action' => 'apply', 'p3_confirm' => (string) $refusedJson['token']], $auth);
        [$code, $json] = $replayOne($refusedRoute . '.html', $refusedId, $auth);
        $check($code === 422 && ($json['ok'] ?? true) === false && trim((string) ($json['message'] ?? '')) !== '',
            'tâche refusée par sa page : annoncée non effectuée, avec la raison (' . $refusedRoute . ' : ' . json_encode($json, JSON_UNESCAPED_UNICODE) . ')');
    }
    $pdo->exec('DELETE FROM pending_tasks');

    // Fichier envoyé : gardé à part, rendu à la page au rejeu comme s'il venait du navigateur.
    $tasksStore = new Portix\Configuration\PendingTasks($pdo, $fixture);
    $upload = tempnam(sys_get_temp_dir(), 'p3t');
    file_put_contents($upload, 'PK-contenu');
    $taskId = $tasksStore->capture('alice', 'Admin-config-modules', 'Admin-config-modules.html', 'config.post', 'Installer', ['module_action' => 'upload', 'csrf_token' => 'x'],
        ['userfile' => ['name' => 'demo.zip', 'type' => 'application/zip', 'tmp_name' => $upload, 'error' => UPLOAD_ERR_OK, 'size' => 10]]);
    $check($tasksStore->find('carol', $taskId) === null, 'une tâche n’appartient qu’à son compte');
    $taken = $tasksStore->takeForReplay('alice', $taskId);
    $replayFile = (string) ($taken['files']['userfile']['tmp_name'] ?? '');
    $check($taken['post'] === ['module_action' => 'upload'] && Portix\Configuration\PendingTasks::isUpload($replayFile) && file_get_contents($replayFile) === 'PK-contenu', 'fichier rendu au rejeu');
    $check(Portix\Configuration\PendingTasks::moveUpload($replayFile, $fixture . '/moved.zip') && is_file($fixture . '/moved.zip') && !Portix\Configuration\PendingTasks::isUpload($fixture . '/moved.zip'), 'fichier rejoué déplacé comme un envoi');
    $check($tasksStore->count('alice') === 0, 'tâche sortie de la file au rejeu');
    @unlink($upload);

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
    if (getenv("P3_KEEP")) { fwrite(STDERR, @file_get_contents($fixture . "/server.log")); } else { $remove($fixture); }
}
if ($status === 0) { echo "File de validation : consultation libre, actions protégées mises en file sans effet, récapitulatif, suppression, validation unique par mot de passe puis rejeu dans l’ordre ; jetons à usage unique liés au compte, à la session et à l’action ; journal OK.\n"; }
exit($status);
