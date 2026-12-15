<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
$source = dirname(__DIR__);
require $source . '/bootstrap/autoload.php';
require $source . '/includes/class/settings.class.php';

$fixture = sys_get_temp_dir() . '/p3-wizard-' . bin2hex(random_bytes(6));
mkdir($fixture, 0770, true);
$skip = ['.git', 'database', 'sessions', 'tmp', 'dist', 'var/private', 'var/sys', 'var/uploads', 'var/cache'];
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
    $db = new Portix\Infrastructure\Database($fixture . '/database/wizard-test.sqlite');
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
    $repos->modules()->setEnabled('home', true);
    $repos->modules()->setEnabled('share', false);
    Portix\Configuration\SiteConfiguration::load($fixture)->update(['database_file' => 'wizard-test.sqlite', 'defaultpage' => 'home', 'template' => 'six-cordes-ux-clair', 'title' => 'Titre initial', 'debug' => true]);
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

    /** Confirme le mot de passe en arrière-plan, comme var/admin/confirm.js : [code, réponse décodée]. */
    $confirm = static function (string $action, string $password, array &$auth) use ($request, $tokenOf): array {
        $page = $request('/Admin.html', 'GET', '', $auth);
        $answer = $request('/Admin-confirm.html', 'POST', http_build_query(['csrf_token' => $tokenOf($page[1]), 'confirm_action' => $action, 'pass' => $password]), $auth);
        return [$answer[0], (array) json_decode($answer[1], true)];
    };
    /** Valide tous les réglages en attente (récapitulatif commun). */
    $applyAll = static function (array &$auth) use ($confirm, $post, $good): array {
        [, $token] = $confirm('settings.apply', $good, $auth);
        return $post('/Admin-config-pending.html', ['pending_action' => 'apply', 'p3_confirm' => (string) ($token['token'] ?? '')], $auth);
    };
    $conf = static fn (string $key): string => (string) Portix\Configuration\SiteConfiguration::load($fixture)->get($key, '');
    $contactFile = $fixture . '/var/sys/contact.json';
    $contactValue = static function (string $key) use ($contactFile): string {
        $data = is_file($contactFile) ? json_decode((string) file_get_contents($contactFile), true) : [];
        return is_array($data) ? (string) ($data[$key] ?? '') : '';
    };
    $location = static fn (array $r): string => $locationOf($r);
    $auth = $signIn('alice');

    // 1. Accessible librement.
    $page = $request('/Admin-assistant.html', 'GET', '', $auth);
    $check($page[0] === 200 && str_contains($page[1], 'Admin-assistant-identity.html') && str_contains($page[1], 'Admin-assistant-contact_messages.html'), 'sommaire accessible sans le mode, panneaux du moteur et des modules');
    $check(!str_contains($page[1], 'intervention-banner'), 'plus de bandeau du mode intervention');
    $screen = $request('/Admin-assistant-identity.html', 'GET', '', $auth);
    $check($screen[0] === 200 && str_contains($screen[1], 'Titre initial') && str_contains($screen[1], 'setting-teaching'), 'écran prérempli, texte pédagogique présent');
    $check($request('/Admin-assistant-inconnu.html', 'GET', '', $auth)[0] === 404, 'panneau inconnu : 404');

    // 2. Une réponse invalide reste sur l'écran, une valide est gardée de côté sans rien écrire.
    $answer = $post('/Admin-assistant-identity.html', ['conftitle' => '', 'defpage' => 'home.html'], $auth);
    $check($answer[0] === 200 && str_contains($answer[1], 'field-error'), 'réponse invalide : erreur affichée');
    $answer = $post('/Admin-assistant-identity.html', ['conftitle' => 'Nouveau titre', 'defpage' => 'home.html'], $auth);
    $check($answer[0] === 303 && str_starts_with($location($answer), 'Admin-assistant-appearance'), 'réponse valide : écran suivant');
    $answer = $post('/Admin-assistant-contact_messages.html', ['recipient_name' => 'Accueil', 'notification_email' => 'alerte@example.test', 'trash_retention_days' => '45'], $auth);
    $check($answer[0] === 303, 'panneau d’un module accepté');
    $check($conf('title') === 'Titre initial' && $contactValue('notification_email') !== 'alerte@example.test', 'rien n’est écrit avant le récapitulatif');

    // 3. Récapitulatif : exactement ce qui change.
    $summary = $request('/Admin-config-pending.html', 'GET', '', $auth);
    $check($summary[0] === 200 && str_contains($summary[1], 'Nouveau titre') && str_contains($summary[1], 'alerte@example.test') && str_contains($summary[1], '45'), 'récapitulatif : changements annoncés');
    $check(!str_contains($summary[1], '— Page par défaut'), 'récapitulatif : pas de ligne pour une valeur inchangée');

    // 4. Le mot de passe se tape dans le récapitulatif ; absent ou faux : rien n'est écrit, on reste sur place.
    $check(str_contains($summary[1], 'data-p3-confirm="settings.apply"'), 'récapitulatif : validation avec la fenêtre de mot de passe');
    $check($request('/Admin-assistant-summary.html', 'GET', '', $auth)[0] === 303, 'l’ancien récapitulatif de l’assistant renvoie au récapitulatif commun');
    $answer = $post('/Admin-config-pending.html', ['pending_action' => 'apply'], $auth);
    $check($answer[0] === 403 && str_contains($answer[1], 'exige votre mot de passe') && $conf('title') === 'Titre initial', 'sans mot de passe : refusé, réponses gardées');
    [$badCode] = $confirm('settings.apply', 'faux', $auth);
    $answer = $post('/Admin-config-pending.html', ['pending_action' => 'apply', 'p3_confirm_password' => 'faux'], $auth);
    $check($answer[0] === 403 && $conf('title') === 'Titre initial', 'mauvais mot de passe : rien d’écrit');
    $check($db_count('confirm.failed') === 1, 'journal : l’échec est consigné (pas l’oubli)');
    $pdo->exec('DELETE FROM rate_limits');

    // 5. Bon mot de passe : un seul clic, exactement les réglages annoncés, journal sans valeurs.
    $before = $conf('site_description');
    $answer = $applyAll($auth);
    $check($answer[0] === 200 && $conf('title') === 'Nouveau titre', 'enregistrement accepté avec le mot de passe');
    $check($conf('title') === 'Nouveau titre' && $conf('site_description') === $before, 'réglage annoncé écrit, les autres intacts');
    $check($contactValue('notification_email') === 'alerte@example.test' && $contactValue('trash_retention_days') === '45', 'réglages du module écrits');
    $check($db_count('config.pending.applied') === 1, 'journal : un enregistrement');
    $log = (string) $pdo->query("SELECT context_json FROM audit_logs WHERE action = 'config.pending.applied'")->fetchColumn();
    $check(!str_contains($log, 'Nouveau titre') && !str_contains($log, 'alerte@example.test'), 'journal : pas de valeurs saisies');
    $check(str_contains($request('/Admin-config-pending.html', 'GET', '', $auth)[1], 'Aucune tâche en attente de validation'), 'réponses effacées après l’enregistrement');

    // 6. Un seul réglage : seul celui-là change.
    $post('/Admin-assistant-identity.html', ['site_description' => 'Une seule ligne'], $auth);
    $answer = $applyAll($auth);
    $check($conf('site_description') === 'Une seule ligne' && $conf('title') === 'Nouveau titre', 'écran seul : seul son réglage change');

    // 7. Abandon et session perdue : rien de modifié.
    $post('/Admin-assistant-identity.html', ['conftitle' => 'Abandonné'], $auth);
    $post('/Admin-config-pending.html', ['pending_action' => 'discard'], $auth);
    $check($conf('title') === 'Nouveau titre', 'abandon : rien de modifié');
    $auth2 = $signIn('alice');
    $post('/Admin-assistant-identity.html', ['conftitle' => 'Perdu'], $auth2);
    $auth3 = $signIn('alice');
    $check($conf('title') === 'Nouveau titre' && str_contains($request('/Admin-config-pending.html', 'GET', '', $auth3)[1], 'Perdu'), 'session perdue : les réglages enregistrés restent, les réponses non validées restent en attente pour la prochaine connexion');

    $post('/Admin-config-pending.html', ['pending_action' => 'discard'], $auth);

    // 8. Sans jeton de sécurité : refusé ; autre rôle : refusé.
    $answer = $request('/Admin-assistant-identity.html', 'POST', http_build_query(['conftitle' => 'Pirate']), $auth);
    $check($answer[0] !== 303 && !str_contains($request('/Admin-config-pending.html', 'GET', '', $auth)[1], 'Pirate'), 'sans jeton : réponse refusée');

    // 9. Tout se règle sans quitter l'assistant : modules, accueil, partage, personnes, santé, mises à jour.
    $home = $request('/Admin-assistant.html', 'GET', '', $auth)[1];
    foreach (['Admin-assistant-users.html', 'Admin-assistant-modules.html', 'Admin-assistant-updates.html', 'Admin-assistant-diagnostics.html', 'Admin-assistant-home_settings.html'] as $screen) {
        $check(str_contains($home, 'href="' . $screen . '"'), 'sommaire : écran ' . $screen . ' ' . implode(',', preg_match_all('/Admin-assistant-[a-z_]+/', $home, $mm) ? array_unique($mm[0]) : []));
    }
    $check(str_contains($request('/Admin-assistant-appearance.html', 'GET', '', $auth)[1], 'href="Admin-assistant-modules.html"'), 'parcours : apparence puis choix des modules');
    $modulesScreen = $request('/Admin-assistant-modules.html', 'GET', '', $auth);
    $check($modulesScreen[0] === 200 && str_contains($modulesScreen[1], 'name="module_share"') && str_contains($modulesScreen[1], 'name="module_contact"')
        && !str_contains($modulesScreen[1], 'name="module_articles"') && !str_contains($modulesScreen[1], 'name="module_home"'), 'modules : cases à cocher, sans les modules du moteur');
    $check(!str_contains($home, 'Admin-assistant-share_buttons.html'), 'module désactivé : pas d’écran de réglages');
    $answer = $post('/Admin-assistant-modules.html', ['module_share' => '1', 'module_contact' => '1'], $auth);
    $check($answer[0] === 303 && str_starts_with($location($answer), 'Admin-assistant-mail'), 'modules : écran suivant, la messagerie');
    $check($pdo->query("SELECT enabled FROM modules WHERE prefix = 'share'")->fetchColumn() == 0, 'module pas encore activé avant le récapitulatif');
    $shareScreen = $request('/Admin-assistant-share_buttons.html', 'GET', '', $auth);
    $check($shareScreen[0] === 200 && str_contains($shareScreen[1], 'name="networks[]"') && str_contains($shareScreen[1], 'value="bluesky"'), 'module choisi : ses réglages apparaissent dès maintenant');
    $answer = $post('/Admin-assistant-share_buttons.html', ['types' => ['', 'articles', 'news'], 'places' => ['', 'after'], 'networks' => [''], 'style' => 'labels', 'colors' => 'theme', 'size' => 'medium'], $auth);
    $check($answer[0] === 200 && str_contains($answer[1], 'field-error'), 'partage : aucun réseau refusé tout de suite');
    $answer = $post('/Admin-assistant-share_buttons.html', ['types' => ['', 'articles', 'news'], 'places' => ['', 'after'], 'networks' => ['', 'bluesky', 'email'], 'style' => 'labels', 'colors' => 'theme', 'size' => 'medium'], $auth);
    $check($answer[0] === 303, 'partage : réponse gardée');
    $answer = $post('/Admin-assistant-home_settings.html', ['days' => '30', 'exploration' => '50', 'refresh_minutes' => '60', 'tracking' => '0'], $auth);
    $check($answer[0] === 303, 'accueil : réponse gardée');
    $usersScreen = $request('/Admin-assistant-users.html', 'GET', '', $auth);
    $check(str_contains($usersScreen[1], 'name="invite_email"'), 'personnes : invitation depuis l’assistant');
    $answer = $post('/Admin-assistant-users.html', ['invite_first_name' => 'Eve', 'invite_email' => 'alice@example.test', 'invite_role' => 'redactor'], $auth);
    $check($answer[0] === 200 && str_contains($answer[1], 'field-error'), 'personnes : adresse déjà utilisée refusée');
    $answer = $post('/Admin-assistant-users.html', ['invite_first_name' => 'Eve', 'invite_email' => 'eve@example.test', 'invite_role' => 'autonomous'], $auth);
    $check($answer[0] === 303, 'personnes : invitation gardée');
    $summary = $request('/Admin-config-pending.html', 'GET', '', $auth)[1];
    $check(str_contains($summary, 'eve@example.test') && str_contains($summary, 'Rédacteur autonome') && str_contains($summary, 'Bluesky, Courriel'), 'récapitulatif : invitation et réseaux en clair ' . json_encode([str_contains($summary, 'eve@example.test'), str_contains($summary, 'Rédacteur autonome'), str_contains($summary, 'Bluesky, Courriel'), preg_match_all('~<td[^>]*>([^<]*)</td>~', $summary, $tdm) ? array_slice($tdm[1], 0, 40) : []], JSON_UNESCAPED_UNICODE));
    $answer = $applyAll($auth);
    $check($answer[0] === 200 && str_contains($answer[1], 'appliqué'), 'enregistrement du parcours complet');
    $check($pdo->query("SELECT enabled FROM modules WHERE prefix = 'share'")->fetchColumn() == 1, 'module activé au récapitulatif');
    $shareStored = $pdo->query("SELECT setting_value FROM share_settings WHERE setting_key = 'networks'")->fetchColumn();
    $check($shareStored === '["email","bluesky"]', 'partage : réseaux enregistrés, ordre existant gardé puis ajouts (' . $shareStored . ')');
    $homeStored = json_decode((string) file_get_contents($fixture . '/var/sys/home.json'), true);
    $check(($homeStored['days'] ?? 0) === 30 && strlen((string) ($homeStored['secret'] ?? '')) >= 32, 'accueil : réglage enregistré, secret créé');
    $check($pdo->query("SELECT COUNT(*) FROM user_invitations WHERE email = 'eve@example.test'")->fetchColumn() == 1, 'invitation créée au récapitulatif');
    $after = $request('/Admin-assistant.html' . (str_contains($location($answer), '?') ? substr($location($answer), strpos($location($answer), '?')) : ''), 'GET', '', $auth)[1];
    $check(str_contains($after, 'invitation.html?t='), 'sommaire : lien d’invitation affiché');
    $health = $request('/Admin-assistant-diagnostics.html', 'GET', '', $auth);
    $check($health[0] === 200 && str_contains($health[1], 'class="assistant-info"') && str_contains($health[1], 'PDO SQLite'), 'santé : résumé dans l’assistant');
    $answer = $post('/Admin-assistant-diagnostics.html', ['assistant_action' => 'check'], $auth);
    $check($answer[0] === 200 && str_contains($answer[1], 'contrôle(s) réussi(s)'), 'santé : vérification lancée dans l’assistant');
    $updates = $request('/Admin-assistant-updates.html', 'GET', '', $auth);
    $check($updates[0] === 200 && str_contains($updates[1], 'Version installée'), 'mises à jour : état dans l’assistant');
    $articles = $request('/Admin-assistant-articles_display.html', 'GET', '', $auth);
    $check($articles[0] === 200 && str_contains($articles[1], 'name="navigation_mode"') && str_contains($articles[1], 'name="show_author"'), 'articles : affichage réglé dans l’assistant');
    $answer = $post('/Admin-assistant-articles_display.html', ['header_enabled' => '1', 'show_articles' => '0', 'navigation_mode' => 'category', 'show_author' => '0', 'show_published' => '1', 'show_updated' => '1'], $auth);
    $check($answer[0] === 303, 'articles : réponse gardée');
    $applyAll($auth);
    $articleSettings = $pdo->query("SELECT setting_key, setting_value FROM article_settings")->fetchAll(PDO::FETCH_KEY_PAIR);
    $check(($articleSettings['navigation_mode'] ?? '') === 'category' && ($articleSettings['show_author'] ?? '') === '0' && ($articleSettings['show_articles'] ?? '') === '0', 'articles : affichage enregistré au récapitulatif');
    $sheet = $request('/Admin-assistant-handover.html', 'GET', '', $auth);
    $check($sheet[0] === 200 && str_contains($sheet[1], 'Nouveau titre') && str_contains($sheet[1], 'alerte@example.test') && str_contains($sheet[1], 'Fiche de passation'), 'fiche de passation : réglages en cours');
    $check(!str_contains($sheet[1], $good) && !str_contains($sheet[1], 'password_hash'), 'fiche de passation : aucun secret');
    $bob = $signIn('bob');
    $check(in_array($request('/Admin-assistant.html', 'GET', '', $bob)[0], [302, 303, 403], true), 'non-administrateur : accès refusé');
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
if ($status === 0) { echo "Assistant de configuration : sommaire, écrans préremplis, rien d’écrit avant le récapitulatif, mot de passe seulement à l’enregistrement, réglages annoncés uniquement, journal OK.\n"; }
exit($status);
