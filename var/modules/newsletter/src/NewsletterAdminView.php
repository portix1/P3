<?php
declare(strict_types=1);

namespace PortixModule\Newsletter;

use Portix\Support\HumanDate;
use Portix\Support\Translator;

/** Écrans de la newsletter. Tout ce qui vient d'une personne est échappé ici. */
final class NewsletterAdminView
{
    public function __construct(private readonly Translator $t, private readonly string $csrf, private readonly bool $admin)
    {
    }

    private static function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private function x(string $key, string|int ...$values): string
    {
        $text = $this->t->text($key);
        return self::e($values === [] ? $text : sprintf($text, ...$values));
    }

    /** Une date enregistrée en UTC, lue en clair. */
    private function date(?string $value): string
    {
        return $value === null || $value === '' ? '' : self::e(HumanDate::format($value, $this->t));
    }

    public function duration(int $seconds): string
    {
        if ($seconds <= 90) {
            return $this->t->text('newsletter_duration_now');
        }
        if ($seconds < 3600) {
            return sprintf($this->t->text('newsletter_duration_minutes'), (int) ceil($seconds / 60));
        }
        if ($seconds < 172800) {
            return sprintf($this->t->text('newsletter_duration_hours'), intdiv($seconds, 3600), intdiv($seconds % 3600, 60));
        }
        return sprintf($this->t->text('newsletter_duration_days'), (int) ceil($seconds / 86400));
    }

    private function hidden(array $fields): string
    {
        $html = '<input type="hidden" name="csrf_token" value="' . self::e($this->csrf) . '">';
        foreach ($fields as $name => $value) {
            $html .= '<input type="hidden" name="' . self::e($name) . '" value="' . self::e((string) $value) . '">';
        }
        return $html;
    }

    private function button(string $url, array $fields, string $label): string
    {
        return '<form method="post" action="' . self::e($url) . '" data-p3-confirm="none">' . $this->hidden($fields) . '<button type="submit">' . $this->x($label) . '</button></form>';
    }

    public function page(string $tab, string $body, string $message = '', bool $failed = false, string $blocker = ''): string
    {
        $config = in_array($tab, ['settings', 'check'], true);
        $tabs = $config ? ['settings' => 'newsletter_tab_settings', 'check' => 'newsletter_tab_check'] : ['' => 'newsletter_tab_letters'];
        if (!$config && $this->admin) {
            $tabs += ['subscribers' => 'newsletter_tab_subscribers'];
        }
        $html = '<div class="newsletter-admin"><h1>' . $this->x($config ? 'newsletter_config' : 'newsletter_admin') . '</h1><nav class="newsletter-tabs">';
        foreach ($tabs as $name => $label) {
            $html .= '<a href="Admin-newsletter' . ($name === '' ? '' : '-' . ($name === 'check' ? 'settings-check' : $name)) . '.html"' . ($name === $tab ? ' aria-current="page"' : '') . '>' . $this->x($label) . '</a>';
        }
        $html .= '</nav>';
        if ($message !== '') {
            $html .= '<p class="' . ($failed ? 'error-box' : 'flash-notice') . '" role="' . ($failed ? 'alert' : 'status') . '">' . self::e($message) . '</p>';
        }
        if ($blocker !== '') {
            $html .= '<p class="error-box" role="alert">' . $this->x($blocker) . ($this->admin ? ' <a href="Admin-config-mail.html">' . $this->x('newsletter_open_mail') . '</a>' : '') . '</p>';
        }
        return $html . $body . '</div>';
    }

    /** @param list<array<string,mixed>> $letters */
    public function letters(array $letters, array $deleted, array $counts, callable $canEdit): string
    {
        $html = '<p>' . $this->x('newsletter_count', $counts['active'], $counts['pending']) . '</p>'
            . '<p><a class="button" href="Admin-newsletter.html?screen=new">' . $this->x('newsletter_new') . '</a></p>';
        if ($letters === []) {
            $html .= '<p>' . $this->x('newsletter_empty') . '</p>';
        }
        $html .= '<ul class="newsletter-letters">';
        foreach ($letters as $letter) {
            $id = (int) $letter['id'];
            $html .= '<li><h2>' . self::e((string) $letter['subject'] ?: $this->t->text('newsletter_no_subject')) . '</h2><p><strong>'
                . $this->x('newsletter_state_' . $letter['state']) . '</strong> · ' . $this->date($letter['finished_at'] ?: ($letter['scheduled_at'] ?: $letter['updated_at'])) . '</p>';
            if ($letter['started_at'] !== null) {
                $html .= '<p>' . $this->x('newsletter_counters', $letter['sent'], $letter['total'], $letter['refused'], $letter['unsubscribed']) . '</p>';
            }
            $html .= '<div class="newsletter-actions">';
            if ($canEdit($letter)) {
                $html .= '<a class="button" href="Admin-newsletter.html?screen=edit&amp;id=' . $id . '">' . $this->x($letter['state'] === 'draft' ? 'newsletter_edit' : 'newsletter_follow') . '</a>'
                    . $this->button('Admin-newsletter.html', ['newsletter_action' => 'duplicate', 'id' => $id], 'newsletter_duplicate');
                if (in_array($letter['state'], ['draft', 'sent', 'stopped'], true)) {
                    $html .= $this->button('Admin-newsletter.html', ['newsletter_action' => 'delete', 'id' => $id], 'newsletter_delete');
                }
            }
            $html .= '</div></li>';
        }
        $html .= '</ul>';
        return $html;
    }

    /** @param array<string, array<string,string>> $contents */
    public function editor(?array $letter, array $form, array $contents, bool $preview): string
    {
        $id = $letter === null ? 0 : (int) $letter['id'];
        $url = 'Admin-newsletter.html?screen=' . ($id ? 'edit&id=' . $id : 'new');
        $html = '<form method="post" action="' . self::e($url) . '" class="newsletter-editor" data-p3-confirm="none">' . $this->hidden([])
            . '<p><label for="newsletter-subject">' . $this->x('newsletter_subject') . '</label><input id="newsletter-subject" name="subject" maxlength="150" value="' . self::e($form['subject']) . '" required></p>'
            . '<p><label for="newsletter-preheader">' . $this->x('newsletter_preheader') . '</label><input id="newsletter-preheader" name="preheader" maxlength="150" value="' . self::e($form['preheader']) . '"><small>' . $this->x('newsletter_preheader_help') . '</small></p>'
            . '<div class="portix-editor" data-portix-editor="1" data-editor-label="' . $this->x('newsletter_body') . '" data-upload-url="Admin-newsletter.html?screen=upload">'
            . '<textarea class="portix-editor-source" name="body" rows="14">' . self::e($form['body']) . '</textarea><div class="portix-editor-surface"></div></div>';
        if ($contents !== []) {
            $html .= '<p class="newsletter-insert"><label for="newsletter-content">' . $this->x('newsletter_insert') . '</label><select id="newsletter-content" name="content">';
            foreach (['article', 'news', 'event'] as $type) {
                $options = '';
                foreach ($contents as $key => $content) {
                    if ($content['type'] === $type) {
                        $options .= '<option value="' . self::e($key) . '">' . self::e($content['title']) . '</option>';
                    }
                }
                if ($options !== '') {
                    $html .= '<optgroup label="' . $this->x('newsletter_type_' . $type) . '">' . $options . '</optgroup>';
                }
            }
            $html .= '</select><button type="submit" name="newsletter_action" value="insert" formnovalidate>' . $this->x('newsletter_insert_button') . '</button></p>';
        }
        $html .= '<p class="newsletter-actions"><button type="submit" name="newsletter_action" value="save">' . $this->x('newsletter_save') . '</button>'
            . '<button type="submit" name="newsletter_action" value="test">' . $this->x('newsletter_test') . '</button></p></form>';
        if ($preview && $id) {
            $html .= '<h2>' . $this->x('newsletter_preview') . '</h2><p class="newsletter-actions"><button type="button" data-newsletter-width="600">' . $this->x('newsletter_desktop')
                . '</button><button type="button" data-newsletter-width="360">' . $this->x('newsletter_phone') . '</button></p>'
                . '<iframe class="newsletter-preview" title="' . $this->x('newsletter_preview') . '" src="Admin-newsletter.html?screen=preview&amp;id=' . $id . '" sandbox></iframe>';
        }
        return $html;
    }

    /** Envoi d'un brouillon enregistré : récapitulatif, mot de passe, maintenant ou plus tard. */
    public function sendBox(int $id, int $active, int $estimate, string $subject, string $sender): string
    {
        return '<section class="newsletter-send"><h2>' . $this->x('newsletter_send_title') . '</h2><p>'
            . $this->x('newsletter_send_summary', $active, $this->duration($estimate), $subject, $sender) . '</p><p>' . $this->x('newsletter_send_saved') . '</p>'
            . '<form method="post" action="Admin-newsletter.html?screen=edit&amp;id=' . $id . '" data-p3-confirm="none">' . $this->hidden(['newsletter_action' => 'send'])
            . '<p><label for="newsletter-at">' . $this->x('newsletter_send_at') . '</label><input type="datetime-local" id="newsletter-at" name="at"><small>' . $this->x('newsletter_send_at_help') . '</small></p>'
            . '<p><label for="newsletter-password">' . $this->x('newsletter_password') . '</label><input type="password" id="newsletter-password" name="password" autocomplete="current-password" required></p>'
            . '<p><button type="submit">' . $this->x('newsletter_send') . '</button></p></form></section>';
    }

    public function follow(array $letter, int $waiting, int $estimate, string $engine, bool $canEdit): string
    {
        $id = (int) $letter['id'];
        $url = 'Admin-newsletter.html?screen=edit&id=' . $id;
        $html = '<h2>' . self::e((string) $letter['subject']) . '</h2><p><strong>' . $this->x('newsletter_state_' . $letter['state']) . '</strong></p>';
        if ($letter['state'] === 'scheduled') {
            $html .= '<p>' . $this->x('newsletter_scheduled_for') . ' ' . $this->date($letter['scheduled_at']) . '</p>';
        }
        if ($letter['started_at'] !== null) {
            $html .= '<p>' . $this->x('newsletter_counters', $letter['sent'], $letter['total'], $letter['refused'], $letter['unsubscribed']) . '</p>';
            if ((int) $letter['uncertain'] > 0) {
                $html .= '<p>' . $this->x('newsletter_uncertain', $letter['uncertain']) . '</p>';
            }
        }
        if (in_array($letter['state'], ['sending', 'paused'], true)) {
            $html .= '<p><progress max="' . max(1, (int) $letter['total']) . '" value="' . ((int) $letter['total'] - $waiting) . '"></progress> '
                . $this->x('newsletter_remaining', $waiting, $this->duration($estimate)) . '</p>';
        }
        if ($letter['state'] === 'paused' && in_array($letter['pause_reason'], ['refused', 'stuck'], true)) {
            $html .= '<p class="error-box" role="alert">' . $this->x('newsletter_paused_' . $letter['pause_reason']) . '</p>';
        }
        if (in_array($letter['state'], ['sending', 'scheduled'], true)) {
            $html .= '<p>' . self::e($engine) . '</p>';
        }
        if ($this->admin) {
            $html .= '<div class="newsletter-actions">';
            if ($letter['state'] === 'sending') {
                $html .= $this->button($url, ['newsletter_action' => 'pause'], 'newsletter_pause');
            }
            if ($letter['state'] === 'paused') {
                $html .= $this->button($url, ['newsletter_action' => 'resume'], 'newsletter_resume');
            }
            if (in_array($letter['state'], ['sending', 'paused', 'scheduled'], true)) {
                $html .= $this->button($url, ['newsletter_action' => 'stop'], $letter['state'] === 'scheduled' ? 'newsletter_unschedule' : 'newsletter_stop');
            }
            $html .= '</div>';
            // Tant que cet écran est ouvert, il fait avancer l'envoi.
            if (in_array($letter['state'], ['sending', 'scheduled'], true)) {
                $html .= '<p data-newsletter-tick="' . self::e($this->csrf) . '">' . $this->x('newsletter_keep_open') . '</p>';
            }
        }
        $html .= '<h2>' . $this->x('newsletter_preview') . '</h2><iframe class="newsletter-preview" title="' . $this->x('newsletter_preview')
            . '" src="Admin-newsletter.html?screen=preview&amp;id=' . $id . '" sandbox></iframe><p><a href="Admin-newsletter.html">' . $this->x('newsletter_back') . '</a></p>';
        return $html;
    }

    public function subscribers(array $list, array $counts, string $search, string $error = ''): string
    {
        $html = '<p>' . $this->x('newsletter_count', $counts['active'], $counts['pending']) . '</p>'
            . ($error !== '' ? '<p class="error-box" role="alert">' . $this->x('newsletter_confirm_failed') . ' ' . $this->x($error) . '</p>' : '')
            . '<form method="get" action="Admin-newsletter-subscribers.html" class="newsletter-search"><label for="newsletter-q">' . $this->x('newsletter_search') . '</label>'
            . '<input id="newsletter-q" name="q" value="' . self::e($search) . '"><button type="submit">' . $this->x('newsletter_search_button') . '</button></form>'
            . '<div class="newsletter-table"><table><thead><tr><th>' . $this->x('newsletter_email') . '</th><th>' . $this->x('newsletter_status') . '</th><th>' . $this->x('newsletter_since') . '</th><th></th></tr></thead><tbody>';
        foreach ($list['rows'] as $row) {
            $html .= '<tr><td>' . self::e((string) $row['email']) . '</td><td>' . $this->x('newsletter_subscriber_' . $row['state']) . ($row['state'] !== 'pending' ? ''
                : '<small>' . ($row['confirm_sent_at'] === null ? $this->x('newsletter_confirm_waiting') : $this->x('newsletter_confirm_sent') . ' ' . $this->date($row['confirm_sent_at'])) . '</small>') . '</td><td>'
                . $this->date($row['confirmed_at'] ?: $row['requested_at']) . '</td><td>' . $this->button('Admin-newsletter-subscribers.html', ['newsletter_action' => 'remove', 'id' => $row['id']], 'newsletter_remove') . '</td></tr>';
        }
        $html .= '</tbody></table></div>';
        if ($list['pages'] > 1) {
            $html .= '<p>';
            for ($page = 1; $page <= $list['pages']; $page++) {
                $html .= $page === $list['page'] ? '<strong>' . $page . '</strong> ' : '<a href="Admin-newsletter-subscribers.html?p=' . $page . '&amp;q=' . rawurlencode($search) . '">' . $page . '</a> ';
            }
            $html .= '</p>';
        }
        return $html . $this->button('Admin-newsletter-subscribers.html', ['newsletter_action' => 'export'], 'newsletter_export')
            . '<h2>' . $this->x('newsletter_import') . '</h2><p>' . $this->x('newsletter_import_help') . '</p>'
            . '<form method="post" action="Admin-newsletter-subscribers.html" data-p3-confirm="none">' . $this->hidden(['newsletter_action' => 'import'])
            . '<p><label for="newsletter-list">' . $this->x('newsletter_import_label') . '</label><textarea id="newsletter-list" name="list" rows="8" required></textarea></p>'
            . '<p><button type="submit">' . $this->x('newsletter_import_button') . '</button></p></form>';
    }

    public function settings(array $settings, string $consentDefault, string $command, string $address, string $lastCron): string
    {
        return '<form method="post" action="Admin-newsletter-settings.html" data-p3-confirm="none">' . $this->hidden(['newsletter_action' => 'settings'])
            . '<h2>' . $this->x('newsletter_limits') . '</h2><p>' . $this->x('newsletter_limits_help') . '</p>'
            . '<p><label for="newsletter-hour">' . $this->x('newsletter_per_hour') . '</label><input type="number" id="newsletter-hour" name="per_hour" min="1" max="100000" value="' . (int) $settings['per_hour'] . '" required></p>'
            . '<p><label for="newsletter-day">' . $this->x('newsletter_per_day') . '</label><input type="number" id="newsletter-day" name="per_day" min="1" max="1000000" value="' . (int) $settings['per_day'] . '" required></p>'
            . '<h2>' . $this->x('newsletter_signup') . '</h2>'
            . '<p><label for="newsletter-consent">' . $this->x('newsletter_consent_label') . '</label><textarea id="newsletter-consent" name="consent" rows="3" maxlength="600" placeholder="' . self::e($consentDefault) . '">' . self::e($settings['consent']) . '</textarea></p>'
            . '<p><label for="newsletter-privacy">' . $this->x('newsletter_privacy_label') . '</label><input id="newsletter-privacy" name="privacy" value="' . self::e($settings['privacy']) . '" placeholder="confidentialite.html"></p>'
            . '<p><label><input type="checkbox" name="footer" value="1"' . ($settings['footer'] ? ' checked' : '') . '> ' . $this->x('newsletter_footer_setting') . '</label></p>'
            . '<p><button type="submit">' . $this->x('newsletter_save') . '</button></p></form>'
            . '<h2>' . $this->x('newsletter_cron') . '</h2><p>' . $this->x('newsletter_cron_help') . '</p>'
            . '<p>' . $this->x('newsletter_cron_command') . '<br><code>' . self::e($command) . '</code></p>'
            . '<p>' . $this->x('newsletter_cron_address') . '<br><code>' . self::e($address !== '' ? $address : $this->t->text('newsletter_error_site_url')) . '</code></p>'
            . '<p>' . ($lastCron === '' ? $this->x('newsletter_cron_never') : $this->x('newsletter_cron_last') . ' ' . $this->date($lastCron)) . '</p>'
            . $this->button('Admin-newsletter-settings.html', ['newsletter_action' => 'newkey'], 'newsletter_cron_newkey')
            . '<h2>' . $this->x('newsletter_erase') . '</h2><p>' . $this->x('newsletter_erase_help') . '</p>'
            . '<form method="post" action="Admin-newsletter-settings.html" data-p3-confirm="none">' . $this->hidden(['newsletter_action' => 'erase'])
            . '<p><button type="submit">' . $this->x('newsletter_erase_button') . '</button></p></form>';
    }

    public function check(string $sender, string $domain, bool $matches, string $spf, string $dmarc): string
    {
        $line = fn (string $label, string $state): string => '<li><strong>' . self::e($label) . '</strong> : ' . $this->x('newsletter_dns_' . $state) . '</li>';
        $html = '<p>' . $this->x('newsletter_check_intro') . '</p><ul>'
            . '<li><strong>' . $this->x('newsletter_check_sender') . '</strong> : ' . ($sender === '' ? $this->x('newsletter_dns_missing') : self::e($sender) . ($matches ? '' : ' — ' . $this->x('newsletter_error_sender_domain'))) . '</li>';
        if ($domain !== '') {
            $html .= $line('SPF', $spf) . $line('DMARC', $dmarc);
        }
        return $html . '</ul><h2>DKIM</h2><p>' . $this->x('newsletter_check_dkim') . '</p>'
            . $this->button('Admin-newsletter.html', ['newsletter_action' => 'testmail'], 'newsletter_test');
    }
}
