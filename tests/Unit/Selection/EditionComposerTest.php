<?php

declare(strict_types=1);

use App\Domain\Selection\ArticleCard;
use App\Domain\Selection\ComposedEdition;
use App\Domain\Selection\DiscoverOption;
use App\Domain\Selection\DiversityPicker;
use App\Domain\Selection\EditionComposer;
use App\Domain\Selection\ReaderSettings;
use App\Enums\ContentFormat;
use App\Enums\Frequency;
use App\Enums\Paywalled;

const BASTA = 1;
const MEDIAPART = 2;
const ALL_THEMES = ['ecologie-et-climat', 'social-et-travail', 'politique-et-institutions', 'luttes-et-mouvements', 'international', 'culture-et-idees'];

function card(int $id, int $media, array $themes, array $overrides = []): ArticleCard
{
    return new ArticleCard(...($overrides + [
        'id' => $id, 'mediaId' => $media, 'mediaCountry' => 'FR', 'themes' => $themes, 'regions' => [],
        'format' => ContentFormat::Article, 'paywalled' => Paywalled::No, 'isInvestigation' => false,
        'hasImage' => false, 'firstSeenAt' => new DateTimeImmutable(sprintf('2026-11-20 %02d:%02d', 6 + intdiv($id, 60) % 17, $id % 60)),
    ]));
}

/** Jeu d'articles fixe d'une journée : 15 médias, 6 thèmes, une région, formats et statuts variés. */
function fixedArticles(): array
{
    return [
        // Basta (média 1), prioritaire du profil 1 : trois articles sur l'écologie et le social
        card(1, BASTA, ['ecologie-et-climat']), card(2, BASTA, ['ecologie-et-climat'], ['hasImage' => true]), card(3, BASTA, ['social-et-travail']),
        // Mediapart (média 2), payant
        card(4, MEDIAPART, ['politique-et-institutions'], ['paywalled' => Paywalled::Yes]), card(5, MEDIAPART, ['ecologie-et-climat'], ['paywalled' => Paywalled::Yes]),
        // Un média prolifique (3) : dix articles d'écologie
        ...array_map(fn (int $i) => card(100 + $i, 3, ['ecologie-et-climat']), range(1, 10)),
        // Médias 4 à 9 : un ou deux articles chacun
        card(10, 4, ['ecologie-et-climat', 'social-et-travail'], ['hasImage' => true]), card(11, 5, ['social-et-travail']),
        card(12, 6, ['social-et-travail'], ['format' => ContentFormat::Podcast]), card(13, 7, ['luttes-et-mouvements']),
        card(14, 8, ['politique-et-institutions'], ['isInvestigation' => true]), card(15, 9, ['international']),
        card(16, 9, ['culture-et-idees'], ['format' => ContentFormat::Video]),
        // Médias locaux d'Auvergne-Rhône-Alpes (10, 11)
        card(20, 10, ['culture-et-idees'], ['regions' => ['auvergne-rhone-alpes']]), card(21, 10, ['luttes-et-mouvements'], ['regions' => ['auvergne-rhone-alpes']]),
        card(22, 11, [], ['regions' => ['auvergne-rhone-alpes']]),
        // Médias étrangers : belge (12), tunisien (13), international (14)
        card(30, 12, ['social-et-travail'], ['mediaCountry' => 'BE']), card(31, 13, ['international'], ['mediaCountry' => 'TN']),
        card(32, 14, ['international'], ['mediaCountry' => 'INT']),
        // Une revue (15)
        card(40, 15, ['culture-et-idees'], ['format' => ContentFormat::Magazine]),
    ];
}

function profile(int $index): ReaderSettings
{
    $profiles = json_decode((string) file_get_contents(dirname(__DIR__, 3).'/data/profils-exemple.json'), true);

    return ReaderSettings::fromProfile($profiles[$index], ['basta' => BASTA, 'mediapart' => MEDIAPART]);
}

function compose(ReaderSettings $settings, array $articles = [], array $discover = [], ?string $message = null): ComposedEdition
{
    return (new EditionComposer)->compose($settings, $articles ?: fixedArticles(), '2026-11-21 07:00', ALL_THEMES, [], $discover, $message);
}

function sectionIds(ComposedEdition $edition): array
{
    $out = [];
    foreach ($edition->sections as $section) {
        $out[$section->kind.':'.$section->slug] = array_map(fn (ArticleCard $c) => $c->id, $section->items);
    }

    return $out;
}

describe('profil 1 : quotidien, deux thèmes, Basta en priorité', function (): void {
    beforeEach(function (): void {
        $this->edition = compose(profile(0), [], [new DiscoverOption(7, ['luttes-et-mouvements']), new DiscoverOption(50, ['ecologie-et-climat']), new DiscoverOption(4, ['social-et-travail'])]);
        $this->sections = sectionIds($this->edition);
    });

    it('a une rubrique par thème, dans l’ordre du lecteur', function (): void {
        expect(array_keys($this->sections))->toBe(['theme:ecologie-et-climat', 'theme:social-et-travail']);
    });

    it('place chaque article dans une seule rubrique, la première qui lui convient', function (): void {
        $all = array_merge(...array_values($this->sections));

        expect($all)->toBe(array_values(array_unique($all)))
            ->and($this->sections['theme:social-et-travail'])->not->toContain(10);
    });

    it('reprend tous les articles de Basta, et un seul article des autres médias par rubrique', function (): void {
        $ecology = collect($this->edition->sections[0]->items);

        expect($ecology->where('mediaId', BASTA)->pluck('id')->sort()->values()->all())->toBe([1, 2])
            ->and($ecology->where('mediaId', 3))->toHaveCount(1)
            ->and($this->sections['theme:social-et-travail'])->toContain(3);
    });

    it('applique les formats choisis : podcast oui, vidéo non', function (): void {
        $all = array_merge(...array_values($this->sections));

        expect($all)->toContain(12)->not->toContain(16);
    });

    it('met en tête un article avec image, en tête de sa rubrique', function (): void {
        expect($this->edition->lead?->hasImage)->toBeTrue()
            ->and($this->edition->sections[0]->items[0])->toBe($this->edition->lead);
    });

    it('propose un média à découvrir de ses thèmes, absent de l’édition', function (): void {
        expect($this->edition->discoverMediaId)->toBe(50);
    });
});

describe('profil 2 : biquotidien, une région', function (): void {
    beforeEach(function (): void {
        $this->edition = compose(profile(1));
        $this->sections = sectionIds($this->edition);
    });

    it('ajoute la rubrique locale après les thèmes', function (): void {
        expect(array_keys($this->sections))->toBe(['theme:luttes-et-mouvements', 'theme:politique-et-institutions', 'region:auvergne-rhone-alpes']);
    });

    it('range dans la rubrique locale les articles locaux qui n’ont pas trouvé place dans un thème', function (): void {
        expect($this->sections['region:auvergne-rhone-alpes'])->toEqualCanonicalizing([20, 22])
            ->and($this->sections['theme:luttes-et-mouvements'])->toContain(21);
    });

    it('respecte le volume maximum', function (): void {
        expect($this->edition->articleCount())->toBeLessThanOrEqual(10);
    });
});

describe('profil 3 : hebdomadaire, tous les thèmes, sans payants', function (): void {
    beforeEach(function (): void {
        $this->edition = compose(profile(2));
        $this->sections = sectionIds($this->edition);
        $this->all = array_merge(...array_values($this->sections));
    });

    it('écarte les articles payants et le média exclu', function (): void {
        expect($this->all)->not->toContain(4)->not->toContain(5);
    });

    it('écarte aussi un article dont on ne sait pas s’il est libre (média mixte sans marqueur)', function (): void {
        $articles = [...fixedArticles(), card(50, 16, ['international'], ['paywalled' => Paywalled::Unknown])];
        $edition = compose(profile(2), $articles);

        expect(array_merge(...array_values(sectionIds($edition))))->not->toContain(50);
    });

    it('garde les pays choisis et les médias internationaux, pas les autres', function (): void {
        expect($this->all)->toContain(30)->toContain(32)->not->toContain(31);
    });

    it('range les thèmes du plus fourni au moins fourni', function (): void {
        expect(array_keys($this->sections)[0])->toBe('theme:ecologie-et-climat');
    });

    it('n’a jamais deux articles d’un même média dans une rubrique', function (): void {
        foreach ($this->edition->sections as $section) {
            $media = array_map(fn (ArticleCard $c) => $c->mediaId, $section->items);
            expect($media)->toBe(array_values(array_unique($media)));
        }
    });
});

it('donne une place au moins à chaque rubrique non vide, dans l’ordre, tant qu’il en reste', function (): void {
    $settings = new ReaderSettings(Frequency::Daily, ALL_THEMES, [], [], [], false, false, 3);

    expect(compose($settings)->articleCount())->toBe(3)
        ->and(count(compose($settings)->sections))->toBe(3);
});

it('répartit le volume au prorata de ce que chaque rubrique peut fournir', function (): void {
    $settings = new ReaderSettings(Frequency::Daily, ['ecologie-et-climat', 'international'], [], [], [], false, false, 6);
    $articles = [
        ...array_map(fn (int $m) => card($m, $m, ['ecologie-et-climat']), range(1, 12)),
        ...array_map(fn (int $m) => card(100 + $m, 100 + $m, ['international']), range(1, 3)),
    ];

    $sections = sectionIds(compose($settings, $articles));

    expect(count($sections['theme:ecologie-et-climat']))->toBeGreaterThan(count($sections['theme:international']))
        ->and(array_sum(array_map('count', $sections)))->toBe(6);
});

it('donne une édition vide, sans média à découvrir ni mot de La Crue, quand rien ne correspond', function (): void {
    $settings = new ReaderSettings(Frequency::Daily, ['sport-et-grand-air'], [], [], [], false, false, 20);
    $edition = compose($settings, [], [new DiscoverOption(50, ['sport-et-grand-air'])], 'Bonjour !');

    expect($edition->isEmpty())->toBeTrue()
        ->and($edition->discoverMediaId)->toBeNull()
        ->and($edition->projectMessage)->toBeNull();
});

it('ne garde que les enquêtes quand le lecteur le demande', function (): void {
    $settings = new ReaderSettings(Frequency::Daily, [], [], [], [], true, false, 20);

    expect(compose($settings)->articleIds())->toBe([14]);
});

it('transmet le mot de La Crue et compte articles et médias', function (): void {
    $edition = compose(profile(0), [], [], 'Merci de nous lire.');

    expect($edition->projectMessage)->toBe('Merci de nous lire.')
        ->and($edition->mediaCount())->toBeLessThanOrEqual($edition->articleCount());
});

it('donne la même édition pour les mêmes réglages et les mêmes articles', function (): void {
    expect(sectionIds(compose(profile(2))))->toBe(sectionIds(compose(profile(2), array_reverse(fixedArticles()))));
});

it('lit les profils de test en français', function (): void {
    $weekly = profile(2);

    expect($weekly->frequency)->toBe(Frequency::Weekly)
        ->and($weekly->themes)->toBe([])
        ->and($weekly->formats)->toContain(ContentFormat::Magazine)
        ->and($weekly->excludedMediaIds)->toBe([MEDIAPART])
        ->and(profile(0)->priorityMediaIds)->toBe([BASTA]);
});

it('limite un média prioritaire à environ 15 % de la lettre, toutes rubriques confondues', function (): void {
    // Un média prioritaire très prolifique dans trois rubriques, et de nombreux autres médias.
    $cards = [];
    $id = 1;
    foreach (['politique-et-institutions', 'social-et-travail', 'justice-police-et-libertes'] as $theme) {
        foreach (range(1, 6) as $i) {
            $cards[] = new ArticleCard($id++, 999, 'FR', [$theme], [], ContentFormat::Article, Paywalled::No, false, false, new DateTimeImmutable('2026-11-23 0'.($i % 9).':00'));
        }
        foreach (range(1, 8) as $m) {
            $cards[] = new ArticleCard($id++, $m * 10 + strlen($theme), 'FR', [$theme], [], ContentFormat::Article, Paywalled::No, false, false, new DateTimeImmutable('2026-11-23 04:00'));
        }
    }
    $settings = new ReaderSettings(Frequency::Daily, ['politique-et-institutions', 'social-et-travail', 'justice-police-et-libertes'], [], [], [], false, false, 20, [999]);
    $composer = new EditionComposer(new DiversityPicker(priorityLetterSharePercent: 15));

    $edition = $composer->compose($settings, $cards, '2026-11-23 07:00', ['politique-et-institutions', 'social-et-travail', 'justice-police-et-libertes'], at: new DateTimeImmutable('2026-11-23 06:00'));
    $fromPriority = 0;
    foreach ($edition->sections as $section) {
        foreach ($section->items as $item) {
            $fromPriority += $item->mediaId === 999 ? 1 : 0;
        }
    }

    // 3 places prioritaires (15 % de 20) ; ensuite, il redevient un média comme les autres : au plus un
    // article tiré au sort dans une rubrique restante. Sans plafond, il en aurait 8 ou plus.
    expect($edition->articleCount())->toBe(20)->and($fromPriority)->toBeGreaterThanOrEqual(3)->toBeLessThanOrEqual(4);
});
