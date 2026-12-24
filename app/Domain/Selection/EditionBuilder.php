<?php

declare(strict_types=1);

namespace App\Domain\Selection;

use App\Domain\Classification\Dictionary;
use App\Domain\Media\Subdivisions;
use App\Domain\Network\OutboundUrlGuard;
use App\Domain\Reputation\ListedDomains;
use App\Enums\FollowStatus;
use App\Models\Article;
use App\Models\Feed;
use App\Models\Media;
use Carbon\CarbonImmutable;

/**
 * Prépare la composition à partir de la base : articles de la période, expositions des médias,
 * médias à faire découvrir ; puis appelle EditionComposer. N'enregistre rien (T22 s'en charge).
 *
 * Ce qu'il lit est gardé en mémoire le temps de l'objet : une passe d'envoi (lacrue:send-due)
 * compose des centaines de lettres sur quelques fenêtres, et ne charge chaque fenêtre qu'une fois.
 */
final class EditionBuilder
{
    /** @var array<string, mixed> */
    private array $memo = [];

    public function __construct(
        private readonly EditionComposer $composer,
        private readonly MediaExposures $exposures,
        private readonly ArticleExposures $articleExposures,
        private readonly Freshness $freshness,
        private readonly Dictionary $dictionary,
    ) {}

    /** Début de la fenêtre de fraîcheur d'une édition (ADR 008) : sert aussi de début de période enregistré. */
    public function windowStart(ReaderSettings $settings, CarbonImmutable $scheduledFor): CarbonImmutable
    {
        return CarbonImmutable::instance($this->freshness->windowStart($settings->frequency, $scheduledFor->toDateTimeImmutable()));
    }

    /** @param  CarbonImmutable  $scheduledFor  heure d'envoi (en UTC ou non : elle est ramenée à l'heure de l'instance) */
    public function build(ReaderSettings $settings, CarbonImmutable $scheduledFor, ?string $projectMessage = null): ComposedEdition
    {
        $since = $this->windowStart($settings, $scheduledFor);
        $local = $scheduledFor->setTimezone((string) config('lacrue.timezone'));
        $editionDate = $local->format('Y-m-d');
        $allThemes = array_keys($this->dictionary->themeLabels());

        $sectionKeys = [
            ...($settings->themes === [] ? $allThemes : $settings->themes),
            ...array_map(static fn (string $r): string => 'region:'.$r, $settings->regions),
        ];
        $exposures = [];
        $shown = [];
        foreach ($sectionKeys as $key) {
            $exposures[$key] = $this->remember("exposures|{$key}|{$editionDate}", fn (): array => $this->exposures->lastBefore($key, $editionDate));
            $shown[$key] = $this->remember("shown|{$key}|{$settings->frequency->value}|{$since->getTimestamp()}|{$scheduledFor->getTimestamp()}", fn (): array => $this->articleExposures->shownBetween($key, $settings->frequency, $since->toDateTimeImmutable(), $scheduledFor->toDateTimeImmutable()));
        }

        return $this->composer->compose(
            $settings,
            $this->remember("articles|{$since->getTimestamp()}|{$scheduledFor->getTimestamp()}", fn (): array => $this->articles($since, $scheduledFor)),
            $local->format('Y-m-d H:i'),
            $allThemes,
            $exposures,
            $this->remember('discoverable', fn (): array => $this->discoverable()),
            $projectMessage,
            $shown,
            $scheduledFor->toDateTimeImmutable(),
        );
    }

    /**
     * Articles de la fenêtre de fraîcheur : collectés depuis $from, et dont la date effective
     * (publication, à défaut collecte) est elle aussi dans la fenêtre (ADR 008). Sans ceux que les
     * règles de l'instance tiennent hors des lettres : autre langue, contenu sponsorisé, catégorie
     * hors sélection (InstanceRules, ADR 026 et 027), flux hors lettres (ADR 035).
     *
     * @return list<ArticleCard>
     */
    public function articles(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $rules = InstanceRules::fromConfig();
        $listed = $this->listedDomains();
        $zones = app(Subdivisions::class);

        return Article::query()
            ->with(['themes:id,article_id,theme', 'places:id,article_id,region', 'media:id,country,region,subdivisions,follow_status'])
            ->where('first_seen_at', '>=', $from)
            ->where('first_seen_at', '<', $to)
            // Retiré à la main par l'équipe (doublon, page introuvable, ADR 045).
            ->whereNull('withdrawn_at')
            ->whereHas('media', fn ($q) => $q->where('follow_status', '!=', FollowStatus::Excluded->value)->orWhereNull('follow_status'))
            // Un flux passé hors lettres (ADR 035) n'y envoie plus rien, même ses articles déjà collectés.
            ->whereNotIn('feed_id', Feed::query()->select('id')->where('outside_letters', true))
            ->get()
            // Articles collectés avant le contrôle des liens (FeedParser) : un lien vers 127.0.0.1
            // ou un hôte interne ne part jamais dans une lettre.
            ->filter(static fn (Article $a): bool => OutboundUrlGuard::isReachableLink($a->url))
            // Domaine inscrit sur une liste de spam ou d'hameçonnage (T37, ADR 047).
            ->filter(static fn (Article $a): bool => ! $listed->blocks($a->url))
            ->filter(static fn (Article $a): bool => $rules->admits($a->language, $a->is_sponsored, $a->in_excluded_category, $a->is_wire))
            ->map(fn (Article $a): ArticleCard => new ArticleCard(
                id: $a->id,
                mediaId: $a->media_id,
                mediaCountry: $a->media?->country,
                themes: array_values(array_unique($a->themes->pluck('theme')->all())),
                regions: array_values(array_unique($a->places->pluck('region')->all())),
                format: $a->format,
                paywalled: $a->paywalled,
                isInvestigation: $a->is_investigation,
                hasImage: $a->image_url !== null,
                firstSeenAt: $a->first_seen_at->toDateTimeImmutable(),
                freshAt: $this->freshness->effectiveDate($a->published_at, $a->first_seen_at),
                mediaRegion: $a->media?->region,
                mediaSubdivisions: $a->media->subdivisions ?? [],
                subdivisions: $a->subdivisions ?? [],
                mediaLocalZones: $zones->localZones($a->media->subdivisions ?? []),
            ))
            ->filter(static fn (ArticleCard $c): bool => $c->freshAt !== null && $c->freshAt >= $from && $c->freshAt <= $to)
            ->values()
            ->all();
    }

    /** @return list<DiscoverOption> médias repris qui ont une infolettre, hors domaine inscrit (T37) */
    public function discoverable(): array
    {
        $listed = $this->listedDomains();
        $zones = app(Subdivisions::class);

        return Media::query()
            ->with('themes:id,media_id,theme')
            ->where('follow_status', FollowStatus::Included->value)
            ->where(fn ($q) => $q->where('has_newsletter', true)->orWhereNotNull('newsletter_url'))
            ->get()
            ->reject(static fn (Media $m): bool => $listed->blocks($m->newsletter_url ?? $m->website_url))
            ->map(static fn (Media $m): DiscoverOption => new DiscoverOption($m->id, $m->themes->pluck('theme')->all(), $m->region, $zones->localZones($m->subdivisions)))
            ->values()
            ->all();
    }

    /** Domaines inscrits, lus une fois par passe d'envoi. */
    private function listedDomains(): ListedDomains
    {
        return $this->remember('listed-domains', static fn (): ListedDomains => ListedDomains::load());
    }

    /**
     * @template T
     *
     * @param  callable(): T  $load
     * @return T
     */
    private function remember(string $key, callable $load): mixed
    {
        if (! array_key_exists($key, $this->memo)) {
            $this->memo[$key] = $load();
        }

        return $this->memo[$key];
    }
}
