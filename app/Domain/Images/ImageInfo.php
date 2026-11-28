<?php

declare(strict_types=1);

namespace App\Domain\Images;

/** Ce que disent les octets d'une image : son format, ses dimensions, et si c'est un GIF animé. */
final readonly class ImageInfo
{
    public function __construct(
        public ImageType $type,
        public int $width,
        public int $height,
        public bool $animated = false,
    ) {}
}
