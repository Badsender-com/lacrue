<?php

declare(strict_types=1);

namespace App\Domain\Classification;

use App\Enums\ThemeSource;

/** Un thème attribué à un article, avec sa raison : « classé Écologie par la catégorie “climat” ». */
final readonly class ThemeAssignment
{
    public function __construct(
        public string $theme,
        public ThemeSource $source,
        public int $weight,
        public ?string $because = null,
    ) {}
}
