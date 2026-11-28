<?php

declare(strict_types=1);

use App\Domain\Subscriptions\NextSend;
use App\Enums\Frequency;
use Carbon\CarbonImmutable;

$paris = 'Europe/Paris';

it('donne l’heure suivante du jour, ou celle du lendemain', function () use ($paris): void {
    $at = CarbonImmutable::parse('2026-11-21 08:00', $paris);

    expect(NextSend::after(Frequency::Daily, ['07:00'], null, $at, $paris)?->setTimezone($paris)->format('Y-m-d H:i'))->toBe('2026-11-22 07:00')
        ->and(NextSend::after(Frequency::TwiceDaily, ['18:30', '07:00'], null, $at, $paris)?->setTimezone($paris)->format('Y-m-d H:i'))->toBe('2026-11-21 18:30');
});

it('donne le bon jour de la semaine pour une lettre hebdomadaire', function () use ($paris): void {
    $saturdayAfter = CarbonImmutable::parse('2026-11-21 09:00', $paris); // samedi

    expect(NextSend::after(Frequency::Weekly, ['08:00'], 6, $saturdayAfter, $paris)?->setTimezone($paris)->format('Y-m-d H:i'))->toBe('2026-11-28 08:00')
        ->and(NextSend::after(Frequency::Weekly, ['08:00'], 1, $saturdayAfter, $paris)?->setTimezone($paris)->format('Y-m-d H:i'))->toBe('2026-11-23 08:00');
});

it('renvoie une heure UTC et suit le changement d’heure', function () use ($paris): void {
    $at = CarbonImmutable::parse('2027-03-27 12:00', $paris); // la veille du passage à l’heure d’été

    expect(NextSend::after(Frequency::Daily, ['07:00'], null, $at, $paris)?->format('Y-m-d H:i e'))->toBe('2027-03-28 05:00 UTC');
});

it('ne devine rien sans heure ni jour', function () use ($paris): void {
    $at = CarbonImmutable::parse('2026-11-21 08:00', $paris);

    expect(NextSend::after(Frequency::Daily, [], null, $at, $paris))->toBeNull()
        ->and(NextSend::after(Frequency::Weekly, ['08:00'], null, $at, $paris))->toBeNull();
});

describe('l’heure d’envoi précédente (lettre de bienvenue)', function () use ($paris): void {
    it('donne la dernière heure tombée, le jour même ou la veille', function () use ($paris): void {
        $morning = CarbonImmutable::parse('2026-11-21 06:30', $paris);
        $evening = CarbonImmutable::parse('2026-11-21 20:00', $paris);

        expect(NextSend::before(Frequency::Daily, ['07:00'], null, $morning, $paris)?->setTimezone($paris)->format('Y-m-d H:i'))->toBe('2026-11-20 07:00')
            ->and(NextSend::before(Frequency::TwiceDaily, ['07:00', '18:30'], null, $evening, $paris)?->setTimezone($paris)->format('Y-m-d H:i'))->toBe('2026-11-21 18:30')
            ->and(NextSend::before(Frequency::TwiceDaily, ['07:00', '18:30'], null, $morning, $paris)?->setTimezone($paris)->format('Y-m-d H:i'))->toBe('2026-11-20 18:30');
    });

    it('compte l’heure exacte comme tombée', function () use ($paris): void {
        $at = CarbonImmutable::parse('2026-11-21 07:00', $paris);

        expect(NextSend::before(Frequency::Daily, ['07:00'], null, $at, $paris)?->setTimezone($paris)->format('Y-m-d H:i'))->toBe('2026-11-21 07:00');
    });

    it('remonte au bon jour de la semaine pour une lettre hebdomadaire', function () use ($paris): void {
        $saturday = CarbonImmutable::parse('2026-11-21 07:00', $paris); // samedi, avant 8 h

        expect(NextSend::before(Frequency::Weekly, ['08:00'], 6, $saturday, $paris)?->setTimezone($paris)->format('Y-m-d H:i'))->toBe('2026-11-14 08:00')
            ->and(NextSend::before(Frequency::Weekly, ['08:00'], 1, $saturday, $paris)?->setTimezone($paris)->format('Y-m-d H:i'))->toBe('2026-11-16 08:00');
    });

    it('ne devine rien sans heure ni jour', function () use ($paris): void {
        $at = CarbonImmutable::parse('2026-11-21 08:00', $paris);

        expect(NextSend::before(Frequency::Daily, [], null, $at, $paris))->toBeNull()
            ->and(NextSend::before(Frequency::Weekly, ['08:00'], null, $at, $paris))->toBeNull();
    });
});
