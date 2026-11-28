<?php

declare(strict_types=1);

use App\Domain\Classification\Dictionary;
use App\Domain\Classification\DictionaryMatcher;
use App\Domain\Feeds\ArticleNormalizer;
use App\Domain\Feeds\FeedObservation;
use App\Domain\Feeds\FeedObserver;
use App\Domain\Feeds\FeedParser;
use App\Domain\Feeds\FetchResult;
use App\Domain\Feeds\FetchStatus;

beforeEach(function (): void {
    $this->observer = new FeedObserver(new ArticleNormalizer, new DictionaryMatcher(Dictionary::fromFile(dirname(__DIR__, 3).'/data/dictionnaire.json')));
    $this->now = new DateTimeImmutable('2026-11-21 12:00:00');
});

it('mesure un flux WordPress', function (): void {
    $fetch = new FetchResult(FetchStatus::Ok, 200, 10, etag: '"v1"');
    $obs = $this->observer->observe((new FeedParser)->parse(feedFixture('wordpress.xml')), $fetch, $this->now);

    expect($obs->items)->toBe(3)
        ->and($obs->withCategories)->toBe(3)
        ->and($obs->withImage)->toBe(1)
        ->and($obs->withGuid)->toBe(3)
        ->and($obs->trackingLinks)->toBe(1)
        ->and($obs->audio)->toBe(1)
        ->and($obs->missingDates)->toBe(0)
        ->and($obs->outOfOrder)->toBe(0)
        ->and($obs->hasEtag)->toBeTrue()
        ->and($obs->hasLastModified)->toBeFalse()
        ->and($obs->hasLogo)->toBeTrue();
});

it('repère dates absentes, futures et hors d’ordre', function (): void {
    $obs = $this->observer->observe((new FeedParser)->parse(feedFixture('dates-desordonnees.xml')), null, $this->now);

    expect($obs->withGuid)->toBe(5) // guid égal au lien : c'est bien un guid
        ->and($obs->missingDates)->toBe(2)
        ->and($obs->futureDates)->toBe(1)
        ->and($obs->outOfOrder)->toBe(1)
        ->and($obs->withCategories)->toBe(0);
});

it('repère les flux sans guid et le texte intégral', function (): void {
    $parsed = (new FeedParser)->parse(feedFixture('sans-categories.xml'));
    $obs = $this->observer->observe($parsed, null, $this->now);

    expect($obs->withGuid)->toBe(0)->and($obs->video)->toBe(1)->and($obs->emptyExcerpts)->toBe(1);
});

it('compte les articles marqués payants ou en accès libre', function (): void {
    $xml = str_replace(['<category><![CDATA[Social]]></category>', '<category><![CDATA[Écologie]]></category>'], ['<category><![CDATA[Réservé aux abonnés]]></category>', '<category><![CDATA[Accès libre]]></category>'], feedFixture('wordpress.xml'));
    $obs = $this->observer->observe((new FeedParser)->parse($xml), null, $this->now);

    expect($obs->paywallMarked)->toBe(1)->and($obs->freeMarked)->toBe(1);
});

it('se relit à l’identique depuis la base', function (): void {
    $obs = $this->observer->observe((new FeedParser)->parse(feedFixture('atom.xml')), null, $this->now);

    expect(FeedObservation::fromArray($obs->toArray()))->toEqual($obs);
});
