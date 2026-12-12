<?php

declare(strict_types=1);

use App\Domain\Feeds\FeedGenerator;

it('lit le logiciel déclaré par le flux', function (string $body, ?string $expected): void {
    expect((new FeedGenerator)->detect($body))->toBe($expected);
})->with([
    'WordPress' => ['<rss><channel><generator>https://wordpress.org/?v=6.8.3</generator></channel></rss>', 'WordPress'],
    'SPIP' => ['<rss><channel><generator>SPIP - www.spip.net</generator></channel></rss>', 'SPIP'],
    'Atom, uri' => ['<feed><generator uri="https://ghost.org" version="5.0"/></feed>', 'Ghost'],
    'Atom, texte' => ['<feed><generator uri="https://castopod.org" version="1.13">Castopod</generator></feed>', 'Castopod'],
    'plateforme de podcast' => ['<rss><channel><generator>Ausha (https://www.ausha.co)</generator></channel></rss>', 'Ausha'],
    'inconnu, sans version' => ['<rss><channel><generator>Kirby 4.2.1 https://getkirby.com</generator></channel></rss>', 'Kirby'],
    'entité' => ['<rss><channel><generator>RSS for Node</generator></channel></rss>', 'RSS for Node'],
    'muet' => ['<rss><channel><title>Sans générateur</title></channel></rss>', null],
    'vide' => ['<rss><channel><generator> </generator></channel></rss>', null],
]);
