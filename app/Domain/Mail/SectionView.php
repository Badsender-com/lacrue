<?php

declare(strict_types=1);

namespace App\Domain\Mail;

final readonly class SectionView
{
    /** @param  list<ItemView>  $items */
    public function __construct(
        public string $anchor,
        public string $label,
        public string $reason,
        public array $items,
    ) {}
}
