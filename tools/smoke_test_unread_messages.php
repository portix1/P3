<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
// P3 1.5.0 (G4) : le compteur de messages non lus ne compte ni les conversations lues, ni les archivées, ni celles de la corbeille.
require dirname(__DIR__) . '/bootstrap/autoload.php';
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$repository = new \Portix\Repository\ContactRepository($pdo);
if ($repository->countUnread() !== 0) { fwrite(STDERR, "Sans table, le compteur doit valoir 0\n"); exit(1); }
$pdo->exec('CREATE TABLE contact_conversations (id INTEGER PRIMARY KEY, unread INTEGER NOT NULL DEFAULT 0, archived INTEGER NOT NULL DEFAULT 0, deleted_at TEXT DEFAULT NULL)');
$pdo->exec("INSERT INTO contact_conversations (unread, archived, deleted_at) VALUES (1,0,NULL),(1,0,NULL),(0,0,NULL),(1,1,NULL),(1,0,'2026-12-01 10:00:00')");
$repository = new \Portix\Repository\ContactRepository($pdo);
if ($repository->countUnread() !== 2) { fwrite(STDERR, 'Attendu 2 messages non lus, obtenu ' . $repository->countUnread() . "\n"); exit(1); }
$repository->markRead(1);
if ($repository->countUnread() !== 1) { fwrite(STDERR, "Lire une conversation doit baisser le compteur\n"); exit(1); }
echo "Compteur de messages non lus : OK\n";
