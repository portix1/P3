<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/bootstrap/autoload.php';

use Portix\Configuration\SiteConfiguration;
use Portix\Infrastructure\Database;
use Portix\Infrastructure\Migrator;
use Portix\Repository\NewsRepository;
use Portix\Seo\IndexNow;
use Portix\Seo\PublishedContentEvents;

/**
 * IndexNow (P3 1.4.1) : file d'attente, regroupement, envoi unique par dix minutes, trois essais,
 * clé et fichier à la racine, annonces des contenus publiés. Aucun envoi réseau réel : le transport est simulé.
 */
function inCheck(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException('ÉCHEC - ' . $message);
    }
}

$root = sys_get_temp_dir() . '/p3-indexnow-' . bin2hex(random_bytes(6));
mkdir($root . '/var/sys', 0770, true);
$status = 1;
try {
    // 1. Sites existants : la migration 15 crée la file à partir d'une base en version 14.
    $database = new Database(':memory:');
    (new Migrator($database))->migrate();
    $pdo = $database->connection();
    inCheck((int) $pdo->query('PRAGMA user_version')->fetchColumn() === 15, 'schéma en version 15');
    $pdo->exec('DROP TABLE indexnow_queue');
    $pdo->exec('DELETE FROM schema_migrations');
    $pdo->exec("INSERT INTO schema_migrations (version, applied_at) VALUES (14, '2026-12-08 00:00:00')");
    $pdo->exec('PRAGMA user_version = 14');
    (new Migrator($database))->migrate();
    inCheck($pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE name = 'indexnow_queue'")->fetchColumn() == 1, 'table créée par la migration depuis la version 14');

    // 2. Adresses utilisables.
    inCheck(IndexNow::usableSiteUrl('https://www.universguitare.be/') === 'https://www.universguitare.be', 'site public accepté');
    foreach (['', 'http://localhost/test', 'http://127.0.0.1', 'https://monsite', 'https://exemple.test', 'ftp://exemple.org'] as $bad) {
        inCheck(IndexNow::usableSiteUrl($bad) === '', 'adresse refusée : ' . $bad);
    }

    // 3. Clé : créée une fois, fichier à la racine recréé s'il disparaît.
    $configuration = SiteConfiguration::load($root);
    $key = IndexNow::ensureKey($root, $configuration);
    inCheck(preg_match('/^[a-f0-9]{32}$/D', $key) === 1, 'clé de 32 caractères hexadécimaux');
    inCheck(is_file($root . '/' . $key . '.txt') && trim((string) file_get_contents($root . '/' . $key . '.txt')) === $key, 'fichier de clé à la racine');
    inCheck(IndexNow::ensureKey($root, SiteConfiguration::load($root)) === $key, 'clé conservée entre deux requêtes');
    unlink($root . '/' . $key . '.txt');
    IndexNow::ensureKey($root, SiteConfiguration::load($root));
    inCheck(is_file($root . '/' . $key . '.txt'), 'fichier de clé recréé');

    // 4. File, regroupement, envoi.
    $calls = [];
    $answer = 200;
    $transport = static function (string $endpoint, string $body) use (&$calls, &$answer): int {
        $calls[] = [$endpoint, json_decode($body, true)];
        return $answer;
    };
    $notifier = new IndexNow($pdo, 'https://www.example.org', $key, $transport);
    $now = 1_800_000_000;
    $notifier->queue('premier.html', $now);
    $notifier->queue('premier.html', $now + 5);
    $notifier->queue('/second.html', $now + 6);
    inCheck((int) $pdo->query('SELECT COUNT(*) FROM indexnow_queue')->fetchColumn() === 2, 'une même adresse n’est mise en file qu’une fois');
    inCheck($notifier->flush($now + 10) === 2, 'deux adresses envoyées');
    inCheck(count($calls) === 1 && $calls[0][0] === IndexNow::ENDPOINT, 'un seul appel groupé vers IndexNow');
    $payload = $calls[0][1];
    inCheck($payload['host'] === 'www.example.org' && $payload['key'] === $key
        && $payload['keyLocation'] === 'https://www.example.org/' . $key . '.txt'
        && $payload['urlList'] === ['https://www.example.org/premier.html', 'https://www.example.org/second.html'], 'contenu de l’envoi');
    inCheck($notifier->flush($now + 20) === 0 && count($calls) === 1, 'rien à renvoyer ensuite');

    // 5. Une adresse modifiée de nouveau n'est pas renvoyée avant dix minutes.
    $notifier->queue('premier.html', $now + 100);
    inCheck($notifier->flush($now + 200) === 0 && count($calls) === 1, 'pas de renvoi avant dix minutes');
    inCheck($notifier->flush($now + 10 + IndexNow::RESEND_AFTER + 1) === 1 && count($calls) === 2, 'renvoi après dix minutes');
    inCheck(count($calls[1][1]['urlList']) === 1, 'seule l’adresse modifiée est renvoyée');

    // 6. Échecs : trois essais, puis abandon, sans jamais lever d'exception.
    $answer = 500;
    $notifier->queue('fragile.html', $now + 5000);
    for ($attempt = 0; $attempt < 3; $attempt++) {
        $notifier->flush($now + 5000 + $attempt * (IndexNow::RESEND_AFTER + 1));
    }
    $row = $pdo->query("SELECT state, attempts, last_status FROM indexnow_queue WHERE url LIKE '%fragile%'")->fetch(PDO::FETCH_ASSOC);
    inCheck($row['state'] === 'failed' && (int) $row['attempts'] === 3 && (int) $row['last_status'] === 500, 'abandon après trois essais');
    $before = count($calls);
    $notifier->flush($now + 90000);
    inCheck(count($calls) === $before, 'plus de nouvel essai après l’abandon');
    $answer = 0;
    $notifier->queue('hors-ligne.html', $now + 91000);
    inCheck($notifier->flush($now + 91000) === 0, 'réseau absent : aucune erreur');
    $answer = 202;
    $notifier->queue('accepte.html', $now + 92000);
    inCheck($notifier->flush($now + 92000) >= 1, 'le code 202 est un succès');

    // 7. Les contenus publiés annoncent leur adresse ; un brouillon, jamais.
    $announced = [];
    PublishedContentEvents::reset();
    PublishedContentEvents::listen(static function (string $path) use (&$announced): void { $announced[] = $path; });
    PublishedContentEvents::listen(static function (): void { throw new RuntimeException('abonné en défaut'); });
    $news = new NewsRepository($pdo);
    $draft = $news->create('Brouillon', 'brouillon', 'marc', '', '', 'draft', null, '2026-12-10 10:00:00');
    inCheck($announced === [], 'un brouillon n’est pas annoncé');
    $news->update($draft, 'Brouillon', 'brouillon', '', '', 'published', '2026-12-10 10:05:00', '2026-12-10 10:05:00');
    inCheck($announced === ['brouillon.html'], 'publication annoncée');
    $announced = [];
    $news->update($draft, 'Brouillon', 'nouveau-nom', '', '', 'published', '2026-12-10 10:05:00', '2026-12-10 10:10:00');
    inCheck($announced === ['nouveau-nom.html', 'brouillon.html'], 'changement d’adresse : nouvelle et ancienne adresses annoncées');
    $announced = [];
    $news->update($draft, 'Brouillon', 'nouveau-nom', '', '', 'draft', null, '2026-12-10 10:15:00');
    inCheck($announced === ['nouveau-nom.html'], 'retrait annoncé');
    $announced = [];
    $news->update($draft, 'Brouillon', 'nouveau-nom', '', '', 'draft', null, '2026-12-10 10:20:00');
    inCheck($announced === [], 'un brouillon modifié n’est pas annoncé');
    $news->update($draft, 'Brouillon', 'nouveau-nom', '', '', 'published', '2026-12-10 10:25:00', '2026-12-10 10:25:00');
    $announced = [];
    $news->delete($draft);
    inCheck($announced === ['nouveau-nom.html'], 'suppression annoncée');
    PublishedContentEvents::reset();

    // 8. Désactivé par défaut : aucun abonné, aucun fichier.
    $fresh = SiteConfiguration::load(sys_get_temp_dir() . '/p3-indexnow-absent-' . bin2hex(random_bytes(4)));
    IndexNow::register($root, $fresh, $pdo, 'https://www.example.org', false);
    $announced = [];
    PublishedContentEvents::announce('x.html');
    inCheck($announced === [] && (int) $pdo->query("SELECT COUNT(*) FROM indexnow_queue WHERE url LIKE '%/x.html'")->fetchColumn() === 0, 'réglage désactivé : rien n’est mis en file');

    echo "IndexNow : migration, clé, file, regroupement, dix minutes, trois essais et annonces des contenus vérifiés.\n";
    $status = 0;
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
}
foreach (glob($root . '/*.txt') ?: [] as $file) { unlink($file); }
foreach (glob($root . '/var/sys/*') ?: [] as $file) { unlink($file); }
@rmdir($root . '/var/sys'); @rmdir($root . '/var'); @rmdir($root);
exit($status);
