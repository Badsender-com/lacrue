<?php

declare(strict_types=1);

use App\Domain\Selection\Candidate;
use App\Domain\Selection\DiversityPicker;
use App\Domain\Selection\Freshness;
use App\Enums\Frequency;

beforeEach(function (): void {
    $this->freshness = new Freshness;
    $this->now = new DateTimeImmutable('2026-11-21 12:00:00');
});

it('prend la date de publication comme date effective, sauf si elle est absente ou dans le futur', function (): void {
    $seen = new DateTimeImmutable('2026-11-21 10:00');

    expect($this->freshness->effectiveDate(new DateTimeImmutable('2026-11-19 08:00'), $seen)->format('Y-m-d H:i'))->toBe('2026-11-19 08:00')
        ->and($this->freshness->effectiveDate(null, $seen)->format('Y-m-d H:i'))->toBe('2026-11-21 10:00')
        ->and($this->freshness->effectiveDate(new DateTimeImmutable('2027-01-01'), $seen)->format('Y-m-d H:i'))->toBe('2026-11-21 10:00')
        ->and($this->freshness->effectiveDate(new DateTimeImmutable('2026-11-21 10:45'), $seen)->format('H:i'))->toBe('10:45'); // tolérance d'une heure
});

it('a une fenêtre de fraîcheur par rythme', function (): void {
    expect($this->freshness->windowDays(Frequency::Daily))->toBe(3)
        ->and($this->freshness->windowDays(Frequency::TwiceDaily))->toBe(3)
        ->and($this->freshness->windowDays(Frequency::Weekly))->toBe(10)
        ->and($this->freshness->windowStart(Frequency::Weekly, $this->now)->format('Y-m-d'))->toBe('2026-11-11')
        ->and((new Freshness(['daily' => 5]))->windowDays(Frequency::Daily))->toBe(5);
});

it('date une archive découverte à la première lecture de sa publication, sauf date absente, future ou groupée', function (): void {
    $old = new DateTimeImmutable('2026-09-03 08:00');
    $grouped = new DateTimeImmutable('2026-10-01 00:00');
    $counts = [$old->getTimestamp() => 1, $grouped->getTimestamp() => 4];

    expect($this->freshness->firstReadSeenAt($old, $this->now, $counts))->toEqual($old)
        ->and($this->freshness->firstReadSeenAt($grouped, $this->now, $counts))->toEqual($this->now)
        ->and($this->freshness->firstReadSeenAt(null, $this->now, $counts))->toEqual($this->now)
        ->and($this->freshness->firstReadSeenAt(new DateTimeImmutable('2027-01-01'), $this->now, $counts))->toEqual($this->now);
});

it('donne un poids qui diminue avec l’âge sans jamais tomber à zéro', function (): void {
    $w = fn (string $date): float => $this->freshness->weight(new DateTimeImmutable($date), $this->now);

    expect($w('2026-11-21 12:00'))->toBe(1.0)
        ->and(round($w('2026-11-20 12:00'), 3))->toBe(0.5)
        ->and(round($w('2026-11-18 12:00'), 3))->toBe(0.125)
        ->and($w('2026-11-11 12:00'))->toBeGreaterThan(0.0);
});

describe('dans la règle de diversité', function (): void {
    function aged(int $id, int $media, string $date): Candidate
    {
        return new Candidate($id, $media, new DateTimeImmutable($date), new DateTimeImmutable($date));
    }

    it('tire plus souvent l’article le plus récent d’un média, sans exclure les autres', function (): void {
        $picker = new DiversityPicker;
        $pool = [aged(1, 7, '2026-11-21 10:00'), aged(2, 7, '2026-11-19 10:00'), aged(3, 7, '2026-11-18 14:00')];
        $counts = [1 => 0, 2 => 0, 3 => 0];
        foreach (range(1, 200) as $i) {
            $counts[$picker->pick($pool, 1, 'sante', "2026-11-21 07:{$i}", at: new DateTimeImmutable('2026-11-21 12:00'))[0]->articleId]++;
        }

        expect($counts[1])->toBeGreaterThan($counts[2])->and($counts[2])->toBeGreaterThan(0)->and($counts[3])->toBeGreaterThan(0);
    });

    it('fait passer derrière les articles déjà parus dans la rubrique', function (): void {
        $picker = new DiversityPicker;
        $pool = [aged(1, 7, '2026-11-21 10:00'), aged(2, 7, '2026-11-20 10:00')];

        foreach (range(1, 30) as $i) {
            expect($picker->pick($pool, 1, 'sante', "2026-11-{$i}", shownArticleIds: [1])[0]->articleId)->toBe(2);
        }
    });

    it('fait passer en premier les médias qui ont encore du neuf', function (): void {
        $picker = new DiversityPicker;
        $pool = [aged(1, 7, '2026-11-21 10:00'), aged(2, 8, '2026-11-21 09:00')];

        $picked = $picker->pick($pool, 1, 'sante', '2026-11-21', lastExposure: [8 => '2026-11-20'], shownArticleIds: [1]);

        expect($picked[0]->mediaId)->toBe(8);
    });

    it('reste reproductible avec la fraîcheur', function (): void {
        $picker = new DiversityPicker;
        $pool = [aged(1, 7, '2026-11-21 10:00'), aged(2, 7, '2026-11-19 10:00'), aged(3, 8, '2026-11-20 10:00')];
        $at = new DateTimeImmutable('2026-11-21 12:00');

        expect($picker->pick($pool, 2, 'sante', '2026-11-21 07:00', at: $at))->toEqual($picker->pick(array_reverse($pool), 2, 'sante', '2026-11-21 07:00', at: $at));
    });
});
