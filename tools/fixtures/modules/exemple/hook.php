<?php
declare(strict_types=1);

// PublicPageHook du module d'exemple. Variables fournies par le noyau : $template, $pageMetadata,
// $translator, $database, $route, $argument, $moduleDirectory.
// Règle du contrat : ne rien afficher sur un brouillon, un aperçu, une page d'erreur ou une liste.
$isPublishedArticle = $route === 'articles' && (($argument[1] ?? '') === 'page');
if (!$isPublishedArticle
    || (int) http_response_code() >= 400
    || (string) $template->get('content_preview', '0') === '1'
    || str_contains(strtolower($pageMetadata->robots()), 'noindex')) {
    return;
}

$statement = $database->connection()->prepare('SELECT note_value FROM example_notes WHERE note_key = :key');
$statement->execute(['key' => 'message']);
$message = $statement->fetchColumn();
if (!is_string($message) || trim($message) === '') {
    return;
}
$template->set('example_message', $message);
$template->addSlot('content_after', $moduleDirectory . '/templates/after.tpl');
