<?php
declare(strict_types=1);

require_once __DIR__ . '/src/autoload.php';
require_once dirname(__DIR__, 3) . '/includes/class/html_sanitizer.class.php';

use Portix\Support\Translator;
use PortixModule\Newsletter\NewsletterSender;

if (!function_exists('newsletterTranslator')) {
    /** Textes du module dans la langue du site, pour les e-mails envoyés sans page. */
    function newsletterTranslator(string $root, array $config): Translator
    {
        $_LANG = [];
        foreach ([basename((string) ($config['lang'] ?? 'fr')), 'fr'] as $language) {
            $file = __DIR__ . '/lang/' . $language . '.php';
            if (is_file($file)) {
                include $file;
                break;
            }
        }
        return new Translator($_LANG);
    }

    function newsletterSender(string $root, array $config, Translator $translator, ?callable $transport = null, ?callable $clock = null): NewsletterSender
    {
        // La langue des e-mails est celle du site, pas celle de la personne qui navigue.
        $mails = newsletterTranslator($root, $config);
        $sender = NewsletterSender::build($root, $config, $mails, $transport, $clock);
        $sender->setConfirmSubject($mails->text('newsletter_mail_confirm_subject'));
        return $sender;
    }
}
