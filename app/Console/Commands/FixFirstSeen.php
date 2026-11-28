<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Selection\Freshness;
use App\Models\Article;
use App\Models\Feed;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Correctif ponctuel (ADR 008) : les articles enregistrés à la première lecture de leur flux,
 * avant la règle de fraîcheur, reçoivent leur date de publication comme date de collecte.
 * Sans effet sur un flux dont la première lecture suit déjà la règle.
 */
final class FixFirstSeen extends Command
{
    protected $signature = 'lacrue:fix-first-seen';

    protected $description = 'Redonne aux archives des flux leur date de publication comme date de collecte (correctif ADR 008)';

    public function handle(Freshness $freshness): int
    {
        $changed = 0;

        foreach (Feed::query()->has('articles')->get() as $feed) {
            $firstSeen = Article::query()->where('feed_id', $feed->id)->min('first_seen_at');
            if ($firstSeen === null) {
                continue;
            }
            $batch = Article::query()->where('feed_id', $feed->id)->where('first_seen_at', $firstSeen)->get(['id', 'published_at', 'first_seen_at']);
            $readAt = CarbonImmutable::parse((string) $firstSeen)->toDateTimeImmutable();
            $counts = array_count_values(array_filter($batch->map(fn (Article $a): ?int => $a->published_at?->getTimestamp())->all(), fn (?int $t): bool => $t !== null));

            DB::transaction(function () use ($batch, $freshness, $readAt, $counts, &$changed): void {
                foreach ($batch as $article) {
                    $date = $freshness->firstReadSeenAt($article->published_at?->toDateTimeImmutable(), $readAt, $counts);
                    if ($date->getTimestamp() !== $readAt->getTimestamp()) {
                        $article->forceFill(['first_seen_at' => $date])->save();
                        $changed++;
                    }
                }
            });
        }

        $this->info("{$changed} articles redatés.");

        return self::SUCCESS;
    }
}
