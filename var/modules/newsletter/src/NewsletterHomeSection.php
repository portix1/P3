<?php
declare(strict_types=1);

namespace PortixModule\Newsletter;

use Portix\Module\HomeSection;
use Portix\Support\Translator;

/** Zone « Newsletter » de l'accueil composé : une invitation vers la page d'inscription. */
final class NewsletterHomeSection implements HomeSection
{
    public function __construct(private readonly Translator $translator)
    {
    }

    public function label(): string { return $this->translator->text('newsletter_title'); }
    public function help(): string { return $this->translator->text('newsletter_home_help'); }

    public function items(int $limit): array
    {
        return [['title' => $this->translator->text('newsletter_footer_title'), 'url' => 'newsletter.html',
            'summary' => $this->translator->text('newsletter_public_intro'), 'image' => '', 'meta' => '', 'badge' => '']];
    }

    public function more(): ?array { return null; }
}
