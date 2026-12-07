<?php

declare(strict_types=1);

namespace App\Domain\Feeds\Diagnostic;

use App\Domain\Feeds\FeedPlatform;
use App\Enums\FeedRole;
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
        // Un flux d'écoute ne fournit pas d'articles aux lettres : le diagnostic ne le juge pas (ADR 033).
        $feeds = ($media->relationLoaded('feeds') ? $media->feeds : $media->feeds()->get())
            ->reject(static fn (Feed $f): bool => $f->role === FeedRole::Listen)
            ->sortBy([['is_active', 'desc'], ['id', 'asc']])
            ->values();

        $results = [];
        foreach ($feeds as $feed) {
            $results[] = ['feed' => $feed, 'diagnostic' => $this->diagnostic->diagnose($this->inputs->forFeed($media, $feed, $now))];
        }

        return $results;
    }

    /**
     * Le flux qui représente le média : le mieux noté parmi les actifs, ou parmi les désactivés
     * s'il n'a aucun flux actif. Un flux repris passe avant un flux qui ne l'est pas ; puis un flux
     * du média passe avant un flux de plateforme audio ou vidéo (YouTube, SoundCloud…), toujours
     * bien noté puisque le diagnostic ne lui reproche pas ce que le média ne peut pas changer :
     * la note du média est celle du flux qu'il peut améliorer.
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
            if ($this->rank($candidate) > $this->rank($best)) {
                $best = $candidate;
            }
        }

        return $best;
    }

    /**
     * Repris ou non, puis flux du média avant flux de plateforme, puis statut (repris > à
     * améliorer), puis score.
     *
     * @param  array{feed: Feed, diagnostic: Diagnostic}  $row
     * @return array{int, int, int, int}
     */
    private function rank(array $row): array
    {
        $diagnostic = $row['diagnostic'];
        $status = match ($diagnostic->status) {
            DiagnosticStatus::Included => 2,
            DiagnosticStatus::IncludedWithIssues => 1,
            DiagnosticStatus::NotIncluded => 0,
        };

        $own = FeedPlatform::format($row['feed']->url) === null ? 1 : 0;

        return [$status > 0 ? 1 : 0, $own, $status, $this->quality->score($diagnostic)];
    }
}
