<?php
declare(strict_types=1);

namespace Portix\Mail;

final class NativeMailTransport implements MailTransport
{
    public function __construct(private readonly ?string $root = null)
    {
    }

    public function send(
        string $recipient,
        string $subject,
        string $body,
        string $senderName,
        string $senderEmail
    ): bool {
        if (filter_var($recipient, FILTER_VALIDATE_EMAIL) === false) {
            return false;
        }
        // 1.5.9 : chaque envoi laisse une trace datée (sans adresse ni contenu) pour « À faire » et la santé du site.
        $status = new MailStatus($this->root);
        if (filter_var($senderEmail, FILTER_VALIDATE_EMAIL) === false) {
            $status->recordMissingSender();
            return false;
        }
        if (!function_exists('mail')) {
            $status->record(false);
            return false;
        }
        $subject = trim(str_replace(["\r", "\n"], ' ', $subject));
        $senderName = trim(str_replace(["\r", "\n", '"'], ['', '', ''], $senderName));
        $headers = [
            'From: "' . $senderName . '" <' . $senderEmail . '>',
            'Reply-To: ' . $senderEmail,
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: 8bit',
            'X-Mailer: Portix 3',
        ];
        $accepted = mail($recipient, $subject, $body, implode("\r\n", $headers));
        $status->record($accepted);
        return $accepted;
    }
}
