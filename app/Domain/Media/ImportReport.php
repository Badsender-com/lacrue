<?php

declare(strict_types=1);

namespace App\Domain\Media;

/** Bilan d'un import de médias. */
final class ImportReport
{
    public int $mediaCreated = 0;

    public int $mediaUpdated = 0;

    public int $feedsCreated = 0;

    public int $feedsUpdated = 0;

    public int $themesAdded = 0;

    /** @var list<string> */
    public array $warnings = [];
}
