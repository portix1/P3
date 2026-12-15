<?php
declare(strict_types=1);

// Section « Produits affiliés » du formulaire d'article (ArticleEditorSection, P3 1.5.1).
// Reçoit $pdo et $translator (textes du moteur et du module) ; renvoie la section.
require_once __DIR__ . '/src/AffiliationRepository.php';
require_once __DIR__ . '/src/AffiliationArticleSection.php';

return new \PortixModule\Affiliation\AffiliationArticleSection(
    new \PortixModule\Affiliation\AffiliationRepository($pdo),
    $translator
);
