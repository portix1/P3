<?php
declare(strict_types=1);

foreach (['FluxException', 'FluxClient', 'FluxParser', 'FluxRepository', 'Flux'] as $fluxClass) {
    require_once __DIR__ . '/' . $fluxClass . '.php';
}
unset($fluxClass);
