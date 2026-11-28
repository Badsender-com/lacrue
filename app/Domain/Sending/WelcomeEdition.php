<?php

declare(strict_types=1);

namespace App\Domain\Sending;

use App\Domain\Selection\ArticleExposures;
use App\Domain\Selection\ComposedEdition;
use App\Domain\Selection\EditionBuilder;
use App\Domain\Selection\ReaderSettings;
use App\Domain\Subscriptions\NextSend;
use App\Models\Subscriber;
use Carbon\CarbonImmutable;

/**
 * Contenu de la lettre de bienvenue (ADR 012) : l'édition du dernier créneau d'envoi des réglages
 * choisis, celle qu'a reçue tout lecteur aux mêmes réglages ; vide, une édition composée à l'instant.
 *
 * Rien n'est enregistré à l'envoi : une inscription jamais confirmée (ou un robot) ne doit pas
 * peser sur la sélection des abonnés. À la confirmation, les articles de cette édition sont
 * enregistrés comme parus pour ce créneau, pour que la lettre suivante ne les répète pas ; la
 * rotation des médias, elle, n'est alimentée que par les éditions planifiées.
 */
final class WelcomeEdition
{
    public function __construct(
        private readonly EditionBuilder $builder,
        private readonly ArticleExposures $articleExposures,
    ) {}

    public function compose(Subscriber $subscriber, ReaderSettings $settings, CarbonImmutable $now): ComposedEdition
    {
        $slot = $this->slot($subscriber, $now);
        if ($slot !== null) {
            $edition = $this->builder->build($settings, $slot);
            if (! $edition->isEmpty()) {
                return $edition;
            }
        }

        return $this->builder->build($settings, $now);
    }

    /** Après la confirmation : les articles de la lettre de bienvenue comptent comme parus. */
    public function recordAsShown(Subscriber $subscriber): void
    {
        $subscriber->loadMissing(['preferences', 'mediaChoices']);
        $settings = $subscriber->readerSettings();
        $slot = $this->slot($subscriber, $subscriber->subscribed_at->toImmutable());
        if ($settings === null || $slot === null) {
            return;
        }

        $edition = $this->builder->build($settings, $slot);
        foreach ($edition->sections as $section) {
            $this->articleExposures->record($section->key(), $settings->frequency, $slot->toDateTimeImmutable(), array_map(static fn ($item): int => $item->id, $section->items));
        }
    }

    private function slot(Subscriber $subscriber, CarbonImmutable $at): ?CarbonImmutable
    {
        $preferences = $subscriber->preferences;

        // Dernier créneau dans le fuseau du lecteur (T41) : celui d'un lecteur aux mêmes réglages.
        return $preferences === null ? null : NextSend::before($preferences->frequency, $preferences->send_times, $preferences->weekly_day, $at, $preferences->zone());
    }
}
