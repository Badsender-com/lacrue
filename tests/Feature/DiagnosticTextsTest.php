<?php

declare(strict_types=1);

use App\Domain\Feeds\Diagnostic\Criterion;
use App\Domain\Feeds\Diagnostic\DiagnosticLevel;
use App\Domain\Feeds\Diagnostic\DiagnosticPresenter;

// Chaque cas que le diagnostic peut produire doit avoir son texte en français.
it('a un texte pour chaque cas du diagnostic', function (string $key, string $outcome): void {
    $text = app(DiagnosticPresenter::class)->criterion(new Criterion($key, DiagnosticLevel::Improve, $outcome, [
        'items' => 10, 'errors' => 3, 'status' => 404, 'days' => 200, 'last' => '01/05/2026', 'count' => 4,
        'empty' => 6, 'full' => 7, 'with' => 3, 'share' => 30, 'distinct' => 80, 'classified' => 50, 'stable' => 20,
        'missing' => 2, 'future' => 1, 'same' => 5, 'unordered' => 2, 'without' => 3, 'paid' => 2, 'free' => 1, 'platforms' => 'YouTube', 'busiest' => 13,
    ]));

    expect($text['label'])->not->toStartWith('diagnostic.')
        ->and($text['text'])->not->toStartWith('diagnostic.')
        ->and($text['text'])->not->toMatch('/:[a-z]+\b/')  // aucune variable laissée sans valeur
        ->and($text['advice'])->not->toStartWith('diagnostic.')
        ->and($text['text'] ?? '')->not->toContain('—');
})->with(function (): array {
    $criteria = require dirname(__DIR__, 2).'/lang/fr/diagnostic.php'; // le jeu de données est lu avant le démarrage de l’application
    $cases = [];
    foreach ($criteria['criteria'] as $key => $entries) {
        foreach (array_keys($entries) as $outcome) {
            if ($outcome !== 'label') {
                $cases["{$key}.{$outcome}"] = [$key, $outcome];
            }
        }
    }

    return $cases;
});

it('couvre tous les cas que le code peut produire', function (): void {
    $code = (string) file_get_contents(app_path('Domain/Feeds/Diagnostic/FeedDiagnostic.php'));
    preg_match_all("/new Criterion\\('(\\w+)', DiagnosticLevel::\\w+, '(\\w+)'/", $code, $direct, PREG_SET_ORDER);
    $texts = require base_path('lang/fr/diagnostic.php');

    foreach ($direct as [, $key, $outcome]) {
        expect($texts['criteria'][$key][$outcome] ?? null)->not->toBeNull("{$key}.{$outcome}");
    }
    foreach (['html_page', 'not_found', 'empty_body', 'invalid_xml', 'forbidden', 'unreachable', 'other'] as $cause) {
        expect($texts['criteria']['readable'][$cause] ?? null)->not->toBeNull("readable.{$cause}");
    }
});

it('donne le nom de l’instance dans les textes', function (): void {
    config(['lacrue.instance_name' => 'La Vague']);

    $text = app(DiagnosticPresenter::class)->criterion(new Criterion('tracking', DiagnosticLevel::Improve, 'present', ['count' => 3, 'items' => 10]));

    expect($text['text'])->toContain('La Vague');
});
