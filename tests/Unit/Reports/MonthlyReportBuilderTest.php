<?php

declare(strict_types=1);

use App\Domain\Reports\MediaReport;
use App\Domain\Reports\MonthlyReportBuilder;
use App\Domain\Reports\MonthRow;
use App\Domain\Reports\ReportMonth;

function reportDay(string $date, int $clicks, int $newsletter = 0): array
{
    return ['date' => $date, 'clicks' => $clicks, 'newsletter_clicks' => $newsletter];
}

/** @return list<array{string, bool, string, string, string}> mois, partiel, articles, infolettre, lettres */
function reportCells(MediaReport $report): array
{
    return array_map(static fn (MonthRow $r): array => [
        $r->month->key(), $r->partial, $r->articleClicks->text(), $r->newsletterClicks->text(), $r->letters->text(),
    ], $report->rows);
}

function buildReport(array $daily, array $letters, string $current, int $months = 6, int $threshold = 10, ?string $since = '2020-01'): MediaReport
{
    return (new MonthlyReportBuilder)->build($daily, $letters, ReportMonth::fromKey($current), $months, $threshold, $since === null ? null : ReportMonth::fromKey($since));
}

it('additionne les jours par mois civil, le plus récent d’abord, le mois en cours marqué partiel', function (): void {
    $report = buildReport([
        reportDay('2026-10-01', 4, 1), reportDay('2026-10-15', 4), reportDay('2026-10-31', 4, 9),
        reportDay('2026-11-01', 30, 12), reportDay('2026-11-24', 5),
    ], ['2026-10' => 40, '2026-11' => 12], '2026-11', months: 3);

    expect(reportCells($report))->toBe([
        ['2026-11', true, '35', '12', '12'],
        ['2026-10', false, '12', '10', '40'],
        ['2026-09', false, 'moins de 10', 'moins de 10', 'moins de 10'],
    ]);
});

it('applique le seuil aux bords : seuil moins un, pile, plus un', function (int $clicks, string $text): void {
    $report = buildReport([reportDay('2026-10-10', $clicks, $clicks)], ['2026-10' => $clicks], '2026-11', months: 2);

    expect($report->row(ReportMonth::fromKey('2026-10'))?->articleClicks->text())->toBe($text)
        ->and($report->row(ReportMonth::fromKey('2026-10'))?->newsletterClicks->text())->toBe($text)
        ->and($report->row(ReportMonth::fromKey('2026-10'))?->letters->text())->toBe($text);
})->with([[9, 'moins de 10'], [10, '10'], [11, '11'], [0, 'moins de 10']]);

it('applique le seuil au total du mois, pas à chaque jour', function (): void {
    // Dix jours à un clic : chaque jour est sous le seuil, le mois l'atteint.
    $daily = array_map(static fn (int $d): array => reportDay(sprintf('2026-10-%02d', $d), 1), range(1, 10));

    expect(buildReport($daily, [], '2026-11', months: 2)->row(ReportMonth::fromKey('2026-10'))?->articleClicks->text())->toBe('10');
});

it('compte le dernier jour de chaque mois dans son mois', function (string $current, string $last, string $next): void {
    $report = buildReport([reportDay($last, 10), reportDay($next, 20)], [], $current, months: 2);
    $month = ReportMonth::fromDate($last);

    expect($report->row($month)?->articleClicks->text())->toBe('10')
        ->and($report->row($month->next())?->articleClicks->text())->toBe('20');
})->with([
    'février de 28 jours' => ['2027-03', '2027-02-28', '2027-03-01'],
    'février de 29 jours' => ['2028-03', '2028-02-29', '2028-03-01'],
    'mois de 30 jours' => ['2027-05', '2027-04-30', '2027-05-01'],
    'mois de 31 jours' => ['2027-02', '2027-01-31', '2027-02-01'],
    'fin d’année' => ['2027-01', '2026-12-31', '2027-01-01'],
]);

it('garde N mois, et rien d’autre', function (): void {
    $report = buildReport([reportDay('2026-04-30', 99), reportDay('2026-05-01', 15)], [], '2026-10', months: 6);

    expect(array_column(reportCells($report), 0))->toBe(['2026-10', '2026-09', '2026-08', '2026-07', '2026-06', '2026-05'])
        ->and($report->row(ReportMonth::fromKey('2026-05'))?->articleClicks->text())->toBe('15');
});

it('remonte sur l’année précédente', function (): void {
    expect(array_column(reportCells(buildReport([], [], '2027-02', months: 4)), 0))->toBe(['2027-02', '2027-01', '2026-12', '2026-11']);
});

it('propose aussi 12 mois', function (): void {
    expect(buildReport([], [], '2027-10', months: 12)->rows)->toHaveCount(12);
});

it('borne le nombre de mois entre 1 et 24', function (int $asked, int $rows): void {
    expect(buildReport([], [], '2030-06', months: $asked)->rows)->toHaveCount($rows);
})->with([[0, 1], [-5, 1], [1, 1], [24, 24], [100, 24]]);

it('ignore les jours hors de la période, y compris datés dans le futur', function (): void {
    $report = buildReport([reportDay('2026-12-01', 50), reportDay('2025-01-15', 50), reportDay('2026-11-02', 10)], ['2026-12' => 50, '2025-01' => 50], '2026-11', months: 2);

    expect(reportCells($report))->toBe([
        ['2026-11', true, '10', 'moins de 10', 'moins de 10'],
        ['2026-10', false, 'moins de 10', 'moins de 10', 'moins de 10'],
    ]);
});

it('ne remonte pas avant le premier mois où l’instance a compté quelque chose', function (): void {
    expect(array_column(reportCells(buildReport([], [], '2026-12', months: 6, since: '2026-11')), 0))->toBe(['2026-12', '2026-11']);
});

it('montre au moins le mois en cours, même sans aucune donnée nulle part', function (): void {
    $report = buildReport([], [], '2026-11', months: 6, since: null);

    expect(reportCells($report))->toBe([['2026-11', true, 'moins de 10', 'moins de 10', 'moins de 10']]);
});

it('garde le mois en cours si le premier mois compté est dans le futur (horloge décalée)', function (): void {
    expect(array_column(reportCells(buildReport([], [], '2026-11', since: '2027-01')), 0))->toBe(['2026-11']);
});

it('montre un média sans aucune donnée avec des cases toutes masquées, sans zéro', function (): void {
    $report = buildReport([], [], '2026-11', months: 3);

    expect($report->rows)->toHaveCount(3);
    foreach (reportCells($report) as $row) {
        expect(array_slice($row, 2))->toBe(['moins de 10', 'moins de 10', 'moins de 10']);
    }
});

it('marque seulement le mois en cours comme partiel', function (): void {
    expect(array_column(reportCells(buildReport([], [], '2026-11', months: 3)), 1))->toBe([true, false, false]);
});

it('suit le seuil demandé, jamais sous 1', function (): void {
    expect(buildReport([reportDay('2026-11-02', 3)], [], '2026-11', months: 1, threshold: 3)->rows[0]->articleClicks->text())->toBe('3')
        ->and(buildReport([reportDay('2026-11-02', 2)], [], '2026-11', months: 1, threshold: 3)->rows[0]->articleClicks->text())->toBe('moins de 3')
        ->and(buildReport([], [], '2026-11', months: 1, threshold: 0)->threshold)->toBe(1);
});

it('refuse un jour mal formé ou un compteur négatif plutôt que de se tromper en silence', function (array $daily, array $letters): void {
    expect(fn () => buildReport($daily, $letters, '2026-11'))->toThrow(InvalidArgumentException::class);
})->with([
    'jour impossible' => [[reportDay('2026-02-30', 1)], []],
    'jour avec heure' => [[reportDay('2026-11-02 00:00:00', 1)], []],
    'clics négatifs' => [[reportDay('2026-11-02', -1)], []],
    'lettres négatives' => [[], ['2026-11' => -2]],
]);

it('ne dépend pas du lecteur : mêmes compteurs, même rapport', function (): void {
    $daily = [reportDay('2026-11-02', 12, 3), reportDay('2026-10-09', 40)];

    expect(reportCells(buildReport($daily, ['2026-11' => 20], '2026-11')))->toBe(reportCells(buildReport(array_reverse($daily), ['2026-11' => 20], '2026-11')));
});
