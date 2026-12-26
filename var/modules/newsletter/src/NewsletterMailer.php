<?php
declare(strict_types=1);

namespace PortixModule\Newsletter;

use Portix\Mail\MailStatus;

/** E-mail HTML avec sa version texte, par la fonction mail() de l'hébergeur. */
final class NewsletterMailer
{
    /** @param (callable(string, string, string, string): bool)|null $transport */
    public function __construct(private readonly string $root, private readonly string $siteUrl, private $transport = null)
    {
    }

    /** L'adresse d'expéditeur doit appartenir au domaine du site (ou à son domaine parent). */
    public static function senderMatchesSite(string $senderEmail, string $siteUrl): bool
    {
        if (filter_var($senderEmail, FILTER_VALIDATE_EMAIL) === false) {
            return false;
        }
        $host = strtolower((string) parse_url($siteUrl, PHP_URL_HOST));
        $domain = strtolower(substr((string) strrchr($senderEmail, '@'), 1));
        return str_contains($domain, '.') && ($host === $domain || str_ends_with($host, '.' . $domain));
    }

    /** En-tête sûr : une seule ligne, encodée en UTF-8 quand il le faut. */
    public static function encode(string $value): string
    {
        $value = trim((string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', $value));
        if (preg_match('/^[\x20-\x7E]*$/', $value) === 1 && strlen($value) <= 70) {
            return $value;
        }
        $chunks = [];
        $chunk = '';
        foreach (mb_str_split($value) as $character) {
            if (strlen($chunk . $character) > 42) {
                $chunks[] = $chunk;
                $chunk = '';
            }
            $chunk .= $character;
        }
        $chunks[] = $chunk;
        return implode("\r\n ", array_map(static fn (string $part): string => '=?UTF-8?B?' . base64_encode($part) . '?=', $chunks));
    }

    /**
     * @param string $unsubscribe adresse de désinscription en un clic (RFC 8058), vide pour les messages sans abonnement
     */
    public function send(string $recipient, string $subject, string $html, string $text, string $senderName, string $senderEmail, string $unsubscribe = ''): bool
    {
        if (filter_var($recipient, FILTER_VALIDATE_EMAIL) === false || filter_var($senderEmail, FILTER_VALIDATE_EMAIL) === false
            || preg_match('/[\r\n]/', $recipient . $senderEmail . $unsubscribe) === 1) {
            return false;
        }
        $domain = strtolower(substr((string) strrchr($senderEmail, '@'), 1));
        $name = self::encode(str_replace(['"', '\\', '<', '>'], '', $senderName));
        $boundary = 'p3-' . bin2hex(random_bytes(16));
        $headers = [
            'From: ' . (str_starts_with($name, '=?') ? $name : '"' . $name . '"') . ' <' . $senderEmail . '>',
            'Reply-To: ' . $senderEmail,
            'Message-ID: <' . bin2hex(random_bytes(16)) . '@' . $domain . '>',
            'MIME-Version: 1.0',
            'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
            'X-Mailer: Portix 3',
        ];
        if (str_starts_with($unsubscribe, 'https://')) {
            $headers[] = 'List-Id: <newsletter.' . $domain . '>';
            $headers[] = 'List-Unsubscribe: <' . $unsubscribe . '>';
            $headers[] = 'List-Unsubscribe-Post: List-Unsubscribe=One-Click';
        }
        $body = '';
        foreach (['plain' => $text, 'html' => $html] as $type => $content) {
            $content = str_replace(["\r\n", "\r", "\n"], ["\n", "\n", "\r\n"], $content);
            $body .= '--' . $boundary . "\r\nContent-Type: text/" . $type . "; charset=UTF-8\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\n"
                . quoted_printable_encode($content) . "\r\n";
        }
        $body .= '--' . $boundary . "--\r\n";
        $status = new MailStatus($this->root);
        if ($this->transport === null && !function_exists('mail')) {
            $status->record(false);
            return false;
        }
        $accepted = (bool) ($this->transport ?? static fn (string $to, string $s, string $b, string $h): bool => mail($to, $s, $b, $h))(
            $recipient, self::encode($subject), $body, implode("\r\n", $headers));
        $status->record($accepted);
        return $accepted;
    }
}
