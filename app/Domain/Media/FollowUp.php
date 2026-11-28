<?php

declare(strict_types=1);

namespace App\Domain\Media;

use App\Domain\Feeds\Diagnostic\DiagnosticStatus;
use App\Domain\Feeds\Diagnostic\MediaDiagnostic;
use App\Enums\FollowStatus;
use App\Models\Media;
use Carbon\CarbonImmutable;

/**
 * Met à jour le statut de suivi des médias d'après le diagnostic de leur flux :
 * un média qu'on peut reprendre est « repris », sinon « à suivre », avec la raison.
 * Un média écarté par l'équipe le reste. Un flux qui redevient lisible repasse « repris ».
 */
final class FollowUp
{
    public function __construct(
        private readonly MediaDiagnostic $diagnostic,
    ) {}

    /** @return array<string, int> nombre de médias par statut */
    public function refresh(): array
    {
        $now = CarbonImmutable::now();
        $counts = [];

        foreach (Media::query()->with('feeds')->get() as $media) {
            $this->refreshOne($media, $now);
            $key = $media->follow_status->value ?? 'unknown';
            $counts[$key] = ($counts[$key] ?? 0) + 1;
        }

        return $counts;
    }

    /** Statut d'un seul média, d'après le diagnostic de ses flux (un média écarté le reste). */
    public function refreshOne(Media $media, ?CarbonImmutable $now = null): void
    {
        if ($media->follow_status === FollowStatus::Excluded) {
            return;
        }
        $media->loadMissing('feeds');
        $result = $this->diagnostic->diagnose($media, $now ?? CarbonImmutable::now());
        $status = $result->status === DiagnosticStatus::NotIncluded ? FollowStatus::ToFollow : FollowStatus::Included;
        $reason = $status === FollowStatus::ToFollow && $result->mainReason !== null
            ? $result->mainReason->key.'.'.$result->mainReason->outcome
            : null;

        $media->follow_status = $status;
        $media->follow_reason = $reason;
        if ($media->isDirty(['follow_status', 'follow_reason'])) {
            $media->follow_updated_at = now();
            $media->save();
        }
    }
}
