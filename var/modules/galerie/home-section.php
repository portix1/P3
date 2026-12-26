<?php
declare(strict_types=1);

require_once __DIR__ . '/src/GalerieBoot.php';
require_once __DIR__ . '/src/GalerieHomeSection.php';

$repository = new \PortixModule\Galerie\GalerieRepository($pdo);
return new \PortixModule\Galerie\GalerieHomeSection(
    $repository,
    new \PortixModule\Galerie\GaleriePublic($repository, new \PortixModule\Galerie\GalerieFiles(dirname(__DIR__, 3)), $translator),
    $translator
);
