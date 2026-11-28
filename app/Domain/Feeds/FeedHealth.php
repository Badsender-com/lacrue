<?php

declare(strict_types=1);

namespace App\Domain\Feeds;

use DateTimeInterface;

/** État d'un flux pour la page d'administration, du plus urgent au plus calme. */
enum FeedHealth: string
{
    case Failing = 'failing';       // erreurs consécutives au-delà du seuil
    case Erroring = 'erroring';     // au moins une erreur à la dernière lecture
    case Silent = 'silent';         // lu sans erreur, mais rien de neuf depuis des mois
    case NeverFetched = 'never';    // pas encore lu
    case Ok = 'ok';
    case Inactive = 'inactive';     // désactivé (cassé à l'audit, ou à la main)

    public static function evaluate(
        bool $isActive,
        int $consecutiveErrors,
        ?DateTimeInterface $lastFetchedAt,
        ?DateTimeInterface $lastPublishedAt,
        DateTimeInterface $now,
        int $errorThreshold = 3,
        int $silentAfterDays = 183,
    ): self {
        if (! $isActive) {
            return self::Inactive;
        }
        if ($consecutiveErrors >= max($errorThreshold, 1)) {
            return self::Failing;
        }
        if ($consecutiveErrors > 0) {
            return self::Erroring;
        }
        if ($lastFetchedAt === null) {
            return self::NeverFetched;
        }

        $silentSince = $now->getTimestamp() - $silentAfterDays * 86400;
        if ($lastPublishedAt === null || $lastPublishedAt->getTimestamp() < $silentSince) {
            return self::Silent;
        }

        return self::Ok;
    }

    /** Ordre d'affichage : les flux à regarder d'abord. */
    public function rank(): int
    {
        return match ($this) {
            self::Failing => 0,
            self::Erroring => 1,
            self::Silent => 2,
            self::NeverFetched => 3,
            self::Ok => 4,
            self::Inactive => 5,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Failing => 'En panne',
            self::Erroring => 'En erreur',
            self::Silent => 'Muet',
            self::NeverFetched => 'Jamais lu',
            self::Ok => 'Normal',
            self::Inactive => 'Inactif',
        };
    }

    public function needsAttention(): bool
    {
        return $this->rank() <= self::Silent->rank();
    }
}
