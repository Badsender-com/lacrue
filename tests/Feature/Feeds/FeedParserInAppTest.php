<?php

declare(strict_types=1);

use App\Domain\Feeds\FeedParser;
use App\Domain\Feeds\InvalidFeedException;

// Dans l'application, Laravel transforme les notices PHP en exceptions : un XML cassé
// doit quand même donner une InvalidFeedException, pas une ErrorException.
it('signale un XML cassé par une InvalidFeedException, même sous Laravel', function (): void {
    app(FeedParser::class)->parse('<?xml version="1.0"?><rss version="2.0"><channel><title>Cassé</titre></channel></rss>');
})->throws(InvalidFeedException::class);
