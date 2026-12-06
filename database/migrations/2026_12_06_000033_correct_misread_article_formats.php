<?php

declare(strict_types=1);

use App\Domain\Classification\FormatWords;
use App\Domain\Classification\UrlSections;
use App\Domain\Feeds\ArticleNormalizer;
use App\Enums\ContentFormat;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Le format d'un article enregistré n'est jamais rabaissé au reclassement (il passe pour celui du
 * fichier joint) : les formats mal lus avant ce correctif restent donc à corriger une fois.
 *
 * Dans un flux sans format par défaut « video » ou « podcast », un article revient au format de ses
 * catégories et rubriques d'adresse, sinon à celui du flux, sinon « article », quand :
 * - il est une vidéo, a un extrait et ne mène pas à une plateforme vidéo (vidéo jointe à un
 *   article, comme celle de Vert, ou mot « vidéo » lu dans le titre de l'adresse) ;
 * - il est un podcast parce qu'un mot de format était dans le dernier segment de son adresse
 *   (« …-emissions-de-co2 »), sans que ses catégories ni ses rubriques le disent.
 *
 * Relançable. Le genre enquête se recalcule avec `lacrue:classify --all`.
 */
return new class extends Migration
{
    public function up(): void
    {
        $words = new FormatWords;
        $sections = new UrlSections;

        DB::table('articles')
            ->join('feeds', 'feeds.id', '=', 'articles.feed_id')
            ->whereIn('articles.format', [ContentFormat::Podcast->value, ContentFormat::Video->value])
            ->where(static fn ($query) => $query->whereNull('feeds.default_format')
                ->orWhereNotIn('feeds.default_format', [ContentFormat::Podcast->value, ContentFormat::Video->value]))
            ->select(['articles.id', 'articles.url', 'articles.excerpt', 'articles.format', 'feeds.default_format'])
            ->chunkById(500, function ($articles) use ($words, $sections): void {
                $categories = DB::table('article_categories')
                    ->whereIn('article_id', $articles->pluck('id'))
                    ->get(['article_id', 'value'])
                    ->groupBy('article_id');

                foreach ($articles as $article) {
                    $url = (string) $article->url;
                    $labels = [...$sections->sections($url), ...($categories->get($article->id)?->pluck('value')->all() ?? [])];
                    $declared = $words->format(implode(' ', $labels));

                    $misread = match ($article->format) {
                        ContentFormat::Video->value => trim((string) $article->excerpt) !== ''
                            && ! ArticleNormalizer::isVideoPlatform($url)
                            && $declared !== ContentFormat::Video,
                        ContentFormat::Podcast->value => $words->format($sections->slug($url)) === ContentFormat::Podcast
                            && $declared !== ContentFormat::Podcast,
                        default => false,
                    };

                    if ($misread) {
                        $format = $declared->value ?? $article->default_format ?? ContentFormat::Article->value;
                        DB::table('articles')->where('id', $article->id)->update(['format' => $format]);
                    }
                }
            }, 'articles.id', 'id');
    }

    public function down(): void
    {
        // Rien à défaire : les formats retirés venaient d'une lecture fautive.
    }
};
