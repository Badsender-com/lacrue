<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Images\ImageCopier;
use App\Domain\Images\ImageCopyFailed;
use App\Domain\Images\ImagePurpose;
use App\Domain\Network\OutboundUrlGuard;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Copie un logo ou un favicon dès qu'il est enregistré (ADR 019), sans attendre le passage régulier
 * de lacrue:cache-images. Un échec est noté par ImageCopier ; le passage régulier le retente plus tard.
 */
final class CopyMediaImage implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public readonly string $sourceUrl, public readonly ImagePurpose $purpose) {}

    public function handle(ImageCopier $copier): void
    {
        if (! OutboundUrlGuard::isReachableLink($this->sourceUrl)) {
            return;
        }
        try {
            $copier->copy($this->sourceUrl, $this->purpose);
        } catch (ImageCopyFailed) {
            // Noté en base avec sa raison (visible dans get-media) ; nouvel essai au passage régulier.
        }
    }
}
