<?php
declare(strict_types=1);

require_once __DIR__ . '/boot.php';

use PortixModule\Newsletter\NewsletterForm;

$newsletterRoot = dirname(__DIR__, 3);
$newsletterAction = (string) ($argument[1] ?? '');
$newsletterPost = $request->method() === 'POST';
$newsletterE = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$newsletterNotFound = static function () use ($template, $pageMetadata, $CONFIG): void {
    http_response_code(404);
    $pageMetadata->noIndexNoFollow();
    $theme = './var/templates/' . basename((string) ($CONFIG['template'] ?? 'modern')) . '/not-found.tpl';
    $template->setSlot('main', is_file($theme) ? $theme : './var/templates/modern/not-found.tpl');
};
if (count($argument) > 2 || !in_array($newsletterAction, ['', 'inscription', 'confirmer', 'partir', 'tache'], true)) {
    $newsletterNotFound();
    return;
}

try {
    $newsletterSender = newsletterSender($newsletterRoot, $CONFIG, $translator);
} catch (\Throwable $error) {
    error_log('P3 newsletter: ' . $error->getMessage());
    $newsletterNotFound();
    return;
}
$newsletterStore = $newsletterSender->store();
$newsletterSettings = $newsletterStore->settings();

// Appel du planificateur de l'hébergeur : réponse en texte, sans page.
if ($newsletterAction === 'tache') {
    $key = is_string($_GET['k'] ?? null) ? $_GET['k'] : '';
    if (!hash_equals($newsletterStore->secret('cron_key'), $key)) {
        $newsletterNotFound();
        return;
    }
    header('Content-Type: text/plain; charset=UTF-8');
    header('Cache-Control: no-store');
    header('X-Robots-Tag: noindex');
    ignore_user_abort(true);
    echo 'OK, ' . $newsletterSender->run(20, 100000, 'adresse') . ' e-mails';
    exit;
}

$newsletterShow = static function (string $title, string $html) use ($template, $newsletterE, $newsletterRoot): void {
    $template->set('newsletter_asset_version', trim((string) file_get_contents($newsletterRoot . '/var/modules/newsletter/MODULE-VERSION')));
    $template->set('newsletter_html', \Portix\View\Html::trusted('<section class="newsletter-page"><h1>' . $newsletterE($title) . '</h1>' . $html . '</section>'));
    $template->setSlot('main', './var/modules/newsletter/templates/page.tpl');
};
$newsletterMessage = static fn (string $key): string => '<p>' . $newsletterE($translator->text($key)) . '</p>';
$newsletterTitle = $translator->text('newsletter_title');
$pageMetadata->define($newsletterTitle, $translator->text('newsletter_public_intro'), 'newsletter.html');

if ($newsletterAction !== '') {
    // Ces pages portent un jeton personnel : ni indexées, ni gardées, ni transmises.
    $pageMetadata->noIndexNoFollow();
    header('Cache-Control: private, no-store, max-age=0');
    header('Referrer-Policy: no-referrer');
}
$newsletterConsent = NewsletterForm::consent($newsletterSettings, $translator, $newsletterSender->message()->siteTitle());

if ($newsletterAction === 'inscription') {
    if (!$newsletterPost) {
        header('Location: newsletter.html', true, 303);
        exit;
    }
    // Un formulaire d'un autre site ne doit pas inscrire un visiteur.
    $origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
    if ($origin !== '' && $origin !== 'null'
        && strcasecmp((string) parse_url($origin, PHP_URL_HOST), (string) parse_url('http://' . ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST)) !== 0) {
        http_response_code(403);
        $newsletterShow($newsletterTitle, $newsletterMessage('newsletter_error_session'));
        return;
    }
    $email = \PortixModule\Newsletter\NewsletterStore::normalise(is_string($_POST['email'] ?? null) ? $_POST['email'] : '');
    if ($email === '') {
        $newsletterShow($newsletterTitle, $newsletterMessage('newsletter_error_email')
            . NewsletterForm::html($translator, $newsletterConsent, $newsletterSettings['privacy'], 'newsletter-email'));
        return;
    }
    if (trim((string) (is_string($_POST['website'] ?? null) ? $_POST['website'] : 'x')) === '') {
        $limiter = new \Portix\Security\RateLimiter($database->connection());
        $wait = $limiter->consumeMany(['newsletter-ip:' . hash('sha256', (string) ($_SERVER['REMOTE_ADDR'] ?? ''))], 3600, 5);
        $query = $newsletterStore->pdo()->prepare('SELECT COUNT(*) FROM send_log WHERE kind = \'confirm_form\' AND sent_at > ?');
        $query->execute([$newsletterStore->date($newsletterStore->now() - 3600)]);
        if ($wait > 0 || (int) $query->fetchColumn() >= 30) {
            http_response_code(429);
            $newsletterShow($newsletterTitle, $newsletterMessage('newsletter_error_later'));
            return;
        }
        $id = $newsletterStore->request($email, $newsletterConsent, 'form');
        if ($id !== null) {
            $newsletterSender->run(8, 1, 'formulaire', $id);
        }
    }
    // Même réponse pour toute adresse : personne ne peut tester qui est abonné.
    $newsletterShow($newsletterTitle, $newsletterMessage('newsletter_check_mail'));
    return;
}

if ($newsletterAction === 'confirmer') {
    $token = is_string($_GET['c'] ?? null) ? $_GET['c'] : '';
    if ($newsletterStore->pendingByToken($token) === null) {
        $newsletterShow($newsletterTitle, $newsletterMessage('newsletter_link_expired'));
        return;
    }
    if ($newsletterPost) {
        $newsletterStore->confirm($token);
        $newsletterShow($newsletterTitle, $newsletterMessage('newsletter_confirmed'));
        return;
    }
    $newsletterShow($newsletterTitle, $newsletterMessage('newsletter_confirm_ask')
        . '<form method="post" action="newsletter-confirmer.html?c=' . $newsletterE($token) . '"><button type="submit">'
        . $newsletterE($translator->text('newsletter_mail_confirm_button')) . '</button></form>');
    return;
}

if ($newsletterAction === 'partir') {
    $key = is_string($_GET['d'] ?? null) ? $_GET['d'] : '';
    $letter = (int) ($_GET['l'] ?? 0);
    if ($newsletterStore->subscriberByKey($key) === null) {
        $newsletterShow($newsletterTitle, $newsletterMessage('newsletter_not_subscribed'));
        return;
    }
    if ($newsletterPost) {
        $newsletterStore->unsubscribe($key, $letter);
        $newsletterShow($newsletterTitle, $newsletterMessage('newsletter_left'));
        return;
    }
    $newsletterShow($newsletterTitle, $newsletterMessage('newsletter_leave_ask')
        . '<form method="post" action="newsletter-partir.html?d=' . $newsletterE($key) . '&amp;l=' . $letter . '"><button type="submit">'
        . $newsletterE($translator->text('newsletter_leave_button')) . '</button></form>');
    return;
}

$newsletterShow($newsletterTitle, $newsletterMessage('newsletter_public_intro')
    . NewsletterForm::html($translator, $newsletterConsent, $newsletterSettings['privacy'], 'newsletter-email'));
