<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Images\ImageCopier;
use App\Domain\Network\OutboundUrlGuard;
use App\Enums\FollowStatus;
use App\Models\Article;
use App\Models\Media;
use Illuminate\Console\Command;

/**
 * Copie à l'avance les images des articles candidats (fenêtre de fraîcheur la plus longue) et les
 * logos des médias (T39, ADR 019). La composition n'utilise ensuite que ces copies : ni l'envoi ni
 * l'ouverture de la lettre ne font de requête vers un média. Planifiée toutes les 5 minutes.
 */
final class CacheImages extends Command
{
    protected $signature = 'lacrue:cache-images
        {--limit= : Nombre maximum d’images téléchargées dans cette passe}';

    protected $description = 'Copie les images des articles récents et les logos des médias, pour les servir depuis l’instance';

    public function handle(ImageCopier $copier): int
    {
        $limit = max(1, (int) ($this->option('limit') ?? config('lacrue.images.per_pass')));
        $days = max(1, ...array_map('intval', array_values((array) config('lacrue.freshness.window_days', [10]))));

        $articleImages = Article::query()
            ->whereNotNull('image_url')
            ->where('first_seen_at', '>=', now()->subDays($days))
            ->whereHas('media', fn ($q) => $q->where('follow_status', '!=', FollowStatus::Excluded->value)->orWhereNull('follow_status'))
            ->orderByDesc('first_seen_at')
            ->orderByDesc('id')
            ->pluck('image_url');
        $logos = Media::query()->whereNotNull('logo_url')->orderBy('id')->pluck('logo_url');

        $candidates = $articleImages->concat($logos)
            ->filter(static fn ($url): bool => is_string($url) && OutboundUrlGuard::isReachableLink($url))
            ->values()
            ->all();

        $pending = $copier->pending($candidates, $limit);
        $stats = $copier->copyAll(
            $pending,
            microtime(true) + max(10, (int) config('lacrue.images.pass_seconds')),
            fn (string $url, string $reason) => $this->output->isVerbose() ? $this->line("Pas de copie : {$url} ({$reason})") : null,
        );

        $this->info(sprintf(
            '%d images à copier : %d copiées, %d en échec, %d laissées pour la passe suivante.',
            count($pending), $stats['copied'], $stats['failed'], $stats['skipped'] + $stats['known'],
        ));

        return self::SUCCESS;
    }
}
