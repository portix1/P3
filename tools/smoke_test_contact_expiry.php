<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
// Contact 1.2.0 : seules les conversations lues et sans activité depuis le délai partent à la corbeille ;
// une conversation récupérée n'y repart pas aussitôt.
require dirname(__DIR__) . '/bootstrap/autoload.php';
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$pdo->exec("CREATE TABLE contact_conversations (id INTEGER PRIMARY KEY, status TEXT NOT NULL DEFAULT 'open', unread INTEGER NOT NULL DEFAULT 0, archived INTEGER NOT NULL DEFAULT 0, updated_at TEXT NOT NULL, deleted_at TEXT DEFAULT NULL)");
$pdo->exec('CREATE TABLE contact_messages (id INTEGER PRIMARY KEY, conversation_id INTEGER NOT NULL, deleted_at TEXT DEFAULT NULL)');
$check = static function (bool $ok, string $label): void {
    if (!$ok) { fwrite(STDERR, $label . PHP_EOL); exit(1); }
};
$at = static fn (int $days): string => gmdate('Y-m-d H:i:s', time() - $days * 86400);
$insert = $pdo->prepare('INSERT INTO contact_conversations (id, status, unread, archived, updated_at) VALUES (?, ?, ?, ?, ?)');
foreach ([[1, 'open', 0, 0, 400], [2, 'closed', 0, 0, 400], [3, 'open', 0, 1, 400], [4, 'open', 1, 0, 400], [5, 'open', 0, 0, 300]] as [$id, $status, $unread, $archived, $days]) {
    $insert->execute([$id, $status, $unread, $archived, $at($days)]);
    $pdo->exec("INSERT INTO contact_messages (conversation_id) VALUES ($id)");
}
$repository = new \Portix\Repository\ContactRepository($pdo);
$trashed = static fn (): array => array_map('intval', $pdo->query('SELECT id FROM contact_conversations WHERE deleted_at IS NOT NULL ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));
$check($repository->expireInactive(0) === 0 && $trashed() === [], '0 doit tout garder');
$check($repository->expireInactive(365) === 3 && $trashed() === [1, 2, 3], 'Attendu : les trois conversations lues et anciennes');
$check($repository->expireInactive(365) === 0, 'Rien à refaire au passage suivant');
$check($repository->purgeTrash(30) === 0, 'Rien ne doit être effacé le jour même');
$repository->applyAction([1], 'restore');
$check($repository->expireInactive(365) === 0 && $trashed() === [2, 3], 'Une conversation récupérée ne doit pas repartir aussitôt');
$pdo->exec("UPDATE contact_conversations SET deleted_at = '" . $at(31) . "' WHERE id = 2");
$check($repository->purgeTrash(30) === 2, 'La conversation et son message doivent être effacés après 30 jours');
$check((int) $pdo->query('SELECT COUNT(*) FROM contact_conversations WHERE id = 2')->fetchColumn() === 0, 'Effacement attendu');
echo "Expiration des conversations de contact : OK\n";
