<?php

declare(strict_types=1);

namespace App\Domain\Selection;

use DateTimeImmutable;

/**
 * Règle de diversité d'une rubrique (concept, « La règle de diversité » ; ADR 008 pour la fraîcheur) :
 *
 * 1. les médias suivis en priorité par le lecteur d'abord, à tour de rôle, jusqu'à 2 articles chacun par
 *    rubrique et environ 15 % de la lettre (ensuite, ils redeviennent des médias comme les autres), dans
 *    la limite de la rubrique moins une part réservée au tirage au sort (un tiers des places par défaut,
 *    au moins une dès que la rubrique en a deux), tant que d'autres médias ont des articles : un lecteur
 *    qui met beaucoup de médias en priorité découvre toujours d'autres médias ;
 * 2. puis les autres médias, un article chacun : ceux qui ont encore un article jamais paru dans la rubrique
 *    d'abord, puis ceux qui ont été absents le plus longtemps ; à égalité, l'ordre est tiré au sort ;
 * 3. l'article d'un média est tiré au sort parmi ses articles jamais parus (sinon parmi tous), avec un poids
 *    qui favorise les plus récents sans exclure les autres ;
 * 4. les places que le tirage n'a pas pu remplir reviennent aux médias prioritaires ;
 * 5. tri final du plus récent au plus ancien.
 *
 * Les tirages utilisent une graine « date d'édition + rubrique + média », jamais le lecteur :
 * deux lecteurs aux mêmes réglages reçoivent la même sélection. Aucune base de données ici.
 */
final class DiversityPicker
{
    /**
     * @param  int  $randomSharePercent  part des places d'une rubrique réservée aux médias tirés au sort
     * @param  int  $priorityMaxPerSection  articles d'un média prioritaire au plus par rubrique (au moins 1)
     * @param  int  $priorityLetterSharePercent  part de la lettre qu'un média prioritaire peut occuper (0 : sans plafond)
     */
    public function __construct(
        private readonly Freshness $freshness = new Freshness,
        private readonly int $randomSharePercent = 33,
        private readonly int $priorityMaxPerSection = 2,
        private readonly int $priorityLetterSharePercent = 0,
    ) {}

    /**
     * Articles d'un média prioritaire au plus dans toute une lettre de $maxItems articles (environ
     * 15 % par défaut, arrondi au plus proche : 2 pour 10, 3 pour 20, 5 pour 30) ; null : sans plafond.
     */
    public function priorityLetterCap(int $maxItems): ?int
    {
        if ($this->priorityLetterSharePercent() === 0) {
            return null;
        }

        return max(1, intdiv($maxItems * $this->priorityLetterSharePercent() + 50, 100));
    }

    /** Articles d'un média prioritaire au plus par rubrique (au moins 1). */
    public function priorityCap(): int
    {
        return max(1, $this->priorityMaxPerSection);
    }

    /** Part de la lettre qu'un média prioritaire peut occuper, bornée à 0..100 (0 : sans plafond). */
    public function priorityLetterSharePercent(): int
    {
        return max(0, min(100, $this->priorityLetterSharePercent));
    }

    /** Places réservées au tirage au sort dans une rubrique de $limit places. */
    public function reservedForDraw(int $limit): int
    {
        return $limit < 2 || $this->randomSharePercent <= 0 ? 0 : max(1, intdiv($limit * max(0, min(100, $this->randomSharePercent)) + 50, 100)); // arrondi au plus proche
    }

    /**
     * @param  list<Candidate>  $candidates
     * @param  list<int>  $priorityMediaIds  médias suivis en priorité par le lecteur, dans son ordre
     * @param  array<int, string>  $lastExposure  média => dernière date d'édition (AAAA-MM-JJ) où il est apparu dans cette rubrique, avant celle-ci
     * @param  list<int>  $shownArticleIds  articles déjà parus dans cette rubrique lors d'éditions précédentes
     * @param  ?DateTimeImmutable  $at  moment de l'édition : sans lui, le tirage n'est pas pondéré par l'âge
     * @param  array<int, int>  $priorityLeft  média prioritaire => articles qu'il peut encore placer dans la lettre
     * @param  array<int, int>  $priorityUsed  média prioritaire => articles déjà placés dans les rubriques précédentes
     * @return list<Candidate> les articles retenus, du plus récent au plus ancien
     */
    public function pick(
        array $candidates,
        int $limit,
        string $section,
        string $editionDate,
        array $priorityMediaIds = [],
        array $lastExposure = [],
        array $shownArticleIds = [],
        ?DateTimeImmutable $at = null,
        array $priorityLeft = [],
        array $priorityUsed = [],
    ): array {
        if ($limit <= 0 || $candidates === []) {
            return [];
        }

        $shown = array_flip($shownArticleIds);
        $byMedia = [];
        foreach ($candidates as $candidate) {
            $byMedia[$candidate->mediaId][] = $candidate;
        }

        $picked = [];

        // 1. Médias prioritaires : leurs articles jamais parus d'abord, puis les plus récents, dans leurs
        //    plafonds, en laissant au tirage au sort sa part de la rubrique s'il reste d'autres médias.
        //    Un média prioritaire qui a atteint son plafond pour la lettre ($priorityLeft à 0) redevient un
        //    média comme les autres. Tour de rôle : chacun place un article avant qu'un autre en place un deuxième.
        //    Ceux qui n'ont encore rien placé dans la lettre ($priorityUsed) passent devant les autres.
        $priorityIds = array_values(array_filter(
            array_intersect($priorityMediaIds, array_keys($byMedia)),
            static fn (int $id): bool => ($priorityLeft[$id] ?? PHP_INT_MAX) > 0,
        ));
        usort($priorityIds, fn (int $a, int $b): int => [$priorityUsed[$a] ?? 0, $this->seed($editionDate, $section, $a, 'priorite')]
            <=> [$priorityUsed[$b] ?? 0, $this->seed($editionDate, $section, $b, 'priorite')]);
        // La part du hasard est réservée aux médias qui ne sont pas suivis en priorité (même plafonnés).
        $capped = array_values(array_intersect($priorityMediaIds, array_diff(array_keys($byMedia), $priorityIds)));
        $others = count($byMedia) - count($priorityIds) - count($capped);
        $priorityLimit = $limit - min($others, $this->reservedForDraw($limit));
        $queues = [];
        foreach ($priorityIds as $mediaId) {
            $articles = $this->newestFirst($byMedia[$mediaId]);
            usort($articles, static fn (Candidate $a, Candidate $b): int => isset($shown[$a->articleId]) <=> isset($shown[$b->articleId]));
            $max = min($this->priorityCap(), $priorityLeft[$mediaId] ?? PHP_INT_MAX);
            $queues[$mediaId] = array_slice($articles, 0, $max);
            unset($byMedia[$mediaId]);
        }
        $leftover = [];
        for ($round = 0; $queues !== []; $round++) {
            foreach ($queues as $mediaId => $queue) {
                if (! isset($queue[$round])) {
                    unset($queues[$mediaId]);

                    continue;
                }
                if (count($picked) < $priorityLimit) {
                    $picked[] = $queue[$round];
                } else {
                    $leftover[] = $queue[$round];
                }
            }
        }

        // 2. Autres médias : ceux qui ont du neuf d'abord, puis les moins exposés, ordre tiré au sort à égalité.
        $fresh = [];
        foreach ($byMedia as $mediaId => $articles) {
            $fresh[$mediaId] = array_values(array_filter($articles, static fn (Candidate $c): bool => ! isset($shown[$c->articleId])));
        }
        $mediaIds = array_keys($byMedia);
        $isCapped = array_flip($capped);
        usort($mediaIds, function (int $a, int $b) use ($fresh, $lastExposure, $section, $editionDate, $isCapped): int {
            // Un média prioritaire plafonné passe après les autres : il ne prend pas la place du hasard.
            return [isset($isCapped[$a]) ? 1 : 0, $fresh[$a] === [] ? 1 : 0, $lastExposure[$a] ?? '', $this->seed($editionDate, $section, $a)]
                <=> [isset($isCapped[$b]) ? 1 : 0, $fresh[$b] === [] ? 1 : 0, $lastExposure[$b] ?? '', $this->seed($editionDate, $section, $b)];
        });

        // 3. Un article par média, tiré au sort, pondéré par la fraîcheur.
        foreach ($mediaIds as $mediaId) {
            if (count($picked) >= $limit) {
                break;
            }
            $pool = $this->newestFirst($fresh[$mediaId] !== [] ? $fresh[$mediaId] : $byMedia[$mediaId]);
            $picked[] = $this->draw($pool, $this->seed($editionDate, $section, $mediaId, 'article'), $at);
        }

        // 4. Places que le tirage n'a pas pu remplir (trop peu d'autres médias) : aux médias prioritaires.
        foreach ($leftover as $candidate) {
            if (count($picked) >= $limit) {
                break;
            }
            $picked[] = $candidate;
        }

        return $this->newestFirst($picked);
    }

    /**
     * Nombre pseudo-aléatoire reproductible : même date, même rubrique, même média, même résultat.
     */
    public function seed(string $editionDate, string $section, int $mediaId, string $purpose = 'order'): int
    {
        return (int) hexdec(substr(hash('sha256', "{$editionDate}|{$section}|{$mediaId}|{$purpose}"), 0, 12));
    }

    /**
     * Tirage pondéré : chaque article pèse selon son âge (Freshness::weight) ; sans date d'édition,
     * tous pèsent autant.
     *
     * @param  non-empty-list<Candidate>  $pool
     */
    private function draw(array $pool, int $seed, ?DateTimeImmutable $at): Candidate
    {
        $weights = array_map(fn (Candidate $c): float => $at === null ? 1.0 : $this->freshness->weight($c->date(), $at), $pool);
        $target = ($seed / 0x1000000000000) * array_sum($weights); // graine sur 48 bits → [0, 1[
        $cumulated = 0.0;
        foreach ($pool as $i => $candidate) {
            $cumulated += $weights[$i];
            if ($target < $cumulated) {
                return $candidate;
            }
        }

        return $pool[count($pool) - 1];
    }

    /**
     * @param  list<Candidate>  $candidates
     * @return list<Candidate>
     */
    private function newestFirst(array $candidates): array
    {
        usort($candidates, static fn (Candidate $a, Candidate $b): int => [$b->date(), $b->articleId] <=> [$a->date(), $a->articleId]);

        return $candidates;
    }
}
