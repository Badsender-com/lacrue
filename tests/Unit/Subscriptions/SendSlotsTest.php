<?php

declare(strict_types=1);

use App\Domain\Subscriptions\NextSend;
use App\Domain\Subscriptions\SendSlots;
use App\Enums\Frequency;
use Carbon\CarbonImmutable;

/** Heure UTC de la lettre de 7 h (heure locale) du jour donné, dans un fuseau. */
function sevenAm(string $day, string $zone, string $time = '07:00'): string
{
    $slot = NextSend::after(Frequency::Daily, [$time], null, CarbonImmutable::parse($day.' 00:00', $zone), $zone);

    return $slot?->format('Y-m-d H:i e') ?? 'aucune';
}

describe('l’heure locale du lecteur', function (): void {
    it('envoie à 7 h à Paris, été comme hiver', function (): void {
        expect(sevenAm('2026-01-15', 'Europe/Paris'))->toBe('2026-01-15 06:00 UTC')
            ->and(sevenAm('2026-07-15', 'Europe/Paris'))->toBe('2026-07-15 05:00 UTC');
    });

    it('envoie à 7 h à Montréal : UTC−5 l’hiver, UTC−4 l’été', function (): void {
        expect(sevenAm('2026-01-15', 'America/Toronto'))->toBe('2026-01-15 12:00 UTC')
            ->and(sevenAm('2026-07-15', 'America/Toronto'))->toBe('2026-07-15 11:00 UTC');
    });

    it('suit le changement d’heure de Montréal, pas celui de Paris (8 mars et 1er novembre 2026)', function (): void {
        // Samedi 7 et dimanche 8 mars : Montréal passe à l’heure d’été, Paris pas encore (29 mars).
        expect(sevenAm('2026-03-07', 'America/Toronto'))->toBe('2026-03-07 12:00 UTC')
            ->and(sevenAm('2026-03-08', 'America/Toronto'))->toBe('2026-03-08 11:00 UTC')
            // Entre les deux changements, 7 h à Montréal tombe à midi à Paris, et non à 13 h.
            ->and(CarbonImmutable::parse(sevenAm('2026-03-20', 'America/Toronto'))->setTimezone('Europe/Paris')->format('H:i'))->toBe('12:00')
            ->and(sevenAm('2026-10-31', 'America/Toronto'))->toBe('2026-10-31 11:00 UTC')
            ->and(sevenAm('2026-11-01', 'America/Toronto'))->toBe('2026-11-01 12:00 UTC');
    });

    it('envoie à 7 h à La Réunion toute l’année (UTC+4, sans heure d’été)', function (): void {
        foreach (['2026-01-15', '2026-03-29', '2026-07-15', '2026-10-25'] as $day) {
            expect(sevenAm($day, 'Indian/Reunion'))->toBe($day.' 03:00 UTC');
        }
    });

    it('suit Casablanca pendant le ramadan (UTC+0 du 15 février au 22 mars 2026)', function (): void {
        expect(sevenAm('2026-02-14', 'Africa/Casablanca'))->toBe('2026-02-14 06:00 UTC')
            ->and(sevenAm('2026-02-16', 'Africa/Casablanca'))->toBe('2026-02-16 07:00 UTC')
            ->and(sevenAm('2026-03-23', 'Africa/Casablanca'))->toBe('2026-03-23 06:00 UTC');
    });

    it('donne le jour local de la lettre hebdomadaire, même quand ce n’est pas le jour de Paris', function (): void {
        // Samedi 22 h à Montréal : dimanche 4 h à Paris.
        $slot = NextSend::after(Frequency::Weekly, ['22:00'], 6, CarbonImmutable::parse('2026-11-23 12:00', 'UTC'), 'America/Toronto');

        expect($slot?->setTimezone('America/Toronto')->format('l Y-m-d H:i'))->toBe('Saturday 2026-11-28 22:00')
            ->and($slot?->setTimezone('Europe/Paris')->format('l H:i'))->toBe('Sunday 04:00');
    });
});

describe('une heure qui n’existe pas ou existe deux fois', function (): void {
    it('décale une heure sautée au passage à l’heure d’été (2 h 30 devient 3 h 30)', function (): void {
        expect(sevenAm('2026-03-29', 'Europe/Paris', '02:30'))->toBe('2026-03-29 01:30 UTC')
            ->and(CarbonImmutable::parse('2026-03-29 01:30', 'UTC')->setTimezone('Europe/Paris')->format('H:i'))->toBe('03:30')
            ->and(sevenAm('2026-03-08', 'America/Toronto', '02:30'))->toBe('2026-03-08 07:30 UTC');
    });

    it('n’envoie qu’une fois une heure qui existe deux fois au retour à l’heure d’hiver', function (): void {
        $day = CarbonImmutable::parse('2026-10-25 00:00', 'Europe/Paris');
        $slots = SendSlots::between(Frequency::Daily, ['02:30'], null, $day, $day->addDay(), 'Europe/Paris');

        expect(array_map(static fn (CarbonImmutable $s): string => $s->format('Y-m-d H:i e'), $slots))->toBe(['2026-10-25 00:30 UTC']);
    });

    it('n’envoie qu’une fois par jour en Amérique du Nord aussi (1er novembre 2026, 1 h 30)', function (): void {
        $day = CarbonImmutable::parse('2026-11-01 00:00', 'America/Toronto');

        expect(SendSlots::between(Frequency::Daily, ['01:30'], null, $day, $day->addDay(), 'America/Toronto'))->toHaveCount(1);
    });
});

describe('les heures dues sur une période', function (): void {
    it('liste les deux lettres du jour, dans l’ordre, pour « deux fois par jour »', function (): void {
        $day = CarbonImmutable::parse('2026-11-25 00:00', 'America/Toronto');
        $slots = SendSlots::between(Frequency::TwiceDaily, ['18:30', '07:00'], null, $day, $day->addDay()->subSecond(), 'America/Toronto');

        expect(array_map(static fn (CarbonImmutable $s): string => $s->setTimezone('America/Toronto')->format('H:i'), $slots))->toBe(['07:00', '18:30']);
    });

    it('compte une heure tombée pile au début de la période', function (): void {
        $at = CarbonImmutable::parse('2026-11-25 07:00', 'Indian/Reunion');

        expect(SendSlots::between(Frequency::Daily, ['07:00'], null, $at, $at, 'Indian/Reunion'))->toHaveCount(1);
    });

    it('donne des journées locales de 23 et 25 heures les jours de changement d’heure', function (): void {
        [$start, $end] = SendSlots::localDay(CarbonImmutable::parse('2026-03-29 12:00', 'Europe/Paris'), 'Europe/Paris');
        [$start2, $end2] = SendSlots::localDay(CarbonImmutable::parse('2026-10-25 12:00', 'Europe/Paris'), 'Europe/Paris');

        expect($start->diffInHours($end))->toEqual(23.0)
            ->and($start2->diffInHours($end2))->toEqual(25.0)
            ->and($start->format('Y-m-d H:i e'))->toBe('2026-03-28 23:00 UTC');
    });

    it('prend la journée du fuseau du lecteur, pas celle de Paris', function (): void {
        // 3 h UTC le 25 : déjà le 25 à Paris et à La Réunion, encore le 24 à Montréal.
        $at = CarbonImmutable::parse('2026-11-25 03:00', 'UTC');

        expect(SendSlots::localDay($at, 'America/Toronto')[0]->format('Y-m-d H:i'))->toBe('2026-11-24 05:00')
            ->and(SendSlots::localDay($at, 'Indian/Reunion')[0]->format('Y-m-d H:i'))->toBe('2026-11-24 20:00');
    });
});

describe('le rang d’une heure dans sa journée', function (): void {
    it('vaut 1 pour une lettre par jour, 1 puis 2 pour deux lettres par jour', function (): void {
        $zone = 'America/Toronto';
        $morning = CarbonImmutable::parse('2026-11-25 07:00', $zone);
        $evening = CarbonImmutable::parse('2026-11-25 18:30', $zone);

        expect(SendSlots::rankInDay(['07:00'], $morning, $zone))->toBe(1)
            ->and(SendSlots::rankInDay(['07:00', '18:30'], $morning, $zone))->toBe(1)
            ->and(SendSlots::rankInDay(['07:00', '18:30'], $evening, $zone))->toBe(2)
            ->and(SendSlots::rankInDay(['18:30', '07:00'], $evening, $zone))->toBe(2);
    });
});

describe('l’heure manquée le jour d’un changement', function (): void {
    $receiving = CarbonImmutable::parse('2026-11-01 00:00', 'UTC');

    it('rattrape la lettre de 7 h quand le lecteur passe de Montréal à Paris à 10 h (heure de Paris)', function () use ($receiving): void {
        $changedAt = CarbonImmutable::parse('2026-11-25 10:00', 'Europe/Paris');

        expect(SendSlots::missedOnChange(Frequency::Daily, ['07:00'], null, $changedAt, $receiving, 'Europe/Paris')?->setTimezone('Europe/Paris')->format('Y-m-d H:i'))->toBe('2026-11-25 07:00');
    });

    it('ne rattrape rien d’un autre jour local, ni avant la confirmation', function () use ($receiving): void {
        // 5 h à Paris : la lettre de 7 h n’est pas encore passée aujourd’hui ; celle d’hier ne compte pas.
        $early = CarbonImmutable::parse('2026-11-25 05:00', 'Europe/Paris');
        $changedAt = CarbonImmutable::parse('2026-11-25 10:00', 'Europe/Paris');

        expect(SendSlots::missedOnChange(Frequency::Daily, ['07:00'], null, $early, $receiving, 'Europe/Paris'))->toBeNull()
            ->and(SendSlots::missedOnChange(Frequency::Daily, ['07:00'], null, $changedAt, $changedAt->subHour(), 'Europe/Paris'))->toBeNull()
            ->and(SendSlots::missedOnChange(Frequency::Weekly, ['07:00'], 6, $changedAt, $receiving, 'Europe/Paris'))->toBeNull(); // mercredi
    });

    it('ne prend pas une heure égale à l’instant du changement (elle part normalement)', function () use ($receiving): void {
        $changedAt = CarbonImmutable::parse('2026-11-25 07:00', 'Europe/Paris');

        expect(SendSlots::missedOnChange(Frequency::Daily, ['07:00'], null, $changedAt, $receiving, 'Europe/Paris'))->toBeNull();
    });
});
