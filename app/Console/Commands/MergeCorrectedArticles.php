<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Admin\AdminJournal;
use App\Domain\Classification\ArticleClassifier;
use App\Domain\Feeds\CorrectedArticle;
use App\Models\Article;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Opération de masse (docs/operations-de-masse.md) : rattrape les articles collectés deux fois parce
 * que le média a corrigé leur titre, et avec lui leur adresse (avant que FeedCollector sache les
 * rapprocher, CorrectedArticle).
 *
 * Paire : même flux, même date de publication à la seconde, titres presque identiques, collectés
 * ces N derniers jours. On garde la ligne qu'une lettre cite déjà (lettres, liens, expositions) et
 * on lui donne le titre, l'adresse et le guid de la version la plus récente ; l'autre est supprimée.
 * Si les deux sont déjà dans une lettre, la paire est laissée telle quelle : on ne réécrit pas une
 * lettre envoyée. Relançable ; chaque fusion passe au journal (`article.merge`).
 */
final class MergeCorrectedArticles extends Command
{
    protected $signature = 'lacrue:merge-corrected-articles
        {--days=60 : Articles collectés ces N derniers jours}
        {--dry-run : Montre les paires, sans rien enregistrer}';

    protected $description = 'Fusionne les articles collectés deux fois après correction de leur titre';

    public function handle(AdminJournal $journal, ArticleClassifier $classifier, CorrectedArticle $corrected = new CorrectedArticle): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $since = now()->subDays(max(1, (int) $this->option('days')));

        $groups = Article::query()
            ->whereNotNull('published_at')
            ->where('first_seen_at', '>=', $since)
            ->orderBy('id')
            ->get(['id', 'media_id', 'feed_id', 'guid', 'url', 'title', 'excerpt', 'image_url', 'published_at', 'first_seen_at'])
            ->groupBy(fn (Article $a): string => $a->feed_id.'|'.$a->published_at?->toDateTimeString())
            ->filter(fn ($group): bool => $group->count() > 1);

        $merged = $skipped = 0;
        $kept = [];
        foreach ($groups as $group) {
            $rest = $group->values()->all();
            while (count($rest) > 1) {
                $old = array_shift($rest);
                foreach ($rest as $i => $new) {
                    if (! $corrected->sameArticle($old->title, $new->title)) {
                        continue;
                    }
                    unset($rest[$i]);
                    $rest = array_values($rest);

                    $oldCited = $this->cited($old->id);
                    $newCited = $this->cited($new->id);
                    $this->line(sprintf('%s « %s » → « %s »%s', $dryRun ? 'Essai :' : 'Fusion :', $old->title, $new->title, $oldCited && $newCited ? ' (laissée : les deux sont déjà dans une lettre)' : ''));
                    if ($oldCited && $newCited) {
                        $skipped++;

                        break;
                    }
                    if (! $dryRun) {
                        [$keep, $drop] = $newCited ? [$new, $old] : [$old, $new];
                        DB::transaction(function () use ($keep, $drop, $new, $journal): void {
                            $before = $keep->only(['guid', 'url', 'title']);
                            $drop->delete();
                            $keep->update(array_filter([
                                'guid' => $new->guid,
                                'url' => $new->url,
                                'title' => $new->title,
                                'excerpt' => $new->excerpt,
                                'image_url' => $new->image_url,
                            ], static fn ($value): bool => $value !== null));
                            $journal->record('article.merge', 'article', $keep->id, $new->title, $before, $keep->only(['guid', 'url', 'title']));
                        });
                        $kept[] = $keep;
                    }
                    $merged++;

                    break;
                }
            }
        }

        if ($kept !== []) {
            $classifier->classify($kept);
        }
        $this->info(sprintf('%s%d paires fusionnées, %d laissées.', $dryRun ? 'Essai (rien n’est enregistré) : ' : '', $merged, $skipped));

        return self::SUCCESS;
    }

    /** L'article est-il déjà dans une lettre (composée, envoyée, ou dont un lien existe) ? */
    private function cited(int $articleId): bool
    {
        return DB::table('edition_items')->where('article_id', $articleId)->exists()
            || DB::table('article_exposures')->where('article_id', $articleId)->exists()
            || DB::table('links')->where('article_id', $articleId)->exists();
    }
}
