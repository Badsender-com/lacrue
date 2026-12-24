<?php

declare(strict_types=1);

namespace App\Domain\Selection;

use App\Enums\Paywalled;
use DateTimeImmutable;

/**
 * Compose une édition pour un lecteur (concept, « Composer un envoi »), sans base de données :
 *
 * 1. filtres du lecteur : thèmes ou régions, pays, formats, enquêtes, payants, médias écartés ;
 * 2. rubriques : une par thème choisi (dans l'ordre du lecteur ; « tous » : par nombre d'articles),
 *    puis une par zone locale choisie, région française ou zone d'un autre pays (ADR 048) ; chaque article va dans la première rubrique où il a sa place ;
 * 3. volume réparti entre rubriques au prorata des articles disponibles, une place au moins chacune ;
 * 4. règle de diversité dans chaque rubrique (DiversityPicker) ;
 * 5. article de tête : le premier qui a une image, placé en tête de sa rubrique ;
 * 6. « Découvrir un média » et mot de La Crue ; édition vide si rien.
 */
final class EditionComposer
{
    public function __construct(private readonly DiversityPicker $picker = new DiversityPicker) {}

    /**
     * @param  list<ArticleCard>  $articles  articles de la période
     * @param  string  $editionKey  « AAAA-MM-JJ HH:MM », heure de Paris : sert de graine aux tirages
     * @param  list<string>  $allThemes  thèmes du dictionnaire, dans son ordre (pour « tous les thèmes »)
     * @param  array<string, array<int, string>>  $exposures  clé de rubrique => (média => dernière date d'exposition)
     * @param  list<DiscoverOption>  $discoverable
     * @param  array<string, list<int>>  $shown  clé de rubrique => articles déjà parus dans la rubrique (ADR 008)
     * @param  ?DateTimeImmutable  $at  moment de l'édition, pour pondérer le tirage par la fraîcheur
     */
    public function compose(
        ReaderSettings $settings,
        array $articles,
        string $editionKey,
        array $allThemes,
        array $exposures = [],
        array $discoverable = [],
        ?string $projectMessage = null,
        array $shown = [],
        ?DateTimeImmutable $at = null,
    ): ComposedEdition {
        $eligible = array_values(array_filter($articles, fn (ArticleCard $a): bool => $this->passesFilters($a, $settings)));
        $sections = $this->sections($settings, $eligible, $allThemes);
        $placed = $this->place($eligible, $sections, $settings);
        $limits = $this->allocate($placed, $settings->maxItems, $settings->priorityMediaIds, $this->picker->priorityLetterCap($settings->maxItems));

        $composed = [];
        $letterCap = $this->picker->priorityLetterCap($settings->maxItems);
        $priorityLeft = $letterCap === null ? [] : array_fill_keys($settings->priorityMediaIds, $letterCap);
        $priorityUsed = [];
        foreach ($sections as $index => [$kind, $slug]) {
            $limit = $limits[$index] ?? 0;
            if ($limit === 0) {
                continue;
            }
            $section = new Section($kind, $slug, []);
            $cards = [];
            foreach ($placed[$index] as $card) {
                $cards[$card->id] = $card;
            }
            // Rubrique locale avec des départements choisis (ADR 038) : les articles qui les citent et
            // ceux des médias dont les zones les touchent passent d'abord, le reste de la région
            // complète. Toujours un article par média.
            $near = $kind === Section::REGION ? ($settings->subdivisions[$slug] ?? []) : [];
            $groups = $near === []
                ? [$placed[$index]]
                : [
                    array_values(array_filter($placed[$index], static fn (ArticleCard $c): bool => $c->concerns($near))),
                    array_values(array_filter($placed[$index], static fn (ArticleCard $c): bool => ! $c->concerns($near))),
                ];
            $picked = [];
            foreach ($groups as $group) {
                $room = $limit - count($picked);
                $taken = array_flip(array_map(static fn (Candidate $c): int => $c->mediaId, $picked));
                $group = array_values(array_filter($group, static fn (ArticleCard $c): bool => ! isset($taken[$c->mediaId])));
                if ($room <= 0 || $group === []) {
                    continue;
                }
                $chosen = $this->picker->pick(
                    array_map(static fn (ArticleCard $c): Candidate => $c->candidate(), $group),
                    $room,
                    $section->key(),
                    $editionKey,
                    $settings->priorityMediaIds,
                    $exposures[$section->key()] ?? [],
                    $shown[$section->key()] ?? [],
                    $at,
                    $priorityLeft,
                    $priorityUsed,
                );
                foreach ($chosen as $candidate) {
                    if (in_array($candidate->mediaId, $settings->priorityMediaIds, true)) {
                        $priorityUsed[$candidate->mediaId] = ($priorityUsed[$candidate->mediaId] ?? 0) + 1;
                    }
                    if (isset($priorityLeft[$candidate->mediaId])) {
                        $priorityLeft[$candidate->mediaId] = max(0, $priorityLeft[$candidate->mediaId] - 1);
                    }
                }
                array_push($picked, ...$chosen);
            }
            $composed[] = new Section($kind, $slug, array_map(static fn (Candidate $c): ArticleCard => $cards[$c->articleId], $picked));
        }

        [$composed, $lead] = $this->lead($composed);
        $edition = new ComposedEdition($composed, $lead, null, null);

        if ($edition->isEmpty()) {
            return $edition;
        }

        return new ComposedEdition(
            $composed,
            $lead,
            $this->discover($settings, $edition, $discoverable, $editionKey),
            $projectMessage,
        );
    }

    /**
     * Un média local, de France ou d'ailleurs (ADR 048), n'entre que si le lecteur a choisi sa zone (région,
     * département, province, canton…), a demandé les médias locaux d'ailleurs, ou le suit en priorité
     * (préférence déclarée, jamais déduite).
     */
    private function localMediaAllowed(ArticleCard $article, ReaderSettings $settings): bool
    {
        return ! $article->isLocal()
            || $settings->otherLocalMedia
            || in_array($article->mediaRegion, $settings->regions, true)
            || $article->concerns($settings->allSubdivisions())
            || in_array($article->mediaId, $settings->priorityMediaIds, true);
    }

    private function passesFilters(ArticleCard $article, ReaderSettings $settings): bool
    {
        return ! in_array($article->mediaId, $settings->excludedMediaIds, true)
            && $this->localMediaAllowed($article, $settings)
            && ($settings->countries === []
                || in_array($article->mediaCountry, $settings->countries, true)
                || in_array($article->mediaCountry, ReaderSettings::ALWAYS_COUNTRIES, true)
                // Le média local d'une zone choisie passe, quel que soit le choix des pays (ADR 048).
                || $article->mediaCovers($settings->regions, $settings->allSubdivisions()))
            && ($settings->formats === [] || in_array($article->format, $settings->formats, true))
            && (! $settings->investigationsOnly || $article->isInvestigation)
            // Sans payant : seulement ce qu'on sait libre. Un article d'un média mixte dont le flux ne dit
            // rien reste « inconnu » et n'est pas envoyé (règle prudente, ADR 042).
            && (! $settings->excludePaywalled || $article->paywalled === Paywalled::No);
    }

    /**
     * @param  list<ArticleCard>  $eligible
     * @param  list<string>  $allThemes
     * @return list<array{0: string, 1: string}> [type, slug] dans l'ordre d'affichage
     */
    private function sections(ReaderSettings $settings, array $eligible, array $allThemes): array
    {
        $themes = $settings->themes;
        if ($themes === []) {
            // Tous les thèmes : les plus fournis d'abord, ordre du dictionnaire à égalité.
            $counts = array_fill_keys($allThemes, 0);
            foreach ($eligible as $article) {
                foreach ($article->themes as $theme) {
                    if (isset($counts[$theme])) {
                        $counts[$theme]++;
                    }
                }
            }
            $order = array_flip($allThemes);
            $themes = $allThemes;
            usort($themes, static fn (string $a, string $b): int => [$counts[$b], $order[$a]] <=> [$counts[$a], $order[$b]]);
        }

        return [
            ...array_map(static fn (string $t): array => [Section::THEME, $t], $themes),
            ...array_map(static fn (string $r): array => [Section::REGION, $r], $settings->regions),
        ];
    }

    /**
     * Chaque article dans la première rubrique où il a sa place, et une seule.
     *
     * @param  list<ArticleCard>  $eligible
     * @param  list<array{0: string, 1: string}>  $sections
     * @return array<int, list<ArticleCard>> index de rubrique => articles
     */
    private function place(array $eligible, array $sections, ReaderSettings $settings): array
    {
        $placed = array_fill(0, count($sections), []);
        foreach ($eligible as $article) {
            foreach ($sections as $index => [$kind, $slug]) {
                // Rubrique locale : un article qui cite la région, ou d'un média local dont les zones
                // touchent les départements choisis dans cette région (même si le média est rangé ailleurs).
                $fits = $kind === Section::THEME
                    ? in_array($slug, $article->themes, true)
                    : in_array($slug, $article->regions, true) || $article->concerns($settings->subdivisions[$slug] ?? []);
                if ($fits) {
                    $placed[$index][] = $article;

                    break;
                }
            }
        }

        return $placed;
    }

    /**
     * Places par rubrique : une au moins pour chaque rubrique non vide (dans l'ordre, tant qu'il en reste),
     * le reste au prorata de ce que la rubrique peut fournir (un article par média, plus les articles
     * des médias prioritaires), par la méthode du plus fort reste.
     *
     * @param  array<int, list<ArticleCard>>  $placed
     * @param  list<int>  $priorityMediaIds
     * @param  int|null  $letterCap  articles d'un média prioritaire au plus dans la lettre
     * @return array<int, int> index de rubrique => places
     */
    private function allocate(array $placed, int $maxItems, array $priorityMediaIds, ?int $letterCap = null): array
    {
        $capacity = [];
        // Ce qu'un média prioritaire peut encore placer, rubrique après rubrique (plafond par lettre) ;
        // une fois plafonné, il compte comme un média ordinaire (un article).
        $left = $letterCap === null ? [] : array_fill_keys($priorityMediaIds, $letterCap);
        foreach ($placed as $index => $articles) {
            $media = [];
            $priorityArticles = [];
            foreach ($articles as $article) {
                if (in_array($article->mediaId, $priorityMediaIds, true)) {
                    $priorityArticles[$article->mediaId] = ($priorityArticles[$article->mediaId] ?? 0) + 1;
                } else {
                    $media[$article->mediaId] = true;
                }
            }
            $cap = $this->picker->priorityCap();
            $priorityCapacity = 0;
            foreach ($priorityArticles as $mediaId => $n) {
                $take = min($n, $cap, $left[$mediaId] ?? PHP_INT_MAX);
                if ($take > 0) {
                    $priorityCapacity += $take;
                    if (isset($left[$mediaId])) {
                        $left[$mediaId] -= $take;
                    }
                } else {
                    $priorityCapacity++; // plafonné : un article, comme les autres médias
                }
            }
            if ($articles !== []) {
                $capacity[$index] = count($media) + $priorityCapacity;
            }
        }

        $limits = [];
        $remaining = max(0, $maxItems);
        foreach (array_keys($capacity) as $index) {
            if ($remaining === 0) {
                break;
            }
            $limits[$index] = 1;
            $remaining--;
        }

        while ($remaining > 0) {
            $room = [];
            foreach ($limits as $index => $limit) {
                if ($capacity[$index] > $limit) {
                    $room[$index] = $capacity[$index] - $limit;
                }
            }
            if ($room === []) {
                break;
            }

            $total = array_sum($room);
            $shares = [];
            $given = 0;
            foreach ($room as $index => $free) {
                $exact = $remaining * $free / $total;
                $whole = min($free, (int) floor($exact));
                $limits[$index] += $whole;
                $given += $whole;
                $shares[$index] = $exact - floor($exact);
            }
            if ($given === 0) {
                // Plus fort reste : une place de plus pour les rubriques les plus proches de la suivante.
                arsort($shares);
                foreach (array_keys($shares) as $index) {
                    if ($given === $remaining) {
                        break;
                    }
                    if ($capacity[$index] > $limits[$index]) {
                        $limits[$index]++;
                        $given++;
                    }
                }
            }
            $remaining -= $given;
            if ($given === 0) {
                break;
            }
        }

        return $limits;
    }

    /**
     * @param  list<Section>  $sections
     * @return array{0: list<Section>, 1: ?ArticleCard}
     */
    private function lead(array $sections): array
    {
        foreach ($sections as $s => $section) {
            foreach ($section->items as $i => $item) {
                if ($item->hasImage) {
                    $items = $section->items;
                    array_splice($items, $i, 1);
                    $sections[$s] = new Section($section->kind, $section->slug, [$item, ...$items]);

                    return [$sections, $item];
                }
            }
        }

        return [$sections, null];
    }

    /**
     * Un média des thèmes du lecteur, avec une infolettre, qu'il ne suit pas en priorité, n'a pas
     * écarté et qui n'est pas déjà dans l'édition ; choisi par tirage selon l'édition (rotation).
     *
     * @param  list<DiscoverOption>  $options
     */
    private function discover(ReaderSettings $settings, ComposedEdition $edition, array $options, string $editionKey): ?int
    {
        $present = [];
        foreach ($edition->sections as $section) {
            foreach ($section->items as $item) {
                $present[$item->mediaId] = true;
            }
        }

        $eligible = array_values(array_filter($options, fn (DiscoverOption $o): bool => ! isset($present[$o->mediaId])
            && ! in_array($o->mediaId, $settings->priorityMediaIds, true)
            && ! in_array($o->mediaId, $settings->excludedMediaIds, true)
            && (($o->region === null && $o->zones === [])
                || $settings->otherLocalMedia
                || ($o->region !== null && in_array($o->region, $settings->regions, true))
                || array_intersect($o->zones, $settings->allSubdivisions()) !== [])
            && ($settings->themes === [] || array_intersect($o->themes, $settings->themes) !== [])));

        if ($eligible === []) {
            return null;
        }

        usort($eligible, fn (DiscoverOption $a, DiscoverOption $b): int => $this->picker->seed($editionKey, 'decouvrir', $a->mediaId) <=> $this->picker->seed($editionKey, 'decouvrir', $b->mediaId));

        return $eligible[0]->mediaId;
    }
}
