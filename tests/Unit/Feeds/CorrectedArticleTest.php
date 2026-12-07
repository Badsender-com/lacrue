<?php

declare(strict_types=1);

use App\Domain\Feeds\CorrectedArticle;

it('reconnaît un titre corrigé, pas deux articles proches', function (string $old, string $new, bool $same): void {
    expect((new CorrectedArticle)->sameArticle($old, $new))->toBe($same);
})->with([
    'nom corrigé' => ['Cher Robert Mesnard – Boxing Day #105', 'Cher Robert Ménard – Boxing Day #105', true],
    'coquille' => ['Féminister les politiques agricoles', 'Féminiser les politiques agricoles', true],
    'précision retirée' => ['« Noirs et arabes, nous sommes devenus des cibles » : L’alerte d’Aly Diouara (LFI)', '« Noirs et arabes, nous sommes devenus des cibles » : l’alerte d’Aly Diouara', true],
    'deux épisodes d’une série' => ['Autisme, de l’autre côté du spectre – 3 : Loë', 'Autisme, de l’autre côté du spectre – 2 : Lea', false],
    'deux numéros' => ['Boxing Day #105 : la semaine', 'Boxing Day #106 : la semaine', false],
    'deux sujets' => ['Procès pour corruption : un colon au tribunal', 'Cher Robert Ménard – Boxing Day #105', false],
    'titres courts identiques' => ['Édito', 'Édito', true],
    'titres courts différents' => ['Édito', 'Éditos', false],
]);
