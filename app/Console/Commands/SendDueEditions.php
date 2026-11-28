<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Mail\EditionUrls;
use App\Domain\Mail\EditionViewFactory;
use App\Domain\Mail\RedirectLinkBuilder;
use App\Domain\Mail\ShareLink;
use App\Domain\Mail\WelcomeProgram;
use App\Domain\Selection\EditionBuilder;
use App\Domain\Sending\EditionRecorder;
use App\Domain\Sending\ProjectMessages;
use App\Domain\Sending\SendPlan;
use App\Domain\Subscriptions\NextSend;
use App\Domain\Subscriptions\Reconfirmation;
use App\Domain\Subscriptions\ReconfirmLinks;
use App\Domain\Subscriptions\UnsubscribeLinks;
use App\Domain\Subscriptions\UnsubscribeMail;
use App\Enums\FollowStatus;
use App\Jobs\SendEdition;
use App\Models\Media;
use App\Models\Subscriber;
use App\Models\SubscriberPreference;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Envois planifiés (T22), chaque minute : pour chaque abonné qui reçoit les éditions (confirmé,
 * pas en pause), chaque heure d'envoi tombée depuis quelques minutes (rattrapage d'une passe
 * manquée) et pas encore envoyée est composée, enregistrée, puis confiée à la file. Les heures
 * se lisent dans le fuseau de l'abonné (T41, SendPlan) ; la sélection, elle, ne dépend que de
 * l'instant d'envoi.
 */
final class SendDueEditions extends Command
{
    protected $signature = 'lacrue:send-due';

    protected $description = 'Compose et met en file les éditions dont l’heure d’envoi est arrivée';

    public function handle(EditionBuilder $builder, EditionViewFactory $views, EditionRecorder $recorder, ProjectMessages $messages, Reconfirmation $reconfirmation, SendPlan $plan): int
    {
        $activeMessage = $messages->active();
        $redirects = app(RedirectLinkBuilder::class);
        $now = CarbonImmutable::instance(Carbon::now())->startOfMinute();
        $from = $now->subMinutes(max(0, (int) config('lacrue.send.catch_up_minutes', 15)));
        $queued = 0;
        $empty = 0;
        // Programme de bienvenue : le nombre de médias de l'encart « annuaire » est celui de l'accueil.
        $welcome = WelcomeProgram::fromConfig();
        $mediaCount = Media::query()->where('follow_status', FollowStatus::Included)->count();
        $instanceName = (string) config('lacrue.instance_name');
        $shareMailto = ShareLink::mailto($instanceName, rtrim((string) config('app.url'), '/').'/');

        Subscriber::query()->receivingEditions()->with(['preferences', 'mediaChoices'])->chunkById(200, function ($subscribers) use ($builder, $views, $recorder, $messages, $reconfirmation, $plan, $activeMessage, $redirects, $from, $now, $welcome, $mediaCount, $instanceName, $shareMailto, &$queued, &$empty): void {
            foreach ($subscribers as $subscriber) {
                $preferences = $subscriber->preferences;
                $settings = $subscriber->readerSettings();
                if (! $preferences instanceof SubscriberPreference || $settings === null) {
                    continue;
                }

                $timezone = $preferences->zone();
                foreach ($plan->due($subscriber, $preferences, $from, $now) as $scheduledFor) {
                    // Revérifié juste avant d'enregistrer : une édition de cette passe compte déjà pour la journée.
                    if (! $plan->isDue($subscriber, $preferences, $scheduledFor)) {
                        continue;
                    }

                    $message = $messages->pendingFor($subscriber, $activeMessage);
                    $composed = $builder->build($settings, $scheduledFor, $message?->body);
                    // Bandeau « Vous lisez toujours ? » (T36) : il ne change rien à la sélection des articles.
                    $asks = $reconfirmation->stepFor($subscriber, $now)->showsBanner();
                    $urls = $this->urls($subscriber, $asks);
                    // Encart de bienvenue : il ne dépend que du nombre d'encarts déjà envoyés, pas de la lecture.
                    $step = $welcome->stepFor($subscriber->welcome_steps_sent, $asks, $mediaCount, $urls, $shareMailto, $instanceName);
                    $view = $views->make($composed, $settings, $urls, $scheduledFor, $preferences->send_times,
                        recipient: $subscriber->email,
                        subscribedAt: ($subscriber->confirmed_at ?? $subscriber->subscribed_at)->toImmutable(),
                        expiresAt: NextSend::after($preferences->frequency, $preferences->send_times, $preferences->weekly_day, $scheduledFor, $timezone),
                        timezone: $timezone,
                        links: $subscriber->clicks_consent ? $redirects : null,
                        reconfirmBy: $asks ? $reconfirmation->pauseDate($subscriber, $now) : null,
                        welcomeStep: $step,
                    );
                    $edition = $recorder->record($subscriber, $preferences->frequency, $composed, $scheduledFor, $builder->windowStart($settings, $scheduledFor), $view->subject, $message);
                    if ($edition === null) {
                        continue;
                    }
                    if ($composed->isEmpty()) {
                        $empty++;

                        continue;
                    }

                    SendEdition::dispatch($edition->id, $view, $subscriber->email)->afterCommit();
                    $queued++;
                    if ($asks) {
                        // Première lettre qui pose la question : le délai avant la pause part d'ici.
                        $reconfirmation->markAsked($subscriber, Carbon::now());
                        $subscriber->refresh();
                    }
                }
            }
        });

        if ($queued + $empty > 0) {
            $this->info("{$queued} ".($queued > 1 ? 'éditions mises' : 'édition mise')." en file, {$empty} vide".($empty > 1 ? 's' : '').'.');
        }

        return self::SUCCESS;
    }

    private function urls(Subscriber $subscriber, bool $asksReconfirmation = false): EditionUrls
    {
        $base = rtrim((string) config('app.url'), '/');
        $preferences = $base.'/preferences/'.$subscriber->preferences_key;

        return new EditionUrls(
            preferences: $preferences,
            pause: $preferences.'#pause',
            unsubscribe: app(UnsubscribeLinks::class)->for($subscriber),
            unsubscribeMail: app(UnsubscribeMail::class)->addressFor($subscriber),
            media: $base.'/medias',
            rule: $base.'/la-regle',
            reconfirm: $asksReconfirmation ? app(ReconfirmLinks::class)->for($subscriber) : null,
        );
    }
}
