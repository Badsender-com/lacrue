<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Admin\AdminJournal;
use App\Domain\Classification\Normalizer;
use App\Domain\Feeds\PackedKeywords;
use App\Enums\MappingStatus;
use App\Models\ArticleCategory;
use App\Models\CategoryMapping;
use App\Models\Media;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Opération de masse (docs/operations-de-masse.md) : rattrape les mots-clés collés (« A la Une,
 * Gauche(s), Parti socialiste ») enregistrés avant que FeedParser sache les découper.
 *
 * Pour chaque média nommé :
 * - les catégories de flux de ses articles qui contiennent une virgule sont remplacées par leurs
 *   morceaux, sauf celles qu'une correspondance validée ou écartée par l'équipe couvre déjà ;
 * - ses correspondances en attente qui contiennent une virgule sont supprimées : elles ne
 *   correspondent plus à aucune catégorie, et le reclassement (lacrue:classify --all) proposera
 *   les mots-clés un par un. Les supprimer plutôt que les écarter évite de remplir la liste des
 *   correspondances écartées, qui est le travail de l'équipe, de valeurs qui n'existent plus.
 *
 * Les correspondances validées ou écartées ne sont jamais touchées (ADR 013). La virgule seule ne
 * dit pas qu'une catégorie est une liste (rubriques SPIP « Polices, violences policières,
 * répression ») : la commande ne vise donc que les médias nommés, dont le flux colle ses mots-clés.
 * Relançable : une seconde exécution ne trouve plus rien.
 */
final class SplitPackedCategories extends Command
{
    protected $signature = 'lacrue:split-packed-categories
        {--media=* : Slug du média dont le flux colle ses mots-clés (option répétable, obligatoire)}
        {--dry-run : Montre ce qui changerait, sans rien enregistrer}';

    protected $description = 'Découpe les mots-clés collés par des virgules et supprime les correspondances en attente qui les portaient';

    public function handle(AdminJournal $journal, Normalizer $normalizer = new Normalizer): int
    {
        $slugs = array_values(array_unique(array_map('strval', (array) $this->option('media'))));
        if ($slugs === []) {
            $this->error('Nommez au moins un média : --media=slug.');

            return self::FAILURE;
        }
        $media = Media::query()->whereIn('slug', $slugs)->get()->keyBy('slug');
        $unknown = array_diff($slugs, $media->keys()->all());
        if ($unknown !== []) {
            array_map(fn (string $slug) => $this->error("{$slug} : média inconnu."), $unknown);
            $this->error('Rien n’a été modifié.');

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $lines = [];
        $warnings = [];
        DB::beginTransaction();
        try {
            foreach ($slugs as $slug) {
                $item = $media->get($slug);
                if (! $item instanceof Media) {
                    continue;
                }
                [$line, $kept] = $this->splitFor($item, $journal, $normalizer);
                $lines[] = $line;
                array_push($warnings, ...$kept);
            }
            $dryRun ? DB::rollBack() : DB::commit();
        } catch (Throwable $e) {
            DB::rollBack();

            throw $e;
        }

        if ($dryRun) {
            $this->info('Essai, rien n’est enregistré.');
        }
        array_map(fn (string $line) => $this->info($line), $lines);
        array_map(fn (string $warning) => $this->warn($warning), $warnings);
        if (! $dryRun) {
            $this->info('Reclasser ensuite les articles : php artisan lacrue:classify --all');
        }

        return self::SUCCESS;
    }

    /** @return array{0: string, 1: list<string>} ligne de résumé, avertissements */
    private function splitFor(Media $media, AdminJournal $journal, Normalizer $normalizer): array
    {
        // Les valeurs que l'équipe a déjà tranchées restent telles quelles, sur les articles aussi.
        $decided = CategoryMapping::query()->where('media_id', $media->id)
            ->where('status', '!=', MappingStatus::Proposed->value)
            ->where('value', 'like', '%,%') // la forme normalisée n'a plus de virgules
            ->get(['normalized_value', 'value', 'status']);
        $protected = array_fill_keys($decided->pluck('normalized_value')->all(), true);

        $rows = ArticleCategory::query()
            ->join('articles', 'articles.id', '=', 'article_categories.article_id')
            ->where('articles.media_id', $media->id)
            ->where('article_categories.origin', ArticleCategory::ORIGIN_FEED)
            ->where('article_categories.value', 'like', '%,%')
            ->orderBy('article_categories.id')
            ->get(['article_categories.id', 'article_categories.article_id', 'article_categories.value', 'article_categories.normalized_value']);

        $existing = [];
        foreach (ArticleCategory::query()->whereIn('article_id', $rows->pluck('article_id')->unique()->all())->get(['article_id', 'normalized_value']) as $row) {
            $existing[$row->article_id][$row->normalized_value] = true;
        }

        $split = 0;
        $added = 0;
        $articles = [];
        $inserts = [];
        $deletes = [];
        foreach ($rows as $row) {
            if (isset($protected[$row->normalized_value])) {
                continue;
            }
            $parts = PackedKeywords::split((string) $row->getAttribute('value'));
            if (count($parts) < 2) {
                continue; // « Gauche, » : rien à découper
            }
            foreach ($parts as $part) {
                $normalized = mb_substr($normalizer->normalize($part), 0, 500);
                if ($normalized === '' || isset($existing[$row->article_id][$normalized])) {
                    continue;
                }
                $existing[$row->article_id][$normalized] = true;
                $inserts[] = ['article_id' => $row->article_id, 'value' => mb_substr($part, 0, 500), 'normalized_value' => $normalized, 'origin' => ArticleCategory::ORIGIN_FEED];
                $added++;
            }
            $deletes[] = $row->id;
            $articles[$row->article_id] = true;
            $split++;
        }
        foreach (array_chunk($deletes, 500) as $ids) {
            ArticleCategory::query()->whereIn('id', $ids)->delete();
        }
        foreach (array_chunk($inserts, 500) as $chunk) {
            ArticleCategory::query()->insert($chunk);
        }

        $pending = CategoryMapping::query()->where('media_id', $media->id)
            ->where('status', MappingStatus::Proposed->value)
            ->where('value', 'like', '%,%') // la forme normalisée n'a plus de virgules
            ->pluck('id');
        if ($pending->isNotEmpty()) {
            foreach ($pending->chunk(500) as $ids) {
                CategoryMapping::query()->whereIn('id', $ids->all())->delete();
            }
            // Une ligne par média dans le journal, pas une par correspondance.
            $journal->record('mapping.delete-packed', 'media', $media->id, $media->name, ['pending_packed_mappings' => $pending->count()], ['pending_packed_mappings' => 0]);
        }

        $kept = $decided->map(fn (CategoryMapping $m): string => sprintf(
            '%s : « %s » gardée (correspondance %s par l’équipe).',
            $media->slug, (string) ($m->value ?? $m->normalized_value), $m->status === MappingStatus::Validated ? 'validée' : 'écartée',
        ))->values()->all();

        return [sprintf(
            '%s : %d catégories collées découpées sur %d articles (%d mots-clés ajoutés), %d correspondances en attente supprimées.',
            $media->slug, $split, count($articles), $added, $pending->count(),
        ), $kept];
    }
}
