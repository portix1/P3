<?php
declare(strict_types=1);

// Formulaire au bas des pages, et relais d'envoi quand aucune tâche planifiée ne tourne.
$newsletterRoot = dirname(__DIR__, 3);
$newsletterDirectory = $newsletterRoot . '/var/private/module-data/newsletter';

if (is_file($newsletterDirectory . '/pied') && $route !== 'newsletter' && http_response_code() < 400) {
    require_once __DIR__ . '/boot.php';
    $store = new \PortixModule\Newsletter\NewsletterStore($newsletterRoot);
    $settings = $store->settings();
    $title = trim((string) ($CONFIG['title'] ?? '')) ?: 'P3';
    $e = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $template->set('newsletter_asset_version', trim((string) file_get_contents(__DIR__ . '/MODULE-VERSION')));
    $template->set('newsletter_footer', \Portix\View\Html::trusted('<aside class="newsletter-footer"><h2 class="newsletter-footer-title">' . $e($translator->text('newsletter_footer_title')) . '</h2>'
        . \PortixModule\Newsletter\NewsletterForm::html($translator, \PortixModule\Newsletter\NewsletterForm::consent($settings, $translator, $title), $settings['privacy'], 'newsletter-footer-email')
        . '</aside>'));
    $template->addSlot('footer', $moduleDirectory . '/templates/footer.tpl');
}

// Le relais n'existe que si le serveur sait répondre avant de travailler : aucun visiteur n'attend.
if (function_exists('fastcgi_finish_request') && is_file($newsletterDirectory . '/actif')
    && (int) file_get_contents($newsletterDirectory . '/actif') <= time()
    && (!is_file($newsletterDirectory . '/relais') || filemtime($newsletterDirectory . '/relais') < time() - 60)) {
    touch($newsletterDirectory . '/relais');
    $config = $CONFIG;
    register_shutdown_function(static function () use ($newsletterRoot, $config): void {
        try {
            @fastcgi_finish_request();
            ignore_user_abort(true);
            chdir($newsletterRoot);
            require_once __DIR__ . '/boot.php';
            $sender = newsletterSender($newsletterRoot, $config, newsletterTranslator($newsletterRoot, $config));
            $cron = max(strtotime($sender->store()->get('last_cron') . ' UTC') ?: 0, strtotime($sender->store()->get('last_adresse') . ' UTC') ?: 0);
            if ($cron < time() - 7200) {
                $sender->run(5, 5, 'relais');
            }
        } catch (\Throwable $error) {
            error_log('P3 newsletter relais: ' . $error->getMessage());
        }
    });
}
