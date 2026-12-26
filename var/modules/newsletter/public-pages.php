<?php
declare(strict_types=1);

return static fn (\PDO $pdo, \Portix\Support\Translator $translator): array => [
    'label' => $translator->text('newsletter_title'),
    'pages' => [['title' => $translator->text('newsletter_footer_title'), 'url' => 'newsletter.html']],
];
