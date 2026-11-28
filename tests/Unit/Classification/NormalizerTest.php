<?php

declare(strict_types=1);

use App\Domain\Classification\Normalizer;

it('met en minuscules, retire les accents et la ponctuation', function (string $input, string $expected): void {
    expect((new Normalizer)->normalize($input))->toBe($expected);
})->with([
    ['Répression - Prisons', 'repression prisons'],
    ['Non classé', 'non classe'],
    ['À la une', 'a la une'],
    ['Île-de-France', 'ile de france'],
    ['Restos du Cœur', 'restos du coeur'],
    ["L'Œil de Mediacités", 'l oeil de mediacites'],
    ['  Écologie   &   climat ! ', 'ecologie climat'],
    ['4. Dossier', '4 dossier'],
    ['', ''],
]);
