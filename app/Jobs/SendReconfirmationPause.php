<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Subscriptions\Reconfirmation;
use App\Domain\Subscriptions\ReconfirmLinks;
use App\Domain\Subscriptions\UnsubscribeLinks;
use App\Domain\Subscriptions\UnsubscribeMail;
use App\Enums\SubscriberStatus;
use App\Mail\ReconfirmationPauseMail;
use App\Models\Subscriber;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

/**
 * Dernier message après la pause faute de réponse (T36, ADR 018). La file ne contient que le
 * numéro de l'abonné : l'adresse et les liens sont lus au moment de l'envoi. Rien ne part si
 * l'abonné a repris, s'est désinscrit ou a été effacé entre-temps.
 */
final class SendReconfirmationPause implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public readonly int $subscriberId) {}

    public function handle(Reconfirmation $reconfirmation, ReconfirmLinks $links): void
    {
        $subscriber = Subscriber::query()->find($this->subscriberId);
        if (! $subscriber instanceof Subscriber || $subscriber->status !== SubscriberStatus::Active || ! $subscriber->isReconfirmationPaused()) {
            return;
        }
        $eraseAt = $reconfirmation->eraseDate($subscriber);
        if ($eraseAt === null) {
            return;
        }

        Mail::to($subscriber->email)->send(new ReconfirmationPauseMail(
            instanceName: (string) config('lacrue.instance_name'),
            resumeUrl: $links->for($subscriber),
            unsubscribeUrl: app(UnsubscribeLinks::class)->for($subscriber),
            preferencesUrl: rtrim((string) config('app.url'), '/').'/preferences/'.$subscriber->preferences_key,
            eraseOn: $eraseAt->setTimezone((string) config('lacrue.timezone'))->locale('fr')->isoFormat('D MMMM YYYY'),
            recipient: $subscriber->email,
            unsubscribeMail: app(UnsubscribeMail::class)->addressFor($subscriber),
        ));
    }
}
