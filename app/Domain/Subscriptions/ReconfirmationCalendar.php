<?php

declare(strict_types=1);

namespace App\Domain\Subscriptions;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Calendrier de reconfirmation (T36, ADR 018), sans base ni horloge : tout se déduit des dates
 * passées en paramètres.
 *
 * - Bandeau « Vous lisez toujours ? » à partir du N-ième jour après la dernière confirmation
 *   (inscription confirmée, ou dernier clic déclaré qui vaut reconfirmation).
 * - Sans clic, pause le N-ième jour après la première lettre qui a porté le bandeau : le délai ne
 *   court que si la question a vraiment été posée (pas de lettre pendant une pause volontaire,
 *   pas de pause surprise pour un abonné qui n'a jamais vu le bandeau).
 * - Adresse effacée N mois après le début de cette pause.
 *
 * Les délais se comptent en jours du calendrier de l'instance (heure de Paris) : le jour de la
 * confirmation est le jour 0, et l'heure de la journée ne compte pas. Un changement d'heure ne
 * décale donc rien. Seul un clic déclaré remet le calendrier à zéro ; rien n'est déduit de
 * l'ouverture des lettres, qui n'est jamais mesurée.
 */
final readonly class ReconfirmationCalendar
{
    public function __construct(
        public int $bannerAfterDays = 60,
        public int $pauseAfterDays = 30,
        public int $eraseAfterMonths = 6,
        public string $timezone = 'Europe/Paris',
    ) {
        if ($bannerAfterDays < 1 || $pauseAfterDays < 1 || $eraseAfterMonths < 1) {
            throw new InvalidArgumentException('Les délais de reconfirmation doivent être d’au moins un jour (un mois pour l’effacement).');
        }
    }

    /** Délais de config/lacrue.php (section reconfirm), fuseau de l'instance. */
    public static function fromConfig(): self
    {
        return new self(
            bannerAfterDays: (int) config('lacrue.reconfirm.banner_after_days', 60),
            pauseAfterDays: (int) config('lacrue.reconfirm.pause_after_days', 30),
            eraseAfterMonths: (int) config('lacrue.reconfirm.erase_after_months', 6),
            timezone: (string) config('lacrue.timezone', 'Europe/Paris'),
        );
    }

    /** Dernière confirmation déclarée : la plus récente des deux dates, null si l'abonné n'a jamais confirmé. */
    public static function lastConfirmation(?CarbonImmutable $confirmedAt, ?CarbonImmutable $lastReconfirmedAt): ?CarbonImmutable
    {
        if ($confirmedAt === null) {
            return null; // en attente : rien ne vaut confirmation avant le bouton de la lettre de bienvenue
        }

        return $lastReconfirmedAt !== null && $lastReconfirmedAt->gt($confirmedAt) ? $lastReconfirmedAt : $confirmedAt;
    }

    /** Premier instant où le bandeau s'affiche : minuit (heure de l'instance) du N-ième jour, en UTC. */
    public function bannerFrom(CarbonImmutable $lastConfirmation): CarbonImmutable
    {
        return $this->dayStart($lastConfirmation)->addDays($this->bannerAfterDays)->utc();
    }

    /** Premier instant où la pause est due, à partir de la première lettre qui a porté le bandeau. */
    public function pauseFrom(CarbonImmutable $askedAt): CarbonImmutable
    {
        return $this->dayStart($askedAt)->addDays($this->pauseAfterDays)->utc();
    }

    /** Premier instant où l'adresse est effacée, à partir du début de la pause pour non-réponse. */
    public function eraseFrom(CarbonImmutable $pausedAt): CarbonImmutable
    {
        return $this->dayStart($pausedAt)->addMonthsNoOverflow($this->eraseAfterMonths)->utc();
    }

    /**
     * @param  CarbonImmutable|null  $confirmedAt  confirmation de l'inscription (ADR 007)
     * @param  CarbonImmutable|null  $lastReconfirmedAt  dernier clic déclaré valant reconfirmation
     * @param  CarbonImmutable|null  $askedAt  première lettre qui a porté le bandeau depuis la dernière confirmation
     * @param  CarbonImmutable|null  $pausedAt  début de la pause pour non-réponse
     * @param  CarbonImmutable|null  $voluntaryPauseUntil  fin d'une pause choisie par l'abonné
     */
    public function step(
        ?CarbonImmutable $confirmedAt,
        ?CarbonImmutable $lastReconfirmedAt,
        ?CarbonImmutable $askedAt,
        ?CarbonImmutable $pausedAt,
        ?CarbonImmutable $voluntaryPauseUntil,
        CarbonImmutable $now,
    ): ReconfirmationStep {
        $last = self::lastConfirmation($confirmedAt, $lastReconfirmedAt);
        if ($last === null) {
            return ReconfirmationStep::NotConfirmed;
        }

        if ($pausedAt !== null) {
            return $now->gte($this->eraseFrom($pausedAt)) ? ReconfirmationStep::Erase : ReconfirmationStep::AwaitingResume;
        }

        if ($voluntaryPauseUntil !== null && $voluntaryPauseUntil->gt($now)) {
            return ReconfirmationStep::VoluntaryPause;
        }

        if ($now->lt($this->bannerFrom($last))) {
            return ReconfirmationStep::UpToDate;
        }

        // Question pas encore posée dans une lettre, ou posée avant la dernière confirmation (déjà répondue).
        if ($askedAt === null || $askedAt->lt($last)) {
            return ReconfirmationStep::Banner;
        }

        return $now->gte($this->pauseFrom($askedAt)) ? ReconfirmationStep::Pause : ReconfirmationStep::Banner;
    }

    private function dayStart(CarbonImmutable $at): CarbonImmutable
    {
        return $at->setTimezone($this->timezone)->startOfDay();
    }
}
