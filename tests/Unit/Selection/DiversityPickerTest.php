<?php

declare(strict_types=1);

use App\Domain\Selection\Candidate;
use App\Domain\Selection\DiversityPicker;

function candidate(int $articleId, int $mediaId, string $seen = '2026-11-21 08:00'): Candidate
{
    return new Candidate($articleId, $mediaId, new DateTimeImmutable($seen));
}

/** @return list<Candidate> $perMedia articles pour chacun des médias 1..$media */
function pool(int $media, int $perMedia = 1): array
{
    $pool = [];
    $id = 1;
    for ($m = 1; $m <= $media; $m++) {
        for ($a = 0; $a < $perMedia; $a++) {
            $pool[] = candidate($id++, $m, sprintf('2026-11-21 %02d:%02d', 6 + $a % 12, $m % 60));
        }
    }

    return $pool;
}

function ids(array $picked): array
{
    return array_map(fn (Candidate $c): int => $c->articleId, $picked);
}

beforeEach(function (): void {
    $this->picker = new DiversityPicker;
});

it('ne garde jamais plus d’un article par média, même pour un média qui en publie 50', function (): void {
    $candidates = [...array_map(fn (int $i) => candidate(1000 + $i, 99, sprintf('2026-11-21 %02d:00', $i % 24)), range(1, 50)), ...pool(5)];

    $picked = $this->picker->pick($candidates, 10, 'ecologie-et-climat', '2026-11-21');
    $perMedia = array_count_values(array_map(fn (Candidate $c) => $c->mediaId, $picked));

    expect($picked)->toHaveCount(6)->and(max($perMedia))->toBe(1)->and($perMedia)->toHaveKey(99);
});

it('donne la même sélection pour la même entrée et la même graine', function (): void {
    $candidates = pool(30, 4);

    $first = ids($this->picker->pick($candidates, 8, 'social-et-travail', '2026-11-21'));
    $second = ids($this->picker->pick(array_reverse($candidates), 8, 'social-et-travail', '2026-11-21'));

    expect($first)->toBe($second);
});

it('change la sélection d’un jour à l’autre et d’une rubrique à l’autre', function (): void {
    $candidates = pool(30, 4);

    $monday = ids($this->picker->pick($candidates, 8, 'social-et-travail', '2026-11-21'));
    $tuesday = ids($this->picker->pick($candidates, 8, 'social-et-travail', '2026-11-22'));
    $otherSection = ids($this->picker->pick($candidates, 8, 'international', '2026-11-21'));

    expect($monday)->not->toBe($tuesday)->and($monday)->not->toBe($otherSection);
});

it('fait passer en premier les médias absents le plus longtemps de la rubrique', function (): void {
    $candidates = pool(4);
    $exposure = [1 => '2026-11-20', 2 => '2026-11-15', 3 => '2026-11-19']; // le média 4 n'est jamais apparu

    $picked = $this->picker->pick($candidates, 2, 'sante', '2026-11-21', [], $exposure);

    expect(array_map(fn (Candidate $c) => $c->mediaId, $picked))->toEqualCanonicalizing([4, 2]);
});

it('reprend jusqu’à 2 articles d’un média prioritaire par rubrique, au lieu d’un', function (): void {
    $priority = array_map(fn (int $i) => candidate(500 + $i, 42, sprintf('2026-11-21 %02d:00', 8 + $i)), range(1, 3));
    $picked = $this->picker->pick([...$priority, ...pool(10)], 6, 'economie', '2026-11-21', [42]);

    $fromPriority = array_values(array_filter($picked, fn (Candidate $c) => $c->mediaId === 42));
    expect(ids($fromPriority))->toBe([503, 502])->and($picked)->toHaveCount(6); // les deux plus récents
});

it('fait passer les médias prioritaires à tour de rôle', function (): void {
    // Trois médias prioritaires de 3 articles chacun ; 6 places dont 2 réservées au tirage (3 autres médias) :
    // 4 places prioritaires, chacun en a une avant qu'un autre en ait deux.
    $priority = [];
    foreach ([41, 42, 43] as $media) {
        foreach (range(1, 3) as $i) {
            $priority[] = candidate($media * 10 + $i, $media, sprintf('2026-11-21 %02d:00', 8 + $i));
        }
    }
    $picked = $this->picker->pick([...$priority, ...pool(3)], 6, 'economie', '2026-11-21', [41, 42, 43]);
    $count = array_count_values(array_map(fn (Candidate $c) => $c->mediaId, $picked));

    $priorityCounts = [$count[41] ?? 0, $count[42] ?? 0, $count[43] ?? 0];
    sort($priorityCounts);
    expect($priorityCounts)->toBe([1, 1, 2]);
});

it('traite comme les autres un média prioritaire qui a atteint son plafond dans la lettre', function (): void {
    $priority = array_map(fn (int $i) => candidate(500 + $i, 42, sprintf('2026-11-21 %02d:00', 8 + $i)), range(1, 3));
    // 12 places pour 11 médias : chacun a sa place, le média 42 comme les autres, un seul article.
    $picked = $this->picker->pick([...$priority, ...pool(10)], 12, 'economie', '2026-11-21', [42], priorityLeft: [42 => 0]);

    expect(array_filter($picked, fn (Candidate $c) => $c->mediaId === 42))->toHaveCount(1);
});

it('plafonne un média prioritaire à environ 15 % de la lettre', function (): void {
    $picker = new DiversityPicker(priorityLetterSharePercent: 15);

    expect($picker->priorityLetterCap(10))->toBe(2)
        ->and($picker->priorityLetterCap(20))->toBe(3)
        ->and($picker->priorityLetterCap(30))->toBe(5)
        ->and((new DiversityPicker(priorityLetterSharePercent: 0))->priorityLetterCap(20))->toBeNull();
});

it('ne dépasse pas la limite, même avec les médias prioritaires, et garde sa part au tirage', function (): void {
    $priority = array_map(fn (int $i) => candidate(500 + $i, 42, sprintf('2026-11-21 %02d:00', 8 + $i)), range(1, 8));

    $picked = $this->picker->pick([...$priority, ...pool(10)], 5, 'economie', '2026-11-21', [42]);
    $fromPriority = array_values(array_filter($picked, fn ($c) => $c->mediaId === 42));

    // 5 places : 2 au plus pour le média prioritaire (ses plus récents), le reste tiré au sort.
    expect($picked)->toHaveCount(5)
        ->and(ids($fromPriority))->toBe([508, 507]);
});

it('trie la rubrique du plus récent au plus ancien', function (): void {
    $picked = $this->picker->pick([candidate(1, 1, '2026-11-21 06:00'), candidate(2, 2, '2026-11-21 11:00'), candidate(3, 3, '2026-11-21 09:00')], 3, 'culture-et-idees', '2026-11-21');

    expect(ids($picked))->toBe([2, 3, 1]);
});

it('tire l’article d’un média parmi les siens, pas toujours le plus récent', function (): void {
    $candidates = pool(1, 10);
    $chosen = [];
    foreach (range(1, 20) as $day) {
        $chosen[] = ids($this->picker->pick($candidates, 1, 'international', sprintf('2026-11-%02d', $day)))[0];
    }

    expect(count(array_unique($chosen)))->toBeGreaterThan(3);
});

it('répartit l’ordre entre médias jamais exposés, sans favoriser les premiers identifiants', function (): void {
    $firsts = [];
    foreach (range(1, 30) as $day) {
        $firsts[] = $this->picker->pick(pool(20), 1, 'sante', sprintf('2026-11-%02d', $day))[0]->mediaId;
    }

    expect(count(array_unique($firsts)))->toBeGreaterThan(10);
});

it('renvoie une rubrique vide sans candidat ou sans place', function (): void {
    expect($this->picker->pick([], 5, 'sante', '2026-11-21'))->toBe([])
        ->and($this->picker->pick(pool(3), 0, 'sante', '2026-11-21'))->toBe([]);
});

describe('part réservée au tirage au sort, même avec beaucoup de médias prioritaires', function (): void {
    it('garde un tiers des places pour les autres médias', function (): void {
        // Médias 1 à 5 prioritaires (3 articles chacun), médias 6 à 9 tirés au sort.
        $picked = (new DiversityPicker)->pick(pool(9, 3), 6, 'sante', '2026-11-21', [1, 2, 3, 4, 5]);
        $media = array_map(fn (Candidate $c): int => $c->mediaId, $picked);

        expect($picked)->toHaveCount(6)
            ->and(count(array_filter($media, fn (int $m): bool => $m >= 6)))->toBe(2)
            ->and(count(array_filter($media, fn (int $m): bool => $m <= 5)))->toBe(4);
    });

    it('rend aux prioritaires les places que le tirage ne peut pas remplir', function (): void {
        // Un seul autre média : il prend une place, les prioritaires le reste.
        $picked = (new DiversityPicker)->pick(pool(4, 3), 6, 'sante', '2026-11-21', [1, 2, 3]);
        $media = array_map(fn (Candidate $c): int => $c->mediaId, $picked);

        expect($picked)->toHaveCount(6)
            ->and(count(array_filter($media, fn (int $m): bool => $m === 4)))->toBe(1);
    });

    it('ne réserve rien pour une rubrique d’une place, ni sans autre média', function (): void {
        $picker = new DiversityPicker;

        expect($picker->reservedForDraw(1))->toBe(0)
            ->and($picker->reservedForDraw(2))->toBe(1)
            ->and($picker->reservedForDraw(10))->toBe(3)
            ->and(ids($picker->pick(pool(2, 3), 6, 'sante', '2026-11-21', [1, 2])))->toHaveCount(4); // 2 chacun, sans autre média
    });

    it('suit la part configurée', function (): void {
        expect((new DiversityPicker(randomSharePercent: 50))->reservedForDraw(10))->toBe(5);
    });
});

it('ne réserve rien quand la part est réglée à zéro', function (): void {
    expect((new DiversityPicker(randomSharePercent: 0))->reservedForDraw(10))->toBe(0);
});

it('ne laisse pas un média prioritaire plafonné prendre la place du hasard', function (): void {
    // 2 places : 1 pour le prioritaire 5 (pas encore servi), 1 réservée au tirage. Le prioritaire 1, plafonné,
    // passe après les médias non prioritaires 100 à 102.
    $cards = [candidate(1, 5), candidate(2, 1), candidate(3, 100), candidate(4, 101), candidate(5, 102)];

    foreach (range(1, 20) as $day) {
        $picked = $this->picker->pick($cards, 2, 't5', sprintf('2026-11-%02d', $day), [5, 1], priorityLeft: [5 => 2, 1 => 0], priorityUsed: [1 => 2]);
        $media = array_map(fn (Candidate $c) => $c->mediaId, $picked);

        expect($media)->toContain(5)->not->toContain(1);
    }
});

it('fait passer d’abord un média prioritaire qui n’a encore rien dans la lettre', function (): void {
    $cards = [candidate(1, 7), candidate(2, 8), ...pool(3)];

    foreach (range(1, 20) as $day) {
        // 2 places, 1 réservée au tirage : une seule place prioritaire, pour le média 8, encore jamais servi.
        $picked = $this->picker->pick($cards, 2, 'sante', sprintf('2026-11-%02d', $day), [7, 8], priorityUsed: [7 => 1]);

        expect(array_map(fn (Candidate $c) => $c->mediaId, $picked))->toContain(8);
    }
});
