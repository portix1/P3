<?php
declare(strict_types=1);

require_once __DIR__ . '/src/autoload.php';
require_once __DIR__ . '/src/FluxHomeSection.php';

$fluxRepository = new \PortixModule\Flux\FluxRepository($pdo);

return new \PortixModule\Flux\FluxHomeSection($fluxRepository, new \PortixModule\Flux\Flux($fluxRepository), $translator);
