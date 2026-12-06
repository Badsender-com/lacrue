<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Feeds\ArticleLanguage;
use App\Domain\Selection\InstanceRules;
use App\Models\Media;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Rattrapage de la langue des articles déjà collectés (ADR 026), d'après leur adresse seulement
 * (« /en/… ») : le flux tel qu'il était à la collecte n'est plus là. Opération de masse
 * (docs/operations-de-masse.md) : essai à blanc, transaction, relançable. Ne touche que les
 * articles dont la langue est inconnue : une langue déjà posée n'est jamais changée.
 */
final class FillArticleLanguages extends Command
{
    protected $signature = 'lacrue:fill-article-languages
        {--media= : Seulement ce média (slug)}
        {--dry-run : Essai : dire combien d’articles recevraient une langue, sans rien enregistrer}';

    protected $description = 'Remplit la langue des articles déjà collectés, d’après leur adresse (« /en/… »)';

    public function handle(): int
    {
        $mediaId = null;
        if (is_string($this->option('media')) && $this->option('media') !== '') {
            $mediaId = Media::query()->where('slug', $this->option('media'))->value('id');
            if ($mediaId === null) {
                $this->error('Média introuvable : '.$this->option('media').'. Rien n’a été enregistré.');

                return self::FAILURE;
            }
        }

        $dryRun = (bool) $this->option('dry-run');
        $rules = InstanceRules::fromConfig();
        $byLanguage = [];
        $byMedia = [];
        $examined = 0;

        DB::beginTransaction();
        try {
            DB::table('articles')
                ->whereNull('language')
                ->when($mediaId !== null, fn ($q) => $q->where('media_id', $mediaId))
                ->select(['id', 'media_id', 'url'])
                ->orderBy('id')
                ->chunkById(500, function ($articles) use (&$byLanguage, &$byMedia, &$examined, $rules): void {
                    $ids = [];
                    foreach ($articles as $article) {
                        $examined++;
                        $language = ArticleLanguage::fromUrl((string) $article->url);
                        if ($language === null) {
                            continue;
                        }
                        $ids[$language][] = (int) $article->id;
                        $byLanguage[$language] = ($byLanguage[$language] ?? 0) + 1;
                        if (! $rules->admitsLanguage($language)) {
                            $byMedia[(int) $article->media_id] = ($byMedia[(int) $article->media_id] ?? 0) + 1;
                        }
                    }
                    foreach ($ids as $language => $chunk) {
                        DB::table('articles')->whereIn('id', $chunk)->whereNull('language')->update(['language' => $language]);
                    }
                });

            $dryRun ? DB::rollBack() : DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }

        $this->report($examined, $byLanguage, $byMedia, $dryRun);

        return self::SUCCESS;
    }

    /**
     * @param  array<string, int>  $byLanguage
     * @param  array<int, int>  $byMedia  média => articles qui sortiraient des lettres
     */
    private function report(int $examined, array $byLanguage, array $byMedia, bool $dryRun): void
    {
        $total = array_sum($byLanguage);
        $this->info(sprintf(
            '%s%d articles de langue inconnue examinés, %d %s une langue d’après leur adresse.',
            $dryRun ? 'Essai (rien n’est enregistré) : ' : '',
            $examined,
            $total,
            $dryRun ? 'en recevraient' : 'en ont reçu',
        ));
        ksort($byLanguage);
        foreach ($byLanguage as $language => $count) {
            $this->line(sprintf('  %s (%s) : %d', $language, ArticleLanguage::label($language), $count));
        }
        if ($byMedia !== []) {
            $this->line('Articles qui sortent des lettres (autre langue), par média :');
            $names = Media::query()->whereIn('id', array_keys($byMedia))->pluck('name', 'id');
            arsort($byMedia);
            foreach ($byMedia as $mediaId => $count) {
                $this->line(sprintf('  %s : %d', $names[$mediaId] ?? "#{$mediaId}", $count));
            }
        }
    }
}
