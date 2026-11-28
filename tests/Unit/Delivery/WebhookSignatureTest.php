<?php

declare(strict_types=1);

use App\Domain\Delivery\WebhookSignature;

function signBody(string $id, string $timestamp, string $body, string $secret): string
{
    return base64_encode(hash_hmac('sha256', "{$id}.{$timestamp}.{$body}", (string) base64_decode($secret, true), true));
}

describe('la signature des webhooks Sweego', function (): void {
    $secret = base64_encode(str_repeat('k', 48));
    $body = '{"event_type":"hard_bounce","recipient":"a@exemple.fr"}';

    it('accepte une signature juste, récente', function () use ($secret, $body): void {
        $signature = new WebhookSignature($secret);

        expect($signature->isValid('abc', '1000', signBody('abc', '1000', $body, $secret), $body, 1100))->toBeTrue();
    });

    it('accepte le préfixe de version « v1, »', function () use ($secret, $body): void {
        expect((new WebhookSignature($secret))->isValid('abc', '1000', 'v1,'.signBody('abc', '1000', $body, $secret), $body, 1000))->toBeTrue();
    });

    it('accepte un secret au format whsec_', function () use ($secret, $body): void {
        expect((new WebhookSignature('whsec_'.$secret))->isValid('abc', '1000', signBody('abc', '1000', $body, $secret), $body, 1000))->toBeTrue();
    });

    it('refuse un corps modifié, un autre identifiant ou un autre secret', function () use ($secret, $body): void {
        $good = signBody('abc', '1000', $body, $secret);

        expect((new WebhookSignature($secret))->isValid('abc', '1000', $good, $body.' ', 1000))->toBeFalse()
            ->and((new WebhookSignature($secret))->isValid('abd', '1000', $good, $body, 1000))->toBeFalse()
            ->and((new WebhookSignature(base64_encode(str_repeat('z', 48))))->isValid('abc', '1000', $good, $body, 1000))->toBeFalse();
    });

    it('refuse un envoi trop ancien ou daté dans le futur (rejeu)', function () use ($secret, $body): void {
        $signature = new WebhookSignature($secret, 300);

        expect($signature->isValid('abc', '1000', signBody('abc', '1000', $body, $secret), $body, 1301))->toBeFalse()
            ->and($signature->isValid('abc', '1000', signBody('abc', '1000', $body, $secret), $body, 699))->toBeFalse();
    });

    it('refuse sans secret, avec un secret illisible ou un horodatage qui n’est pas un nombre', function () use ($secret, $body): void {
        expect((new WebhookSignature(''))->isValid('abc', '1000', 'x', $body, 1000))->toBeFalse()
            ->and((new WebhookSignature('%%%'))->isValid('abc', '1000', 'x', $body, 1000))->toBeFalse()
            ->and((new WebhookSignature($secret))->isValid('abc', '10e2', signBody('abc', '10e2', $body, $secret), $body, 1000))->toBeFalse();
    });
});
