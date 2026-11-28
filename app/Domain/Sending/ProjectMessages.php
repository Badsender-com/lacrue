<?php

declare(strict_types=1);

namespace App\Domain\Sending;

use App\Models\ProjectMessage;
use App\Models\Subscriber;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Le mot de La Crue (T24) : un seul message actif à la fois, glissé une seule fois dans le
 * prochain envoi planifié de chaque abonné confirmé, quel que soit son rythme. Jamais dans la
 * lettre de bienvenue.
 */
final class ProjectMessages
{
    public const MAX_LENGTH = 600;

    public function active(): ?ProjectMessage
    {
        return ProjectMessage::query()->where('is_active', true)->latest('published_at')->first();
    }

    /** Publie un nouveau mot ; le précédent est retiré. */
    public function publish(string $body): ProjectMessage
    {
        return DB::transaction(function () use ($body): ProjectMessage {
            ProjectMessage::query()->where('is_active', true)->update(['is_active' => false]);

            return ProjectMessage::create(['body' => trim($body), 'is_active' => true, 'published_at' => Carbon::now()]);
        });
    }

    public function withdraw(): void
    {
        ProjectMessage::query()->where('is_active', true)->update(['is_active' => false]);
    }

    /** Le mot actif, si cet abonné ne l'a pas encore reçu. */
    public function pendingFor(Subscriber $subscriber, ?ProjectMessage $active): ?ProjectMessage
    {
        if ($active === null) {
            return null;
        }

        return $active->deliveries()->where('subscriber_id', $subscriber->id)->exists() ? null : $active;
    }

    public function markDelivered(ProjectMessage $message, Subscriber $subscriber): void
    {
        $message->deliveries()->insertOrIgnore([
            'project_message_id' => $message->id,
            'subscriber_id' => $subscriber->id,
            'delivered_at' => Carbon::now(),
        ]);
    }
}
