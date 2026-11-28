<?php

declare(strict_types=1);

use App\Domain\Subscriptions\Timezones;

describe('la liste proposée', function (): void {
    it('propose une liste courte et lisible, Paris en premier', function (): void {
        expect(Timezones::proposed())->toBe([
            'Europe/Paris' => 'France métropolitaine',
            'Europe/Brussels' => 'Belgique',
            'Europe/Zurich' => 'Suisse',
            'America/Toronto' => 'Québec (Montréal)',
            'Africa/Tunis' => 'Tunisie (Tunis)',
            'Africa/Algiers' => 'Algérie (Alger)',
            'Africa/Casablanca' => 'Maroc (Casablanca)',
            'America/Guadeloupe' => 'Guadeloupe',
            'America/Martinique' => 'Martinique',
            'America/Cayenne' => 'Guyane',
            'Indian/Reunion' => 'La Réunion',
            'Indian/Mayotte' => 'Mayotte',
        ]);
    });

    it('n’affiche jamais un fuseau inconnu de PHP, même mal configuré', function (): void {
        config(['lacrue.timezones' => ['Mars/Olympus' => ['label' => 'Mars'], 'Europe/Paris' => ['label' => 'Paris']]]);

        expect(Timezones::proposed())->toBe(['Europe/Paris' => 'Paris']);
    });

    it('propose les autres fuseaux IANA sans répéter ceux de la liste courte', function (): void {
        $others = Timezones::others();

        expect($others)->toContain('Asia/Tokyo')->toContain('America/New_York')
            ->and($others)->not->toContain('Europe/Paris')
            ->and($others)->not->toContain('America/Montreal'); // ancien nom, pas un identifiant canonique
    });
});

describe('la liste blanche', function (): void {
    it('accepte un fuseau proposé ou un identifiant IANA exact', function (string $zone): void {
        expect(Timezones::isAllowed($zone))->toBeTrue();
    })->with(['Europe/Paris', 'America/Toronto', 'Indian/Reunion', 'Africa/Casablanca', 'Asia/Tokyo', 'Pacific/Noumea', 'UTC']);

    it('refuse tout le reste', function (mixed $zone): void {
        expect(Timezones::isAllowed($zone))->toBeFalse();
    })->with([
        'inventé' => 'Mars/Olympus',
        'casse' => 'europe/paris',
        'décalage' => '+02:00',
        'UTC+5' => 'UTC+5',
        'abréviation' => 'CEST',
        'chemin' => '../../etc/passwd',
        'espace' => 'Europe/Paris ',
        'retour à la ligne' => "Europe/Paris\n",
        'balise' => '<script>',
        'vide' => '',
        'tableau' => [['Europe/Paris']],
        'nombre' => 1,
        'null' => null,
    ]);

    it('retombe sur le fuseau de l’instance pour une valeur enregistrée devenue inconnue', function (): void {
        expect(Timezones::resolve('Mars/Olympus'))->toBe('Europe/Paris')
            ->and(Timezones::resolve(null))->toBe('Europe/Paris')
            ->and(Timezones::resolve('Indian/Reunion'))->toBe('Indian/Reunion');
    });

    it('prend le fuseau configuré de l’instance, et Paris s’il est invalide', function (): void {
        config(['lacrue.timezone' => 'Europe/Brussels']);
        expect(Timezones::instance())->toBe('Europe/Brussels');

        config(['lacrue.timezone' => 'pas/un-fuseau']);
        expect(Timezones::instance())->toBe('Europe/Paris');
    });
});

describe('le fuseau par défaut, d’après les territoires cochés', function (): void {
    it('suit la région d’outre-mer cochée', function (string $region, string $zone): void {
        expect(Timezones::deduce([], [$region]))->toBe($zone);
    })->with([
        ['guadeloupe', 'America/Guadeloupe'],
        ['martinique', 'America/Martinique'],
        ['guyane', 'America/Cayenne'],
        ['la-reunion', 'Indian/Reunion'],
        ['mayotte', 'Indian/Mayotte'],
    ]);

    it('préfère la région d’outre-mer au pays « France »', function (): void {
        expect(Timezones::deduce(['fr'], ['la-reunion']))->toBe('Indian/Reunion');
    });

    it('ne devine rien quand les régions cochées n’ont pas le même fuseau', function (): void {
        expect(Timezones::deduce([], ['la-reunion', 'bretagne']))->toBe('Europe/Paris')
            ->and(Timezones::deduce([], ['la-reunion', 'guadeloupe']))->toBe('Europe/Paris');
    });

    it('suit le seul pays coché', function (string $country, string $zone): void {
        expect(Timezones::deduce([$country], []))->toBe($zone);
    })->with([
        ['fr', 'Europe/Paris'],
        ['be', 'Europe/Brussels'],
        ['ch', 'Europe/Zurich'],
        ['qc', 'America/Toronto'],
    ]);

    it('ne devine rien pour plusieurs pays, ni pour le Maghreb (trois fuseaux)', function (): void {
        expect(Timezones::deduce(['qc', 'be'], []))->toBe('Europe/Paris')
            ->and(Timezones::deduce(['maghreb'], []))->toBe('Europe/Paris')
            ->and(Timezones::deduce(['qc', 'maghreb'], []))->toBe('Europe/Paris');
    });

    it('prend une région de métropole pour la métropole, et rien coché pour l’instance', function (): void {
        expect(Timezones::deduce(['qc'], ['bretagne']))->toBe('America/Toronto')
            ->and(Timezones::deduce([], ['bretagne']))->toBe('Europe/Paris')
            ->and(Timezones::deduce([], []))->toBe('Europe/Paris')
            ->and(Timezones::deduce(['inconnu'], ['nulle-part']))->toBe('Europe/Paris');
    });
});

describe('les libellés', function (): void {
    it('nomme l’heure en français', function (): void {
        expect(Timezones::shortLabel('America/Toronto'))->toBe('heure de Montréal')
            ->and(Timezones::shortLabel('Indian/Reunion'))->toBe('heure de La Réunion')
            ->and(Timezones::shortLabel('America/New_York'))->toBe('heure de New York')
            ->and(Timezones::shortLabel('America/Argentina/Buenos_Aires'))->toBe('heure de Buenos Aires')
            ->and(Timezones::shortLabel('UTC'))->toBe('heure de UTC');
    });
});
