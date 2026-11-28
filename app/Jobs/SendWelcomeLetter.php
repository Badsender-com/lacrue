<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Mail\EditionUrls;
use App\Domain\Mail\EditionViewFactory;
use App\Domain\Mail\RedirectLinkBuilder;
use App\Domain\Sending\WelcomeEdition;
use App\Domain\Subscriptions\UnsubscribeMail;
use App\Domain\Subscriptions\WelcomeLinks;
use App\Enums\SubscriberStatus;
use App\Mail\EditionMail;
use App\Models\Subscriber;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

/**
 * Première lettre, avec le bloc de confirmation en tête (ADR 007). Son contenu est l'édition du
 * dernier créneau d'envoi des réglages choisis (WelcomeEdition, ADR 012) ; rien n'est enregistré
 * avant la confirmation.
 */
final class SendWelcomeLetter implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public readonly int $subscriberId) {}

    public function handle(WelcomeEdition $welcome, EditionViewFactory $views, WelcomeLinks $links): void
    {
        $subscriber = Subscriber::query()->with(['preferences', 'mediaChoices'])->find($this->subscriberId);
        $settings = $subscriber?->readerSettings();
        if (! $subscriber instanceof Subscriber || $subscriber->status !== SubscriberStatus::Pending || $settings === null) {
            return; // effacé, confirmé ou désinscrit entre-temps
        }

        $now = CarbonImmutable::now();
        $composed = $welcome->compose($subscriber, $settings, $now);
        $base = rtrim((string) config('app.url'), '/');
        $decline = $links->decline($subscriber);
        $urls = new EditionUrls(
            preferences: $base.'/preferences/'.$subscriber->preferences_key,
            pause: $base.'/preferences/'.$subscriber->preferences_key.'#pause',
            unsubscribe: $decline,
            media: $base.'/medias',
            rule: $base.'/la-regle',
            confirm: $links->confirm($subscriber),
            welcomeUnsubscribe: $decline,
            unsubscribeMail: app(UnsubscribeMail::class)->addressFor($subscriber),
        );

        $view = $views->make(
            $composed,
            $settings,
            $urls,
            $now,
            $subscriber->preferences->send_times ?? [],
            welcome: true,
            recipient: $subscriber->email,
            subscribedAt: $subscriber->subscribed_at->toImmutable(),
            expiresAt: $links->expiresAt($subscriber)->toImmutable(),
            links: $subscriber->clicks_consent ? app(RedirectLinkBuilder::class) : null,
            timezone: $subscriber->preferences?->zone(),
        );

        Mail::to($subscriber->email)->send(new EditionMail($view));
    }
}
