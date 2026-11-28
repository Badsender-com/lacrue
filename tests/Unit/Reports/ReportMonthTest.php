<?php

declare(strict_types=1);

use App\Domain\Reports\ReportMonth;

it('connaît le nombre de jours de chaque mois, années bissextiles comprises', function (string $key, int $days, string $last): void {
    $month = ReportMonth::fromKey($key);

    expect($month->days())->toBe($days)
        ->and($month->firstDay())->toBe($key.'-01')
        ->and($month->lastDay())->toBe($last);
})->with([
    'février ordinaire (28)' => ['2027-02', 28, '2027-02-28'],
    'février bissextile (29)' => ['2028-02', 29, '2028-02-29'],
    'février séculaire non bissextile (28)' => ['2100-02', 28, '2100-02-28'],
    'février 2000 (29)' => ['2000-02', 29, '2000-02-29'],
    'avril (30)' => ['2027-04', 30, '2027-04-30'],
    'novembre (30)' => ['2026-11', 30, '2026-11-30'],
    'décembre (31)' => ['2026-12', 31, '2026-12-31'],
    'janvier (31)' => ['2027-01', 31, '2027-01-31'],
]);

it('range un jour local dans son mois, du premier au dernier jour', function (string $date, string $key): void {
    expect(ReportMonth::fromDate($date)->key())->toBe($key);
})->with([
    ['2026-11-01', '2026-11'],
    ['2026-11-30', '2026-11'],
    ['2026-12-01', '2026-12'],
    ['2028-02-29', '2028-02'],
    ['2027-03-31', '2027-03'],
]);

it('refuse un jour qui n’existe pas ou mal écrit', function (string $date): void {
    expect(fn () => ReportMonth::fromDate($date))->toThrow(InvalidArgumentException::class);
})->with(['2027-02-29', '2027-04-31', '2026-13-01', '2026-11-00', '2026-11-1', '26-11-01', '2026-11-01 00:00:00', '', 'novembre']);

it('refuse un mois mal écrit', function (string $key): void {
    expect(fn () => ReportMonth::fromKey($key))->toThrow(InvalidArgumentException::class);
})->with(['2026-13', '2026-00', '2026-1', '2026/11', '', '2026-11-01']);

it('prend le mois de Paris d’un instant UTC, à cheval sur minuit', function (string $utc, string $key): void {
    expect(ReportMonth::fromInstant(new DateTimeImmutable($utc, new DateTimeZone('UTC')), 'Europe/Paris')->key())->toBe($key);
})->with([
    'hiver : 31 janvier 22 h 59 UTC, encore janvier à Paris' => ['2027-01-31 22:59:59', '2027-01'],
    'hiver : 31 janvier 23 h 00 UTC, déjà février à Paris' => ['2027-01-31 23:00:00', '2027-02'],
    'été : 31 juillet 21 h 59 UTC, encore juillet' => ['2027-07-31 21:59:59', '2027-07'],
    'été : 31 juillet 22 h 00 UTC, déjà août' => ['2027-07-31 22:00:00', '2027-08'],
    'nouvel an : 31 décembre 23 h 30 UTC, déjà janvier' => ['2026-12-31 23:30:00', '2027-01'],
    'bissextile : 29 février 23 h 30 UTC, déjà mars' => ['2028-02-29 23:30:00', '2028-03'],
]);

it('passe le changement d’heure sans changer de mois par erreur', function (string $utc, string $key): void {
    expect(ReportMonth::fromInstant(new DateTimeImmutable($utc, new DateTimeZone('UTC')), 'Europe/Paris')->key())->toBe($key);
})->with([
    // Heure d'été le dernier dimanche de mars 2027 (28 mars) : rien ne bouge en fin de mois.
    'passage à l’heure d’été, 28 mars 2027 1 h 30 UTC' => ['2027-03-28 01:30:00', '2027-03'],
    '31 mars 2027 21 h 59 UTC (UTC+2) : encore mars' => ['2027-03-31 21:59:59', '2027-03'],
    '31 mars 2027 22 h 00 UTC (UTC+2) : déjà avril' => ['2027-03-31 22:00:00', '2027-04'],
    // Retour à l'heure d'hiver le 31 octobre 2027, dernier jour du mois.
    '31 octobre 2027 0 h 30 UTC (encore UTC+2)' => ['2027-10-31 00:30:00', '2027-10'],
    '31 octobre 2027 22 h 59 UTC (UTC+1) : encore octobre' => ['2027-10-31 22:59:59', '2027-10'],
    '31 octobre 2027 23 h 00 UTC (UTC+1) : déjà novembre' => ['2027-10-31 23:00:00', '2027-11'],
]);

it('accepte un instant dans un autre fuseau que UTC', function (): void {
    $instant = new DateTimeImmutable('2027-02-01 00:30:00', new DateTimeZone('Europe/Paris'));

    expect(ReportMonth::fromInstant($instant, 'Europe/Paris')->key())->toBe('2027-02')
        ->and(ReportMonth::fromInstant($instant, 'UTC')->key())->toBe('2027-01');
});

it('avance et recule d’un mois en passant les années', function (): void {
    expect(ReportMonth::fromKey('2027-01')->previous()->key())->toBe('2026-12')
        ->and(ReportMonth::fromKey('2026-12')->next()->key())->toBe('2027-01')
        ->and(ReportMonth::fromKey('2026-11')->previous()->key())->toBe('2026-10');
});

it('compare les mois et les nomme en français', function (): void {
    $nov = ReportMonth::fromKey('2026-11');

    expect($nov->compare(ReportMonth::fromKey('2026-12')))->toBe(-1)
        ->and($nov->compare(ReportMonth::fromKey('2025-12')))->toBe(1)
        ->and($nov->equals(ReportMonth::of(2026, 11)))->toBeTrue()
        ->and($nov->label())->toBe('novembre 2026')
        ->and(ReportMonth::fromKey('2027-02')->label())->toBe('février 2027')
        ->and(ReportMonth::fromKey('2027-08')->label())->toBe('août 2027');
});
