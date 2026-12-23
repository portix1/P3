<?php
declare(strict_types=1);

namespace Portix\Maintenance;

use RuntimeException;

/** A theme whose files were personalised: nothing is installed, the screen names them. */
final class CatalogueConflict extends RuntimeException
{
    /** @param list<string> $files */
    public function __construct(public readonly array $files)
    {
        parent::__construct('catalogue_theme_conflict');
    }
}
