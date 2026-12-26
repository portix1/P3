<?php
declare(strict_types=1);

namespace PortixModule\Newsletter;

use Portix\Support\Translator;

/** Le formulaire d'inscription, le même sur sa page et au bas des autres. */
final class NewsletterForm
{
    public static function consent(array $settings, Translator $translator, string $siteTitle): string
    {
        return $settings['consent'] !== '' ? $settings['consent'] : sprintf($translator->text('newsletter_consent_default'), $siteTitle);
    }

    public static function html(Translator $translator, string $consent, string $privacy, string $id): string
    {
        $e = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        return '<form class="newsletter-form" method="post" action="newsletter-inscription.html">'
            . '<label for="' . $e($id) . '">' . $e($translator->text('newsletter_email')) . '</label>'
            . '<span class="newsletter-row"><input type="email" id="' . $e($id) . '" name="email" required maxlength="254" autocomplete="email">'
            . '<button type="submit">' . $e($translator->text('newsletter_subscribe')) . '</button></span>'
            // Champ laissé vide par les personnes, souvent rempli par les robots.
            . '<span class="newsletter-trap" aria-hidden="true"><label>Website<input type="text" name="website" tabindex="-1" autocomplete="off"></label></span>'
            . '<p class="newsletter-consent">' . $e($consent)
            . ($privacy !== '' ? ' <a href="' . $e($privacy) . '">' . $e($translator->text('newsletter_privacy')) . '</a>' : '') . '</p></form>';
    }
}
