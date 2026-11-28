<?php

declare(strict_types=1);

namespace App\Domain\Images;

/** La copie allégée, prête à être gardée et servie. */
final readonly class SlimImage
{
    public function __construct(
        public string $bytes,
        public ImageType $type,
        public int $width,
        public int $height,
    ) {}
}
