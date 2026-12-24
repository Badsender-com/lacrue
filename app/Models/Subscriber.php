<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Media\Subdivisions;
use App\Domain\Selection\ReaderSettings;
use App\Enums\ContentFormat;
use App\Enums\SubscriberMediaMode;
use App\Enums\SubscriberStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * Un abonné. Aucune donnée de comportement n'y est rattachée.
 *
 * @property SubscriberStatus $status
 * @property Carbon $subscribed_at
 * @property Carbon|null $confirmed_at
 * @property bool $clicks_consent
 * @property Carbon|null $paused_until
 * @property Carbon|null $last_reconfirmed_at
 * @property Carbon|null $reconfirmation_asked_at
 * @property Carbon|null $reconfirmation_paused_at
 * @property int $welcome_steps_sent
 * @property string $preferences_key clé du centre de préférences, chiffrée en base (T46)
 * @property string $preferences_key_hash empreinte SHA-256 de la clé, pour la retrouver
 */
class Subscriber extends Model
{
    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => SubscriberStatus::class,
            'subscribed_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'clicks_consent' => 'boolean',
            'paused_until' => 'datetime',
            'last_reconfirmed_at' => 'datetime',
            'reconfirmation_asked_at' => 'datetime',
            'reconfirmation_paused_at' => 'datetime',
            'welcome_steps_sent' => 'integer',
            // Chiffrée avec APP_KEY (T46) : une copie de la base seule ne donne pas les liens personnels.
            'preferences_key' => 'encrypted',
        ];
    }

    /** L'empreinte suit la clé : c'est par elle qu'on retrouve la personne à partir d'un lien. */
    protected static function booted(): void
    {
        static::saving(function (Subscriber $subscriber): void {
            if ($subscriber->isDirty('preferences_key')) {
                $subscriber->preferences_key_hash = self::keyHash((string) $subscriber->preferences_key);
            }
        });
    }

    public static function keyHash(string $key): string
    {
        return hash('sha256', $key);
    }

    /**
     * @param  Builder<Subscriber>  $query
     * @return Builder<Subscriber>
     */
    public function scopeWithPreferencesKey(Builder $query, string $key): Builder
    {
        return $query->where('preferences_key_hash', self::keyHash($key));
    }

    /**
     * @return HasOne<SubscriberPreference, $this>
     */
    public function preferences(): HasOne
    {
        return $this->hasOne(SubscriberPreference::class);
    }

    /**
     * @return HasMany<SubscriberMedia, $this>
     */
    public function mediaChoices(): HasMany
    {
        return $this->hasMany(SubscriberMedia::class);
    }

    /**
     * @return HasMany<Edition, $this>
     */
    public function editions(): HasMany
    {
        return $this->hasMany(Edition::class);
    }

    /**
     * @return HasMany<ProjectMessageDelivery, $this>
     */
    public function messageDeliveries(): HasMany
    {
        return $this->hasMany(ProjectMessageDelivery::class);
    }

    /**
     * Abonnés qui reçoivent les éditions planifiées : confirmés (jamais « en attente », ADR 007),
     * pas en pause volontaire, pas en pause faute de réponse à la reconfirmation (T36).
     *
     * @param  Builder<Subscriber>  $query
     * @return Builder<Subscriber>
     */
    public function scopeReceivingEditions(Builder $query): Builder
    {
        return $query->where('status', SubscriberStatus::Active)
            ->whereNull('reconfirmation_paused_at')
            ->where(fn (Builder $q) => $q->whereNull('paused_until')->orWhere('paused_until', '<=', now()));
    }

    /** En pause faute de réponse à « Vous lisez toujours ? » (T36), distincte de la pause volontaire. */
    public function isReconfirmationPaused(): bool
    {
        return $this->reconfirmation_paused_at !== null;
    }

    /** Réglages de composition tirés des préférences déclarées ; null sans préférences. */
    public function readerSettings(): ?ReaderSettings
    {
        $preferences = $this->preferences;
        if (! $preferences instanceof SubscriberPreference) {
            return null;
        }

        $choices = $this->mediaChoices;
        $ids = static fn (SubscriberMediaMode $mode): array => $choices
            ->filter(static fn (SubscriberMedia $c): bool => $c->mode === $mode)
            ->map(static fn (SubscriberMedia $c): int => (int) $c->media_id)
            ->values()->all();

        // Zones locales (ADR 048) : régions françaises puis zones des autres pays, chacune sa rubrique.
        [$areas, $near] = app(Subdivisions::class)->readerAreas($preferences->subdivisions ?? [], $preferences->regions ?? []);

        return new ReaderSettings(
            frequency: $preferences->frequency,
            themes: $preferences->themes ?? [],
            countries: $preferences->countries ?? [],
            regions: $areas,
            formats: array_values(array_filter(array_map(static fn (string $f): ?ContentFormat => ContentFormat::tryFrom($f), $preferences->formats ?? []))),
            investigationsOnly: $preferences->investigations_only,
            excludePaywalled: $preferences->exclude_paywalled,
            maxItems: $preferences->max_items,
            priorityMediaIds: $ids(SubscriberMediaMode::Priority),
            excludedMediaIds: $ids(SubscriberMediaMode::Excluded),
            otherLocalMedia: $preferences->other_local_media,
            subdivisions: $near,
        );
    }
}
