<?php
declare(strict_types=1);

namespace PortixModule\Newsletter;

/**
 * Le seul endroit qui envoie : cron en ligne de commande, adresse secrète et relais des pages passent
 * par run(). Un verrou interdit deux envois à la fois ; une adresse est marquée avant l'appel à mail(),
 * pour que personne ne reçoive deux fois la même lettre.
 */
final class NewsletterSender
{
    private const REFUSALS = 3;

    public function __construct(
        private readonly NewsletterStore $store,
        private readonly NewsletterMailer $mailer,
        private readonly NewsletterMessage $message
    ) {
    }

    public static function build(string $root, array $config, \Portix\Support\Translator $translator, ?callable $transport = null, ?callable $clock = null): self
    {
        $message = new NewsletterMessage($root, $config, $translator);
        $store = new NewsletterStore($root, $clock);
        $store->set('sender_name', trim((string) ($config['mail_sender_name'] ?? '')) ?: $message->siteTitle());
        $store->set('sender_email', trim((string) ($config['mail_sender_email'] ?? '')));
        return new self($store, new NewsletterMailer($root, $message->siteUrl(), $transport), $message);
    }

    public function store(): NewsletterStore
    {
        return $this->store;
    }

    public function message(): NewsletterMessage
    {
        return $this->message;
    }

    /** Vide si les envois sont possibles, sinon la clé du message qui explique ce qui manque. */
    public function blocker(): string
    {
        if ($this->message->siteUrl() === '') {
            return 'newsletter_error_site_url';
        }
        $sender = $this->store->get('sender_email');
        if ($sender === '') {
            return 'newsletter_error_sender';
        }
        return NewsletterMailer::senderMatchesSite($sender, $this->message->siteUrl()) ? '' : 'newsletter_error_sender_domain';
    }

    /**
     * @param string $trigger cron, adresse, relais ou ecran
     * @return int e-mails acceptés par le serveur
     */
    public function run(int $seconds, int $maximum, string $trigger): int
    {
        $lock = fopen($this->store->directory() . '/envoi.lock', 'c');
        if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
            return 0;
        }
        try {
            $this->store->set('last_' . $trigger, $this->store->date());
            $this->store->purge();
            if ($this->blocker() !== '') {
                return 0;
            }
            $deadline = microtime(true) + $seconds;
            $sent = $this->confirmations($deadline, $maximum);
            return $sent + $this->letter($deadline, $maximum - $sent);
        } finally {
            $this->store->refreshFlag();
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /**
     * Envoie tout de suite la confirmation demandée par le formulaire : sans file, sans verrou et sans
     * attendre les plafonds des lettres (le formulaire a ses propres limites).
     */
    public function confirmNow(int $id): bool
    {
        $blocker = $this->blocker();
        if ($blocker !== '') {
            $this->store->set('confirm_error', $blocker);
            return false;
        }
        $query = $this->store->pdo()->prepare('SELECT * FROM subscribers WHERE id = ? AND state = \'pending\'');
        $query->execute([$id]);
        $row = $query->fetch();
        $sent = $row !== false && $this->confirmation($row);
        $this->store->refreshFlag();
        return $sent;
    }

    /**
     * Adresses ajoutées par l'administrateur : les confirmations partent tout de suite, dans la limite des
     * plafonds et de la durée ; le reste attend le prochain passage.
     *
     * @param list<int> $ids
     * @return int confirmations parties
     */
    public function confirmList(array $ids, int $seconds): int
    {
        $deadline = microtime(true) + $seconds;
        $query = $this->store->pdo()->prepare('SELECT * FROM subscribers WHERE id = ? AND state = \'pending\'');
        $sent = 0;
        if ($this->blocker() !== '') {
            $this->store->set('confirm_error', $this->blocker());
        } else {
            foreach ($ids as $id) {
                if (microtime(true) >= $deadline || $this->store->allowance() < 1) {
                    break;
                }
                $query->execute([$id]);
                $row = $query->fetch();
                $query->closeCursor();
                if ($row !== false && !$this->confirmation($row)) {
                    break;
                }
                $sent += $row === false ? 0 : 1;
            }
        }
        $this->store->refreshFlag();
        return $sent;
    }

    /** Les confirmations restées en attente (liste collée, ou envoi refusé à l'inscription). */
    private function confirmations(float $deadline, int $maximum): int
    {
        $sent = 0;
        $query = 'SELECT * FROM subscribers WHERE confirm_due = 1 AND state = \'pending\' ORDER BY requested_at, id LIMIT ' . max(0, $maximum);
        foreach ($this->store->pdo()->query($query)->fetchAll() as $row) {
            if (microtime(true) >= $deadline || $this->store->allowance() < 1 || !$this->confirmation($row)) {
                break;
            }
            $sent++;
        }
        return $sent;
    }

    /** @param array<string, mixed> $row */
    private function confirmation(array $row): bool
    {
        $pdo = $this->store->pdo();
        $token = bin2hex(random_bytes(32));
        // La demande est prise avant l'envoi : deux passages simultanés n'écrivent pas deux fois.
        $claim = $pdo->prepare('UPDATE subscribers SET confirm_due = 0, confirm_hash = ?, confirm_sent_at = ? WHERE id = ? AND confirm_due = 1');
        $claim->execute([hash('sha256', $token), $this->store->date(), $row['id']]);
        if ($claim->rowCount() !== 1) {
            return false;
        }
        $mail = $this->message->confirmation($this->message->siteUrl() . '/newsletter-confirmer.html?c=' . $token);
        $this->store->logSend($row['source'] === 'list' ? 'confirm_list' : 'confirm_form');
        if ($this->mailer->send((string) $row['email'], $this->subject(), $mail['html'], $mail['text'], $this->store->get('sender_name'), $this->store->get('sender_email'))) {
            $this->store->set('confirm_error', '');
            return true;
        }
        // Le serveur a refusé : la demande reste à envoyer.
        $pdo->prepare('UPDATE subscribers SET confirm_due = 1, confirm_sent_at = NULL WHERE id = ?')->execute([$row['id']]);
        $this->store->set('confirm_error', 'newsletter_error_refused');
        return false;
    }

    private string $confirmSubject = '';

    public function setConfirmSubject(string $subject): void
    {
        $this->confirmSubject = $subject;
    }

    private function subject(): string
    {
        return $this->confirmSubject !== '' ? $this->confirmSubject : $this->message->siteTitle();
    }

    private function current(): ?array
    {
        $pdo = $this->store->pdo();
        $now = $this->store->date();
        $pdo->prepare('UPDATE letters SET state = \'sending\', pause_reason = \'\', retry_at = NULL WHERE state = \'paused\' AND retry_at IS NOT NULL AND retry_at <= ?')->execute([$now]);
        $current = $pdo->query('SELECT * FROM letters WHERE state = \'sending\' ORDER BY started_at, id LIMIT 1')->fetch();
        if ($current) {
            return $current;
        }
        $due = $pdo->prepare('SELECT id FROM letters WHERE state = \'scheduled\' AND scheduled_at <= ? ORDER BY scheduled_at, id LIMIT 1');
        $due->execute([$now]);
        $id = $due->fetchColumn();
        if ($id === false) {
            return null;
        }
        $this->store->transaction(function () use ($pdo, $id, $now): void {
            $insert = $pdo->prepare('INSERT OR IGNORE INTO deliveries (letter_id, subscriber_id, state) SELECT ?, id, \'waiting\' FROM subscribers WHERE state = \'active\'');
            $insert->execute([$id]);
            $pdo->prepare('UPDATE letters SET state = \'sending\', started_at = ?, total = ? WHERE id = ?')->execute([$now, $insert->rowCount(), $id]);
        });
        $this->store->set('refused_streak', '');
        return $this->store->letter((int) $id);
    }

    private function letter(float $deadline, int $maximum): int
    {
        $letter = $this->current();
        if ($letter === null) {
            return 0;
        }
        $pdo = $this->store->pdo();
        $id = (int) $letter['id'];
        $next = $pdo->prepare('SELECT s.id, s.email, s.unsubscribe_key FROM deliveries d JOIN subscribers s ON s.id = d.subscriber_id
            WHERE d.letter_id = ? AND d.state = \'waiting\' ORDER BY s.id LIMIT 1');
        $mark = $pdo->prepare('UPDATE deliveries SET state = ?, claimed_at = ? WHERE letter_id = ? AND subscriber_id = ?');
        $streak = array_values(array_filter(array_map('intval', explode(',', $this->store->get('refused_streak')))));
        $sent = 0;
        while ($sent < $maximum && microtime(true) < $deadline && $this->store->allowance() > 0) {
            // Pause ou arrêt demandés pendant l'envoi.
            if (($this->store->letter($id)['state'] ?? '') !== 'sending') {
                return $sent;
            }
            $next->execute([$id]);
            $subscriber = $next->fetch();
            $next->closeCursor();
            if (!$subscriber) {
                break;
            }
            $mark->execute(['claimed', $this->store->date(), $id, $subscriber['id']]);
            $link = $this->message->siteUrl() . '/newsletter-partir.html?d=' . $subscriber['unsubscribe_key'] . '&l=' . $id;
            $this->store->logSend('letter');
            $accepted = $this->mailer->send((string) $subscriber['email'], (string) $letter['subject'],
                str_replace(NewsletterMessage::UNSUBSCRIBE, htmlspecialchars($link, ENT_QUOTES, 'UTF-8'), (string) $letter['html_sent']),
                str_replace(NewsletterMessage::UNSUBSCRIBE, $link, (string) $letter['text_sent']),
                (string) $letter['sender_name'], (string) $letter['sender_email'], $link);
            $mark->execute([$accepted ? 'sent' : 'refused', $this->store->date(), $id, $subscriber['id']]);
            $pdo->prepare('UPDATE letters SET ' . ($accepted ? 'sent = sent + 1' : 'refused = refused + 1') . ' WHERE id = ?')->execute([$id]);
            if ($accepted) {
                $sent++;
                $streak = [];
                $this->store->set('refused_streak', '');
                continue;
            }
            $streak[] = (int) $subscriber['id'];
            $this->store->set('refused_streak', implode(',', $streak));
            if (count($streak) >= self::REFUSALS) {
                $this->suspend($id, $streak);
                return $sent;
            }
        }
        if (($this->store->letter($id)['state'] ?? '') === 'sending' && $this->store->waiting($id) === 0) {
            $this->store->finish($id, 'sent');
        }
        return $sent;
    }

    /** Trois refus de suite : ces adresses repassent en attente et l'envoi reprend une heure plus tard. */
    private function suspend(int $id, array $subscribers): void
    {
        $pdo = $this->store->pdo();
        $this->store->transaction(function () use ($pdo, $id, $subscribers): void {
            $pdo->exec('UPDATE deliveries SET state = \'waiting\', claimed_at = NULL WHERE letter_id = ' . $id . ' AND subscriber_id IN (' . implode(',', array_map('intval', $subscribers)) . ')');
            $pauses = 1 + (int) $pdo->query('SELECT pauses FROM letters WHERE id = ' . $id)->fetchColumn();
            $pdo->prepare('UPDATE letters SET state = \'paused\', pause_reason = ?, pauses = ?, retry_at = ?, refused = MAX(0, refused - ?) WHERE id = ?')
                ->execute([$pauses >= 3 ? 'stuck' : 'refused', $pauses, $pauses >= 3 ? null : $this->store->date($this->store->now() + 3600), count($subscribers), $id]);
        });
        $this->store->set('refused_streak', '');
    }
}
