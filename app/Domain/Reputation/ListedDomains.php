<?php

declare(strict_types=1);

namespace App\Domain\Reputation;

use App\Models\Article;
use App\Models\DomainCheck;
use App\Models\Media;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Domaines inscrits sur une liste de réputation, lus en base au moment de composer (T37) : aucune
 * requête DNS pendant l'envoi. Un domaine jamais vérifié, ou dont les listes n'ont pas répondu,
 * n'est pas retenu : l'envoi ne s'arrête pas pour une panne de liste.
 */
final class ListedDomains
{
    /** @param  array<string, list<string>>  $listed */
    public function __construct(private readonly array $listed) {}

    public static function load(): self
    {
        $listed = [];
        foreach (DomainCheck::query()->whereNotNull('listed_on')->get(['domain', 'listed_on']) as $check) {
            if ($check->isListed()) {
                $listed[$check->domain] = $check->listed_on ?? [];
            }
        }

        return new self($listed);
    }

    public function blocks(?string $url): bool
    {
        $host = DomainNames::fromUrl($url);

        return $host !== null && isset($this->listed[$host]);
    }

    public function isEmpty(): bool
    {
        return $this->listed === [];
    }

    /**
     * Domaines inscrits vers lesquels renvoie un média (site, infolettre, flux, articles récents),
     * pour l'administration et le serveur MCP.
     *
     * @return Collection<int, DomainCheck>
     */
    public static function forMedia(Media $media): Collection
    {
        $urls = [
            $media->website_url, $media->newsletter_url,
            ...$media->feeds()->pluck('url')->all(),
            ...$media->articles()->where('first_seen_at', '>=', Carbon::now()->subDays(max(1, (int) config('lacrue.reputation.article_days'))))->pluck('url')->all(),
        ];
        $domains = array_values(array_unique(array_filter(array_map(static fn (mixed $u): ?string => DomainNames::fromUrl(is_string($u) ? $u : null), $urls))));

        return DomainCheck::query()->whereIn('domain', $domains)->whereNotNull('listed_on')->orderBy('domain')->get()
            ->filter(static fn (DomainCheck $c): bool => $c->isListed())->values();
    }

    /** Média vers lequel renvoie un domaine (site, infolettre, flux, puis articles récents), pour l'alerte. */
    public static function mediaFor(string $domain): ?Media
    {
        foreach (Media::query()->with('feeds:id,media_id,url')->orderBy('id')->get() as $media) {
            $hosts = [DomainNames::fromUrl($media->website_url), DomainNames::fromUrl($media->newsletter_url), ...$media->feeds->map(static fn ($f): ?string => DomainNames::fromUrl($f->url))->all()];
            if (in_array($domain, $hosts, true)) {
                return $media;
            }
        }

        $article = Article::query()
            ->where('first_seen_at', '>=', Carbon::now()->subDays(max(1, (int) config('lacrue.reputation.article_days'))))
            ->where(fn ($q) => $q->where('url', 'like', '%://'.$domain.'/%')->orWhere('url', 'like', '%://www.'.$domain.'/%'))
            ->first(['id', 'media_id']);

        return $article?->media;
    }
}
