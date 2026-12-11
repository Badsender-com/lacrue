<?php

declare(strict_types=1);

use App\Domain\Feeds\Diagnostic\Criterion;
use App\Domain\Feeds\Diagnostic\DiagnosticLevel;
use App\Domain\Feeds\Diagnostic\DiagnosticPresenter;

it('ne cite WordPress que pour un site WordPress', function (?string $cms, bool $wordpress): void {
    $advice = app(DiagnosticPresenter::class)->criterion(new Criterion('depth', DiagnosticLevel::Improve, 'few', ['items' => 4, 'cms' => $cms]))['advice'];

    expect($advice)->toContain('10 à 20 derniers articles')
        ->and(str_contains($advice, 'WordPress'))->toBe($wordpress);
})->with([
    'WordPress' => ['wordpress', true],
    'WordPress écrit comme en base' => ['WordPress', true],
    'SPIP' => ['spip', false],
    'inconnu' => [null, false],
]);
