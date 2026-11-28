<?php

declare(strict_types=1);

namespace App\Domain\Subscriptions;

use App\Domain\Sending\WelcomeEdition;
use App\Enums\SubscriberStatus;
use App\Models\Subscriber;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Confirmation d'une inscription en attente (ADR 007), depuis la lettre de bienvenue ou le centre de préférences. */
final class Confirmation
{
    public function __construct(
        private readonly SignupStats $stats,
        private readonly WelcomeEdition $welcome,
    ) {}

    /** @return bool vrai si l'inscription vient d'être confirmée, faux si elle l'était déjà */
    public function confirm(Subscriber $subscriber): bool
    {
        $confirmed = DB::transaction(function () use ($subscriber): bool {
            $fresh = Subscriber::query()->lockForUpdate()->findOrFail($subscriber->id);
            if ($fresh->status !== SubscriberStatus::Pending) {
                return false;
            }
            $fresh->update(['status' => SubscriberStatus::Active, 'confirmed_at' => Carbon::now()]);
            $this->stats->increment('confirmed');

            return true;
        });

        // Les articles de la lettre de bienvenue comptent désormais comme parus (ADR 012).
        if ($confirmed) {
            $this->welcome->recordAsShown($subscriber->refresh());
        }

        return $confirmed;
    }
}
