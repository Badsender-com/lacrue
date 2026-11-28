<?php

declare(strict_types=1);

namespace App\Domain\Sending;

use App\Domain\Selection\ArticleExposures;
use App\Domain\Selection\ComposedEdition;
use App\Domain\Selection\MediaExposures;
use App\Enums\EditionStatus;
use App\Enums\Frequency;
use App\Models\Edition;
use App\Models\ProjectMessage;
use App\Models\Subscriber;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Enregistre une édition planifiée (T22) : l'édition et ses articles, les médias exposés par
 * rubrique et par jour (rotation, T14) et les articles parus par rubrique et par rythme
 * (fraîcheur, ADR 008). Tout ou rien, dans une transaction ; la clé unique (abonné, heure)
 * empêche un double envoi si la commande est relancée.
 */
final class EditionRecorder
{
    public function __construct(
        private readonly MediaExposures $mediaExposures,
        private readonly ArticleExposures $articleExposures,
        private readonly ProjectMessages $messages,
    ) {}

    /** @return Edition|null l'édition enregistrée ; null si elle existait déjà */
    public function record(
        Subscriber $subscriber,
        Frequency $frequency,
        ComposedEdition $edition,
        CarbonImmutable $scheduledFor,
        CarbonImmutable $periodStart,
        string $subject,
        ?ProjectMessage $message = null,
    ): ?Edition {
        try {
            return DB::transaction(function () use ($subscriber, $frequency, $edition, $scheduledFor, $periodStart, $subject, $message): Edition {
                $record = Edition::create([
                    'subscriber_id' => $subscriber->id,
                    'scheduled_for' => $scheduledFor,
                    'period_start' => $periodStart,
                    'period_end' => $scheduledFor,
                    'status' => $edition->isEmpty() ? EditionStatus::Empty : EditionStatus::Composed,
                    'subject' => $edition->isEmpty() ? null : $subject,
                    'items_count' => $edition->articleCount(),
                    'media_count' => $edition->mediaCount(),
                ]);

                $position = 0;
                foreach ($edition->sections as $section) {
                    $rows = [];
                    foreach ($section->items as $item) {
                        $rows[] = ['edition_id' => $record->id, 'article_id' => $item->id, 'section' => $section->key(), 'position' => ++$position];
                    }
                    DB::table('edition_items')->insert($rows);
                }
                $this->recordExposures($frequency, $edition, $scheduledFor);

                // Le mot de La Crue compte comme reçu s'il part vraiment (pas dans une édition vide).
                if ($message !== null && ! $edition->isEmpty()) {
                    $this->messages->markDelivered($message, $subscriber);
                }

                return $record;
            });
        } catch (UniqueConstraintViolationException) {
            return null; // déjà enregistrée par une passe précédente ou concurrente
        }
    }

    /** Médias exposés et articles parus d'une édition planifiée, par rubrique (rotation T14, fraîcheur ADR 008). */
    private function recordExposures(Frequency $frequency, ComposedEdition $edition, CarbonImmutable $scheduledFor): void
    {
        $editionDate = $scheduledFor->setTimezone((string) config('lacrue.timezone'))->toDateString();
        foreach ($edition->sections as $section) {
            $this->mediaExposures->record($section->key(), $editionDate, array_map(static fn ($i): int => $i->mediaId, $section->items));
            $this->articleExposures->record($section->key(), $frequency, $scheduledFor->toDateTimeImmutable(), array_map(static fn ($i): int => $i->id, $section->items));
        }
    }
}
