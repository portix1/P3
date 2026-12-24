<?php
declare(strict_types=1);

require_once __DIR__ . '/src/Agenda.php';
require_once __DIR__ . '/src/AgendaRepository.php';
require_once __DIR__ . '/src/AgendaSearchSource.php';

return new \PortixModule\Agenda\AgendaSearchSource(
    $pdo,
    new \PortixModule\Agenda\AgendaRepository($pdo),
    new \PortixModule\Agenda\Agenda($translator, basename((string) ($__language ?? 'fr'))),
    $translator
);
