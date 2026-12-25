<?php
declare(strict_types=1);

require_once __DIR__ . '/src/FaqRepository.php';

// Une seule page : faq.html. Toute autre adresse du module n'existe pas.
if (count($argument) > 1) {
    http_response_code(404);
    $pageMetadata->noIndexNoFollow();
    $template->setSlot('main', './var/templates/' . basename((string) $CONFIG['template']) . '/not-found.tpl');
    return;
}

$pageMetadata->define($translator->text('faq_title'), $translator->text('faq_intro'), 'faq.html');
$faqItems = (new \PortixModule\Faq\FaqRepository($database->connection()))->all();

foreach (['faq_title', 'faq_intro', 'faq_empty'] as $key) {
    $template->set($key, $translator->text($key));
}
$template->set('faq_has_items', $faqItems === [] ? '0' : '1');
foreach ($faqItems as $item) {
    $template->addRow('faqitem', ['question' => $item['question'], 'answer' => $item['answer']]);
}
$template->setSlot('main', __DIR__ . '/templates/page.tpl');
