<?php

declare(strict_types=1);

use App\Domain\Classification\Dictionary;
use App\Domain\Classification\RegionDirectory;
use App\Domain\Media\MediaCsvReader;
use App\Enums\AuditStatus;
use App\Enums\PaywallStatus;

beforeEach(function (): void {
    $root = dirname(__DIR__, 3);
    $this->reader = new MediaCsvReader(
        Dictionary::fromFile("{$root}/data/dictionnaire.json"),
        RegionDirectory::fromFile("{$root}/data/lieux.json"),
    );
});

function mediaCsvRow(array $overrides = []): array
{
    return $overrides + [
        'slug' => 'exemple', 'nom' => 'Exemple', 'site' => 'https://exemple.org/', 'pays' => 'FR',
        'reseau' => '', 'infolettre' => 'oui', 'flux' => 'https://exemple.org/feed', 'format' => 'RSS 2.0',
        'cms' => 'WordPress', 'etat_audit' => 'ok', 'intervalle_releve_min' => '360',
        'theme_defaut_propose' => 'Écologie et climat', 'statut_payant' => '', 'note' => '',
    ];
}

it('lit une ligne ordinaire', function (): void {
    $row = $this->reader->parse(mediaCsvRow());

    expect($row->country)->toBe('FR')
        ->and($row->location)->toBeNull()
        ->and($row->region)->toBeNull()
        ->and($row->hasNewsletter)->toBeTrue()
        ->and($row->defaultTheme)->toBe('ecologie-et-climat')
        ->and($row->auditStatus)->toBe(AuditStatus::Ok)
        ->and($row->feedIsActive())->toBeTrue()
        ->and($row->paywallStatus)->toBeNull()
        ->and($row->intervalMinutes)->toBe(360);
});

it('tire la région de la ville entre parenthèses', function (string $pays, string $region): void {
    $row = $this->reader->parse(mediaCsvRow(['pays' => $pays]));

    expect($row->country)->toBe('FR')->and($row->region)->toBe($region);
})->with([
    ['FR (Grenoble)', 'auvergne-rhone-alpes'],
    ['FR (Sarthe, Mayenne)', 'pays-de-la-loire'],
    ['FR (Île-de-France)', 'ile-de-france'],
]);

it('normalise les territoires qui ne sont pas des pays', function (string $pays, string $code): void {
    expect($this->reader->parse(mediaCsvRow(['pays' => $pays]))->country)->toBe($code);
})->with([['International', 'INT'], ['UE', 'EU'], ['QC', 'QC'], ['TN', 'TN']]);

it('désactive un flux cassé et signale un flux en sommeil sans le désactiver', function (): void {
    expect($this->reader->parse(mediaCsvRow(['etat_audit' => 'casse']))->feedIsActive())->toBeFalse()
        ->and($this->reader->parse(mediaCsvRow(['etat_audit' => 'en_sommeil']))->feedIsActive())->toBeTrue();
});

it('garde la trace d’un thème absent du dictionnaire', function (): void {
    $row = $this->reader->parse(mediaCsvRow(['theme_defaut_propose' => 'Agriculture']));

    expect($row->defaultTheme)->toBeNull()->and($row->unknownThemeLabel)->toBe('Agriculture');
});

it('lit le statut payant quand il est rempli', function (): void {
    expect($this->reader->parse(mediaCsvRow(['statut_payant' => 'mixte']))->paywallStatus)->toBe(PaywallStatus::Mixed)
        ->and($this->reader->parse(mediaCsvRow(['cms' => 'inconnu']))->cms)->toBeNull();
});

it('écarte les adresses qui ne sont pas en http ou https', function (): void {
    $row = $this->reader->parse(mediaCsvRow([
        'inscription_infolettre' => 'javascript:alert(1)', 'don' => 'data:text/html,x', 'abonnement' => 'https://exemple.org/abonnement',
        'mastodon' => 'http://mastodon.example/@media',
    ]));

    expect($row->newsletterUrl)->toBeNull()
        ->and($row->donationUrl)->toBeNull()
        ->and($row->subscriptionUrl)->toBe('https://exemple.org/abonnement')
        ->and($row->mastodonUrl)->toBeNull()
        ->and(fn () => $this->reader->parse(mediaCsvRow(['site' => 'javascript:alert(1)'])))->toThrow(InvalidArgumentException::class, 'http ou https');
});
