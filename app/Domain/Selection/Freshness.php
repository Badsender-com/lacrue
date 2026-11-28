<?php

declare(strict_types=1);

namespace App\Domain\Selection;

use App\Enums\Frequency;
use DateTimeImmutable;
use DateTimeInterface;

/**
 * Règle de fraîcheur des articles (ADR 008), sans base de données.
 *
 * - Date effective d'un article : sa date de publication, sauf si elle est absente ou postérieure
 *   à sa première collecte (date dans le futur) ; alors sa date de collecte.
 * - Fenêtre de fraîcheur : un article reste candidat tant que sa date effective est dans la
 *   fenêtre du rythme du lecteur (3 jours au quotidien, 10 à l'hebdomadaire, par défaut).
 * - Poids : dans un média, les articles récents ont plus de chances d'être tirés, sans que les
 *   plus anciens de la fenêtre perdent toute chance (demi-vie de 24 heures par défaut).
 */
final class Freshness
{
    /** Tolérance entre la date déclarée et la première collecte (fuseaux mal réglés). */
    private const CLOCK_SKEW_SECONDS = 3600;

    /** Au-delà, une même date de publication partagée par plusieurs articles trahit un import en lot. */
    public const GROUPED_DATES = 3;

    /**
     * @param  array<string, int>  $windowDays  rythme (valeur de Frequency) => jours
     */
    public function __construct(
        private readonly array $windowDays = ['daily' => 3, 'twice_daily' => 3, 'weekly' => 10],
        private readonly float $halfLifeHours = 24.0,
    ) {}

    public function windowDays(Frequency $frequency): int
    {
        return max(1, (int) ($this->windowDays[$frequency->value] ?? 3));
    }

    public function windowStart(Frequency $frequency, DateTimeImmutable $at): DateTimeImmutable
    {
        return $at->modify('-'.$this->windowDays($frequency).' days');
    }

    public function effectiveDate(?DateTimeInterface $publishedAt, DateTimeInterface $firstSeenAt): DateTimeImmutable
    {
        $seen = DateTimeImmutable::createFromInterface($firstSeenAt);
        if ($publishedAt === null || $publishedAt->getTimestamp() > $seen->getTimestamp() + self::CLOCK_SKEW_SECONDS) {
            return $seen;
        }

        return DateTimeImmutable::createFromInterface($publishedAt);
    }

    /**
     * Date de collecte d'un article lu à la première lecture d'un flux : sa date de publication si elle
     * est plausible (présente, passée, pas partagée par un lot), pour que les archives d'un flux qu'on
     * découvre n'entrent pas dans les envois du jour.
     *
     * @param  array<int, int>  $dateCounts  horodatage => nombre d'articles du flux qui le portent
     */
    public function firstReadSeenAt(?DateTimeInterface $publishedAt, DateTimeImmutable $now, array $dateCounts): DateTimeImmutable
    {
        if ($publishedAt === null || $publishedAt->getTimestamp() > $now->getTimestamp()) {
            return $now;
        }
        if (($dateCounts[$publishedAt->getTimestamp()] ?? 0) >= self::GROUPED_DATES) {
            return $now;
        }

        return DateTimeImmutable::createFromInterface($publishedAt);
    }

    /** Poids de tirage d'un article selon son âge : 1 à l'instant, 0,5 après une demi-vie, jamais 0. */
    public function weight(DateTimeInterface $date, DateTimeInterface $at): float
    {
        $hours = max(0, $at->getTimestamp() - $date->getTimestamp()) / 3600;

        return 0.5 ** ($hours / max($this->halfLifeHours, 1.0));
    }
}
