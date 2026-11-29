<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Images\ImagePurpose;
use App\Domain\Images\ImageUrls;
use App\Models\ImageCopy;
use App\Models\Media;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Efface les copies d'images qu'aucune édition n'a utilisées depuis N jours (90 par défaut, comme
 * les éditions) et les essais en échec aussi anciens. Les logos des médias restent tant qu'ils sont
 * affichés sur leur fiche.
 */
final class PurgeOldImages extends Command
{
    protected $signature = 'lacrue:purge-images';

    protected $description = 'Efface les copies d’images inutilisées depuis la durée de conservation (90 jours par défaut)';

    public function handle(): int
    {
        $limit = Carbon::now()->subDays(max(1, (int) config('lacrue.images.retention_days', 90)));
        $logos = Media::query()->whereNotNull('logo_url')->pluck('logo_url')->map(static fn (string $url): string => ImageUrls::hash($url, ImagePurpose::Logo))
            ->concat(Media::query()->whereNotNull('favicon_url')->pluck('favicon_url')->map(static fn (string $url): string => ImageUrls::hash($url, ImagePurpose::Icon)))
            ->flip();

        $count = 0;
        ImageCopy::query()->select(['hash'])
            ->where(fn ($q) => $q->where('last_used_at', '<', $limit)->orWhere(fn ($q) => $q->whereNull('last_used_at')->where('created_at', '<', $limit)))
            ->chunkById(500, function ($rows) use ($logos, &$count): void {
                $hashes = $rows->pluck('hash')->reject(static fn (string $hash): bool => $logos->has($hash))->values()->all();
                if ($hashes !== []) {
                    $count += ImageCopy::query()->whereIn('hash', $hashes)->delete();
                }
            }, 'hash');

        $this->info($count > 1 ? "{$count} copies d’images effacées." : "{$count} copie d’image effacée.");

        return self::SUCCESS;
    }
}
