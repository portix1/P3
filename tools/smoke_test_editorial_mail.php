<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/bootstrap/autoload.php';
require dirname(__DIR__) . '/includes/class/settings.class.php';

use Portix\Infrastructure\Database;
use Portix\Infrastructure\Migrator;
use Portix\Mail\EditorialNotifier;
use Portix\Mail\MailStatus;
use Portix\Mail\MailTransport;
use Portix\Mail\NativeMailTransport;
use Portix\Repository\UserRepository;
use Portix\Support\Translator;

$check = static function (bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } };
$tmp = sys_get_temp_dir() . '/p3-mail-' . bin2hex(random_bytes(5));
mkdir($tmp . '/var/sys', 0777, true);
$status = 0;
try {
    $db = new Database($tmp . '/test.sqlite');
    (new Migrator($db))->migrate();
    $pdo = $db->connection();
    // Mise à jour depuis la 1.5.7 : la colonne revient, cochée pour les comptes déjà là.
    $pdo->exec('ALTER TABLE users DROP COLUMN notify_review');
    $add = $pdo->prepare('INSERT INTO users (pseudo, password_hash, email, first_name, last_name, is_admin, is_redactor) '
        . "VALUES (:pseudo, 'x', :email, :first, '', :admin, :redactor)");
    foreach ([['alice', 'alice@example.test', 'Alice', 1, 0], ['ada', 'ada@example.test', 'Ada', 1, 0],
        ['noaddress', '', '', 1, 0], ['bob', 'bob@example.test', 'Bob', 0, 1]] as [$pseudo, $email, $first, $admin, $redactor]) {
        $add->execute(['pseudo' => $pseudo, 'email' => $email, 'first' => $first, 'admin' => $admin, 'redactor' => $redactor]);
    }
    $pdo->exec('DELETE FROM schema_migrations WHERE version >= 22');
    if ((int) $pdo->query('SELECT COALESCE(MAX(version), 0) FROM schema_migrations')->fetchColumn() === 0) {
        $pdo->exec("INSERT INTO schema_migrations (version, applied_at) VALUES (21, '2026-01-01')");
    }
    (new Migrator($db))->migrate();
    $users = new UserRepository($pdo);
    $check($users->wantsReviewNotice('alice'), 'case cochée par défaut après la mise à jour');

    $transport = new class implements MailTransport {
        /** @var list<array<string,string>> */
        public array $sent = [];
        public bool $accept = true;
        public function send(string $recipient, string $subject, string $body, string $senderName, string $senderEmail): bool
        {
            $this->sent[] = compact('recipient', 'subject', 'body');
            return $this->accept;
        }
    };
    $_LANG = [];
    require dirname(__DIR__) . '/var/lang/fr.php';
    $translator = new Translator($_LANG);
    $config = ['title' => 'Mon site', 'mail_sender_email' => 'site@example.test', 'site_url' => 'https://example.test/p3/'];
    $_SERVER['HTTP_HOST'] = 'pirate.invalid';
    $notifier = new EditorialNotifier($config, $users, $translator, $transport);

    $notifier->reviewRequested('article', 7, "Mon\r\nBcc: x@y.z titre", 'bob');
    $check(array_column($transport->sent, 'recipient') === ['ada@example.test', 'alice@example.test'], 'administrateurs avec adresse seulement');
    $first = $transport->sent[0];
    $check(!str_contains($first['subject'], "\n") && !str_contains($first['subject'], "\r"), 'sujet sur une ligne');
    $check(str_contains($first['body'], 'https://example.test/p3/Admin-articles-edit-7.html') && !str_contains($first['body'], 'pirate'), 'lien bâti sur l’adresse réglée');
    $check(str_contains($first['body'], 'Bob vous demande de relire'), 'auteur nommé');

    $transport->sent = [];
    $users->setReviewNotice('ada', false);
    $notifier->reviewRequested('news', 3, 'Actu', 'alice');
    $check($transport->sent === [], 'ni l’auteur de l’action ni un administrateur qui a coupé les e-mails');

    $notifier->published('article', 'Titre', 'titre.html', 'bob', 'bob');
    $check($transport->sent === [], 'personne n’est prévenu de sa propre publication');
    $notifier->published('article', 'Titre', 'Admin-articles.html', 'bob', 'alice', '2027-01-02 09:00:00');
    $notifier->returned('article', 7, 'Titre', 'bob', 'alice', 'Ajouter une photo.');
    $check(count($transport->sent) === 2 && $transport->sent[0]['recipient'] === 'bob@example.test'
        && str_contains($transport->sent[0]['body'], 'Parution prévue') && str_contains($transport->sent[1]['body'], 'Ajouter une photo.'), 'programmation et renvoi à l’auteur');

    // Sans adresse réglée : pas de lien, même avec un en-tête Host.
    $transport->sent = [];
    (new EditorialNotifier(['site_url' => ''] + $config, $users, $translator, $transport))->published('news', 'Actu', 'actu.html', 'bob', 'alice');
    $check(!str_contains($transport->sent[0]['body'], 'http') && !str_contains($transport->sent[0]['body'], 'pirate'), 'aucun lien sans adresse réglée');

    // Un envoi qui lève une erreur n'interrompt pas l'action.
    $broken = new class implements MailTransport {
        public function send(string $recipient, string $subject, string $body, string $senderName, string $senderEmail): bool
        {
            throw new RuntimeException('serveur injoignable');
        }
    };
    ini_set('error_log', $tmp . '/errors.log');
    (new EditorialNotifier($config, $users, $translator, $broken))->published('news', 'Actu', 'actu.html', 'bob', 'alice');

    $mail = new MailStatus($tmp);
    $check($mail->problem('site@example.test') === 'ok' && $mail->problem('') === 'ok', 'rien à signaler au départ');
    (new NativeMailTransport($tmp))->send('bob@example.test', 'S', 'B', 'Site', '');
    $check($mail->problem('') === 'missing_sender', 'expéditeur manquant signalé');
    $mail->record(false);
    $check($mail->problem('site@example.test') === 'failed', 'échec signalé');
    $mail->record(true);
    $check($mail->problem('site@example.test') === 'ok', 'une réussite plus récente efface l’alerte');
    $check(!str_contains((string) file_get_contents($tmp . '/var/sys/mail_status.json'), '@'), 'aucune adresse enregistrée');
    $check(in_array('mail_status', \Portix\Module\ModuleManifest::ENGINE_SETTINGS, true), 'nom réservé au moteur');

    echo "E-mails de relecture et suivi des envois : OK\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'E-mails de relecture : ÉCHEC - ' . $error->getMessage() . ' (ligne ' . $error->getLine() . ")\n");
    $status = 1;
} finally {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmp, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $file) {
        $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
    }
    rmdir($tmp);
}
exit($status);
