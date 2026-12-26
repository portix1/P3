<?php
declare(strict_types=1);

require_once __DIR__ . '/src/GalerieRepository.php';
require_once __DIR__ . '/src/GalerieSearchSource.php';

return new \PortixModule\Galerie\GalerieSearchSource($pdo, new \PortixModule\Galerie\GalerieRepository($pdo), $translator);
