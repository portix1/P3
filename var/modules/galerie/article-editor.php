<?php
declare(strict_types=1);

require_once __DIR__ . '/src/GalerieRepository.php';
require_once __DIR__ . '/src/GaleriePermissions.php';
require_once __DIR__ . '/src/GalerieArticleSection.php';

return new \PortixModule\Galerie\GalerieArticleSection(new \PortixModule\Galerie\GalerieRepository($pdo), $translator);
