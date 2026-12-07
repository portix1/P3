<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/bootstrap/autoload.php';

use Portix\Domain\ArticlePermissions as P;
use Portix\Domain\UserAccount as U;
use Portix\Domain\UserRole as R;

function roleAssert(bool $ok, string $label): void { if (!$ok) { throw new RuntimeException($label); } }
function roleUser(bool $admin, bool $redactor, string $json): U {
    return new U(['pseudo' => 'x', 'is_admin' => $admin ? 1 : 0, 'is_redactor' => $redactor ? 1 : 0, 'article_permissions' => $json]);
}

// Role -> rights -> role, for every role that can be chosen.
foreach (R::CHOICES as $role) {
    $v = R::apply($role);
    $user = roleUser($v['is_admin'] === 1, $v['is_redactor'] === 1, $v['article_permissions']);
    roleAssert(R::of($user) === $role, 'round trip ' . $role);
}
$redactor = R::apply(R::REDACTOR);
$autonomous = R::apply(R::AUTONOMOUS);
$admin = R::apply(R::ADMIN);
roleAssert($redactor['is_admin'] === 0 && $autonomous['is_admin'] === 0 && $admin['is_admin'] === 1, 'only admin is admin');

// Rights seen through ArticlePermissions.
$p = P::decode($redactor['article_permissions']);
roleAssert($p['publish'] === false && $p['edit_published'] === false && $p['create'] && $p['edit_own'], 'redactor needs review');
$p = P::decode($autonomous['article_permissions']);
roleAssert($p['publish'] === true && $p['edit_published'] === true && !$p['edit_others'] && !$p['delete_own'], 'autonomous publishes only');

// Existing accounts: defaults and empty JSON are a redactor, an admin stays admin whatever the JSON says.
roleAssert(R::of(roleUser(false, true, '{}')) === R::REDACTOR, 'empty permissions = redactor');
roleAssert(R::of(roleUser(false, true, json_encode(P::DEFAULTS))) === R::REDACTOR, 'defaults = redactor');
roleAssert(R::of(roleUser(true, false, '')) === R::ADMIN, 'admin wins');
roleAssert(R::of(roleUser(true, true, '{"create":false}')) === R::ADMIN, 'admin ignores permissions');

// Atypical accounts stay custom and are never rewritten by reading.
$atypical = [
    roleUser(false, true, '{"edit_others":true}'),
    roleUser(false, true, '{"publish":true}'),
    roleUser(false, true, '{"publish":true,"edit_published":true,"delete_own":true}'),
    roleUser(false, true, '{"all_categories":false,"categories":[3]}'),
    roleUser(false, true, '{"create":false,"edit_own":false}'),
    roleUser(false, false, '{}'),
    roleUser(false, true, 'not json'),
];
foreach ($atypical as $i => $user) { roleAssert(R::of($user) === R::CUSTOM, 'custom #' . $i); }

// Custom (or unknown) can never be applied.
foreach ([R::CUSTOM, 'root', ''] as $bad) {
    $failed = false;
    try { R::apply($bad); } catch (RuntimeException $e) { $failed = $e->getMessage() === 'users_role_invalid'; }
    roleAssert($failed, 'apply refuses "' . $bad . '"');
}

echo "User roles smoke test passed.\n";
