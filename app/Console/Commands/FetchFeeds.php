<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Classification\CategoryMappingCounter;
use App\Domain\Feeds\FeedCollector;
use App\Domain\Feeds\FetchStatus;
use App\Domain\Media\FollowUp;
use App\Domain\Media\MediaDirectory;
use App\Enums\FollowStatus;
use App\Models\Feed;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Throwable;

final class FetchFeeds extends Command
{
    protected $signature = 'lacrue:fetch
        {--all : Lire tous les flux actifs, même ceux qui ne sont pas dus}
        {--feed=* : Lire seulement ces flux (identifiant)}
        {--force : Lecture complète, sans requête conditionnelle (pour mettre à jour l’observation des flux)}
        {--inactive : Lire aussi les flux inactifs, pour mettre à jour leur diagnostic (ils restent inactifs)}';

    protected $description = 'Lit les flux dont la prochaine lecture est passée et enregistre les nouveaux articles';

    public function handle(FeedCollector $collector, CategoryMappingCounter $counter, FollowUp $followUp): int
    {
        $feeds = $this->feeds()->get();
        $started = microtime(true);
        $totals = ['ok' => 0, 'not_modified' => 0, 'error' => 0, 'new' => 0, 'enriched' => 0];

        foreach ($feeds as $feed) {
            try {
                $result = $collector->collect($feed, (bool) $this->option('force'));
            } catch (Throwable $e) {
                // Un flux qui plante ne doit pas arrêter la passe : on le note et on continue.
                report($e);
                $this->error("Flux {$feed->id} ({$feed->url}) : {$e->getMessage()}");
                $totals['error']++;

                continue;
            }

            $totals[$result->status->value]++;
            $totals['new'] += $result->newCount;
            $totals['enriched'] += $result->enrichedCount;

            if ($this->output->isVerbose()) {
                $this->line(sprintf('%-6d %-13s %3d nouveaux / %3d  prochaine dans %d min (%s)  %s',
                    $feed->id, $result->status->value, $result->newCount, $result->itemsCount,
                    $result->nextIntervalMinutes, $result->pace->value ?? 'erreur',
                    $result->status === FetchStatus::Error ? (string) $result->error : $feed->url));
            }
        }

        // Une catégorie ajoutée à un article connu compte aussi (rubrique SPIP lue après coup).
        if ($totals['new'] > 0 || $totals['enriched'] > 0) {
            $counter->refresh();
        }
        if ($feeds->isNotEmpty()) {
            $followUp->refresh(); // repris ou à suivre, d'après le diagnostic (T30)
        }

        $this->info(sprintf(
            '%d flux lus en %.1f s : %d lus, %d inchangés, %d en erreur ; %d nouveaux articles.',
            $feeds->count(), microtime(true) - $started,
            $totals['ok'], $totals['not_modified'], $totals['error'], $totals['new'],
        ));

        MediaDirectory::forgetCache();

        return self::SUCCESS;
    }

    /** @return Builder<Feed> */
    private function feeds(): Builder
    {
        $ids = array_map('intval', (array) $this->option('feed'));

        $query = Feed::query()->when(! $this->option('inactive'), fn (Builder $q) => $q->where('is_active', true))->orderByRaw('next_fetch_at is not null')->orderBy('next_fetch_at')->orderBy('id');

        if ($ids !== []) {
            return $query->whereIn('id', $ids);
        }

        // Un média écarté n'entre dans aucune lettre : ses flux ne sont plus lus que sur demande
        // (--feed, ou --inactive pour mettre à jour leur diagnostic).
        if (! $this->option('inactive')) {
            $query->whereHas('media', fn (Builder $q) => $q->where(fn (Builder $q) => $q->whereNull('follow_status')->orWhere('follow_status', '!=', FollowStatus::Excluded->value)));
        }

        if (! $this->option('all')) {
            $query->where(fn (Builder $q) => $q->whereNull('next_fetch_at')->orWhere('next_fetch_at', '<=', now()));
        }

        return $query;
    }
}
