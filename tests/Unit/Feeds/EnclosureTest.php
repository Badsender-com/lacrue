<?php

declare(strict_types=1);

use App\Domain\Feeds\Enclosure;

it('reconnaît le fichier joint d’après medium, puis type, puis extension', function (Enclosure $enclosure, string $kind): void {
    expect([$enclosure->isImage(), $enclosure->isAudio(), $enclosure->isVideo()])
        ->toBe([$kind === 'image', $kind === 'audio', $kind === 'video']);
})->with([
    'vidéo PeerTube : medium avant type' => [new Enclosure('https://video.example/v.mp4', 'audio/mp4', 'video'), 'video'],
    'audio par le type' => [new Enclosure('https://radio.example/e.mp3', 'audio/mpeg'), 'audio'],
    'vidéo par le type' => [new Enclosure('https://m.example/v.mp4', 'video/mp4'), 'video'],
    'image par le type' => [new Enclosure('https://m.example/i', 'image/webp'), 'image'],
    'image sans type ni medium, par l’extension' => [new Enclosure('https://api.example/static/photo.webp?w=800'), 'image'],
    'medium en majuscules' => [new Enclosure('https://m.example/x', null, 'Image'), 'image'],
    'rien à reconnaître' => [new Enclosure('https://m.example/fichier.pdf'), 'none'],
    'un type connu qui n’est pas une image ne passe pas par l’extension' => [new Enclosure('https://m.example/x.jpg', 'application/octet-stream'), 'none'],
]);
