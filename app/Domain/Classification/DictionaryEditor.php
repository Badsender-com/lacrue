<?php

declare(strict_types=1);

namespace App\Domain\Classification;

use App\Domain\Admin\AdminJournal;
use App\Models\Article;
use App\Models\ThemeWord;
use App\Models\ThemeWordExclusion;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Ajoute ou retire des racines de mots à un thème (ADR 016), et des mots exclus (ADR 031) : un mot exclu
 * ne compte pour aucune racine du thème (« livreur » pour « livre »). Puis reclasse les articles récents
 * qui contiennent un des mots changés.
 * Dans un essai à blanc (AdminOperation), le même code dit combien d'articles changeraient de thème.
 * Créer, renommer ou supprimer un thème reste une modification du fichier, relue et versionnée :
 * les réglages des abonnés en dépendent.
 */
final class DictionaryEditor
{
    public const RECLASSIFY_DAYS = 30;

    private const MAX_EXAMPLES = 10;

    public function __construct(
        private readonly AdminJournal $journal,
        private readonly Normalizer $normalizer = new Normalizer,
    ) {}

    /**
     * @param  list<string>  $add
     * @param  list<string>  $remove
     * @param  list<string>  $exclude  mots à exclure du thème
     * @param  list<string>  $unexclude  mots qui ne sont plus exclus
     * @return array{theme: string, added: list<string>, removed: list<string>, excluded: list<string>, unexcluded: list<string>, articles_checked: int, articles_changed: int, examples: list<array{title: string, before: list<string>, after: list<string>}>, already_out_of_date: int, out_of_date_examples: list<array{title: string, before: list<string>, after: list<string>}>, suggestions_changed: int}
     */
    public function change(string $theme, array $add = [], array $remove = [], array $exclude = [], array $unexclude = []): array
    {
        $dictionary = app(Dictionary::class);
        if (! $dictionary->hasTheme($theme)) {
            throw ValidationException::withMessages(['theme' => "Thème inconnu : « {$theme} ». Créer un thème se fait dans data/dictionnaire.json."]);
        }

        $current = ThemeWord::where('theme', $theme)->orderBy('id')->pluck('word')->all();
        $add = array_values(array_diff(array_unique(array_map($this->word(...), $add)), $current));
        $remove = array_values(array_intersect($current, array_map(fn (string $w): string => $this->normalizer->normalize($w), $remove)));
        if (count($current) + count($add) - count($remove) < 1) {
            throw ValidationException::withMessages(['remove' => 'Un thème garde au moins une racine de mot.']);
        }
        $this->warnIfUsedElsewhere($dictionary, $theme, $add);

        $currentExclusions = ThemeWordExclusion::where('theme', $theme)->orderBy('id')->pluck('word')->all();
        $roots = array_values(array_diff([...$current, ...$add], $remove));
        $exclude = array_values(array_diff(array_unique(array_map(fn (string $w): string => $this->exclusion($w, $roots), $exclude)), $currentExclusions));
        $unexclude = array_values(array_intersect($currentExclusions, array_map(fn (string $w): string => $this->normalizer->normalize($w), $unexclude)));

        if ($add === [] && $remove === [] && $exclude === [] && $unexclude === []) {
            return ['theme' => $theme, 'added' => [], 'removed' => [], 'excluded' => [], 'unexcluded' => [], 'articles_checked' => 0, 'articles_changed' => 0, 'examples' => [], 'already_out_of_date' => 0, 'out_of_date_examples' => [], 'suggestions_changed' => 0];
        }

        // Point de départ : les articles récents reclassés avec le dictionnaire actuel. Un article
        // classé autrement en base l'a été avec un dictionnaire plus ancien : c'est signalé à part,
        // pour ne pas l'attribuer au changement demandé.
        $ids = $this->candidates([...$add, ...$remove, ...$exclude, ...$unexclude]);
        $stored = $this->themesOf($ids);
        $baseline = $this->reclassify($ids);

        foreach ($add as $word) {
            ThemeWord::create(['theme' => $theme, 'word' => $word]);
        }
        ThemeWord::where('theme', $theme)->whereIn('word', $remove)->delete();
        foreach ($exclude as $word) {
            ThemeWordExclusion::create(['theme' => $theme, 'word' => $word]);
        }
        ThemeWordExclusion::where('theme', $theme)->whereIn('word', $unexclude)->delete();
        $after = ThemeWord::where('theme', $theme)->orderBy('id')->pluck('word')->all();
        $afterExclusions = ThemeWordExclusion::where('theme', $theme)->orderBy('id')->pluck('word')->all();
        $this->journal->record('dictionary.words', 'theme', null, $theme,
            ['words' => $current, 'exclusions' => $currentExclusions],
            ['words' => $after, 'exclusions' => $afterExclusions]);

        $after = $this->reclassify($ids);
        $suggestions = app(ArticleClassifier::class)->refreshSuggestions();
        $changed = $this->differences($ids, $baseline, $after);
        $stale = $this->differences($ids, $stored, $baseline);

        return [
            'theme' => $theme,
            'added' => $add,
            'removed' => $remove,
            'excluded' => $exclude,
            'unexcluded' => $unexclude,
            'articles_checked' => count($ids),
            'articles_changed' => count($changed),
            'examples' => $this->examples($changed, $baseline, $after),
            'already_out_of_date' => count($stale),
            'out_of_date_examples' => $this->examples($stale, $stored, $baseline),
            'suggestions_changed' => $suggestions,
        ];
    }

    /**
     * Articles récents dont le texte lu au classement (titre, extrait, adresse) contient un des mots
     * changés : les seuls dont les thèmes peuvent bouger. Reclasser tous les articles du mois, deux
     * fois, dépassait le temps d'une requête en production.
     *
     * @param  list<string>  $words  racines et mots exclus, normalisés
     * @return list<int>
     */
    private function candidates(array $words): array
    {
        $ids = [];
        Article::where('first_seen_at', '>=', now()->subDays(self::RECLASSIFY_DAYS))
            ->select(['id', 'title', 'excerpt', 'url'])
            ->chunkById(1000, function ($articles) use ($words, &$ids): void {
                foreach ($articles as $article) {
                    $text = ' '.$this->normalizer->normalize("{$article->title} {$article->excerpt} {$article->url}").' ';
                    foreach ($words as $word) {
                        if (str_contains($text, $word)) {
                            $ids[] = (int) $article->id;
                            break;
                        }
                    }
                }
            });

        return $ids;
    }

    /**
     * Reclasse ces articles avec le dictionnaire tel qu'il est en base, et rend leurs thèmes.
     *
     * @param  list<int>  $ids
     * @return array<int, list<string>>
     */
    private function reclassify(array $ids): array
    {
        app()->forgetInstance(Dictionary::class);
        app()->forgetInstance(DictionaryMatcher::class);
        $classifier = app(ArticleClassifier::class);
        Article::whereIn('id', $ids)->chunkById(500, fn ($articles) => $classifier->classify($articles));

        return $this->themesOf($ids);
    }

    /**
     * @param  list<int>  $ids
     * @param  array<int, list<string>>  $a
     * @param  array<int, list<string>>  $b
     * @return list<int>
     */
    private function differences(array $ids, array $a, array $b): array
    {
        return array_values(array_filter($ids, fn (int $id): bool => ($a[$id] ?? []) !== ($b[$id] ?? [])));
    }

    /**
     * @param  list<int>  $ids
     * @param  array<int, list<string>>  $before
     * @param  array<int, list<string>>  $after
     * @return list<array{title: string, before: list<string>, after: list<string>}>
     */
    private function examples(array $ids, array $before, array $after): array
    {
        $ids = array_slice($ids, 0, self::MAX_EXAMPLES);
        $titles = Article::whereIn('id', $ids)->pluck('title', 'id');

        return array_map(fn (int $id): array => ['title' => mb_substr((string) ($titles[$id] ?? ''), 0, 200), 'before' => $before[$id] ?? [], 'after' => $after[$id] ?? []], $ids);
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, list<string>>
     */
    private function themesOf(array $ids): array
    {
        $themes = [];
        foreach (array_chunk($ids, 900) as $chunk) {
            foreach (DB::table('article_themes')->whereIn('article_id', $chunk)->orderBy('theme')->get(['article_id', 'theme']) as $row) {
                $themes[(int) $row->article_id][] = (string) $row->theme;
            }
        }

        return array_map(fn (array $t): array => array_values(array_unique($t)), $themes);
    }

    private function word(string $word): string
    {
        $normalized = $this->normalizer->normalize($word);
        if (preg_match('/^[a-z0-9]+( [a-z0-9]+){0,3}$/', $normalized) !== 1 || mb_strlen($normalized) < 2 || mb_strlen($normalized) > 40) {
            throw ValidationException::withMessages(['add' => "Racine refusée : « {$word} ». Lettres et chiffres, de 2 à 40 caractères, quatre mots au plus."]);
        }

        return $normalized;
    }

    /**
     * Un mot exclu est un seul mot, qu'une racine du thème reconnaîtrait : sinon l'exclure ne
     * changerait rien. Exclure une racine elle-même, c'est la retirer.
     *
     * @param  list<string>  $roots  racines du thème après le changement
     */
    private function exclusion(string $word, array $roots): string
    {
        $normalized = $this->normalizer->normalize($word);
        if (preg_match('/^[a-z0-9]+$/', $normalized) !== 1 || mb_strlen($normalized) < 2 || mb_strlen($normalized) > 40) {
            throw ValidationException::withMessages(['exclude' => "Mot exclu refusé : « {$word} ». Un seul mot, lettres et chiffres, de 2 à 40 caractères."]);
        }
        if (in_array($normalized, $roots, true)) {
            throw ValidationException::withMessages(['exclude' => "« {$normalized} » est une racine du thème : retirez-la plutôt que de l’exclure."]);
        }
        foreach ($roots as $root) {
            foreach (explode(' ', $root) as $part) {
                if (strlen($part) <= DictionaryMatcher::SHORT_ROOT_MAX ? $normalized === $part : str_starts_with($normalized, $part)) {
                    return $normalized;
                }
            }
        }

        throw ValidationException::withMessages(['exclude' => "Aucune racine du thème ne reconnaît « {$normalized} » : l’exclure ne changerait rien."]);
    }

    /** @param  list<string>  $add */
    private function warnIfUsedElsewhere(Dictionary $dictionary, string $theme, array $add): void
    {
        foreach ($dictionary->themeWords() as $other => $words) {
            $shared = array_intersect($add, $words);
            if ($other !== $theme && $shared !== []) {
                throw ValidationException::withMessages(['add' => 'Racine déjà dans le thème « '.$other.' » : '.implode(', ', $shared).'. Retirez-la de ce thème d’abord.']);
            }
        }
    }
}
