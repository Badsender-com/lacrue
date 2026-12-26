<?php

declare(strict_types=1);

use App\Domain\Media\DirectoryEntry;
use App\Domain\Media\DirectoryFilters;
use App\Enums\PaywallStatus;

function entry(string $name, array $themes = [], array $formats = [], ?string $region = null, ?PaywallStatus $paywall = null, bool $newsletter = false, bool $included = true): DirectoryEntry
{
    return new DirectoryEntry(1, 'x', $name, array_fill_keys($themes, 'T'), array_fill_keys($formats, 'F'), $region, $region, null, $paywall, $newsletter, null, $included);
}

function filters(array $input): DirectoryFilters
{
    return DirectoryFilters::fromInput($input, ['ecologie', 'politique'], ['article', 'podcast'], ['bretagne']);
}

it('cherche sans tenir compte des accents ni des majuscules', function (): void {
    expect(filters(['q' => 'reporterre'])->matches(entry('Reporterre')))->toBeTrue()
        ->and(filters(['q' => 'medias'])->matches(entry('Médiacités')))->toBeFalse()
        ->and(filters(['q' => 'MEDIAC'])->matches(entry('Médiacités')))->toBeTrue();
});

it('garde un média qui a au moins un des thèmes ou formats choisis', function (): void {
    $f = filters(['theme' => ['ecologie', 'politique'], 'format' => ['podcast']]);

    expect($f->matches(entry('A', ['politique'], ['podcast'])))->toBeTrue()
        ->and($f->matches(entry('B', ['politique'], ['article'])))->toBeFalse()
        ->and($f->matches(entry('C', ['sport'], ['podcast'])))->toBeFalse();
});

it('distingue nationaux et locaux, une région impliquant les locaux', function (): void {
    expect(filters(['scope' => 'national'])->matches(entry('A', region: 'bretagne')))->toBeFalse()
        ->and(filters(['scope' => 'local'])->matches(entry('A', region: 'bretagne')))->toBeTrue()
        ->and(filters(['scope' => 'national', 'region' => 'bretagne'])->scope)->toBe('local')
        ->and(filters(['region' => 'bretagne'])->matches(entry('A', region: 'normandie')))->toBeFalse();
});

it('filtre infolettre et accès sans abonnement', function (): void {
    expect(filters(['newsletter' => '1'])->matches(entry('A')))->toBeFalse()
        ->and(filters(['free' => '1'])->matches(entry('A', paywall: PaywallStatus::Paid)))->toBeFalse()
        ->and(filters(['free' => '1'])->matches(entry('A', paywall: PaywallStatus::Mixed)))->toBeTrue();
});

it('n’a plus de filtre « pas encore repris » : l’annuaire ne liste que les médias repris (ADR 051)', function (): void {
    expect(filters(['not_yet' => '1'])->isEmpty())->toBeTrue();
});

it('ignore les valeurs inconnues ou mal formées', function (): void {
    $f = filters(['theme' => ['inconnu', ['x']], 'format' => 'podcast', 'scope' => ['local'], 'region' => 'nulle-part', 'q' => ['a'], 'free' => 'oui']);

    expect($f->themes)->toBe([])->and($f->formats)->toBe(['podcast'])->and($f->scope)->toBe('all')
        ->and($f->region)->toBeNull()->and($f->query)->toBe('')->and($f->free)->toBeFalse()
        ->and($f->activeCount())->toBe(1);
});

it('filtre la présence d’un flux RSS et d’un compte Mastodon', function (): void {
    $with = new DirectoryEntry(1, 'x', 'A', [], [], null, null, null, null, false, null, true, null, 'https://a.example/rss', null, 'https://piaille.fr/@a');

    expect(filters(['rss' => '1', 'mastodon' => '1'])->matches($with))->toBeTrue()
        ->and(filters(['rss' => '1'])->matches(entry('B')))->toBeFalse()
        ->and(filters(['mastodon' => '1'])->matches(entry('B')))->toBeFalse()
        ->and(filters(['rss' => '1', 'mastodon' => '1'])->activeCount())->toBe(2);
});

it('n’accepte que des adresses web pour les liens', function (): void {
    expect(DirectoryEntry::webUrl('https://piaille.fr/@a'))->toBe('https://piaille.fr/@a')
        ->and(DirectoryEntry::webUrl('javascript:alert(1)'))->toBeNull()
        ->and(DirectoryEntry::webUrl('mailto:x@y.fr'))->toBeNull()
        ->and(DirectoryEntry::webUrl(null))->toBeNull();
});

it('garde un média membre d’au moins une des organisations choisies', function (): void {
    $member = new DirectoryEntry(1, 'x', 'A', [], [], null, null, null, null, false, null, true, organizations: ['spiil' => 'Spiil']);
    $f = DirectoryFilters::fromInput(['organization' => ['spiil', 'mutu', 'inconnue']], [], [], [], ['mutu', 'spiil']);

    expect($f->organizations)->toBe(['mutu', 'spiil'])
        ->and($f->activeCount())->toBe(2)
        ->and($f->matches($member))->toBeTrue()
        ->and($f->matches(entry('B')))->toBeFalse();
});

it('filtre par zone d’un autre pays comme par région française (ADR 051)', function (): void {
    $brussels = new DirectoryEntry(2, 'stuut', 'Stuut', [], [], null, null, 'Belgique', null, false, null, true, localZones: ['BE-BRU' => 'Bruxelles-Capitale']);
    $f = DirectoryFilters::fromInput(['region' => 'BE-BRU'], [], [], ['bretagne', 'BE-BRU']);

    expect($f->matches($brussels))->toBeTrue()
        ->and($f->scope)->toBe('local')
        ->and($f->matches(entry('Le Poulpe', region: 'bretagne')))->toBeFalse()
        ->and(filters(['scope' => 'national'])->matches($brussels))->toBeFalse()
        ->and(filters(['scope' => 'local'])->matches($brussels))->toBeTrue();
});
