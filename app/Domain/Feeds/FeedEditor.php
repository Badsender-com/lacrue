<?php

declare(strict_types=1);

namespace App\Domain\Feeds;

use App\Domain\Admin\AdminJournal;
use App\Domain\Media\FollowUp;
use App\Domain\Network\BlockedUrl;
use App\Domain\Network\OutboundUrlGuard;
use App\Enums\ContentFormat;
use App\Models\Feed;
use App\Models\Media;
use Illuminate\Validation\ValidationException;

/**
 * Ajout et réglage des flux d'un média (administration et serveur MCP). Un média peut avoir plusieurs
 * flux : le principal, et par exemple un flux de podcast ou de vidéo, dont le format par défaut étiquette
 * les articles quand leurs fichiers joints ne le disent pas. Un flux ne se supprime pas (ses articles
 * partiraient avec lui) : il se désactive.
 */
final class FeedEditor
{
    public function __construct(
        private readonly OutboundUrlGuard $guard,
        private readonly AdminJournal $journal,
        private readonly FollowUp $followUp,
    ) {}

    public function add(Media $media, string $url, ?ContentFormat $format = null, bool $active = true): Feed
    {
        $url = $this->checkUrl($url);
        if ($media->feeds()->where('url', $url)->exists()) {
            throw ValidationException::withMessages(['url' => 'Ce média a déjà ce flux.']);
        }

        $feed = $media->feeds()->create([
            'url' => $url,
            'default_format' => $format,
            'is_active' => $active,
            'interval_minutes' => FetchPolicy::fromConfig()->initialMinutes, // la collecte l'ajuste ensuite au rythme du flux (T40)
        ]);
        $this->journal->record('feed.create', 'feed', $feed->id, "{$media->name} · {$url}", [], self::snapshot($feed));
        $this->followUp->refreshOne($media->refresh());

        return $feed;
    }

    /** @param  array{url?: string, default_format?: ?ContentFormat, is_active?: bool}  $changes */
    public function update(Feed $feed, array $changes): Feed
    {
        $before = self::snapshot($feed);
        if (array_key_exists('url', $changes)) {
            $url = $this->checkUrl($changes['url']);
            if ($url !== $feed->url && Feed::where('media_id', $feed->media_id)->where('url', $url)->exists()) {
                throw ValidationException::withMessages(['url' => 'Ce média a déjà ce flux.']);
            }
            if ($url !== $feed->url) {
                // Nouvelle adresse : on repart de zéro pour la lecture conditionnelle et les erreurs.
                $feed->fill(['url' => $url, 'etag' => null, 'last_modified' => null, 'consecutive_errors' => 0, 'next_fetch_at' => null]);
            }
        }
        if (array_key_exists('default_format', $changes)) {
            $feed->default_format = $changes['default_format'];
        }
        if (array_key_exists('is_active', $changes)) {
            $feed->is_active = $changes['is_active'];
        }
        $feed->save();

        $media = $feed->media()->firstOrFail();
        $this->journal->record('feed.update', 'feed', $feed->id, "{$media->name} · {$feed->url}", $before, self::snapshot($feed));
        $this->followUp->refreshOne($media);

        return $feed;
    }

    /** @return array<string, mixed> */
    public static function snapshot(Feed $feed): array
    {
        return ['url' => $feed->url, 'default_format' => $feed->default_format?->value, 'is_active' => (bool) $feed->is_active];
    }

    private function checkUrl(string $url): string
    {
        $url = trim($url);
        if (mb_strlen($url) > 2048 || filter_var($url, FILTER_VALIDATE_URL) === false) {
            throw ValidationException::withMessages(['url' => 'Adresse de flux invalide.']);
        }
        try {
            $this->guard->check($url);
        } catch (BlockedUrl $e) {
            throw ValidationException::withMessages(['url' => 'Adresse refusée : '.$e->getMessage()]);
        }

        return $url;
    }
}
