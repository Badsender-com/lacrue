<?php

declare(strict_types=1);

use App\Domain\Mail\LetterTexts;

$labels = ['Écologie et climat', 'Social et travail', 'Local : Bretagne'];
$many = ['Écologie et climat', 'Social et travail', 'International', 'Santé', 'Culture et idées', 'Local : Bretagne', 'Local : Normandie'];

it('donne en titre le nombre de médias, sans répéter l’objet ni le préentête', function (int $media, string $expected): void {
    expect((new LetterTexts)->title($media))->toBe($expected);
})->with([
    'plusieurs' => [16, 'Le niveau monte : 16 médias à lire à la source'],
    'un seul' => [1, 'Le niveau monte : 1 média à lire à la source'],
    'aucun' => [0, 'Pas d’article aujourd’hui'],
]);

it('nomme en objet autant de médias que la longueur le permet, puis compte les autres', function (array $names, string $expected): void {
    expect((new LetterTexts)->subject($names))->toBe($expected);
})->with([
    'trois noms courts' => [['Mediapart', 'Narval', 'Bon Pote', 'Vert', 'Basta!'], 'Mediapart, Narval, Bon Pote et 2 autres médias'],
    'noms longs : deux' => [['The Conversation France', 'La Relève et la Peste', 'Vert', 'Basta!'], 'The Conversation France et 3 autres médias'],
    'un autre au singulier' => [['Mediapart', 'Narval', 'Le Monde diplomatique', 'Hors-Série'], 'Mediapart, Narval et 2 autres médias'],
    'tous nommés' => [['Vert', 'Basta!', 'Blast'], 'Vert, Basta! et Blast'],
    'deux médias' => [['Vert', 'Basta!'], 'Vert et Basta!'],
    'un seul' => [['Vert'], 'Vert'],
    'reste un' => [['Mediapart', 'Narval', 'Bon Pote', 'Vert'], 'Mediapart, Narval, Bon Pote et 1 autre média'],
    'aucun' => [[], 'Pas d’article pour vos choix aujourd’hui'],
]);

it('reste sous la longueur visée dès qu’il y a deux noms', function (): void {
    foreach ([['Le Canard enchaîné', 'The Conversation France', 'Vert'], ['Mediapart', 'Narval', 'Bon Pote', 'Vert']] as $names) {
        $subject = (new LetterTexts)->subject($names);
        expect(str_contains($subject, ', ') || str_contains($subject, ' et ') ? mb_strlen($subject) : 0)->toBeLessThanOrEqual(LetterTexts::SUBJECT_LENGTH);
    }
});

it('écrit le préentête avec les rubriques et le nombre d’articles', function (array $labels, int $articles, string $expected): void {
    expect((new LetterTexts)->preheader($labels, $articles))->toBe($expected);
})->with([
    [$labels, 34, 'Écologie, social et local : 34 articles'],
    [['Santé'], 1, 'Santé : 1 article'],
    [['Local : Bretagne', 'Local : Normandie'], 3, 'Local : 3 articles'],
    [$many, 40, 'Écologie, social, international et 3 autres : 40 articles'],
    [[], 0, 'Aucun article ne correspond à vos choix parmi les publications des derniers jours'],
]);

it('écrit le préentête de la première lettre : le contenu, puis l’effacement sans confirmation', function () use ($labels): void {
    expect((new LetterTexts)->welcomePreheader($labels, 34, 7))
        ->toBe('Écologie, social et local : 34 articles. Sans confirmation sous 7 jours, nous effaçons votre adresse.');
});

it('écrit le sommaire en une phrase, sans répéter les nombres du bandeau', function (): void {
    expect((new LetterTexts)->summaryLead())->toBe('Bonjour, au sommaire :');
});

it('sépare le libellé « Local » du nom de la région', function (string $label, ?string $kicker, string $name): void {
    expect((new LetterTexts)->sectionParts($label))->toBe(['kicker' => $kicker, 'name' => $name]);
})->with([
    ['Local : Bretagne', 'Local', 'Bretagne'],
    ['Écologie et climat', null, 'Écologie et climat'],
]);

it('accorde le nombre d’articles d’une rubrique', function (int $n, string $expected): void {
    expect((new LetterTexts)->articleCount($n))->toBe($expected);
})->with([[1, '1 article'], [4, '4 articles']]);

it('nomme quatre rubriques au plus dans le sommaire, puis compte les autres', function (array $parts, string $expected): void {
    expect((new LetterTexts)->summary($parts))->toBe($expected);
})->with([
    'une' => [['A (1)'], 'A (1).'],
    'deux' => [['A (1)', 'B (2)'], 'A (1) et B (2).'],
    'quatre' => [['A', 'B', 'C', 'D'], 'A, B, C et D.'],
    'cinq' => [['A', 'B', 'C', 'D', 'E'], 'A, B, C, D et 1 autre.'],
    'quatorze' => [array_map(static fn (int $i): string => "R{$i}", range(1, 14)), 'R1, R2, R3, R4 et 10 autres.'],
    'aucune' => [[], ''],
]);
