<?php

declare(strict_types=1);

use App\Domain\Feeds\FeedFetcher;
use App\Domain\Feeds\FetchHistory;
use App\Domain\Feeds\FetchInterval;
use App\Domain\Feeds\FetchPolicy;
use App\Enums\FetchPace;

// Relève adaptative (T40, ADR 021). Réglages par défaut : 15 min à 12 h, paliers 15, 30, 60, 120, 240,
// 360, 720 ; historique de 7 jours ; 3 lectures de suite pour espacer d'un palier.

const NOW = '2026-11-21 12:00:00';

/**
 * Un article toutes les $everyMinutes minutes, en remontant depuis maintenant sur $days jours.
 *
 * @return list<DateTimeImmutable>
 */
function regularMoments(int $everyMinutes, float $days = 7, string $now = NOW): array
{
    $end = new DateTimeImmutable($now, new DateTimeZone('UTC'));
    $moments = [];
    for ($t = 0; $t < $days * 1440; $t += $everyMinutes) {
        $moments[] = $end->modify("-{$t} minutes");
    }

    return $moments;
}

/** @return list<DateTimeImmutable> $count articles publiés à la même minute, il y a $hoursAgo heures. */
function burst(int $count, int $hoursAgo): array
{
    return array_fill(0, $count, (new DateTimeImmutable(NOW))->modify("-{$hoursAgo} hours"));
}

function history(int $current, array $moments = [], int $size = 10, int $new = 0, int $known = 10, bool $first = false, bool $notModified = false, int $slowerReads = 0): FetchHistory
{
    return new FetchHistory($current, $slowerReads, $moments, $size, $new, $known, $first, $notModified);
}

beforeEach(function (): void {
    $this->interval = new FetchInterval(new FetchPolicy);
    $this->now = new DateTimeImmutable(NOW);
});

describe('les paliers et les bornes', function (): void {
    it('garde les paliers compris entre les bornes, bornes comprises', function (): void {
        expect((new FetchPolicy)->steps)->toBe([15, 30, 60, 120, 240, 360, 720])
            ->and((new FetchPolicy(30, 240))->steps)->toBe([30, 60, 120, 240])
            ->and((new FetchPolicy(20, 300))->steps)->toBe([20, 30, 60, 120, 240, 300])
            ->and((new FetchPolicy(15, 1440))->steps)->toBe([15, 30, 60, 120, 240, 360, 720, 1440]);
    });

    it('remet en ordre une configuration incohérente, sans jamais lire plus souvent que 5 minutes', function (): void {
        $tooLow = new FetchPolicy(1, 60, [1, 2, 15, 30]);
        $inverted = new FetchPolicy(120, 30);

        expect($tooLow->minMinutes)->toBe(FetchPolicy::FLOOR_MINUTES)
            ->and($tooLow->steps)->toBe([5, 15, 30, 60])
            ->and($inverted->minMinutes)->toBe(120)
            ->and($inverted->maxMinutes)->toBe(120)
            ->and($inverted->steps)->toBe([120])
            ->and((new FetchPolicy(slowerAfterReads: 0))->slowerAfterReads)->toBe(1)
            ->and((new FetchPolicy(historyDays: -3))->historyDays)->toBe(1);
    });

    it('ramène un intervalle au palier le plus proche, le plus court en cas d’égalité', function (int $minutes, int $expected): void {
        expect((new FetchPolicy)->snap($minutes))->toBe($expected);
    })->with([
        [1, 15], [15, 15], [22, 15], [23, 30], [47, 60], [90, 60], [137, 120], [300, 240], [360, 360], [539, 360], [600, 720], [5000, 720],
    ]);

    it('monte et descend d’un palier, sans sortir des bornes', function (): void {
        $policy = new FetchPolicy;

        expect($policy->below(60))->toBe(30)->and($policy->below(15))->toBe(15)->and($policy->below(5))->toBe(15)
            ->and($policy->above(60))->toBe(120)->and($policy->above(720))->toBe(720)->and($policy->above(9999))->toBe(720)
            ->and($policy->below(100))->toBe(60)->and($policy->above(100))->toBe(120);
    });

    it('écrit les durées simplement', function (): void {
        expect(FetchPolicy::label(15))->toBe('15 min')
            ->and(FetchPolicy::label(60))->toBe('1 h')
            ->and(FetchPolicy::label(90))->toBe('1 h 30')
            ->and(FetchPolicy::label(125))->toBe('2 h 05')
            ->and(FetchPolicy::label(1440))->toBe('24 h');
    });
});

describe('le palier cible', function (): void {
    it('rapproche les lectures d’un flux très actif', function (): void {
        // Un article toutes les 10 minutes, 10 articles dans le flux : au plus 5 nouveaux entre deux lectures.
        expect($this->interval->target(regularMoments(10), 10, $this->now))->toBe(30);
    });

    it('tient compte de la taille du flux', function (): void {
        // Même rythme, 50 articles dans le flux : 24 articles en 4 h, 36 en 6 h.
        expect($this->interval->target(regularMoments(10), 50, $this->now))->toBe(240);
    });

    it('espace au plus les lectures d’un flux lent ou muet', function (): void {
        expect($this->interval->target(regularMoments(1440), 10, $this->now))->toBe(720)
            ->and($this->interval->target([], 10, $this->now))->toBe(720)
            ->and($this->interval->target(regularMoments(10), 0, $this->now))->toBe(720);
    });

    it('ne se laisse pas rapprocher par une rafale publiée d’un coup', function (): void {
        // Lettre hebdomadaire : 10 articles à la même minute, flux de 10 articles. Lire plus souvent ne servirait à rien.
        expect($this->interval->target(burst(10, 30), 10, $this->now))->toBe(720);
    });

    it('rapproche quand des rafales s’ajoutent au rythme ordinaire', function (): void {
        // Chaque matin 6 articles d'un coup, puis un par heure ; flux de 10 articles.
        $moments = [];
        foreach (range(0, 6) as $day) {
            $morning = (new DateTimeImmutable('2026-11-21 06:00:00'))->modify("-{$day} days");
            $moments = [...$moments, ...array_fill(0, 6, $morning)];
            foreach (range(1, 12) as $hour) {
                $moments[] = $morning->modify("+{$hour} hours");
            }
        }
        $moments = array_values(array_filter($moments, fn (DateTimeImmutable $m): bool => $m <= $this->now));

        // 6 en 15 min comme en 1 h (la rafale ne compte pas), mais 7 en 2 h : plus que la rafale et que la moitié du flux.
        expect($this->interval->target($moments, 10, $this->now))->toBe(60);
    });

    it('ignore les moments hors de l’historique ou trop loin dans le futur', function (): void {
        $old = regularMoments(5, 3, '2026-11-01 12:00:00');   // très actif, mais il y a trois semaines
        $future = array_fill(0, 30, $this->now->modify('+3 days'));

        expect($this->interval->target([...$old, ...$future], 10, $this->now))->toBe(720);
    });

    it('suit l’historique configuré', function (): void {
        $fourDaysAgo = regularMoments(10, 1, '2026-11-17 12:00:00');
        $short = new FetchInterval(new FetchPolicy(historyDays: 3));

        expect($this->interval->target($fourDaysAgo, 10, $this->now))->toBe(30)
            ->and($short->target($fourDaysAgo, 10, $this->now))->toBe(720);
    });

    it('compte en temps absolu, quel que soit le fuseau ou le changement d’heure', function (): void {
        // Nuit du passage à l'heure d'hiver (25 octobre 2026) : un article toutes les 20 minutes, en heure de Paris.
        $paris = new DateTimeZone('Europe/Paris');
        $now = new DateTimeImmutable('2026-10-25 06:00:00', $paris);
        $local = [];
        for ($i = 0; $i < 7 * 72; $i++) {
            $local[] = $now->setTimestamp($now->getTimestamp() - $i * 1200);
        }
        $utc = array_map(fn (DateTimeImmutable $d): DateTimeImmutable => $d->setTimezone(new DateTimeZone('UTC')), $local);

        $fromParis = $this->interval->target($local, 10, $now);

        expect($fromParis)->toBe(60) // 3 articles en 1 h (l'heure répétée n'en compte pas 6), 6 en 2 h
            ->and($this->interval->target($utc, 10, $now->setTimezone(new DateTimeZone('UTC'))))->toBe($fromParis);
    });
});

describe('le moment de parution', function (): void {
    it('prend la date du flux, ou l’heure de collecte si elle manque ou tombe après', function (): void {
        $seen = new DateTimeImmutable('2026-11-21 12:00:00');

        expect(FetchInterval::moment(new DateTimeImmutable('2026-11-21 08:00:00'), $seen)->format('H:i'))->toBe('08:00')
            ->and(FetchInterval::moment(null, $seen)->format('H:i'))->toBe('12:00')
            ->and(FetchInterval::moment(new DateTimeImmutable('2026-11-21 12:30:00'), $seen)->format('H:i'))->toBe('12:30') // horloge en avance : toléré
            ->and(FetchInterval::moment(new DateTimeImmutable('2026-12-25 00:00:00'), $seen)->format('Y-m-d H:i'))->toBe('2026-11-21 12:00');
    });
});

describe('l’intervalle suivant', function (): void {
    it('garde l’intervalle quand il suit le rythme du flux', function (): void {
        $decision = $this->interval->decide(history(30, regularMoments(10), new: 3, known: 7), $this->now);

        expect($decision->minutes)->toBe(30)->and($decision->pace)->toBe(FetchPace::Steady)->and($decision->slowerReads)->toBe(0);
    });

    it('rapproche d’un palier à la fois un flux qui publie plus, sans perte', function (): void {
        $decision = $this->interval->decide(history(720, regularMoments(10), new: 4, known: 6), $this->now);

        expect($decision->minutes)->toBe(360)->and($decision->pace)->toBe(FetchPace::Busy)->and($decision->targetMinutes)->toBe(30);
    });

    it('va droit au palier cible quand tous les articles lus sont nouveaux', function (): void {
        $decision = $this->interval->decide(history(720, regularMoments(10), new: 10, known: 0), $this->now);

        expect($decision->minutes)->toBe(30)->and($decision->pace)->toBe(FetchPace::Loss);
    });

    it('rapproche d’au moins un palier après une perte, même si l’historique ne le montre pas', function (): void {
        // Les articles manqués ne sont pas dans l'historique : seule la perte le dit.
        $decision = $this->interval->decide(history(240, regularMoments(1440), new: 10, known: 0), $this->now);

        expect($decision->minutes)->toBe(120)->and($decision->pace)->toBe(FetchPace::Loss);
    });

    it('rapproche d’un palier quand plus de la moitié du flux s’est renouvelée', function (): void {
        $decision = $this->interval->decide(history(240, regularMoments(1440), new: 6, known: 4), $this->now);

        expect($decision->minutes)->toBe(120)->and($decision->pace)->toBe(FetchPace::Busy);
    });

    it('ne voit pas de perte à la première lecture, mais va droit au palier cible s’il est plus court', function (): void {
        $busy = $this->interval->decide(history(360, regularMoments(10), new: 10, known: 0, first: true), $this->now);
        $slow = $this->interval->decide(history(360, regularMoments(1440), new: 10, known: 0, first: true), $this->now);

        expect($busy->minutes)->toBe(30)->and($busy->pace)->toBe(FetchPace::Busy)
            ->and($slow->minutes)->toBe(360)->and($slow->pace)->toBe(FetchPace::Calm)->and($slow->slowerReads)->toBe(1);
    });

    it('ne voit pas de perte dans une réponse 304', function (): void {
        $decision = $this->interval->decide(history(60, regularMoments(30), new: 0, known: 0, notModified: true), $this->now);

        expect($decision->pace)->not->toBe(FetchPace::Loss)->and($decision->minutes)->toBe(60);
    });

    it('espace un flux lent d’un palier, après trois lectures de suite qui le permettent', function (): void {
        $moments = regularMoments(1440);
        $minutes = 60;
        $reads = 0;
        $trace = [];
        foreach (range(1, 7) as $i) {
            $decision = $this->interval->decide(history($minutes, $moments, new: 0, known: 10, slowerReads: $reads), $this->now);
            [$minutes, $reads] = [$decision->minutes, $decision->slowerReads];
            $trace[] = $minutes;
        }

        expect($trace)->toBe([60, 60, 120, 120, 120, 240, 240]);
    });

    it('ne saute jamais de la borne basse à la borne haute sans passer par chaque palier', function (): void {
        $minutes = 15;
        $reads = 0;
        $seen = [];
        while ($minutes < 720) {
            $decision = $this->interval->decide(history($minutes, [], notModified: true, slowerReads: $reads), $this->now);
            expect($decision->minutes)->toBeIn([$minutes, (new FetchPolicy)->above($minutes)]);
            [$minutes, $reads] = [$decision->minutes, $decision->slowerReads];
            $seen[] = $minutes;
        }

        expect(array_values(array_unique($seen)))->toBe([15, 30, 60, 120, 240, 360, 720])
            ->and(count($seen))->toBe(6 * 3);
    });

    it('n’oscille pas quand le rythme hésite entre deux paliers', function (): void {
        // Un historique qui permet tour à tour 60 et 120 min : on reste à 60.
        $at60 = regularMoments(15);   // 4 en 1 h, 8 en 2 h : cible 60
        $at120 = regularMoments(30);  // 4 en 2 h, 8 en 4 h : cible 120
        $minutes = 60;
        $reads = 0;
        $trace = [];
        foreach (range(1, 12) as $i) {
            $decision = $this->interval->decide(history($minutes, $i % 2 ? $at120 : $at60, new: 2, known: 8, slowerReads: $reads), $this->now);
            [$minutes, $reads] = [$decision->minutes, $decision->slowerReads];
            $trace[] = $minutes;
        }

        expect(array_unique($trace))->toBe([60]);
    });

    it('pose un flux irrégulier sur un palier et l’y garde, lectures pleines ou vides', function (): void {
        // Rafales de 3 articles en 10 minutes toutes les 6 heures, flux de 6 articles (au plus 3 nouveaux entre deux lectures).
        $moments = [];
        foreach (range(0, 27) as $k) {
            $start = $this->now->modify('-'.($k * 6).' hours');
            $moments = [...$moments, $start, $start->modify('+5 minutes'), $start->modify('+10 minutes')];
        }
        $moments = array_values(array_filter($moments, fn (DateTimeImmutable $m): bool => $m <= $this->now));
        $minutes = 720;
        $reads = 0;
        $trace = [];
        foreach (range(1, 20) as $i) {
            $decision = $this->interval->decide(history($minutes, $moments, size: 6, new: $i % 2 ? 3 : 0, known: $i % 2 ? 3 : 6, slowerReads: $reads), $this->now);
            [$minutes, $reads] = [$decision->minutes, $decision->slowerReads];
            $trace[] = $minutes;
        }

        expect($trace[0])->toBe(360)->and(array_unique($trace))->toBe([360]);
    });

    it('reste dans les bornes de la configuration, même avec un intervalle hors bornes', function (int $current, array $moments, int $new, int $known): void {
        $interval = new FetchInterval(new FetchPolicy(30, 240));
        $decision = $interval->decide(history($current, $moments, new: $new, known: $known, slowerReads: 5), $this->now);

        expect($decision->minutes)->toBeGreaterThanOrEqual(30)->toBeLessThanOrEqual(240)
            ->and(in_array($decision->minutes, $interval->policy()->steps, true))->toBeTrue();
    })->with([
        'très actif, perte, intervalle trop court' => [5, regularMoments(1), 10, 0],
        'muet, intervalle trop long' => [1440, [], 0, 10],
        'lent, intervalle hors palier' => [137, regularMoments(1440), 0, 10],
        'actif, intervalle trop long' => [10_000, regularMoments(5), 3, 7],
    ]);

    it('part d’un flux neuf sans historique sans rien changer', function (): void {
        $decision = $this->interval->decide(history(360, [], size: 0, first: true), $this->now);

        expect($decision->minutes)->toBe(360)->and($decision->pace)->toBe(FetchPace::Calm);
    });

    it('donne le même intervalle avant et après un changement d’heure', function (): void {
        $paris = new DateTimeZone('Europe/Paris');
        $before = new DateTimeImmutable('2026-03-29 01:30:00', $paris); // passage à l'heure d'été à 2 h
        $after = $before->modify('+1 hour');                              // 03:30 heure d'été
        $moments = fn (DateTimeImmutable $now): array => array_map(fn (int $i): DateTimeImmutable => $now->setTimestamp($now->getTimestamp() - $i * 600), range(0, 500));

        $a = $this->interval->decide(history(120, $moments($before), new: 3, known: 7), $before);
        $b = $this->interval->decide(history(120, $moments($after), new: 3, known: 7), $after);

        expect($a->minutes)->toBe($b->minutes)->and($a->minutes)->toBe(60);
    });
});

describe('la reprise après erreur', function (): void {
    it('double l’intervalle à chaque erreur, jusqu’à 6 h', function (): void {
        expect($this->interval->afterError(30, 1))->toBe(30)
            ->and($this->interval->afterError(30, 2))->toBe(60)
            ->and($this->interval->afterError(30, 3))->toBe(120)
            ->and($this->interval->afterError(30, 10))->toBe(360);
    });

    it('ne relit jamais plus souvent qu’en temps normal un flux lent en erreur', function (): void {
        expect($this->interval->afterError(720, 1))->toBe(720)
            ->and($this->interval->afterError(720, 4))->toBe(720)
            ->and($this->interval->afterError(5, 1))->toBe(15);
    });

    it('respecte l’attente demandée par le serveur, jusqu’à son plafond', function (): void {
        expect($this->interval->afterError(30, 1, 7200))->toBe(120)
            ->and($this->interval->afterError(30, 1, 61))->toBe(30)        // l'attente normale est déjà plus longue
            ->and($this->interval->afterError(30, 1, 30 * 86400))->toBe(1440)
            ->and($this->interval->afterError(30, 1, 0))->toBe(30);
    });

    it('lit l’en-tête Retry-After', function (): void {
        $now = (new DateTimeImmutable('2026-11-21 12:00:00 UTC'))->getTimestamp();

        expect(FeedFetcher::retryAfter('120', $now))->toBe(120)
            ->and(FeedFetcher::retryAfter(' 3600 ', $now))->toBe(3600)
            ->and(FeedFetcher::retryAfter('Sat, 21 Nov 2026 13:00:00 GMT', $now))->toBe(3600)
            ->and(FeedFetcher::retryAfter('Sat, 21 Nov 2026 11:00:00 GMT', $now))->toBeNull()
            ->and(FeedFetcher::retryAfter('0', $now))->toBeNull()
            ->and(FeedFetcher::retryAfter('', $now))->toBeNull()
            ->and(FeedFetcher::retryAfter('demain', $now))->toBeNull()
            ->and(FeedFetcher::retryAfter('-5', $now))->toBeNull()
            ->and(FeedFetcher::retryAfter('99999999999999999999', $now))->toBe(7 * 86400);
    });
});
