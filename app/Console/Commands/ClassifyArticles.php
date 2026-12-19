<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Classification\ArticleClassifier;
use App\Domain\Classification\CategoryMappingCounter;
use App\Models\Article;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class ClassifyArticles extends Command
{
    protected $signature = 'lacrue:classify
        {--all : Reclasser tous les articles (après une modification du dictionnaire ou des correspondances)}
        {--article=* : Reclasser seulement ces articles (identifiant)}
        {--dry-run : Essai : dire combien d’articles changeraient de thèmes ou sortiraient des lettres, sans rien enregistrer}';

    protected $description = 'Classe les articles par thèmes et régions, à partir des listes de mots de data/';

    public function handle(ArticleClassifier $classifier, CategoryMappingCounter $counter): int
    {
        $query = Article::query()->orderBy('id');
        $ids = array_map('intval', (array) $this->option('article'));

        if ($ids !== []) {
            $query->whereIn('id', $ids);
        } elseif (! $this->option('all')) {
            $query->whereDoesntHave('themes'); // seulement ceux qui n'ont jamais été classés
        }

        $dryRun = (bool) $this->option('dry-run');
        $before = $dryRun ? $this->snapshot() : [];
        $flaggedBefore = $dryRun ? $this->flagged() : [];
        if ($dryRun) {
            DB::beginTransaction();
        }

        $started = microtime(true);
        $total = 0;
        try {
            $query->chunkById(500, function ($articles) use ($classifier, &$total): void {
                $total += $classifier->classify($articles);
            });
            $counter->refresh();
            $suggestions = $this->option('all') ? $classifier->refreshSuggestions() : 0;
            if ($suggestions > 0) {
                $this->line("{$suggestions} thèmes suggérés recalculés pour les catégories en attente.");
            }

            if ($dryRun) {
                $this->report($before, $this->snapshot());
                $this->reportFlags($flaggedBefore, $this->flagged());
            }
        } finally {
            if ($dryRun) {
                DB::rollBack();
            }
        }

        $this->info(sprintf('%d articles %s en %.1f s.', $total, $dryRun ? 'reclassés à l’essai (rien n’est enregistré)' : 'classés', microtime(true) - $started));

        return self::SUCCESS;
    }

    /** @return array<int, string> article => ses thèmes, triés */
    private function snapshot(): array
    {
        $themes = [];
        foreach (DB::table('article_themes')->orderBy('article_id')->orderBy('theme')->get(['article_id', 'theme']) as $row) {
            $themes[(int) $row->article_id][] = (string) $row->theme;
        }

        return array_map(static fn (array $t): string => implode(', ', array_values(array_unique($t))), $themes);
    }

    /**
     * Articles tenus hors des lettres par le classement (ADR 027, 040).
     *
     * @return array{sponsored: list<int>, excluded: list<int>, wire: list<int>}
     */
    private function flagged(): array
    {
        return [
            'sponsored' => DB::table('articles')->where('is_sponsored', true)->pluck('id')->map(fn ($id): int => (int) $id)->all(),
            'excluded' => DB::table('articles')->where('in_excluded_category', true)->pluck('id')->map(fn ($id): int => (int) $id)->all(),
            'wire' => DB::table('articles')->where('is_wire', true)->pluck('id')->map(fn ($id): int => (int) $id)->all(),
        ];
    }

    /**
     * @param  array{sponsored: list<int>, excluded: list<int>, wire: list<int>}  $before
     * @param  array{sponsored: list<int>, excluded: list<int>, wire: list<int>}  $after
     */
    private function reportFlags(array $before, array $after): void
    {
        foreach (['sponsored' => 'sponsorisés (mots du dictionnaire)', 'excluded' => 'dans une catégorie hors sélection', 'wire' => 'dépêches d’agence (ADR 040)'] as $key => $label) {
            $added = array_values(array_diff($after[$key], $before[$key]));
            $this->line(sprintf('Articles %s : %d après le reclassement (%d de plus, %d de moins).', $label, count($after[$key]), count($added), count(array_diff($before[$key], $after[$key]))));
            // Quelques titres, pour repérer un mot de la liste qui attraperait des articles à tort.
            foreach (DB::table('articles')->whereIn('id', array_slice($added, 0, 10))->pluck('title') as $title) {
                $this->line('  · '.mb_strimwidth((string) $title, 0, 90, '…'));
            }
        }
    }

    /**
     * @param  array<int, string>  $before
     * @param  array<int, string>  $after
     */
    private function report(array $before, array $after): void
    {
        $changed = array_keys(array_filter($after, static fn (string $t, int $id): bool => ($before[$id] ?? '') !== $t, ARRAY_FILTER_USE_BOTH));
        $recentIds = DB::table('articles')->where('first_seen_at', '>=', now()->subDays(30))->pluck('id')->map(fn ($id): int => (int) $id)->flip();
        $recent = array_values(array_filter($changed, static fn (int $id): bool => $recentIds->has($id)));

        $this->line(sprintf('Essai : %d articles sur %d changeraient de thèmes, dont %d des 30 derniers jours.', count($changed), count($after), count($recent)));
        $this->line('Sources des thèmes après le reclassement :');
        foreach (DB::table('article_themes')->selectRaw('source, count(distinct article_id) as n')->groupBy('source')->orderBy('source')->get() as $row) {
            $this->line(sprintf('  %s : %d articles', $row->source, $row->n));
        }
        $titles = DB::table('articles')->whereIn('id', array_slice($recent, 0, 10))->pluck('title', 'id');
        foreach (array_slice($recent, 0, 10) as $id) {
            $this->line(sprintf('  · %s : %s → %s', mb_strimwidth((string) ($titles[$id] ?? $id), 0, 70, '…'), $before[$id] ?? 'aucun', $after[$id]));
        }
    }
}
