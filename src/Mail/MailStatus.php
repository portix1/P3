<?php
declare(strict_types=1);

namespace Portix\Mail;

/**
 * 1.5.9 : dernière réussite et dernier échec d'envoi (var/sys/mail_status.json).
 * Aucune adresse ni aucun contenu n'est enregistré : des dates seulement.
 * P3 sait si le serveur a accepté le message, pas s'il est arrivé.
 */
final class MailStatus
{
    private readonly string $file;

    public function __construct(?string $root = null)
    {
        $this->file = ($root ?? dirname(__DIR__, 2)) . '/var/sys/mail_status.json';
    }

    public function record(bool $accepted): void
    {
        $this->write($accepted ? 'success' : 'failure');
    }

    /** Un e-mail devait partir et aucune adresse d'expéditeur n'est réglée. */
    public function recordMissingSender(): void
    {
        $this->write('missing_sender');
    }

    /** @return 'failed'|'missing_sender'|'ok' */
    public function problem(string $senderEmail): string
    {
        $data = $this->read();
        $senderSet = filter_var($senderEmail, FILTER_VALIDATE_EMAIL) !== false;
        if (!$senderSet) {
            return isset($data['missing_sender']) ? 'missing_sender' : 'ok';
        }
        return ($data['failure'] ?? 0) > ($data['success'] ?? 0) ? 'failed' : 'ok';
    }

    /** @return array<string, float> */
    private function read(): array
    {
        $data = is_file($this->file) ? json_decode((string) @file_get_contents($this->file), true) : null;
        return is_array($data) ? array_filter($data, 'is_numeric') : [];
    }

    private function write(string $key): void
    {
        // Un suivi impossible à écrire ne doit jamais gêner l'envoi ni l'action en cours.
        if (!is_dir(dirname($this->file))) {
            return;
        }
        $data = $this->read();
        $data[$key] = microtime(true);
        @file_put_contents($this->file, json_encode($data), LOCK_EX);
    }
}
