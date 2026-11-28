<?php

declare(strict_types=1);

namespace App\Domain\Delivery;

use App\Domain\Subscriptions\Preferences;
use App\Models\Subscriber;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Applique un événement de remise Sweego (T35) : rebond définitif ou plainte, l'abonné est
 * effacé ; rebonds temporaires sur N jours différents en M jours, aussi. Ne garde que des
 * compteurs par jour et, tant qu'il le faut, les jours de rebond temporaire d'un abonné.
 * L'adresse reçue sert à retrouver l'abonné et n'est écrite nulle part.
 */
final class DeliveryEvents
{
    public function __construct(
        private readonly BounceRule $rule,
        private readonly Preferences $preferences,
    ) {}

    /**
     * @param  array<string, mixed>  $event
     */
    public function handle(array $event, ?Carbon $now = null): DeliveryOutcome
    {
        $now ??= Carbon::now();
        $type = is_string($event['event_type'] ?? null) ? $event['event_type'] : '';
        $code = is_numeric($event['response_code'] ?? null) ? (int) $event['response_code'] : null;
        $details = is_string($event['details'] ?? null) ? $event['details'] : '';
        $outcome = $this->rule->classify($type, $code, $details);
        if ($outcome === DeliveryOutcome::Ignore) {
            return $outcome;
        }

        $day = $now->copy()->setTimezone((string) config('lacrue.timezone'))->toDateString();
        $this->count($day, match (true) {
            $type === 'complaint' => 'complaints',
            $outcome === DeliveryOutcome::SenderSide => 'sender_side',
            $type === 'hard_bounce' && $outcome === DeliveryOutcome::Erase => 'hard_bounces',
            default => 'soft_bounces',
        });

        $recipient = is_string($event['recipient'] ?? null) ? mb_strtolower(trim($event['recipient'])) : '';
        $subscriber = $recipient === '' ? null : Subscriber::query()->where('email', $recipient)->first();
        if ($subscriber === null || $outcome === DeliveryOutcome::SenderSide) {
            return $outcome;
        }

        if ($outcome === DeliveryOutcome::Soft) {
            DB::table('subscriber_soft_bounces')->insertOrIgnore(['subscriber_id' => $subscriber->id, 'day' => $day]);
            $window = max(1, (int) config('lacrue.delivery.soft_bounce_window_days', 30));
            $days = DB::table('subscriber_soft_bounces')->where('subscriber_id', $subscriber->id)
                ->where('day', '>', $now->copy()->setTimezone((string) config('lacrue.timezone'))->subDays($window)->toDateString())
                ->count();
            if ($days < max(1, (int) config('lacrue.delivery.soft_bounce_days', 5))) {
                return $outcome;
            }
        }

        $this->preferences->erase($subscriber);
        $this->count($day, 'erased');

        return $outcome;
    }

    private function count(string $day, string $column): void
    {
        DB::table('delivery_stats')->insertOrIgnore(['day' => $day]);
        DB::table('delivery_stats')->where('day', $day)->increment($column);
    }
}
