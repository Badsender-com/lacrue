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
use App\Domain\Selection\InstanceRules;

beforeEach(function (): void {
    $this->observer = new FeedObserver(new ArticleNormalizer, new DictionaryMatcher(Dictionary::fromFile(dirname(__DIR__, 3).'/data/dictionnaire.json')), rules: new InstanceRules(['fr']));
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

it('repère une date de modification recalculée à chaque lecture', function (string $lastModified, bool $volatile): void {
    $fetch = new FetchResult(FetchStatus::Ok, 200, 10, lastModified: $lastModified);

    expect($this->observer->observe((new FeedParser)->parse(feedFixture('wordpress.xml')), $fetch, $this->now)->volatileLastModified)->toBe($volatile);
})->with([
    'heure de la lecture' => ['Sat, 21 Nov 2026 11:59:30 GMT', true],
    'date du dernier article' => ['Fri, 20 Nov 2026 08:00:00 GMT', false],
]);

it('garde la date de modification d’un serveur qui n’en donne plus quand on la lui renvoie (Pratiques)', function (): void {
    $fetch = new FetchResult(FetchStatus::Ok, 200, 10);
    $feed = (new FeedParser)->parse(feedFixture('wordpress.xml'));

    expect($this->observer->observe($feed, $fetch, $this->now, knownValidators: true)->hasLastModified)->toBeTrue()
        ->and($this->observer->observe($feed, $fetch, $this->now)->hasLastModified)->toBeFalse();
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

it('compte les articles dans une autre langue et les contenus sponsorisés', function (): void {
    $xml = <<<'XML'
        <?xml version="1.0" encoding="utf-8"?>
        <rss version="2.0"><channel><title>Journal</title><link>https://journal.example/</link><language>en-US</language>
        <item><title>Un article</title><link>https://journal.example/un-article</link></item>
        <item><title>An article</title><link>https://journal.example/en/an-article</link></item>
        <item xml:lang="es"><title>Un artículo</title><link>https://journal.example/un-articulo</link></item>
        <item><title>Publireportage : la ville de demain</title><link>https://journal.example/ville</link></item>
        <item><title>Voyage</title><link>https://journal.example/voyage</link><category>Contenu de marque</category></item>
        </channel></rss>
        XML;
    $obs = $this->observer->observe((new FeedParser)->parse($xml), null, $this->now);

    expect($obs->otherLanguage)->toBe(2) // la langue déclarée du flux (en-US) n'est pas lue
        ->and($obs->sponsored)->toBe(2)
        ->and(FeedObservation::fromArray($obs->toArray()))->toEqual($obs);
});

it('repère une ligne vide avant la déclaration XML, une redirection permanente et des fichiers joints mal typés', function (): void {
    $rss = '<?xml version="1.0"?><rss version="2.0"><channel><title>T</title><link>https://m.example/</link>'
        .'<item><title>Un</title><link>https://m.example/1</link><enclosure url="https://m.example/1.mp4" type="audio/mpeg" length="1"/></item>'
        .'<item><title>Deux</title><link>https://m.example/2</link><enclosure url="https://m.example/2.mp3" type="audio/mpeg" length="1"/></item>'
        .'</channel></rss>';
    $body = "\n".$rss;
    $fetch = new FetchResult(FetchStatus::Ok, 200, 10, body: $body, movedTo: 'https://m.example/feed/');
    $obs = $this->observer->observe((new FeedParser)->parse($body), $fetch, $this->now);

    expect($obs->spaceBeforeXml)->toBeTrue()
        ->and($obs->movedPermanently)->toBeTrue()
        ->and($obs->mismatchedEnclosures)->toBe(1)
        ->and($this->observer->observe((new FeedParser)->parse($rss), new FetchResult(FetchStatus::Ok, 200, 10, body: $rss), $this->now)->spaceBeforeXml)->toBeFalse();
});

it('compte les catégories qui ne sont que du bruit et celles qui distinguent un article', function (): void {
    $items = '';
    foreach (range(1, 10) as $i) {
        $cats = $i <= 6 ? '<category>12</category><category>Société</category>' : '<category>Société</category><category>Rubrique '.$i.'</category>';
        $items .= "<item><title>T{$i}</title><link>https://m.example/{$i}</link>{$cats}</item>";
    }
    $obs = $this->observer->observe((new FeedParser)->parse('<rss version="2.0"><channel><title>M</title><link>https://m.example/</link>'.$items.'</channel></rss>'), null, $this->now);

    expect($obs->noiseOnlyCategories)->toBe(0)
        ->and($obs->withDistinctiveCategory)->toBe(4);

    $numbers = str_replace('<category>Société</category>', '', $items);
    $numbers = preg_replace('/<category>Rubrique \d+<\/category>/', '<category>7</category>', $numbers);
    $obs = $this->observer->observe((new FeedParser)->parse('<rss version="2.0"><channel><title>M</title><link>https://m.example/</link>'.$numbers.'</channel></rss>'), null, $this->now);

    expect($obs->noiseOnlyCategories)->toBe(10);
});
