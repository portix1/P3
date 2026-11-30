<?php
declare(strict_types=1);

// Point d'accroche PublicPageHook du module Partage social (noyau 1.0.3 ou plus).
// Variables fournies par le noyau : $template, $pageMetadata, $translator, $database,
// $route, $argument, $moduleDirectory.
require_once __DIR__ . '/src/ShareSettings.php';
require_once __DIR__ . '/src/ShareLinks.php';
require_once __DIR__ . '/src/ShareIcons.php';
require_once __DIR__ . '/src/SharePage.php';

\PortixModule\Share\SharePage::prepare(
    $template,
    $pageMetadata,
    $translator,
    $database->connection(),
    (string) $route,
    is_array($argument) ? $argument : [],
    (string) $moduleDirectory,
    (int) http_response_code()
);
