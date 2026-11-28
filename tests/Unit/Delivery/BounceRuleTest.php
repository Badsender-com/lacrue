<?php

declare(strict_types=1);

use App\Domain\Delivery\BounceRule;
use App\Domain\Delivery\DeliveryOutcome;

describe('la règle des rebonds', function (): void {
    $rule = new BounceRule;

    it('efface sur une adresse inexistante ou un compte désactivé', function () use ($rule): void {
        expect($rule->classify('hard_bounce', 550, 'to=x src=192.0.2.5 (550 5.1.1 The email account that you tried to reach does not exist - gsmtp)'))->toBe(DeliveryOutcome::Erase)
            ->and($rule->classify('hard_bounce', 550, '(550 5.2.1 The email account that you tried to reach is disabled)'))->toBe(DeliveryOutcome::Erase)
            ->and($rule->classify('hard_bounce', 550, '(550 Invalid Recipient <x@exemple.fr> [smtp-08.ZZZ.local; ZZZ_520])'))->toBe(DeliveryOutcome::Erase);
    });

    it('ne touche pas l’abonné quand le problème vient de l’expéditeur (x.7.x, blocage, réputation)', function () use ($rule): void {
        expect($rule->classify('hard_bounce', 550, '(550 5.7.26 Unauthenticated email is not accepted)'))->toBe(DeliveryOutcome::SenderSide)
            ->and($rule->classify('soft_bounce', 421, '(421 4.7.28 Our system has detected an unusual rate)'))->toBe(DeliveryOutcome::SenderSide)
            ->and($rule->classify('hard_bounce', 550, '(550 Message rejected as spam by policy)'))->toBe(DeliveryOutcome::SenderSide)
            ->and($rule->classify('hard_bounce', 554, '(554 Transaction failed)'))->toBe(DeliveryOutcome::SenderSide);
    });

    it('compte comme temporaire une boîte pleine ou un refus passager', function () use ($rule): void {
        expect($rule->classify('soft_bounce', 452, 'REJECTED[capacity] (452 <x@exemple.fr> User quota exceeded)'))->toBe(DeliveryOutcome::Soft)
            ->and($rule->classify('hard_bounce', 552, '(552 5.2.2 The recipient\'s inbox is out of storage space)'))->toBe(DeliveryOutcome::Soft)
            ->and($rule->classify('hard_bounce', 450, '(450 4.2.1 The user you are trying to contact is receiving mail too quickly)'))->toBe(DeliveryOutcome::Soft);
    });

    it('lit le code de la réponse, pas une adresse IP du détail', function () use ($rule): void {
        expect($rule->classify('soft_bounce', 451, 'src=192.0.2.5 mx=mx.exemple.fr[10.4.7.2] (451 temporary failure)'))->toBe(DeliveryOutcome::Soft);
    });

    it('efface sur une plainte et ignore les autres événements', function () use ($rule): void {
        expect($rule->classify('complaint', null, ''))->toBe(DeliveryOutcome::Erase)
            ->and($rule->classify('delivered', 250, ''))->toBe(DeliveryOutcome::Ignore)
            ->and($rule->classify('list_unsub', null, ''))->toBe(DeliveryOutcome::Ignore);
    });
});
