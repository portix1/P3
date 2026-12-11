<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/bootstrap/autoload.php';

use Portix\Domain\ArticlePermissions as P;
use Portix\Domain\UserAccount;
use Portix\Domain\UserRole;
use Portix\Infrastructure\Database;
use Portix\Infrastructure\Migrator;
use Portix\Repository\InvitationRepository as Invitations;
use Portix\Repository\RepositoryRegistry;

function invAssert(bool $ok, string $label): void { if (!$ok) { throw new RuntimeException($label); } }
function invFails(callable $call, string $code, string $label): void {
    try { $call(); } catch (RuntimeException $e) { invAssert($e->getMessage() === $code, $label . ' (' . $e->getMessage() . ')'); return; }
    throw new RuntimeException($label . ' (aucune erreur)');
}

$root = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'p3-invitations-' . getmypid() . '-' . bin2hex(random_bytes(4));
mkdir($root, 0777, true);
try {
    // 1. A site installed before 1.4.0 (schema 13) is upgraded without losing its accounts.
    $old = new Database($root . '/old.sqlite');
    $pdo = $old->connection();
    $pdo->exec('CREATE TABLE schema_migrations (version INTEGER PRIMARY KEY, applied_at TEXT NOT NULL)');
    for ($v = 2; $v <= 13; $v++) { $pdo->exec("INSERT INTO schema_migrations VALUES ($v, '2026-01-01 00:00:00')"); }
    $pdo->exec('PRAGMA user_version = 13');
    $pdo->exec("CREATE TABLE users (pseudo TEXT PRIMARY KEY, password_hash TEXT NOT NULL, email TEXT, last_name TEXT, "
        . "first_name TEXT NOT NULL DEFAULT '', is_admin INTEGER NOT NULL DEFAULT 0, is_redactor INTEGER NOT NULL DEFAULT 0, "
        . "auth_version INTEGER NOT NULL DEFAULT 1, article_permissions TEXT NOT NULL DEFAULT '{}', CHECK (is_admin = 1 OR is_redactor = 1))");
    $pdo->exec("INSERT INTO users (pseudo, password_hash, email, last_name, first_name, is_admin, is_redactor, article_permissions) "
        . "VALUES ('marc', 'x', 'marc@example.org', 'M', 'Marc', 1, 0, '{}'), ('atypique', 'y', 'a@example.org', 'A', 'Anne', 0, 1, '{\"edit_others\":true}')");
    (new Migrator($old))->migrate();
    (new Migrator($old))->migrate(); // second run is a no-op
    invAssert((int) $pdo->query('PRAGMA user_version')->fetchColumn() === 16, 'schema 16');
    $columns = array_column($pdo->query('PRAGMA table_info(users)')->fetchAll(PDO::FETCH_ASSOC), 'name');
    invAssert(in_array('last_login_at', $columns, true), 'colonne last_login_at ajoutée');
    invAssert((int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() === 2, 'comptes conservés');
    invAssert($pdo->query("SELECT article_permissions FROM users WHERE pseudo='atypique'")->fetchColumn() === '{"edit_others":true}', 'droits atypiques intacts');
    $pdo->exec("UPDATE users SET last_login_at = '2026-12-07 10:00:00' WHERE pseudo = 'marc'");
    invAssert($pdo->query("SELECT last_login_at FROM users WHERE pseudo='marc'")->fetchColumn() === '2026-12-07 10:00:00', 'écriture réelle de last_login_at');
    invAssert($pdo->query("SELECT name FROM sqlite_master WHERE name='user_invitations'")->fetchColumn() === 'user_invitations', 'table user_invitations créée');

    // 2. A new installation has the same schema.
    $fresh = new Database($root . '/fresh.sqlite');
    (new Migrator($fresh))->migrate();
    $freshPdo = $fresh->connection();
    invAssert($freshPdo->query("SELECT name FROM sqlite_master WHERE name='user_invitations'")->fetchColumn() === 'user_invitations', 'table neuve');
    $freshColumns = array_column($freshPdo->query('PRAGMA table_info(users)')->fetchAll(PDO::FETCH_ASSOC), 'name');
    invAssert(in_array('last_login_at', $freshColumns, true), 'colonne neuve');

    // 3. The repository, on the upgraded database.
    $repos = new RepositoryRegistry($old);
    $inv = $repos->invitations();
    $token = $inv->issue('  Claire@Example.org ', 'Claire', 'redactor', [], 'marc');
    invAssert(Invitations::looksLikeToken($token), 'forme du jeton');
    invAssert((int) $pdo->query('SELECT COUNT(*) FROM user_invitations WHERE token_hash = ' . $pdo->quote($token))->fetchColumn() === 0, 'jeton jamais stocké en clair');
    invAssert($pdo->query('SELECT token_hash FROM user_invitations')->fetchColumn() === hash('sha256', $token), 'jeton stocké haché');
    $row = $inv->findValid($token);
    invAssert($row !== null && $row['email'] === 'Claire@Example.org' && $row['role'] === 'redactor', 'invitation retrouvée');
    invAssert(count($inv->pending()) === 1, 'une invitation en attente');
    invAssert(strtotime($row['expires_at'] . ' UTC') - time() > 6 * 86400 && strtotime($row['expires_at'] . ' UTC') - time() <= 7 * 86400, 'durée de 7 jours');
    invAssert($inv->findValid('') === null && $inv->findValid(str_repeat('a', 43)) === null && $inv->findValid($token . 'x') === null, 'faux jetons refusés');

    // Refusals at issue time.
    invFails(fn () => $inv->issue('claire@example.org', '', 'redactor', [], 'marc'), 'users_invitation_pending', 'doublon en attente');
    invFails(fn () => $inv->issue('MARC@example.org', '', 'redactor', [], 'marc'), 'users_invitation_email_used', 'adresse déjà utilisée par un compte');
    invFails(fn () => $inv->issue('pas-une-adresse', '', 'redactor', [], 'marc'), 'users_invitation_email_invalid', 'adresse invalide');
    invFails(fn () => $inv->issue('b@example.org', '', 'custom', [], 'marc'), 'users_role_invalid', 'rôle inconnu');

    // Resend: the old link stops working, the new one works.
    $new = $inv->resend((int) $row['id'], 'marc');
    invAssert($new !== $token && $inv->findValid($token) === null && $inv->findValid($new) !== null, 'renvoi : ancien lien révoqué');
    invAssert(count($inv->pending()) === 1, 'une seule invitation en attente après renvoi');

    // Acceptance.
    invFails(fn () => $inv->accept($new, 'marc', 'hash'), 'users_pseudo_taken', 'identifiant déjà pris (casse ignorée)');
    invFails(fn () => $inv->accept($token, 'claire', 'hash'), 'users_invitation_invalid', 'ancien lien refusé');
    $pseudo = $inv->accept($new, 'claire', 'hash-claire');
    invAssert($pseudo === 'claire', 'compte créé');
    $account = $repos->users()->find('claire');
    invAssert($account instanceof UserAccount && UserRole::of($account) === UserRole::REDACTOR && $account->email() === 'Claire@Example.org' && $account->firstName() === 'Claire', 'bon rôle et bonne adresse');
    invFails(fn () => $inv->accept($new, 'claire2', 'hash'), 'users_invitation_invalid', 'usage unique');
    invAssert($inv->findValid($new) === null && $inv->pending() === [], 'invitation acceptée = plus en attente');
    invAssert($pdo->query('SELECT accepted_pseudo FROM user_invitations WHERE accepted_at IS NOT NULL')->fetchColumn() === 'claire', 'journal de l\'acceptation');

    // Other roles and category limit.
    $adminToken = $inv->issue('boss@example.org', 'Boss', 'admin', [], 'marc');
    $inv->accept($adminToken, 'boss', 'h');
    invAssert(UserRole::of($repos->users()->find('boss')) === UserRole::ADMIN, 'administrateur invité');
    $autoToken = $inv->issue('auto@example.org', 'Auto', 'autonomous', [], 'marc');
    $inv->accept($autoToken, 'auto', 'h');
    invAssert(UserRole::of($repos->users()->find('auto')) === UserRole::AUTONOMOUS, 'rédacteur autonome invité');
    $limitedToken = $inv->issue('lim@example.org', 'Lim', 'redactor', [3, 3, 0, -1, 5], 'marc');
    $inv->accept($limitedToken, 'lim', 'h');
    $p = $repos->users()->find('lim')->articlePermissions();
    invAssert($p['all_categories'] === false && $p['categories'] === [3, 5] && $p['publish'] === false, 'limitation aux catégories');

    // Revoke, expiry and purge.
    $t = $inv->issue('rev@example.org', '', 'redactor', [], 'marc');
    $id = (int) $inv->findValid($t)['id'];
    invAssert($inv->revoke($id) === true && $inv->revoke($id) === false && $inv->findValid($t) === null, 'révocation');
    invFails(fn () => $inv->accept($t, 'rev', 'h'), 'users_invitation_invalid', 'invitation révoquée refusée');
    $t = $inv->issue('exp@example.org', '', 'redactor', [], 'marc');
    $pdo->exec("UPDATE user_invitations SET expires_at = '2000-01-01 00:00:00' WHERE email = 'exp@example.org'");
    invAssert($inv->findValid($t) === null && $inv->pendingForEmail('exp@example.org') === null, 'invitation expirée');
    invFails(fn () => $inv->accept($t, 'exp', 'h'), 'users_invitation_invalid', 'invitation expirée refusée');
    invAssert($inv->issue('exp@example.org', '', 'redactor', [], 'marc') !== '', 'nouvelle invitation possible après expiration');
    $inv->purgeExpired();
    invAssert((int) $pdo->query("SELECT COUNT(*) FROM user_invitations WHERE expires_at = '2000-01-01 00:00:00'")->fetchColumn() === 0, 'purge des anciennes invitations');

    // The account email can no longer be taken twice, even if it appeared after the invitation.
    $t = $inv->issue('late@example.org', '', 'redactor', [], 'marc');
    $pdo->exec("INSERT INTO users (pseudo, password_hash, email, last_name, is_redactor) VALUES ('intrus', 'h', 'LATE@example.org', '', 1)");
    invFails(fn () => $inv->accept($t, 'late', 'h'), 'users_invitation_email_used', 'adresse prise entre-temps');
    invAssert($inv->findValid($t) !== null && $repos->users()->find('late') === null, 'rien créé en cas d\'échec');
} finally {
    $old = $fresh = $pdo = $freshPdo = $repos = $inv = null;
    foreach (glob($root . '/*') ?: [] as $file) { @unlink($file); }
    @rmdir($root);
}
echo "Invitations : migration depuis une base ancienne, jeton haché, 7 jours, usage unique, rôles, refus et révocation OK.\n";
