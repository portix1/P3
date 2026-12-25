<?php
declare(strict_types=1);

namespace Portix\Mail;

use Portix\Repository\UserRepository;
use Portix\Support\HumanDate;
use Portix\Support\Translator;
use Throwable;

/**
 * 1.5.9 : les trois e-mails de relecture. Appelé après la transaction : un envoi qui échoue
 * n'annule jamais l'action. Les liens viennent de l'adresse réglée, jamais de l'en-tête Host.
 */
final class EditorialNotifier
{
    /** @param array<string, mixed> $config */
    public function __construct(
        private readonly array $config,
        private readonly UserRepository $users,
        private readonly Translator $translator,
        private readonly ?MailTransport $transport = null
    ) {
    }

    /** Un contenu attend la relecture : les administrateurs qui veulent en être avertis. */
    public function reviewRequested(string $type, int $id, string $title, string $actor): void
    {
        $this->safely(function () use ($type, $id, $title, $actor): void {
            foreach ($this->users->reviewRecipients($actor) as $recipient) {
                $this->send($recipient, 'review', $title, $this->name($actor), $this->editPath($type, $id), '');
            }
        });
    }

    /** Publié ou programmé par une autre personne que l'auteur. */
    public function published(string $type, string $title, string $path, string $author, string $actor, ?string $publishAt = null): void
    {
        $this->toAuthor($author, $actor, function (string $email) use ($type, $title, $path, $actor, $publishAt): void {
            $this->send(
                $email, $publishAt === null ? 'published' : 'scheduled', $title, $this->name($actor), $path,
                $publishAt === null ? '' : HumanDate::format($publishAt, $this->translator)
            );
        });
    }

    /** Renvoyé pour correction, avec l'explication. */
    public function returned(string $type, int $id, string $title, string $author, string $actor, string $note): void
    {
        $this->toAuthor($author, $actor, function (string $email) use ($type, $id, $title, $actor, $note): void {
            $this->send($email, 'returned', $title, $this->name($actor), $this->editPath($type, $id), trim($note));
        });
    }

    private function toAuthor(string $author, string $actor, callable $send): void
    {
        $this->safely(function () use ($author, $actor, $send): void {
            if ($author === '' || strcasecmp($author, $actor) === 0) {
                return;
            }
            $account = $this->users->find($author);
            if ($account !== null && filter_var($account->email(), FILTER_VALIDATE_EMAIL) !== false) {
                $send($account->email());
            }
        });
    }

    private function send(string $recipient, string $kind, string $title, string $actorName, string $path, string $detail): void
    {
        $senderEmail = trim((string) ($this->config['mail_sender_email'] ?? ''));
        if ($senderEmail === '') {
            (new MailStatus())->recordMissingSender();
            return;
        }
        $siteTitle = trim((string) ($this->config['title'] ?? '')) ?: 'P3';
        $senderName = trim((string) ($this->config['mail_sender_name'] ?? '')) ?: $siteTitle;
        $title = trim((string) preg_replace('/\s+/u', ' ', strip_tags($title)));
        $body = sprintf($this->translator->text('notify_' . $kind . '_body'), $actorName, $title);
        if ($kind === 'scheduled') {
            $body .= "\n" . sprintf($this->translator->text('notify_scheduled_date'), $detail);
        } elseif ($kind === 'returned' && $detail !== '') {
            $body .= "\n\n" . $this->translator->text('notify_returned_note') . "\n" . strip_tags($detail);
        }
        $link = $this->link($path);
        if ($link !== '') {
            $body .= "\n\n" . $link;
        }
        if ($kind === 'review') {
            $body .= "\n\n" . $this->translator->text('notify_review_optout');
        }
        ($this->transport ?? new NativeMailTransport())->send(
            $recipient,
            $siteTitle . ' — ' . $this->translator->text('notify_' . $kind . '_subject') . ' : ' . $title,
            $body,
            $senderName,
            $senderEmail
        );
    }

    private function link(string $path): string
    {
        $base = rtrim(trim((string) ($this->config['site_url'] ?? '')), '/');
        $scheme = strtolower((string) parse_url($base, PHP_URL_SCHEME));
        if ($base === '' || filter_var($base, FILTER_VALIDATE_URL) === false || !in_array($scheme, ['http', 'https'], true)) {
            return '';
        }
        return $path === '' ? '' : $base . '/' . ltrim($path, '/');
    }

    private function editPath(string $type, int $id): string
    {
        return match ($type) {
            'news' => 'Admin-news-edit-',
            'page' => 'Admin-articles-pages-edit-',
            default => 'Admin-articles-edit-',
        } . $id . '.html';
    }

    private function name(string $pseudo): string
    {
        $account = $this->users->find($pseudo);
        $name = $account === null ? '' : trim($account->firstName() . ' ' . $account->lastName());
        return $name !== '' ? $name : $pseudo;
    }

    private function safely(callable $action): void
    {
        try {
            $action();
        } catch (Throwable $error) {
            error_log('P3 editorial mail: ' . $error->getMessage());
        }
    }
}
