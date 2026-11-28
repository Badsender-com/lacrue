<?php

declare(strict_types=1);

use App\Domain\Subscriptions\ReconfirmationCalendar;
use App\Domain\Subscriptions\ReconfirmationStep;
use Carbon\CarbonImmutable;

const RECONFIRM_TZ = 'Europe/Paris';

function reconfAt(string $at): CarbonImmutable
{
    return CarbonImmutable::parse($at, RECONFIRM_TZ);
}

/** Étape pour un abonné confirmé à $confirmed, sans autre événement sauf ceux donnés. */
function reconfStep(string $now, string $confirmed = '2026-11-24 10:00', ?string $reconfirmed = null, ?string $asked = null, ?string $paused = null, ?string $voluntaryUntil = null, ?ReconfirmationCalendar $calendar = null): ReconfirmationStep
{
    return ($calendar ?? new ReconfirmationCalendar)->step(
        confirmedAt: reconfAt($confirmed),
        lastReconfirmedAt: $reconfirmed === null ? null : reconfAt($reconfirmed),
        askedAt: $asked === null ? null : reconfAt($asked),
        pausedAt: $paused === null ? null : reconfAt($paused),
        voluntaryPauseUntil: $voluntaryUntil === null ? null : reconfAt($voluntaryUntil),
        now: reconfAt($now),
    );
}

describe('le bandeau', function (): void {
    // Confirmé le 24 novembre 2026 (jour 0) : jour 59 = 22 janvier 2027, jour 60 = 23 janvier 2027.
    it('ne s’affiche pas avant le 60e jour, même à 23 h 59 du 59e', function (): void {
        expect(reconfStep('2026-11-24 10:00'))->toBe(ReconfirmationStep::UpToDate)
            ->and(reconfStep('2027-01-01 12:00'))->toBe(ReconfirmationStep::UpToDate)
            ->and(reconfStep('2027-01-22 23:59:59'))->toBe(ReconfirmationStep::UpToDate);
    });

    it('s’affiche dès minuit le 60e jour, quelle que soit l’heure de la confirmation', function (): void {
        expect(reconfStep('2027-01-23 00:00'))->toBe(ReconfirmationStep::Banner)
            ->and(reconfStep('2027-01-23 00:00', confirmed: '2026-11-24 23:59'))->toBe(ReconfirmationStep::Banner)
            ->and(reconfStep('2027-01-22 23:59', confirmed: '2026-11-24 00:00'))->toBe(ReconfirmationStep::UpToDate);
    });

    it('compte les jours en heure de Paris, pas en UTC', function (): void {
        // 00:30 à Paris le 25 novembre = 23:30 UTC le 24 : le jour 0 est le 25 (Paris).
        $calendar = new ReconfirmationCalendar;
        $confirmedUtc = CarbonImmutable::parse('2026-11-24 23:30', 'UTC');

        expect($calendar->bannerFrom($confirmedUtc)->setTimezone(RECONFIRM_TZ)->format('Y-m-d H:i'))->toBe('2027-01-24 00:00')
            ->and($calendar->bannerFrom($confirmedUtc)->getTimezone()->getName())->toBe('UTC');
    });

    it('garde minuit heure de Paris à travers le passage à l’heure d’été', function (): void {
        // 1er février 2027 (heure d'hiver) + 60 jours = 2 avril 2027 (heure d'été, après le 28 mars).
        $calendar = new ReconfirmationCalendar;

        expect($calendar->bannerFrom(reconfAt('2027-02-01 09:00'))->format('Y-m-d H:i e'))->toBe('2027-04-01 22:00 UTC')
            ->and(reconfStep('2027-04-01 23:59', confirmed: '2027-02-01 09:00'))->toBe(ReconfirmationStep::UpToDate)
            ->and(reconfStep('2027-04-02 00:00', confirmed: '2027-02-01 09:00'))->toBe(ReconfirmationStep::Banner);
    });

    it('garde minuit heure de Paris à travers le retour à l’heure d’hiver', function (): void {
        // 2 septembre 2027 (heure d'été) + 60 jours = 1er novembre 2027 (heure d'hiver depuis le 31 octobre).
        expect((new ReconfirmationCalendar)->bannerFrom(reconfAt('2027-09-02 09:00'))->format('Y-m-d H:i e'))->toBe('2027-10-31 23:00 UTC');
    });

    it('repart de la dernière reconfirmation, la plus récente des deux dates', function (): void {
        expect(reconfStep('2027-01-23 08:00', reconfirmed: '2027-01-10 08:00'))->toBe(ReconfirmationStep::UpToDate)
            ->and(reconfStep('2027-03-10 23:59', reconfirmed: '2027-01-10 08:00'))->toBe(ReconfirmationStep::UpToDate)
            ->and(reconfStep('2027-03-11 00:00', reconfirmed: '2027-01-10 08:00'))->toBe(ReconfirmationStep::Banner)
            // Une date de reconfirmation plus ancienne que la confirmation ne recule rien.
            ->and(reconfStep('2027-01-23 00:00', reconfirmed: '2026-10-01 08:00'))->toBe(ReconfirmationStep::Banner);
    });

    it('ne concerne jamais un abonné qui n’a pas confirmé (lettre de bienvenue comprise)', function (): void {
        $calendar = new ReconfirmationCalendar;
        $step = $calendar->step(null, reconfAt('2026-01-01'), null, null, null, reconfAt('2027-06-01'));

        expect($step)->toBe(ReconfirmationStep::NotConfirmed)
            ->and($step->showsBanner())->toBeFalse()
            ->and(ReconfirmationCalendar::lastConfirmation(null, reconfAt('2026-01-01')))->toBeNull();
    });
});

describe('la pause faute de réponse', function (): void {
    // Bandeau posé pour la première fois le 23 janvier 2027 (jour 60) : pause due le 22 février (jour 90).
    it('n’arrive pas avant 30 jours de bandeau, même à 23 h 59 du 29e (jour 89)', function (): void {
        expect(reconfStep('2027-02-01 12:00', asked: '2027-01-23 07:00'))->toBe(ReconfirmationStep::Banner)
            ->and(reconfStep('2027-02-21 23:59:59', asked: '2027-01-23 07:00'))->toBe(ReconfirmationStep::Banner);
    });

    it('est due dès minuit le 30e jour après la première lettre avec le bandeau (jour 90)', function (): void {
        $step = reconfStep('2027-02-22 00:00', asked: '2027-01-23 07:00');

        expect($step)->toBe(ReconfirmationStep::Pause)
            ->and($step->showsBanner())->toBeTrue()
            ->and(reconfStep('2027-05-01 12:00', asked: '2027-01-23 07:00'))->toBe(ReconfirmationStep::Pause); // passe manquée
    });

    it('ne court pas tant qu’aucune lettre n’a posé la question', function (): void {
        expect(reconfStep('2027-06-01 12:00'))->toBe(ReconfirmationStep::Banner);
    });

    it('part de la première lettre qui a vraiment porté le bandeau (lettre hebdomadaire, jour 64)', function (): void {
        expect(reconfStep('2027-02-25 23:59', asked: '2027-01-27 08:00'))->toBe(ReconfirmationStep::Banner)
            ->and(reconfStep('2027-02-26 00:00', asked: '2027-01-27 08:00'))->toBe(ReconfirmationStep::Pause);
    });

    it('oublie une question posée avant la dernière reconfirmation', function (): void {
        expect(reconfStep('2027-06-01 12:00', reconfirmed: '2027-02-10 09:00', asked: '2027-01-23 07:00'))->toBe(ReconfirmationStep::Banner)
            ->and(reconfStep('2027-03-01 12:00', reconfirmed: '2027-02-10 09:00', asked: '2027-01-23 07:00'))->toBe(ReconfirmationStep::UpToDate);
    });

    it('n’arrive jamais pendant une pause volontaire, et le bandeau attend la reprise', function (): void {
        expect(reconfStep('2027-03-01 12:00', asked: '2027-01-23 07:00', voluntaryUntil: '2027-04-01 12:00'))->toBe(ReconfirmationStep::VoluntaryPause)
            ->and(reconfStep('2027-03-01 12:00', voluntaryUntil: '2027-04-01 12:00'))->toBe(ReconfirmationStep::VoluntaryPause)
            ->and(ReconfirmationStep::VoluntaryPause->showsBanner())->toBeFalse()
            // Pause volontaire finie : la question reprend, sans pause tant qu'aucune lettre ne l'a posée.
            ->and(reconfStep('2027-04-02 12:00', voluntaryUntil: '2027-04-01 12:00'))->toBe(ReconfirmationStep::Banner);
    });

    it('passe le changement d’heure sans décaler le jour', function (): void {
        // Question posée le 10 mars 2027 (hiver) : pause due le 9 avril 2027 à minuit (été), soit 22:00 UTC le 8.
        $calendar = new ReconfirmationCalendar;

        expect($calendar->pauseFrom(reconfAt('2027-03-10 07:00'))->format('Y-m-d H:i e'))->toBe('2027-04-08 22:00 UTC');
    });
});

describe('l’effacement après la pause', function (): void {
    // Pause le 22 février 2027 à 5 h : effacement dû le 22 août 2027 à minuit.
    it('attend six mois moins un jour sans rien faire', function (): void {
        expect(reconfStep('2027-02-22 05:00', asked: '2027-01-23 07:00', paused: '2027-02-22 05:00'))->toBe(ReconfirmationStep::AwaitingResume)
            ->and(reconfStep('2027-08-21 23:59:59', asked: '2027-01-23 07:00', paused: '2027-02-22 05:00'))->toBe(ReconfirmationStep::AwaitingResume);
    });

    it('efface pile six mois après le début de la pause, et après une passe manquée', function (): void {
        expect(reconfStep('2027-08-22 00:00', asked: '2027-01-23 07:00', paused: '2027-02-22 05:00'))->toBe(ReconfirmationStep::Erase)
            ->and(reconfStep('2028-01-01 00:00', asked: '2027-01-23 07:00', paused: '2027-02-22 05:00'))->toBe(ReconfirmationStep::Erase);
    });

    it('ne déborde pas en fin de mois', function (): void {
        $calendar = new ReconfirmationCalendar;

        expect($calendar->eraseFrom(reconfAt('2027-08-31 05:00'))->setTimezone(RECONFIRM_TZ)->format('Y-m-d H:i'))->toBe('2028-02-29 00:00')
            ->and($calendar->eraseFrom(reconfAt('2026-08-31 05:00'))->setTimezone(RECONFIRM_TZ)->format('Y-m-d H:i'))->toBe('2027-02-28 00:00');
    });

    it('n’affiche plus de bandeau pendant la pause : aucune lettre ne part', function (): void {
        expect(ReconfirmationStep::AwaitingResume->showsBanner())->toBeFalse()
            ->and(ReconfirmationStep::Erase->showsBanner())->toBeFalse()
            ->and(ReconfirmationStep::UpToDate->showsBanner())->toBeFalse();
    });

    it('fait passer la pause pour non-réponse avant une pause volontaire', function (): void {
        expect(reconfStep('2027-03-01 12:00', asked: '2027-01-23 07:00', paused: '2027-02-22 05:00', voluntaryUntil: '2027-04-01'))->toBe(ReconfirmationStep::AwaitingResume);
    });
});

describe('les délais', function (): void {
    it('suivent les délais donnés', function (): void {
        $calendar = new ReconfirmationCalendar(bannerAfterDays: 10, pauseAfterDays: 5, eraseAfterMonths: 1);

        expect(reconfStep('2026-12-03 23:59', calendar: $calendar))->toBe(ReconfirmationStep::UpToDate)
            ->and(reconfStep('2026-12-04 00:00', calendar: $calendar))->toBe(ReconfirmationStep::Banner)
            ->and(reconfStep('2026-12-09 00:00', asked: '2026-12-04 07:00', calendar: $calendar))->toBe(ReconfirmationStep::Pause)
            ->and(reconfStep('2027-01-09 00:00', asked: '2026-12-04 07:00', paused: '2026-12-09 05:00', calendar: $calendar))->toBe(ReconfirmationStep::Erase);
    });

    it('refuse un délai nul ou négatif', function (int $banner, int $pause, int $erase): void {
        new ReconfirmationCalendar($banner, $pause, $erase);
    })->with([[0, 30, 6], [60, 0, 6], [60, 30, 0], [-1, 30, 6]])->throws(InvalidArgumentException::class);

    it('rend tous les instants en UTC', function (): void {
        $calendar = new ReconfirmationCalendar;
        $at = reconfAt('2027-01-23 07:00');

        expect($calendar->bannerFrom($at)->getTimezone()->getName())->toBe('UTC')
            ->and($calendar->pauseFrom($at)->getTimezone()->getName())->toBe('UTC')
            ->and($calendar->eraseFrom($at)->getTimezone()->getName())->toBe('UTC');
    });
});
