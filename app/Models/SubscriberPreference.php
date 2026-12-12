<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Subscriptions\Timezones;
use App\Enums\Frequency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Réglages déclarés par l'abonné.
 *
 * @property Frequency $frequency
 * @property list<string> $send_times
 * @property int|null $weekly_day
 * @property list<string> $themes
 * @property list<string> $countries
 * @property list<string> $regions
 * @property list<string>|null $subdivisions départements à privilégier, codes « FR-38 » (ADR 038)
 * @property list<string> $formats
 * @property bool $investigations_only
 * @property bool $exclude_paywalled
 * @property int $max_items
 * @property string|null $timezone identifiant IANA déclaré (T41) ; voir zone()
 */
class SubscriberPreference extends Model
{
    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'frequency' => Frequency::class,
            'send_times' => 'array',
            'weekly_day' => 'integer',
            'themes' => 'array',
            'countries' => 'array',
            'regions' => 'array',
            'subdivisions' => 'array',
            'formats' => 'array',
            'investigations_only' => 'boolean',
            'exclude_paywalled' => 'boolean',
            'other_local_media' => 'boolean',
            'max_items' => 'integer',
        ];
    }

    /** Fuseau des heures d'envoi et des dates de la lettre : celui déclaré, ou celui de l'instance. */
    public function zone(): string
    {
        return Timezones::resolve($this->timezone);
    }

    /**
     * @return BelongsTo<Subscriber, $this>
     */
    public function subscriber(): BelongsTo
    {
        return $this->belongsTo(Subscriber::class);
    }
}
