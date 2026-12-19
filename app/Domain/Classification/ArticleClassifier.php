<?php

declare(strict_types=1);

namespace App\Domain\Classification;

use App\Enums\ContentFormat;
use App\Enums\MappingStatus;
use App\Enums\PaywallStatus;
use App\Models\Article;
use App\Models\CategoryMapping;
use App\Models\Feed;
use App\Models\Media;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Classe des articles enregistrés : prépare l'entrée du Classifier à partir de la base,
 * puis écrit le résultat (article_themes, article_places, drapeaux de l'article, dont ceux qui le
 * tiennent hors des lettres : sponsorisé, catégorie hors sélection) et crée
 * les correspondances proposées pour les catégories inconnues.
 *
 * Reclasser un article remplace entièrement son classement précédent.
 */
final class ArticleClassifier
{
    /** @var array<int, array{themes: list<string>, region: ?string, paywall: ?PaywallStatus, name: string, country: ?string, single_subject: bool, validated: array<string, ?string>, known: array<string, true>, excluded: array<string, true>}> */
    private array $mediaContext = [];

    /** @var array<int, ?string> id du flux => thème déclaré (ADR 043) */
    private array $feedThemes = [];

    public function __construct(private readonly Classifier $classifier) {}

    /**
     * @param  iterable<Article>  $articles
     * @return int nombre d'articles classés
     */
    public function classify(iterable $articles): int
    {
        $count = 0;
        foreach (collect($articles)->chunk(200) as $chunk) {
            $count += $this->classifyChunk(new Collection($chunk->values()->all()));
        }

        return $count;
    }

    /** Oublie le contexte des médias (après une validation de correspondances, par exemple). */
    public function forget(): void
    {
        $this->mediaContext = [];
        $this->feedThemes = [];
    }

    /** Thème déclaré par un flux (ADR 043), lu une fois par flux. */
    private function feedTheme(int $feedId): ?string
    {
        if (! array_key_exists($feedId, $this->feedThemes)) {
            $theme = Feed::query()->whereKey($feedId)->value('default_theme');
            $this->feedThemes[$feedId] = is_string($theme) && $theme !== '' ? $theme : null;
        }

        return $this->feedThemes[$feedId];
    }

    /** @param  Collection<int, Article>  $articles */
    private function classifyChunk(Collection $articles): int
    {
        $articles->loadMissing('categories');
        $ids = $articles->pluck('id')->all();
        $themeRows = [];
        $placeRows = [];
        $proposals = [];

        DB::transaction(function () use ($articles, $ids, &$themeRows, &$placeRows, &$proposals): void {
            foreach ($articles as $article) {
                $context = $this->context($article->media_id);
                $result = $this->classifier->classify(new ArticleInput(
                    title: $article->title,
                    url: $article->url,
                    categories: $article->categories->pluck('value')->all(),
                    mediaThemes: $context['themes'],
                    mediaRegion: $article->outside_media_region ? null : $context['region'], // rubrique « Ailleurs » (ADR 032)
                    mediaPaywall: $context['paywall'],
                    format: $article->format ?? ContentFormat::Article, // modèle juste créé : défaut de la base pas encore relu
                    validatedMappings: $context['validated'],
                    knownMappings: $context['known'],
                    excerpt: (string) $article->excerpt,
                    excludedMappings: $context['excluded'],
                    declaredGenre: $article->declared_genre,
                    author: $article->author,
                    declaredPaywalled: $article->declared_paywalled,
                    mediaName: $context['name'],
                    mediaCountry: $context['country'],
                    feedTheme: $this->feedTheme($article->feed_id),
                    singleSubject: $context['single_subject'],
                ));

                foreach ($result->themes as $assignment) {
                    $themeRows[] = ['article_id' => $article->id, 'theme' => $assignment->theme, 'source' => $assignment->source->value, 'weight' => $assignment->weight];
                }
                foreach ($result->regions as $region) {
                    $placeRows[] = ['article_id' => $article->id, 'region' => $region];
                }
                foreach ($result->proposedMappings as $proposal) {
                    $proposals[$article->media_id.'|'.$proposal->normalizedValue] ??= ['media_id' => $article->media_id, 'proposal' => $proposal];
                    $this->mediaContext[$article->media_id]['known'][$proposal->normalizedValue] = true;
                }

                $article->forceFill([
                    'is_investigation' => $result->isInvestigation,
                    'paywalled' => $result->paywalled,
                    'format' => $result->format,
                    'is_sponsored' => $result->isSponsored,
                    'in_excluded_category' => $result->inExcludedCategory,
                    'is_wire' => $result->isWire,
                    'subdivisions' => $result->subdivisions === [] ? null : $result->subdivisions,
                ]);
                if ($article->isDirty()) {
                    $article->save();
                }
            }

            DB::table('article_themes')->whereIn('article_id', $ids)->delete();
            DB::table('article_places')->whereIn('article_id', $ids)->delete();
            foreach (array_chunk($themeRows, 500) as $rows) {
                DB::table('article_themes')->insert($rows);
            }
            foreach (array_chunk($placeRows, 500) as $rows) {
                DB::table('article_places')->insert($rows);
            }

            $this->storeProposals($proposals);
        });

        return $articles->count();
    }

    /**
     * Recalcule le thème suggéré des correspondances en attente avec le dictionnaire actuel : une
     * suggestion posée à la première vue de la catégorie ne suit pas sinon les racines ajoutées,
     * retirées ou exclues depuis. Les correspondances déjà relues ne changent pas.
     *
     * @return int correspondances dont la suggestion a changé
     */
    public function refreshSuggestions(): int
    {
        $changed = 0;
        CategoryMapping::query()->where('status', MappingStatus::Proposed)->chunkById(500, function ($mappings) use (&$changed): void {
            foreach ($mappings as $mapping) {
                $mapping->theme = $this->classifier->suggestTheme($mapping->value);
                if ($mapping->isDirty('theme')) {
                    $mapping->save();
                    $changed++;
                }
            }
        });

        return $changed;
    }

    /** @param  array<string, array{media_id: int, proposal: ProposedMapping}>  $proposals */
    private function storeProposals(array $proposals): void
    {
        $now = now();
        foreach ($proposals as ['media_id' => $mediaId, 'proposal' => $proposal]) {
            CategoryMapping::query()->firstOrCreate(
                ['media_id' => $mediaId, 'normalized_value' => mb_substr($proposal->normalizedValue, 0, 500)],
                ['value' => mb_substr($proposal->value, 0, 500), 'theme' => $proposal->suggestedTheme, 'status' => MappingStatus::Proposed, 'articles_count' => 0, 'created_at' => $now],
            );
        }
    }

    /** @return array{themes: list<string>, region: ?string, paywall: ?PaywallStatus, name: string, country: ?string, single_subject: bool, validated: array<string, ?string>, known: array<string, true>, excluded: array<string, true>} */
    private function context(int $mediaId): array
    {
        if (isset($this->mediaContext[$mediaId])) {
            return $this->mediaContext[$mediaId];
        }

        $media = Media::query()->findOrFail($mediaId);
        $validated = [];
        $known = [];
        $excluded = [];
        foreach (CategoryMapping::query()->where('media_id', $mediaId)->get(['normalized_value', 'theme', 'status']) as $mapping) {
            $known[$mapping->normalized_value] = true;
            if ($mapping->status === MappingStatus::Validated) {
                $validated[$mapping->normalized_value] = $mapping->theme;
            } elseif ($mapping->status === MappingStatus::Rejected) {
                $validated[$mapping->normalized_value] = null; // écartée : comptée comme sans thème
            } elseif ($mapping->status === MappingStatus::Excluded) {
                // Hors sélection : sans thème non plus, et l'article n'entre jamais dans une lettre.
                $validated[$mapping->normalized_value] = null;
                $excluded[$mapping->normalized_value] = true;
            }
        }

        return $this->mediaContext[$mediaId] = [
            'themes' => $media->themes()->orderBy('rank')->pluck('theme')->all(),
            'region' => $media->region,
            'paywall' => $media->paywall_status,
            'name' => $media->name,
            // « QC », « FR (Grenoble) » : les deux premières lettres sont le code du pays.
            'country' => $media->country === null || $media->country === '' ? null : strtoupper(substr($media->country, 0, 2)),
            'single_subject' => (bool) $media->single_subject,
            'validated' => $validated,
            'known' => $known,
            'excluded' => $excluded,
        ];
    }
}
