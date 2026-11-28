<?php

declare(strict_types=1);

use App\Domain\Feeds\Diagnostic\Criterion;
use App\Domain\Feeds\Diagnostic\Diagnostic;
use App\Domain\Feeds\Diagnostic\DiagnosticLevel as L;
use App\Domain\Feeds\Diagnostic\DiagnosticStatus;
use App\Domain\Feeds\Diagnostic\QualityScore;

function diagnosticOf(array $levels): Diagnostic
{
    $criteria = [];
    foreach ([...array_keys(QualityScore::WEIGHTS), 'image', 'newsletter'] as $key) {
        [$level, $outcome] = $levels[$key] ?? [L::Good, 'ok'];
        $criteria[] = new Criterion($key, $level, $outcome);
    }

    return new Diagnostic(DiagnosticStatus::Included, null, $criteria);
}

beforeEach(function (): void {
    $this->score = new QualityScore;
});

it('a une grille de 100 points', function (): void {
    expect(array_sum(QualityScore::WEIGHTS))->toBe(100);
});

it('donne 100 à un flux sans défaut, et ne note pas les choix du média', function (): void {
    expect($this->score->score(diagnosticOf([])))->toBe(100)
        ->and($this->score->score(diagnosticOf(['image' => [L::Info, 'none'], 'newsletter' => [L::Info, 'none'], 'excerpt' => [L::Info, 'full_text']])))->toBe(100);
});

it('retire 60 % des points d’un critère à améliorer', function (): void {
    // catégories : 18 points, 40 % gardés → 100 - 10,8 = 89
    expect($this->score->score(diagnosticOf(['categories' => [L::Improve, 'scattered']])))->toBe(89)
        ->and($this->score->score(diagnosticOf(['conditional' => [L::Improve, 'none'], 'guid' => [L::Improve, 'missing']])))->toBe(93);
});

it('plafonne à 39 un flux bloqué, même bon par ailleurs', function (): void {
    expect($this->score->score(diagnosticOf(['alive' => [L::Blocking, 'silent']])))->toBe(39)
        ->and($this->score->score(diagnosticOf(['readable' => [L::Blocking, 'html_page'], 'alive' => [L::Info, 'unknown']])))->toBeLessThan(40);
});

it('ne compte pas les critères pas encore observés', function (): void {
    $notObserved = [];
    foreach (['depth', 'excerpt', 'categories', 'dates', 'guid', 'tracking', 'conditional', 'paywall'] as $key) {
        $notObserved[$key] = [L::Info, 'not_observed'];
    }

    expect($this->score->score(diagnosticOf($notObserved)))->toBe(100);
});

it('donne 0 sans flux', function (): void {
    expect($this->score->score(new Diagnostic(DiagnosticStatus::NotIncluded, null, [new Criterion('feed', L::Blocking, 'missing')])))->toBe(0);
});

it('qualifie le score en mots', function (int $score, string $label): void {
    expect($this->score->label($score))->toBe($label);
})->with([[100, 'Très bon'], [85, 'Très bon'], [70, 'Bon'], [50, 'À améliorer'], [39, 'Insuffisant'], [0, 'Insuffisant']]);
