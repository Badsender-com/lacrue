<?php

declare(strict_types=1);

use App\Domain\Feeds\FeedHealth;

beforeEach(function (): void {
    $this->now = new DateTimeImmutable('2026-11-21 12:00:00');
});

it('évalue l’état d’un flux', function (bool $active, int $errors, ?string $fetched, ?string $published, FeedHealth $expected): void {
    $date = fn (?string $d): ?DateTimeImmutable => $d === null ? null : new DateTimeImmutable($d);

    expect(FeedHealth::evaluate($active, $errors, $date($fetched), $date($published), $this->now))->toBe($expected);
})->with([
    'inactif, même en erreur' => [false, 5, '2026-11-21 11:00', null, FeedHealth::Inactive],
    'trois erreurs : en panne' => [true, 3, '2026-11-21 11:00', '2026-11-20', FeedHealth::Failing],
    'une erreur' => [true, 1, '2026-11-21 11:00', '2026-11-20', FeedHealth::Erroring],
    'jamais lu' => [true, 0, null, null, FeedHealth::NeverFetched],
    'lu, sans aucune date' => [true, 0, '2026-11-21 11:00', null, FeedHealth::Silent],
    'rien depuis plus de six mois' => [true, 0, '2026-11-21 11:00', '2026-05-01', FeedHealth::Silent],
    'publié il y a cinq mois' => [true, 0, '2026-11-21 11:00', '2026-06-30', FeedHealth::Ok],
    'normal' => [true, 0, '2026-11-21 11:00', '2026-11-21 09:00', FeedHealth::Ok],
]);

it('classe les flux à regarder en premier', function (): void {
    $order = collect(FeedHealth::cases())->sortBy(fn (FeedHealth $h): int => $h->rank())->values()->all();

    expect($order)->toBe([FeedHealth::Failing, FeedHealth::Erroring, FeedHealth::Silent, FeedHealth::NeverFetched, FeedHealth::Ok, FeedHealth::Inactive])
        ->and(FeedHealth::Silent->needsAttention())->toBeTrue()
        ->and(FeedHealth::Ok->needsAttention())->toBeFalse();
});
