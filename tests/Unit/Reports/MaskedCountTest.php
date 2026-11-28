<?php

declare(strict_types=1);

use App\Domain\Reports\MaskedCount;

it('n’affiche un nombre qu’à partir du seuil', function (int $value, bool $shown, string $text): void {
    $count = new MaskedCount($value, 10);

    expect($count->isShown())->toBe($shown)
        ->and($count->text())->toBe($text);
})->with([
    'zéro' => [0, false, 'moins de 10'],
    'un' => [1, false, 'moins de 10'],
    'seuil moins un' => [9, false, 'moins de 10'],
    'pile le seuil' => [10, true, '10'],
    'seuil plus un' => [11, true, '11'],
    'milliers' => [1234, true, "1\u{202F}234"],
    'millions' => [1234567, true, "1\u{202F}234\u{202F}567"],
]);

it('ne révèle jamais la valeur exacte sous le seuil', function (): void {
    $texts = array_map(static fn (int $n): string => (new MaskedCount($n, 10))->text(), range(0, 9));

    expect(array_unique($texts))->toBe(['moins de 10']);
});

it('suit le seuil configuré, jamais sous 1', function (int $threshold, int $value, string $text): void {
    expect((new MaskedCount($value, $threshold))->text())->toBe($text);
})->with([
    'seuil 5, à 4' => [5, 4, 'moins de 5'],
    'seuil 5, à 5' => [5, 5, '5'],
    'seuil 1 : tout est montré, zéro compris' => [1, 0, '0'],
    'seuil 0 ramené à 1' => [0, 0, '0'],
    'seuil négatif ramené à 1' => [-3, 2, '2'],
    'seuil 20, à 19' => [20, 19, 'moins de 20'],
]);

it('refuse un compteur négatif', function (): void {
    expect(fn () => new MaskedCount(-1, 10))->toThrow(InvalidArgumentException::class);
});

it('ne propose aucun accès à la valeur brute', function (): void {
    $public = array_map(static fn (ReflectionProperty $p): string => $p->getName(), (new ReflectionClass(MaskedCount::class))->getProperties(ReflectionProperty::IS_PUBLIC));

    expect($public)->toBe([]);
});
