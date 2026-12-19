<?php

declare(strict_types=1);

use App\Domain\Feeds\Diagnostic\DiagnosticInput;
use App\Domain\Feeds\Diagnostic\DiagnosticLevel;
use App\Domain\Feeds\Diagnostic\DiagnosticStatus;
use App\Domain\Feeds\Diagnostic\FeedDiagnostic;
use App\Domain\Feeds\Diagnostic\QualityScore;
use App\Domain\Feeds\FeedObservation;
use App\Domain\Feeds\FeedPlatform;
use App\Enums\AuditStatus;
use App\Enums\Paywalled;
use App\Enums\PaywallStatus;

function observation(array $overrides = []): FeedObservation
{
    return FeedObservation::fromArray($overrides + [
        'items' => 10, 'emptyExcerpts' => 0, 'fullTexts' => 0, 'withCategories' => 10, 'distinctCategories' => 8,
        'withImage' => 8, 'withGuid' => 10, 'trackingLinks' => 0, 'missingDates' => 0, 'futureDates' => 0,
        'outOfOrder' => 0, 'largestSameDate' => 1, 'paywallMarked' => 0, 'freeMarked' => 0, 'audio' => 0, 'video' => 0,
        'hasEtag' => true, 'hasLastModified' => true, 'hasLogo' => true,
    ]);
}

function diagnosticInput(array $overrides = []): DiagnosticInput
{
    $now = new DateTimeImmutable('2026-11-21 12:00:00');

    return new DiagnosticInput(...($overrides + [
        'hasFeed' => true, 'isActive' => true, 'auditStatus' => AuditStatus::Ok, 'consecutiveErrors' => 0,
        'lastError' => null, 'lastHttpStatus' => 200, 'lastFetchedAt' => $now->modify('-1 hour'),
        'lastPublishedAt' => $now->modify('-1 day'), 'observation' => observation(), 'articlesLast30Days' => 40,
        'categoryClassifiedShare' => 60, 'mediaPaywall' => PaywallStatus::Free, 'hasNewsletter' => true, 'now' => $now,
        'categoryStableShare' => 90, 'categoryReviewedShare' => 100,
    ]));
}

function outcome(array $overrides, string $key): array
{
    $criterion = collect((new FeedDiagnostic)->diagnose(diagnosticInput($overrides))->criteria)->firstWhere('key', $key);

    return [$criterion->level, $criterion->outcome];
}

it('reprend un flux sain sans rien à améliorer', function (): void {
    $result = (new FeedDiagnostic)->diagnose(diagnosticInput());

    expect($result->status)->toBe(DiagnosticStatus::Included)
        ->and($result->mainReason)->toBeNull()
        ->and($result->issues())->toBe([])
        ->and(collect($result->criteria)->pluck('key')->all())->toBe(['readable', 'alive', 'depth', 'excerpt', 'categories', 'investigation', 'image', 'dates', 'guid', 'tracking', 'paywall', 'conditional', 'newsletter']);
});

it('ne reprend pas un média sans flux', function (): void {
    $result = (new FeedDiagnostic)->diagnose(diagnosticInput(['hasFeed' => false]));

    expect($result->status)->toBe(DiagnosticStatus::NotIncluded)
        ->and($result->mainReason?->key)->toBe('feed')
        ->and($result->mainReason?->outcome)->toBe('missing');
});

it('reconnaît la cause d’un flux en panne', function (?string $error, ?int $status, string $cause): void {
    expect(outcome(['consecutiveErrors' => 3, 'lastError' => $error, 'lastHttpStatus' => $status], 'readable'))
        ->toBe([DiagnosticLevel::Blocking, $cause]);
})->with([
    ['Réponse HTML, pas un flux', 200, 'html_page'],
    ['Réponse HTTP 404', 404, 'not_found'],
    ['Flux illisible : XML invalide : Mismatched tag', 200, 'invalid_xml'],
    ['Flux vide', 200, 'empty_body'],
    ['Réponse HTTP 503', 503, 'unreachable'],
    ['Connexion impossible : cURL error 6', null, 'unreachable'],
    ['Réponse HTTP 403', 403, 'forbidden'],
    ['Autre chose', 418, 'other'],
]);

it('signale une erreur passagère sans bloquer', function (): void {
    $result = (new FeedDiagnostic)->diagnose(diagnosticInput(['consecutiveErrors' => 1]));

    expect($result->status)->toBe(DiagnosticStatus::IncludedWithIssues)->and($result->mainReason?->outcome)->toBe('intermittent');
});

it('bloque un flux cassé à l’audit et désactivé', function (): void {
    expect(outcome(['isActive' => false, 'auditStatus' => AuditStatus::Broken, 'consecutiveErrors' => 1, 'lastError' => 'Réponse HTML, pas un flux'], 'readable'))
        ->toBe([DiagnosticLevel::Blocking, 'html_page'])
        ->and(outcome(['isActive' => false, 'auditStatus' => AuditStatus::Broken, 'lastFetchedAt' => null], 'readable'))
        ->toBe([DiagnosticLevel::Blocking, 'other']);
});

it('ne bloque plus sur la lecture un flux cassé à l’audit qui se lit de nouveau, mais le dit désactivé', function (): void {
    $result = (new FeedDiagnostic)->diagnose(diagnosticInput([
        'isActive' => false, 'auditStatus' => AuditStatus::Broken, 'lastPublishedAt' => null,
        'observation' => observation(['items' => 0]),
    ]));

    expect(collect($result->criteria)->firstWhere('key', 'readable')->outcome)->toBe('ok')
        ->and($result->mainReason?->key.'.'.$result->mainReason?->outcome)->toBe('feed.inactive')
        ->and(collect($result->criteria)->pluck('key')->all())->toBe(['readable', 'feed', 'alive', 'conditional', 'newsletter']);
});

it('ne reprend pas un média dont le seul flux est désactivé, même lisible', function (): void {
    $result = (new FeedDiagnostic)->diagnose(diagnosticInput(['isActive' => false]));

    expect($result->status)->toBe(DiagnosticStatus::NotIncluded)
        ->and($result->mainReason?->key.'.'.$result->mainReason?->outcome)->toBe('feed.inactive');
});

it('juge la fraîcheur du flux', function (string $published, DiagnosticLevel $level, string $case): void {
    expect(outcome(['lastPublishedAt' => new DateTimeImmutable($published)], 'alive'))->toBe([$level, $case]);
})->with([
    ['2026-11-20', DiagnosticLevel::Good, 'ok'],
    ['2026-08-01', DiagnosticLevel::Improve, 'slow'],
    ['2026-03-01', DiagnosticLevel::Blocking, 'silent'],
]);

it('juge chaque critère observé', function (array $obs, string $key, DiagnosticLevel $level, string $case): void {
    expect(outcome(['observation' => observation($obs)], $key))->toBe([$level, $case]);
})->with([
    'peu d’articles' => [['items' => 4], 'depth', DiagnosticLevel::Improve, 'few'],
    'extraits vides' => [['emptyExcerpts' => 6], 'excerpt', DiagnosticLevel::Improve, 'empty'],
    'un extrait vide sur cinq' => [['emptyExcerpts' => 2], 'excerpt', DiagnosticLevel::Improve, 'empty'],
    'un extrait vide sur dix : bon' => [['emptyExcerpts' => 1], 'excerpt', DiagnosticLevel::Good, 'ok'],
    'texte intégral : à savoir' => [['fullTexts' => 7], 'excerpt', DiagnosticLevel::Info, 'full_text'],
    'notes d’épisode d’un podcast : pas du texte intégral' => [['fullTexts' => 7, 'audio' => 9], 'excerpt', DiagnosticLevel::Good, 'ok'],
    'une seule catégorie pour tous' => [['distinctCategories' => 1], 'categories', DiagnosticLevel::Improve, 'single'],
    'aucune catégorie' => [['withCategories' => 0], 'categories', DiagnosticLevel::Improve, 'none'],
    'catégories partielles' => [['withCategories' => 3], 'categories', DiagnosticLevel::Improve, 'partial'],
    'catégories en numéros' => [['noiseOnlyCategories' => 8], 'categories', DiagnosticLevel::Improve, 'numbers'],
    'une étiquette sur presque tout' => [['withDistinctiveCategory' => 2], 'categories', DiagnosticLevel::Improve, 'dominant'],
    'aucune image : à savoir' => [['withImage' => 0], 'image', DiagnosticLevel::Info, 'none'],
    'peu d’images : à savoir' => [['withImage' => 2], 'image', DiagnosticLevel::Info, 'rare'],
    'dates absentes' => [['missingDates' => 2], 'dates', DiagnosticLevel::Improve, 'missing'],
    'dates futures' => [['futureDates' => 1], 'dates', DiagnosticLevel::Improve, 'future'],
    // Une fournée programmée chaque jour à la même heure, ou un numéro mis en ligne d'un coup : à savoir, sans note.
    'dates groupées : à savoir' => [['largestSameDate' => 5], 'dates', DiagnosticLevel::Info, 'grouped'],
    'hors d’ordre' => [['outOfOrder' => 2], 'dates', DiagnosticLevel::Improve, 'unordered'],
    'sans guid' => [['withGuid' => 7], 'guid', DiagnosticLevel::Improve, 'missing'],
    'paramètres de suivi' => [['trackingLinks' => 10], 'tracking', DiagnosticLevel::Improve, 'present'],
    'sans lecture économe' => [['hasEtag' => false, 'hasLastModified' => false], 'conditional', DiagnosticLevel::Improve, 'none'],
    'date de modification recalculée à chaque lecture' => [['hasEtag' => false, 'volatileLastModified' => true], 'conditional', DiagnosticLevel::Improve, 'volatile'],
    'date recalculée mais ETag' => [['volatileLastModified' => true], 'conditional', DiagnosticLevel::Good, 'ok'],
    'trois articles programmés à la même heure : bon' => [['largestSameDate' => 3], 'dates', DiagnosticLevel::Good, 'ok'],
]);

it('signale un flux qui perd des articles même lu au plus près', function (): void {
    expect(outcome(['losingItems' => true], 'depth'))->toBe([DiagnosticLevel::Improve, 'losing'])
        ->and(outcome(['losingItems' => true, 'observation' => observation(['items' => 4])], 'depth'))->toBe([DiagnosticLevel::Improve, 'few']);
});

it('signale un flux plus court que la journée la plus chargée du média', function (): void {
    expect(outcome(['busiestDay' => 13, 'busyDays' => 2], 'depth'))->toBe([DiagnosticLevel::Improve, 'busy_day'])
        ->and(outcome(['busiestDay' => 13, 'busyDays' => 1], 'depth'))->toBe([DiagnosticLevel::Good, 'ok'])
        ->and(outcome(['busiestDay' => 10, 'busyDays' => 0], 'depth'))->toBe([DiagnosticLevel::Good, 'ok']);
});

it('signale un flux qu’une journée de publication remplit', function (): void {
    expect(outcome(['busiestDay' => 10, 'fullDays' => 3], 'depth'))->toBe([DiagnosticLevel::Improve, 'full_day'])
        ->and(outcome(['busiestDay' => 10, 'fullDays' => 1], 'depth'))->toBe([DiagnosticLevel::Good, 'ok'])
        ->and(outcome(['busiestDay' => 20, 'fullDays' => 3, 'observation' => observation(['items' => 20])], 'depth'))->toBe([DiagnosticLevel::Good, 'ok']);
});

it('signale des épisodes sans fichier son', function (): void {
    expect(outcome(['podcastsLast30Days' => 6, 'podcastsWithoutAudio' => 4], 'episodes'))->toBe([DiagnosticLevel::Improve, 'no_audio'])
        ->and(collect((new FeedDiagnostic)->diagnose(diagnosticInput(['podcastsLast30Days' => 6, 'podcastsWithoutAudio' => 1]))->criteria)->firstWhere('key', 'episodes'))->toBeNull();
});

it('juge le marquage des articles payants selon le statut du média', function (?PaywallStatus $status, array $obs, DiagnosticLevel $level, string $case): void {
    expect(outcome(['mediaPaywall' => $status, 'observation' => observation($obs)], 'paywall'))->toBe([$level, $case]);
})->with([
    'média gratuit' => [PaywallStatus::Free, [], DiagnosticLevel::Good, 'free_media'],
    'mixte, articles marqués payants' => [PaywallStatus::Mixed, ['paywallMarked' => 3], DiagnosticLevel::Good, 'marked'],
    'mixte, articles marqués libres' => [PaywallStatus::Mixed, ['freeMarked' => 4], DiagnosticLevel::Good, 'marked'],
    'mixte, rien de marqué' => [PaywallStatus::Mixed, [], DiagnosticLevel::Improve, 'mixed_unmarked'],
    'payant' => [PaywallStatus::Paid, [], DiagnosticLevel::Info, 'paid_media'],
    'statut inconnu' => [null, [], DiagnosticLevel::Info, 'unknown'],
]);

it('dit « pas encore observé » sans observation, sans bloquer', function (): void {
    $result = (new FeedDiagnostic)->diagnose(diagnosticInput(['observation' => null]));

    expect(collect($result->criteria)->where('outcome', 'not_observed')->pluck('key')->all())->toBe(['depth', 'excerpt', 'categories', 'image', 'dates', 'guid', 'tracking', 'conditional'])
        ->and($result->status)->toBe(DiagnosticStatus::Included);
});

it('signale l’absence d’infolettre sans juger', function (): void {
    expect(outcome(['hasNewsletter' => false], 'newsletter'))->toBe([DiagnosticLevel::Info, 'none']);
});

it('range les problèmes du plus grave au moins grave', function (): void {
    $result = (new FeedDiagnostic)->diagnose(diagnosticInput([
        'lastPublishedAt' => new DateTimeImmutable('2026-01-01'),
        'observation' => observation(['withGuid' => 3]),
    ]));

    expect(array_map(fn ($c) => $c->level, $result->issues()))->toBe([DiagnosticLevel::Blocking, DiagnosticLevel::Improve])
        ->and($result->mainReason?->key)->toBe('alive');
});

it('ne compte pas dans le score des rubriques que nous n’avons pas encore relues', function (): void {
    $score = fn (array $o): int => (new QualityScore)->score((new FeedDiagnostic)->diagnose(diagnosticInput($o)));

    $pending = $score(['categoryClassifiedShare' => 0, 'categoryReviewedShare' => 0]);
    $used = $score(['categoryClassifiedShare' => 80]);
    $unmatched = $score(['categoryClassifiedShare' => 10, 'categoryReviewedShare' => 100]);

    expect($pending)->toBe($used)       // tous les autres critères bons : pas noté = même score
        ->and($unmatched)->toBeLessThan($used);
});

it('juge les rubriques à leur usage réel, pas à leur seule présence', function (array $in, DiagnosticLevel $level, string $case): void {
    expect(outcome($in, 'categories'))->toBe([$level, $case]);
})->with([
    'mots-clés éparpillés' => [['categoryStableShare' => 20], DiagnosticLevel::Improve, 'scattered'],
    'rubriques relues et utilisées' => [['categoryClassifiedShare' => 60], DiagnosticLevel::Good, 'ok'],
    'rubriques pas encore relues' => [['categoryClassifiedShare' => 0, 'categoryReviewedShare' => 10], DiagnosticLevel::Info, 'pending_review'],
    'rubriques relues mais sans thème' => [['categoryClassifiedShare' => 10, 'categoryReviewedShare' => 100], DiagnosticLevel::Improve, 'unmatched'],
    'pas d’article récent à rubrique' => [['categoryStableShare' => null], DiagnosticLevel::Info, 'no_recent'],
]);

describe('flux fabriqué par une plateforme', function (): void {
    it('ne reproche pas au média ce que la plateforme décide, et ne le compte pas', function (): void {
        $youtube = ['platform' => 'YouTube', 'observation' => observation(['withCategories' => 0, 'distinctCategories' => 0, 'hasEtag' => false, 'hasLastModified' => false])];

        expect(outcome($youtube, 'categories'))->toBe([DiagnosticLevel::Info, 'platform'])
            ->and(outcome($youtube, 'conditional'))->toBe([DiagnosticLevel::Info, 'platform'])
            ->and(outcome(['observation' => $youtube['observation']], 'categories'))->toBe([DiagnosticLevel::Improve, 'none']);

        $score = new QualityScore;
        expect($score->score((new FeedDiagnostic)->diagnose(diagnosticInput($youtube))))
            ->toBeGreaterThan($score->score((new FeedDiagnostic)->diagnose(diagnosticInput(['observation' => $youtube['observation']]))));
    });

    it('reconnaît les plateformes par l’adresse du flux', function (string $url, ?string $name): void {
        expect(FeedPlatform::name($url))->toBe($name);
    })->with([
        ['https://www.youtube.com/feeds/videos.xml?channel_id=UCx', 'YouTube'],
        ['https://feeds.soundcloud.com/users/soundcloud:users:1/sounds.rss', 'SoundCloud'],
        ['https://feed.ausha.co/abc', 'Ausha'],
        ['https://basta.media/spip.php?page=backend', null],
        ['https://notyoutube.com/feed', null],
    ]);
});

describe('points à savoir sur ce que le flux permet de personnaliser', function (): void {
    it('signale les mots-clés collés, sans toucher au score', function (): void {
        $plain = (new FeedDiagnostic)->diagnose(diagnosticInput());
        $packed = (new FeedDiagnostic)->diagnose(diagnosticInput(['observation' => observation(['packedKeywords' => true])]));

        expect(collect($plain->criteria)->firstWhere('key', 'keywords'))->toBeNull()
            ->and(outcome(['observation' => observation(['packedKeywords' => true])], 'keywords'))->toBe([DiagnosticLevel::Info, 'packed'])
            ->and((new QualityScore)->score($packed))->toBe((new QualityScore)->score($plain))
            ->and($packed->status)->toBe(DiagnosticStatus::Included);
    });

    it('garde l’indice de mots-clés collés d’une lecture à l’autre', function (): void {
        $observation = observation(['packedKeywords' => true]);

        expect(FeedObservation::fromArray($observation->toArray())->packedKeywords)->toBeTrue()
            ->and(observation()->packedKeywords)->toBeFalse();
    });

    it('dit si des enquêtes sont reconnues dans les articles récents', function (): void {
        expect(outcome(['investigationsLast30Days' => 4], 'investigation'))->toBe([DiagnosticLevel::Good, 'ok'])
            ->and(outcome(['investigationsLast30Days' => 0], 'investigation'))->toBe([DiagnosticLevel::Info, 'none']);
    });

    it('ne parle pas d’enquêtes sans article récent, et n’en tient pas compte dans le score', function (): void {
        $none = (new FeedDiagnostic)->diagnose(diagnosticInput(['investigationsLast30Days' => 0]));
        $some = (new FeedDiagnostic)->diagnose(diagnosticInput(['investigationsLast30Days' => 3]));

        expect(collect((new FeedDiagnostic)->diagnose(diagnosticInput(['articlesLast30Days' => 0]))->criteria)->firstWhere('key', 'investigation'))->toBeNull()
            ->and((new QualityScore)->score($none))->toBe((new QualityScore)->score($some));
    });
});

describe('ce que la règle de l’instance laisse hors des lettres', function (): void {
    it('le dit au média, sans toucher au score', function (): void {
        $plain = (new FeedDiagnostic)->diagnose(diagnosticInput());
        $out = (new FeedDiagnostic)->diagnose(diagnosticInput(['observation' => observation(['otherLanguage' => 5, 'sponsored' => 1])]));

        expect(outcome(['observation' => observation(['otherLanguage' => 5])], 'language'))->toBe([DiagnosticLevel::Info, 'other'])
            ->and(outcome(['observation' => observation(['sponsored' => 1])], 'sponsored'))->toBe([DiagnosticLevel::Info, 'marked'])
            ->and(collect($plain->criteria)->whereIn('key', ['language', 'sponsored'])->all())->toBe([])
            ->and((new QualityScore)->score($out))->toBe((new QualityScore)->score($plain))
            ->and($out->status)->toBe(DiagnosticStatus::Included);
    });
});

describe('vidéos et podcasts publiés seulement par une plateforme', function (): void {
    it('le dit sur le flux du média, avec les plateformes, sans toucher au score', function (): void {
        $plain = (new FeedDiagnostic)->diagnose(diagnosticInput());
        $video = (new FeedDiagnostic)->diagnose(diagnosticInput(['platformOnlyFormats' => ['video' => ['YouTube']]]));
        $both = (new FeedDiagnostic)->diagnose(diagnosticInput(['platformOnlyFormats' => ['podcast' => ['Ausha', 'SoundCloud'], 'video' => ['YouTube']]]));

        $criterion = collect($video->criteria)->firstWhere('key', 'platforms');
        expect(collect($plain->criteria)->firstWhere('key', 'platforms'))->toBeNull()
            ->and([$criterion->level, $criterion->outcome, $criterion->params])->toBe([DiagnosticLevel::Info, 'video', ['platforms' => 'YouTube']])
            ->and(collect($both->criteria)->firstWhere('key', 'platforms')->outcome)->toBe('both')
            ->and(collect($both->criteria)->firstWhere('key', 'platforms')->params['platforms'])->toBe('Ausha, SoundCloud et YouTube')
            ->and((new QualityScore)->score($video))->toBe((new QualityScore)->score($plain));
    });
});

it('ne croit aux lectures économes que si le serveur a déjà répondu « rien de nouveau »', function (): void {
    expect(outcome(['notModifiedSeen' => false], 'conditional'))->toBe([DiagnosticLevel::Improve, 'never_304'])
        ->and(outcome(['notModifiedSeen' => true], 'conditional'))->toBe([DiagnosticLevel::Good, 'ok'])
        // Trop peu de lectures inchangées pour juger.
        ->and(outcome(['notModifiedSeen' => null], 'conditional'))->toBe([DiagnosticLevel::Good, 'ok']);
});

it('compte les publications récentes par date de publication', function (): void {
    $criterion = collect((new FeedDiagnostic)->diagnose(diagnosticInput(['publishedLast30Days' => 12]))->criteria)->firstWhere('key', 'alive');

    expect($criterion->params['count'])->toBe(12);
});

it('signale les nouveaux défauts du flux', function (): void {
    expect(outcome(['observation' => observation(['spaceBeforeXml' => true])], 'xml_start'))->toBe([DiagnosticLevel::Improve, 'space'])
        ->and(outcome(['observation' => observation(['movedPermanently' => true])], 'moved'))->toBe([DiagnosticLevel::Info, 'permanent'])
        ->and(outcome(['observation' => observation(['mismatchedEnclosures' => 2])], 'enclosures'))->toBe([DiagnosticLevel::Improve, 'mismatch'])
        ->and(outcome(['consecutiveErrors' => 3, 'lastError' => 'Page anti-robots, pas un flux'], 'readable'))->toBe([DiagnosticLevel::Blocking, 'bot_wall']);
});

it('reconnaît le statut payant déclaré pour tout le flux', function (): void {
    expect(outcome(['mediaPaywall' => PaywallStatus::Mixed, 'feedPaywalled' => Paywalled::Yes], 'paywall'))->toBe([DiagnosticLevel::Good, 'feed_paid'])
        ->and(outcome(['mediaPaywall' => PaywallStatus::Mixed, 'feedPaywalled' => Paywalled::No], 'paywall'))->toBe([DiagnosticLevel::Good, 'feed_free'])
        ->and(outcome(['mediaPaywall' => PaywallStatus::Mixed], 'paywall'))->toBe([DiagnosticLevel::Improve, 'mixed_unmarked']);
});

it('ne reproche pas des mots-clés dispersés à un média qui publie peu', function (): void {
    expect(outcome(['categoryStableShare' => 20, 'articlesLast30Days' => 6], 'categories'))->toBe([DiagnosticLevel::Info, 'low_volume'])
        ->and(outcome(['categoryStableShare' => 20, 'articlesLast30Days' => 40], 'categories'))->toBe([DiagnosticLevel::Improve, 'scattered']);
});
