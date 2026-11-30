<?php
declare(strict_types=1);

namespace Portix\Module;

use RuntimeException;

/** Raised when the conformity check refuses a module; carries every finding for display. */
final class ModuleConformityError extends RuntimeException
{
    /** @param list<array{level:string,code:string,file:string,detail:string}> $findings */
    public function __construct(public readonly array $findings)
    {
        parent::__construct('modules_conformity_refused');
    }
}
