<?php

declare(strict_types=1);

namespace App\Domain\Feeds\Diagnostic;

use App\Models\Feed;
use App\Models\Media;
use Carbon\CarbonImmutable;

/**
 * Diagnostic d'un média qui a un ou plusieurs flux : chaque flux est diagnostiqué à part, et le
 * média prend le diagnostic de son meilleur flux actif (un média est repris dès qu'un de ses flux
 * marche). Sans flux actif, on regarde ses flux désactivés ; sans flux du tout, il n'en a pas.
 * Les flux sont pris dans l'ordre d'ajout, pour qu'à qualité égale le choix ne varie pas.
 */
final class MediaDiagnostic
{
    public function __construct(
        private readonly FeedDiagnostic $diagnostic,
        private readonly DiagnosticInputFactory $inputs,
        private readonly QualityScore $quality,
    ) {}

    /** Diagnostic du média : celui de son meilleur flux. */
    public function diagnose(Media $media, ?CarbonImmutable $now = null): Diagnostic
    {
        return $this->best($this->perFeed($media, $now), $media, $now)['diagnostic'];
    }

    /**
     * Chaque flux du média avec son diagnostic, actifs d'abord, dans l'ordre d'ajout.
     *
     * @return list<array{feed: Feed, diagnostic: Diagnostic}>
     */
    public function perFeed(Media $media, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $feeds = ($media->relationLoaded('feeds') ? $media->feeds : $media->feeds()->get())
            ->sortBy([['is_active', 'desc'], ['id', 'asc']])
            ->values();

        $results = [];
        foreach ($feeds as $feed) {
            $results[] = ['feed' => $feed, 'diagnostic' => $this->diagnostic->diagnose($this->inputs->forFeed($media, $feed, $now))];
        }

        return $results;
    }

    /**
     * Le flux qui représente le média : le mieux noté parmi les actifs (statut, puis score),
     * ou parmi les désactivés s'il n'a aucun flux actif.
     *
     * @param  list<array{feed: Feed, diagnostic: Diagnostic}>  $perFeed
     * @return array{feed: ?Feed, diagnostic: Diagnostic}
     */
    public function best(array $perFeed, Media $media, ?CarbonImmutable $now = null): array
    {
        if ($perFeed === []) {
            return ['feed' => null, 'diagnostic' => $this->diagnostic->diagnose($this->inputs->forFeed($media, null, $now))];
        }

        $active = array_values(array_filter($perFeed, static fn (array $r): bool => (bool) $r['feed']->is_active));
        $pool = $active === [] ? $perFeed : $active;

        $best = $pool[0];
        foreach (array_slice($pool, 1) as $candidate) {
            if ($this->rank($candidate['diagnostic']) > $this->rank($best['diagnostic'])) {
                $best = $candidate;
            }
        }

        return $best;
    }

    /** @return array{int, int} statut d'abord (repris > à améliorer > pas repris), puis score */
    private function rank(Diagnostic $diagnostic): array
    {
        $status = match ($diagnostic->status) {
            DiagnosticStatus::Included => 2,
            DiagnosticStatus::IncludedWithIssues => 1,
            DiagnosticStatus::NotIncluded => 0,
        };

        return [$status, $this->quality->score($diagnostic)];
    }
}
