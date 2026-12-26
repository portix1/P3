<?php
declare(strict_types=1);

require_once __DIR__ . '/boot.php';
require_once './includes/class/image_storage.class.php';

use Portix\Support\Flash;
use PortixModule\Newsletter\NewsletterAdminView;
use PortixModule\Newsletter\NewsletterContents;
use PortixModule\Newsletter\NewsletterDns;
use PortixModule\Newsletter\NewsletterForm;
use PortixModule\Newsletter\NewsletterMailer;
use PortixModule\Newsletter\NewsletterPermissions;
use PortixModule\Newsletter\NewsletterStore;

// Les écrans d'écriture gardent l'adresse de la fonction (?screen=…) : c'est la seule que le moteur ouvre aux rédacteurs.
$newsletterScreen = (string) ($argument[2] ?? '');
if ($newsletterScreen === '' && in_array($_GET['screen'] ?? '', ['new', 'edit', 'preview', 'upload'], true)) {
    $newsletterScreen = (string) $_GET['screen'];
}
$newsletterId = (int) ($_GET['id'] ?? 0);
if ($newsletterScreen === 'settings' && (string) ($argument[3] ?? '') === 'check') {
    $newsletterScreen = 'check';
}
$newsletterPost = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
if (!NewsletterPermissions::canWrite($user)
    || (in_array($newsletterScreen, ['subscribers', 'settings', 'check', 'tick'], true) && !NewsletterPermissions::canSend($user))) {
    http_response_code(403);
    $template->setSlot('main', './var/admin/templates/access-denied.tpl');
    return;
}
$newsletterRoot = dirname(__DIR__, 3);
$newsletterView = new NewsletterAdminView($translator, PortixSecurity::csrfToken(), $user->isAdmin());
$newsletterAction = (string) ($_POST['newsletter_action'] ?? '');
// L'essai part d'une adresse hors Configuration : il ne change rien et n'attend donc pas de validation.
if ($newsletterScreen === '' && $newsletterAction === 'testmail' && NewsletterPermissions::canSend($user)) {
    $newsletterScreen = 'check';
}
$newsletterError = static function (Throwable $error) use ($translator): string {
    $key = $error->getMessage();
    if (str_starts_with($key, 'newsletter_error_')) {
        return $translator->text($key);
    }
    if ($error instanceof RuntimeException) {
        return $translator->exception($error);
    }
    error_log((string) $error);
    return $translator->text('newsletter_error_generic');
};
$newsletterRender = static function (string $html) use ($template, $newsletterRoot): void {
    $template->set('newsletter_asset_version', trim((string) file_get_contents($newsletterRoot . '/var/modules/newsletter/MODULE-VERSION')));
    $template->set('newsletter_html', \Portix\View\Html::trusted($html));
    $template->setSlot('main', 'var/modules/newsletter/templates/admin.tpl');
};
$newsletterRedirect = static function (string $url): never {
    header('Location: ' . $url, true, 303);
    exit;
};

// Image envoyée depuis l'éditeur.
if ($newsletterScreen === 'upload') {
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store');
    try {
        PortixSecurity::requirePostWithCsrf();
        $name = PortixImageStorage::storeUploadedFile($_FILES['image'] ?? [], $newsletterRoot . '/var/uploads/images');
        echo json_encode(['ok' => true, 'url' => 'var/uploads/images/' . $name], JSON_UNESCAPED_SLASHES);
    } catch (Throwable $error) {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => $newsletterError($error)], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

try {
    $newsletterSender = newsletterSender($newsletterRoot, $CONFIG, $translator);
} catch (Throwable $error) {
    $newsletterRender($newsletterView->page($newsletterScreen, '', $newsletterError($error), true));
    return;
}
$newsletterStore = $newsletterSender->store();
$newsletterMessage = '';
$newsletterFailed = false;

if ($newsletterScreen === 'tick') {
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store');
    if (!$newsletterPost || !PortixSecurity::csrfIsValid()) {
        http_response_code(403);
        echo '{"ok":false}';
        exit;
    }
    session_write_close();
    $before = $newsletterStore->pdo()->query("SELECT group_concat(state || ':' || sent || ':' || refused) FROM letters WHERE state IN ('sending', 'scheduled', 'paused', 'sent')")->fetchColumn();
    $newsletterSender->run(10, 100000, 'ecran');
    $after = $newsletterStore->pdo()->query("SELECT group_concat(state || ':' || sent || ':' || refused) FROM letters WHERE state IN ('sending', 'scheduled', 'paused', 'sent')")->fetchColumn();
    echo json_encode(['ok' => true, 'changed' => $before !== $after]);
    exit;
}

$newsletterStore->purge();
$newsletterStore->backup();

// Lettre figée telle qu'elle partirait, pour l'aperçu en cadre isolé.
if ($newsletterScreen === 'preview') {
    $letter = $newsletterStore->letter($newsletterId);
    if ($letter === null || !NewsletterPermissions::canEdit($user, $letter)) {
        http_response_code(404);
        exit;
    }
    PortixSecurity::allowSameOriginFrame(true);
    header('Content-Type: text/html; charset=UTF-8');
    header('Cache-Control: no-store');
    $html = (string) ($letter['html_sent'] ?? '') ?: $newsletterSender->message()->letter((string) $letter['subject'], (string) $letter['preheader'], (string) $letter['body'])['html'];
    echo str_replace(\PortixModule\Newsletter\NewsletterMessage::UNSUBSCRIBE, '#', $html);
    exit;
}

/** Essai : le message tel qu'il partirait, à l'adresse du compte, compté dans les plafonds. */
$newsletterTest = static function (string $subject, string $preheader, string $body) use ($newsletterSender, $newsletterStore, $user, $newsletterRoot, $translator): string {
    $blocker = $newsletterSender->blocker();
    if ($blocker !== '') {
        throw new RuntimeException($blocker);
    }
    if (filter_var($user->email(), FILTER_VALIDATE_EMAIL) === false) {
        throw new RuntimeException('newsletter_error_account_email');
    }
    if ($newsletterStore->allowance() < 1) {
        throw new RuntimeException('newsletter_error_quota');
    }
    $mail = $newsletterSender->message()->letter($subject, $preheader, $body);
    $newsletterStore->logSend('test');
    $mailer = new NewsletterMailer($newsletterRoot, $newsletterSender->message()->siteUrl());
    $link = $newsletterSender->message()->siteUrl() . '/newsletter.html';
    if (!$mailer->send($user->email(), '[' . $translator->text('newsletter_test_tag') . '] ' . $subject,
        str_replace(\PortixModule\Newsletter\NewsletterMessage::UNSUBSCRIBE, $link, $mail['html']),
        str_replace(\PortixModule\Newsletter\NewsletterMessage::UNSUBSCRIBE, $link, $mail['text']),
        $newsletterStore->get('sender_name'), $newsletterStore->get('sender_email'))) {
        throw new RuntimeException('newsletter_error_refused');
    }
    return sprintf($translator->text('newsletter_test_sent'), $user->email());
};

if ($newsletterScreen === 'subscribers') {
    if ($newsletterPost) {
        try {
            PortixSecurity::requirePostWithCsrf();
            if ($newsletterAction === 'export') {
                header('Content-Type: text/csv; charset=UTF-8');
                header('Content-Disposition: attachment; filename="abonnes-' . gmdate('Y-m-d') . '.csv"');
                header('Cache-Control: no-store');
                echo "\xEF\xBB\xBF" . $newsletterStore->exportCsv();
                exit;
            }
            if ($newsletterAction === 'remove') {
                $newsletterStore->remove((int) ($_POST['id'] ?? 0));
                Flash::set($translator->text('newsletter_removed'));
            } elseif ($newsletterAction === 'import') {
                $addresses = preg_split('/[\s,;<>"]+/', (string) ($_POST['list'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) ?: [];
                $addresses = array_unique(array_filter(array_map([NewsletterStore::class, 'normalise'], $addresses)));
                if (count($addresses) > 500) {
                    throw new RuntimeException('newsletter_error_list_size');
                }
                $settings = $newsletterStore->settings();
                $consent = NewsletterForm::consent($settings, $translator, $newsletterSender->message()->siteTitle());
                $ids = [];
                foreach ($addresses as $address) {
                    $id = $newsletterStore->request($address, $consent, 'list');
                    if ($id !== null) {
                        $ids[] = $id;
                    }
                }
                $sent = $newsletterSender->confirmList($ids, 20);
                Flash::set(sprintf($translator->text('newsletter_imported'), $sent, count($ids) - $sent, count($addresses) - count($ids)));
            }
            $newsletterRedirect('Admin-newsletter-subscribers.html');
        } catch (RuntimeException $error) {
            $newsletterMessage = $newsletterError($error);
            $newsletterFailed = true;
        }
    }
    $search = mb_substr(trim(is_string($_GET['q'] ?? null) ? $_GET['q'] : ''), 0, 100);
    $newsletterRender($newsletterView->page('subscribers', $newsletterView->subscribers($newsletterStore->subscribers($search, (int) ($_GET['p'] ?? 1)), $newsletterStore->counts(), $search, $newsletterStore->get('confirm_error')),
        $newsletterMessage, $newsletterFailed, $newsletterSender->blocker()));
    return;
}

if ($newsletterScreen === 'settings') {
    if ($newsletterPost) {
        try {
            PortixSecurity::requirePostWithCsrf();
            if ($newsletterAction === 'settings') {
                $newsletterStore->saveSettings((int) ($_POST['per_hour'] ?? 40), (int) ($_POST['per_day'] ?? 100), !empty($_POST['footer']),
                    (string) ($_POST['consent'] ?? ''), (string) ($_POST['privacy'] ?? ''));
                Flash::set($translator->text('newsletter_saved'));
            } elseif ($newsletterAction === 'newkey') {
                $newsletterStore->set('cron_key', bin2hex(random_bytes(32)));
                Flash::set($translator->text('newsletter_cron_renewed'));
            } elseif ($newsletterAction === 'erase') {
                // Page de Configuration : le moteur a déjà demandé le mot de passe avant d'exécuter la tâche.
                $newsletterStore->erase();
                Flash::set($translator->text('newsletter_erased'));
                $newsletterRedirect('Admin-newsletter.html');
            }
            $newsletterRedirect('Admin-newsletter-settings.html');
        } catch (RuntimeException $error) {
            $newsletterMessage = $newsletterError($error);
            $newsletterFailed = true;
        }
    }
    $siteUrl = $newsletterSender->message()->siteUrl();
    $last = max($newsletterStore->get('last_cron'), $newsletterStore->get('last_adresse'));
    $newsletterRender($newsletterView->page('settings', $newsletterView->settings($newsletterStore->settings(),
        sprintf($translator->text('newsletter_consent_default'), $newsletterSender->message()->siteTitle()),
        'php ' . $newsletterRoot . '/var/modules/newsletter/cron.php',
        $siteUrl === '' ? '' : $siteUrl . '/newsletter-tache.html?k=' . $newsletterStore->secret('cron_key'), $last),
        $newsletterMessage, $newsletterFailed, $newsletterSender->blocker()));
    return;
}

if ($newsletterScreen === 'check') {
    if ($newsletterPost) {
        try {
            PortixSecurity::requirePostWithCsrf();
            $newsletterMessage = $newsletterTest($translator->text('newsletter_check_subject'), '', '<p>' . htmlspecialchars($translator->text('newsletter_check_body'), ENT_QUOTES, 'UTF-8') . '</p>');
        } catch (RuntimeException $error) {
            $newsletterMessage = $newsletterError($error);
            $newsletterFailed = true;
        }
    }
    $sender = $newsletterStore->get('sender_email');
    $domain = str_contains($sender, '@') ? strtolower(substr((string) strrchr($sender, '@'), 1)) : '';
    $dns = new NewsletterDns();
    $newsletterRender($newsletterView->page('check', $newsletterView->check($sender, $domain,
        NewsletterMailer::senderMatchesSite($sender, $newsletterSender->message()->siteUrl()),
        $domain === '' ? 'unknown' : $dns->spf($domain), $domain === '' ? 'unknown' : $dns->dmarc($domain)),
        $newsletterMessage, $newsletterFailed, $newsletterSender->blocker()));
    return;
}

if ($newsletterScreen === 'new' || $newsletterScreen === 'edit') {
    $letter = null;
    if ($newsletterScreen === 'edit') {
        $letter = $newsletterStore->letter($newsletterId);
        if ($letter === null || $letter['deleted_at'] !== null || !NewsletterPermissions::canEdit($user, $letter)) {
            http_response_code(404);
            $template->setSlot('main', './var/admin/templates/not-found.tpl');
            return;
        }
    }
    $enabled = [];
    foreach (['articles', 'news', 'agenda'] as $prefix) {
        $enabled[$prefix] = !empty($repositories->modules()->findByPrefix($prefix)['enabled']);
    }
    $contents = (new NewsletterContents($database->connection(), $enabled))->all();
    $form = [
        'subject' => (string) ($_POST['subject'] ?? $letter['subject'] ?? ''),
        'preheader' => (string) ($_POST['preheader'] ?? $letter['preheader'] ?? ''),
        'body' => (string) ($_POST['body'] ?? $letter['body'] ?? ''),
    ];
    if ($newsletterPost) {
        try {
            PortixSecurity::requirePostWithCsrf();
            $id = $letter === null ? null : (int) $letter['id'];
            if (in_array($newsletterAction, ['pause', 'resume', 'stop', 'send'], true)) {
                if (!NewsletterPermissions::canSend($user) || $id === null) {
                    throw new RuntimeException('newsletter_error_denied');
                }
                if ($newsletterAction === 'send') {
                    PortixSecurity::checkPasswordLimited($user, (string) ($_POST['password'] ?? ''));
                    $blocker = $newsletterSender->blocker();
                    if ($blocker !== '') {
                        throw new RuntimeException($blocker);
                    }
                    if (trim((string) $letter['subject']) === '' || trim(strip_tags((string) $letter['body'], '<img>')) === '') {
                        throw new RuntimeException('newsletter_error_empty');
                    }
                    if ($newsletterStore->counts()['active'] === 0) {
                        throw new RuntimeException('newsletter_error_nobody');
                    }
                    // La date est saisie à l'heure du site.
                    $at = null;
                    if ((string) ($_POST['at'] ?? '') !== '') {
                        $utc = \Portix\Support\SiteTime::fromLocalInput((string) $_POST['at']);
                        if ($utc === null) {
                            throw new RuntimeException('newsletter_error_date');
                        }
                        $at = max(time(), (int) strtotime($utc . ' UTC'));
                    }
                    $mail = $newsletterSender->message()->letter((string) $letter['subject'], (string) $letter['preheader'], (string) $letter['body']);
                    $newsletterStore->schedule($id, $mail['html'], $mail['text'], $newsletterStore->get('sender_name'), $newsletterStore->get('sender_email'), $at);
                    (new \Portix\Observability\EventLogger($database->connection()))->audit($user->pseudo(), 'newsletter.send', 'newsletter_letter:' . $id, [], (string) ($requestId ?? ''));
                    Flash::set($translator->text($at !== null && $at > time() + 60 ? 'newsletter_scheduled' : 'newsletter_started'));
                } else {
                    $newsletterStore->{$newsletterAction}($id);
                }
                $newsletterRedirect('Admin-newsletter.html?screen=edit&id=' . $id);
            }
            if ($letter !== null && $letter['state'] !== 'draft') {
                throw new RuntimeException('newsletter_error_locked');
            }
            $body = PortixImageStorage::optimiseReferencedFilenames(PortixHtmlSanitizer::clean($form['body']), $newsletterRoot . '/var/uploads/images');
            if ($newsletterAction === 'insert') {
                $content = $contents[(string) ($_POST['content'] ?? '')] ?? null;
                if ($content === null) {
                    throw new RuntimeException('newsletter_error_missing');
                }
                $body .= NewsletterContents::block($content, $translator->text('newsletter_read_more'));
            }
            $id = $newsletterStore->saveLetter($id, $form['subject'], $form['preheader'], $body, $user->pseudo());
            Flash::set($newsletterAction === 'test' ? $newsletterTest(trim($form['subject']), trim($form['preheader']), $body) : $translator->text('newsletter_saved'));
            $newsletterRedirect('Admin-newsletter.html?screen=edit&id=' . $id);
        } catch (RuntimeException | InvalidArgumentException $error) {
            $newsletterMessage = $newsletterError($error);
            $newsletterFailed = true;
            $letter = isset($id) && $id !== null ? $newsletterStore->letter($id) : $letter;
        }
    }
    PortixSecurity::allowSameOriginFrame(false, true);
    $estimate = static fn (int $count): int => $newsletterStore->estimate($count);
    if ($letter !== null && $letter['state'] !== 'draft') {
        $waiting = $newsletterStore->waiting((int) $letter['id']);
        $cron = max($newsletterStore->get('last_cron'), $newsletterStore->get('last_adresse'));
        $engine = $cron !== '' && strtotime($cron . ' UTC') > time() - 7200 ? 'newsletter_engine_cron'
            : (function_exists('fastcgi_finish_request') ? 'newsletter_engine_relay' : 'newsletter_engine_screen');
        $body = $newsletterView->follow($letter, $waiting, $estimate($waiting), $translator->text($engine), true);
    } else {
        $body = $newsletterView->editor($letter, $form, $contents, $letter !== null);
        $active = $newsletterStore->counts()['active'];
        if ($letter !== null && NewsletterPermissions::canSend($user) && $newsletterSender->blocker() === '') {
            $body .= $newsletterView->sendBox((int) $letter['id'], $active, $estimate($active), (string) $letter['subject'], $newsletterStore->get('sender_email'));
        }
    }
    $newsletterRender($newsletterView->page('', $body, $newsletterMessage, $newsletterFailed, $newsletterSender->blocker()));
    return;
}

if ($newsletterPost) {
    try {
        PortixSecurity::requirePostWithCsrf();
        $letter = $newsletterStore->letter((int) ($_POST['id'] ?? 0));
        if ($letter === null || !NewsletterPermissions::canEdit($user, $letter)) {
            throw new RuntimeException('newsletter_error_denied');
        }
        if ($newsletterAction === 'duplicate') {
            $newsletterRedirect('Admin-newsletter.html?screen=edit&id=' . $newsletterStore->duplicate((int) $letter['id'], $user->pseudo()));
        }
        if ($newsletterAction === 'delete') {
            $newsletterStore->deleteLetter((int) $letter['id']);
            Flash::set($translator->text('newsletter_deleted'), ['url' => 'Admin-newsletter.html',
                'fields' => ['newsletter_action' => 'restore', 'id' => (string) $letter['id']], 'label' => $translator->text('newsletter_undo')]);
        } elseif ($newsletterAction === 'restore') {
            $newsletterStore->deleteLetter((int) $letter['id'], true);
        }
        $newsletterRedirect('Admin-newsletter.html');
    } catch (RuntimeException $error) {
        $newsletterMessage = $newsletterError($error);
        $newsletterFailed = true;
    }
}
$newsletterRender($newsletterView->page('', $newsletterView->letters($newsletterStore->letters(), [], $newsletterStore->counts(),
    static fn (array $letter): bool => NewsletterPermissions::canEdit($user, $letter)), $newsletterMessage, $newsletterFailed, $newsletterSender->blocker()));
