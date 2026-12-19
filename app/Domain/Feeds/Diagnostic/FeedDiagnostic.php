<?php

declare(strict_types=1);

namespace App\Domain\Feeds\Diagnostic;

use App\Domain\Feeds\FeedObservation;
use App\Enums\AuditStatus;
use App\Enums\Paywalled;
use App\Enums\PaywallStatus;

/**
 * Diagnostic du flux d'un média (T29), sans base de données : ce qui marche, ce qui
 * empêche de le reprendre, ce qu'il faudrait améliorer. Sert à la fiche publique du média
 * (T31) et à la campagne de contact.
 */
final class FeedDiagnostic
{
    public const FEW_ITEMS = 5;

    public const STALE_DAYS = 60;

    /** Une catégorie « stable » revient sur au moins ce nombre d'articles du média. */
    public const STABLE_CATEGORY_ARTICLES = 3;

    /** En dessous de ce nombre d'articles en 30 jours, des rubriques dispersées ne se jugent pas. */
    public const LOW_VOLUME = 10;

    /** Critères qui dépendent de l'outil qui fabrique le flux, pas du média, quand c'est une plateforme. */
    /**
     * Part d'articles sans résumé à partir de laquelle le résumé est « à améliorer » : un article sur
     * cinq n'affiche que son titre dans la lettre (Blast, 29 %, passait pour « bon » avec 50 %).
     */
    public const EMPTY_EXCERPT_SHARE = 20;

    /** Jours sur 30 où le média publie plus que son flux n'en montre, avant de le lui signaler (ADR 036). */
    public const BUSY_DAYS = 2;

    /** Au-delà, un flux qu'un jour remplit est assez long : le média publie beaucoup chaque jour. */
    public const FULL_DAY_MAX_ITEMS = 15;

    public const PLATFORM_KEYS = ['depth', 'excerpt', 'categories', 'dates', 'guid', 'tracking', 'conditional', 'xml_start', 'enclosures', 'episodes'];

    public function diagnose(DiagnosticInput $in): Diagnostic
    {
        if (! $in->hasFeed) {
            $criterion = new Criterion('feed', DiagnosticLevel::Blocking, 'missing');

            return new Diagnostic(DiagnosticStatus::NotIncluded, $criterion, [$criterion]);
        }

        $obs = $in->observation;

        // Flux lu mais vide : les critères article par article n'ont pas d'objet.
        if ($obs !== null && $obs->items === 0) {
            $criteria = [
                $this->readable($in),
                ...$this->inactive($in),
                $this->alive($in),
                $this->conditional($obs, $in->notModifiedSeen),
                new Criterion('newsletter', $in->hasNewsletter ? DiagnosticLevel::Good : DiagnosticLevel::Info, $in->hasNewsletter ? 'ok' : 'none'),
            ];

            return $this->conclude($this->forPlatform($criteria, $in));
        }

        $criteria = [
            $this->readable($in),
            ...($obs === null ? [] : $this->delivery($obs)),
            ...$this->inactive($in),
            $this->alive($in),
            $obs === null ? $this->notObserved('depth') : $this->depth($obs, $in),
            $obs === null ? $this->notObserved('excerpt') : $this->excerpt($obs, $in),
            $obs === null ? $this->notObserved('categories') : $this->categories($obs, $in),
            ...($obs === null ? [] : $this->keywords($obs)),
            ...($obs === null ? [] : $this->outOfSelection($obs)),
            ...$this->investigation($in),
            ...$this->platforms($in),
            $obs === null ? $this->notObserved('image') : $this->image($obs),
            ...($obs === null || $obs->mismatchedEnclosures === 0 ? [] : [new Criterion('enclosures', DiagnosticLevel::Improve, 'mismatch', ['count' => $obs->mismatchedEnclosures])]),
            ...$this->episodes($in),
            $obs === null ? $this->notObserved('dates') : $this->dates($obs),
            $obs === null ? $this->notObserved('guid') : $this->guid($obs),
            $obs === null ? $this->notObserved('tracking') : $this->tracking($obs),
            $this->paywall($in->mediaPaywall, $obs, $in->feedPaywalled),
            $obs === null ? $this->notObserved('conditional') : $this->conditional($obs, $in->notModifiedSeen),
            new Criterion('newsletter', $in->hasNewsletter ? DiagnosticLevel::Good : DiagnosticLevel::Info, $in->hasNewsletter ? 'ok' : 'none'),
        ];

        return $this->conclude($this->forPlatform($criteria, $in));
    }

    /**
     * Flux fabriqué par une plateforme (YouTube, SoundCloud…) : ce que le média ne peut pas changer
     * n'est pas « à améliorer » ; c'est dit, sans compter dans le score (QualityScore).
     *
     * @param  list<Criterion>  $criteria
     * @return list<Criterion>
     */
    private function forPlatform(array $criteria, DiagnosticInput $in): array
    {
        if ($in->platform === null) {
            return $criteria;
        }

        return array_map(
            static fn (Criterion $c): Criterion => $c->level === DiagnosticLevel::Improve && in_array($c->key, self::PLATFORM_KEYS, true)
                ? new Criterion($c->key, DiagnosticLevel::Info, 'platform', ['platform' => $in->platform])
                : $c,
            $criteria,
        );
    }

    /** @param  list<Criterion>  $criteria */
    private function conclude(array $criteria): Diagnostic
    {
        $blocking = array_values(array_filter($criteria, static fn (Criterion $c): bool => $c->level === DiagnosticLevel::Blocking));
        if ($blocking !== []) {
            return new Diagnostic(DiagnosticStatus::NotIncluded, $blocking[0], $criteria);
        }

        $improve = array_values(array_filter($criteria, static fn (Criterion $c): bool => $c->level === DiagnosticLevel::Improve));

        return new Diagnostic(
            $improve === [] ? DiagnosticStatus::Included : DiagnosticStatus::IncludedWithIssues,
            $improve[0] ?? null,
            $criteria,
        );
    }

    /**
     * Un flux désactivé n'est plus lu : ses articles ne peuvent plus entrer dans les lettres. Placé
     * après la lisibilité, pour qu'un flux désactivé parce que cassé garde la panne comme raison.
     *
     * @return list<Criterion>
     */
    private function inactive(DiagnosticInput $in): array
    {
        return $in->isActive ? [] : [new Criterion('feed', DiagnosticLevel::Blocking, 'inactive')];
    }

    private function readable(DiagnosticInput $in): Criterion
    {
        // Un flux désactivé car cassé à l'audit reste en panne tant qu'une lecture n'a pas réussi.
        $brokenAtAudit = ! $in->isActive && $in->auditStatus === AuditStatus::Broken
            && ($in->consecutiveErrors > 0 || $in->lastFetchedAt === null);
        $broken = $in->consecutiveErrors >= max($in->errorThreshold, 1) || $brokenAtAudit;

        if ($broken) {
            return new Criterion('readable', DiagnosticLevel::Blocking, $this->errorCause($in->lastError, $in->lastHttpStatus), [
                'errors' => $in->consecutiveErrors,
                'status' => $in->lastHttpStatus ?? 0,
            ]);
        }
        if ($in->consecutiveErrors > 0) {
            return new Criterion('readable', DiagnosticLevel::Improve, 'intermittent', ['errors' => $in->consecutiveErrors]);
        }
        if ($in->lastFetchedAt === null) {
            return new Criterion('readable', DiagnosticLevel::Info, 'not_read');
        }

        return new Criterion('readable', DiagnosticLevel::Good, 'ok');
    }

    /** Cause d'une panne, d'après le dernier message d'erreur de la collecte. */
    private function errorCause(?string $error, ?int $status): string
    {
        $error = (string) $error;

        return match (true) {
            str_contains($error, 'anti-robots') => 'bot_wall',
            str_contains($error, 'HTML') => 'html_page',
            in_array($status, [404, 410], true) || str_contains($error, 'HTTP 404') || str_contains($error, 'HTTP 410') => 'not_found',
            str_contains($error, 'Flux vide') => 'empty_body',
            str_contains($error, 'XML') || str_contains($error, 'illisible') => 'invalid_xml',
            in_array($status, [401, 403], true) => 'forbidden',
            str_contains($error, 'Connexion impossible') || ($status !== null && $status >= 500) => 'unreachable',
            default => 'other',
        };
    }

    /**
     * Ce que montre la réponse du serveur : des blancs avant « <?xml » (un lecteur strict refuse le flux),
     * une redirection permanente (le flux a déménagé ; nous suivons, d'autres lecteurs non).
     *
     * @return list<Criterion>
     */
    private function delivery(FeedObservation $obs): array
    {
        return [
            ...($obs->spaceBeforeXml ? [new Criterion('xml_start', DiagnosticLevel::Improve, 'space')] : []),
            ...($obs->movedPermanently ? [new Criterion('moved', DiagnosticLevel::Info, 'permanent')] : []),
        ];
    }

    private function alive(DiagnosticInput $in): Criterion
    {
        if ($in->lastPublishedAt === null) {
            if ($in->observation !== null && $in->observation->items === 0) {
                return new Criterion('alive', DiagnosticLevel::Blocking, 'empty');
            }

            return new Criterion('alive', DiagnosticLevel::Info, 'unknown');
        }

        $days = intdiv(max(0, $in->now->getTimestamp() - $in->lastPublishedAt->getTimestamp()), 86400);
        $params = ['days' => $days, 'last' => $in->lastPublishedAt->format('d/m/Y'), 'count' => $in->publishedLast30Days ?? $in->articlesLast30Days];

        return match (true) {
            $days > $in->silentAfterDays => new Criterion('alive', DiagnosticLevel::Blocking, 'silent', $params),
            $days > self::STALE_DAYS => new Criterion('alive', DiagnosticLevel::Improve, 'slow', $params),
            default => new Criterion('alive', DiagnosticLevel::Good, 'ok', $params),
        };
    }

    private function depth(FeedObservation $obs, DiagnosticInput $in): Criterion
    {
        $params = ['items' => $obs->items, 'cms' => $in->cms];

        return match (true) {
            $obs->items === 0 => new Criterion('depth', DiagnosticLevel::Blocking, 'none'),
            $obs->items <= self::FEW_ITEMS => new Criterion('depth', DiagnosticLevel::Improve, 'few', $params),
            // Tous les articles lus étaient nouveaux, même à la lecture la plus rapprochée : le flux est trop court pour le rythme du média.
            $in->losingItems => new Criterion('depth', DiagnosticLevel::Improve, 'losing', $params),
            // Plus d'articles publiés en un jour que le flux n'en montre : ceux mis en ligne avec une date
            // plus ancienne, ou d'un coup, en sortent avant notre lecture (ADR 036).
            $in->busyDays >= self::BUSY_DAYS && $in->busiestDay > $obs->items => new Criterion('depth', DiagnosticLevel::Improve, 'busy_day', $params + ['busiest' => $in->busiestDay]),
            // Certains jours, le média publie autant d'articles que le flux en montre : le flux ne tient
            // qu'une journée, et un numéro mis en ligne d'un coup peut le déborder (lundimatin).
            $in->fullDays >= self::BUSY_DAYS && $obs->items <= self::FULL_DAY_MAX_ITEMS => new Criterion('depth', DiagnosticLevel::Improve, 'full_day', $params + ['busiest' => $in->busiestDay]),
            default => new Criterion('depth', DiagnosticLevel::Good, 'ok', $params),
        };
    }

    private function excerpt(FeedObservation $obs, DiagnosticInput $in): Criterion
    {
        $params = ['items' => $obs->items, 'empty' => $obs->emptyExcerpts, 'full' => $obs->fullTexts, 'cms' => $in->cms];

        return match (true) {
            $obs->items === 0 => $this->notObserved('excerpt'),
            $this->share($obs->emptyExcerpts, $obs->items) >= self::EMPTY_EXCERPT_SHARE => new Criterion('excerpt', DiagnosticLevel::Improve, 'empty', $params),
            // Le texte intégral dans le flux est un choix du média : nous n'en reprenons que 200 caractères.
            // Les notes d'épisode d'un podcast ou d'une vidéo ne sont pas un texte intégral.
            $this->share($obs->audio + $obs->video, $obs->items) < 50 && $this->share($obs->fullTexts, $obs->items) >= 50 => new Criterion('excerpt', DiagnosticLevel::Info, 'full_text', $params),
            default => new Criterion('excerpt', DiagnosticLevel::Good, 'ok', $params),
        };
    }

    /**
     * Ce qui compte, c'est l'usage réel : la part des articles récents rangés grâce à une catégorie
     * validée. La présence de catégories ne suffit pas. Une catégorie stable que nous n'avons pas
     * encore relue est notre retard, pas un défaut du média : ce cas n'est pas noté (QualityScore).
     */
    private function categories(FeedObservation $obs, DiagnosticInput $in): Criterion
    {
        $share = $this->share($obs->withCategories, $obs->items);
        $params = [
            'items' => $obs->items,
            'with' => $obs->withCategories,
            'share' => $share,
            'distinct' => $obs->distinctCategories,
            'classified' => $in->categoryClassifiedShare ?? 0,
            'stable' => $in->categoryStableShare ?? 0,
        ];

        return match (true) {
            $obs->items === 0 => $this->notObserved('categories'),
            $obs->withCategories === 0 => new Criterion('categories', DiagnosticLevel::Improve, 'none', $params),
            // Des numéros, des dates ou des codes de mise en page : nous les ignorons (Radio Cause Commune).
            $this->share($obs->noiseOnlyCategories, $obs->items) >= 50 => new Criterion('categories', DiagnosticLevel::Improve, 'numbers', $params),
            $share < 50 => new Criterion('categories', DiagnosticLevel::Improve, 'partial', $params),
            // La même catégorie pour tous (Mediacoop) ne dit rien de plus qu'aucune catégorie.
            $obs->distinctCategories === 1 && $obs->items > 1 => new Criterion('categories', DiagnosticLevel::Improve, 'single', $params),
            // Une étiquette sur presque tous les articles, et peu d'autres : elle ne range rien (La lettre à Lulu).
            $obs->items >= 5 && $this->share($obs->withDistinctiveCategory, $obs->items) < 50 => new Criterion('categories', DiagnosticLevel::Improve, 'dominant', $params),
            // Pas d'article à catégorie ces 30 jours : rien pour juger de l'usage.
            $in->categoryStableShare === null => new Criterion('categories', DiagnosticLevel::Info, 'no_recent', $params),
            // Peu d'articles : une rubrique n'a pas le temps d'être vue trois fois (STABLE_CATEGORY_ARTICLES).
            $in->categoryStableShare < 50 && $in->articlesLast30Days < self::LOW_VOLUME => new Criterion('categories', DiagnosticLevel::Info, 'low_volume', $params),
            $in->categoryStableShare < 50 => new Criterion('categories', DiagnosticLevel::Improve, 'scattered', $params),
            ($in->categoryClassifiedShare ?? 0) >= 50 => new Criterion('categories', DiagnosticLevel::Good, 'ok', $params),
            ($in->categoryReviewedShare ?? 0) < 50 => new Criterion('categories', DiagnosticLevel::Info, 'pending_review', $params),
            default => new Criterion('categories', DiagnosticLevel::Improve, 'unmatched', $params),
        };
    }

    /**
     * Mots-clés collés dans une seule balise (« A la Une, Gauche(s), Parti socialiste ») : nous les
     * découpons, mais une virgule dans un vrai mot-clé serait coupée aussi. À savoir, sans note.
     *
     * @return list<Criterion>
     */
    private function keywords(FeedObservation $obs): array
    {
        return $obs->packedKeywords ? [new Criterion('keywords', DiagnosticLevel::Info, 'packed')] : [];
    }

    /**
     * Le filtre « enquêtes seulement » des lecteurs ne trouve que ce que le flux signale. Sans
     * article récent, rien à dire. Un choix éditorial, pas un défaut : à savoir, sans note.
     *
     * @return list<Criterion>
     */
    private function investigation(DiagnosticInput $in): array
    {
        if ($in->articlesLast30Days === 0) {
            return [];
        }
        $params = ['count' => $in->investigationsLast30Days, 'items' => $in->articlesLast30Days];

        return [$in->investigationsLast30Days > 0
            ? new Criterion('investigation', DiagnosticLevel::Good, 'ok', $params)
            : new Criterion('investigation', DiagnosticLevel::Info, 'none', $params)];
    }

    /**
     * Épisodes rangés en podcast sans fichier son : la lettre ne peut pas les faire écouter, et un
     * lecteur qui ne veut que des podcasts reçoit une page sans son.
     *
     * @return list<Criterion>
     */
    private function episodes(DiagnosticInput $in): array
    {
        if ($in->podcastsWithoutAudio === 0 || $this->share($in->podcastsWithoutAudio, $in->podcastsLast30Days) < 50) {
            return [];
        }

        return [new Criterion('episodes', DiagnosticLevel::Improve, 'no_audio', ['count' => $in->podcastsWithoutAudio, 'items' => $in->podcastsLast30Days])];
    }

    /**
     * Vidéos ou épisodes que le média ne publie que par une plateforme (YouTube, SoundCloud…) : ils
     * arrivent, mais dépendent de la plateforme. Dit sur le flux du média, sans note : publier de la
     * vidéo ou du son est un choix du média, pas une qualité du flux.
     *
     * @return list<Criterion>
     */
    private function platforms(DiagnosticInput $in): array
    {
        $formats = $in->platformOnlyFormats;
        if ($formats === []) {
            return [];
        }
        $value = count($formats) > 1 ? 'both' : (string) array_key_first($formats);
        $names = array_values(array_unique(array_merge(...array_values($formats))));
        $last = array_pop($names);
        $platforms = $names === [] ? $last : implode(', ', $names).' et '.$last;

        return [new Criterion('platforms', DiagnosticLevel::Info, $value, ['platforms' => $platforms])];
    }

    /**
     * Ce que la règle de l'instance laisse hors des lettres, pour tous les lecteurs : articles dans une
     * autre langue, contenus signalés comme sponsorisés. Dit au média, sans note.
     *
     * @return list<Criterion>
     */
    private function outOfSelection(FeedObservation $obs): array
    {
        $params = ['items' => $obs->items];
        $criteria = [];
        if ($obs->otherLanguage > 0) {
            $criteria[] = new Criterion('language', DiagnosticLevel::Info, 'other', $params + ['count' => $obs->otherLanguage]);
        }
        if ($obs->sponsored > 0) {
            $criteria[] = new Criterion('sponsored', DiagnosticLevel::Info, 'marked', $params + ['count' => $obs->sponsored]);
        }

        return $criteria;
    }

    private function image(FeedObservation $obs): Criterion
    {
        $share = $this->share($obs->withImage, $obs->items);
        $params = ['items' => $obs->items, 'with' => $obs->withImage, 'share' => $share];

        return match (true) {
            $obs->items === 0 => $this->notObserved('image'),
            // Une image est un plus, pas une condition : à savoir, sans juger.
            $obs->withImage === 0 => new Criterion('image', DiagnosticLevel::Info, 'none', $params),
            $share < 30 => new Criterion('image', DiagnosticLevel::Info, 'rare', $params),
            default => new Criterion('image', DiagnosticLevel::Good, 'ok', $params),
        };
    }

    private function dates(FeedObservation $obs): Criterion
    {
        $params = ['missing' => $obs->missingDates, 'future' => $obs->futureDates, 'unordered' => $obs->outOfOrder, 'same' => $obs->largestSameDate, 'items' => $obs->items];

        return match (true) {
            $obs->items === 0 => $this->notObserved('dates'),
            $obs->missingDates > 0 => new Criterion('dates', DiagnosticLevel::Improve, 'missing', $params),
            $obs->futureDates > 0 => new Criterion('dates', DiagnosticLevel::Improve, 'future', $params),
            // Trois articles programmés à la même heure ne sont pas un import en lot : il faut que le groupe fasse au moins la moitié du flux.
            // Une fournée programmée chaque jour à la même heure (Paris-luttes) ou un numéro mis en ligne d'un coup
            // (Tchak!) n'est pas une faute : à savoir, sans note.
            $obs->largestSameDate >= max(3, (int) ceil($obs->items / 2)) => new Criterion('dates', DiagnosticLevel::Info, 'grouped', $params),
            $obs->outOfOrder > 0 => new Criterion('dates', DiagnosticLevel::Improve, 'unordered', $params),
            default => new Criterion('dates', DiagnosticLevel::Good, 'ok', $params),
        };
    }

    private function guid(FeedObservation $obs): Criterion
    {
        $params = ['items' => $obs->items, 'with' => $obs->withGuid, 'without' => $obs->items - $obs->withGuid];

        return match (true) {
            $obs->items === 0 => $this->notObserved('guid'),
            $obs->withGuid < $obs->items => new Criterion('guid', DiagnosticLevel::Improve, 'missing', $params),
            default => new Criterion('guid', DiagnosticLevel::Good, 'ok', $params),
        };
    }

    private function tracking(FeedObservation $obs): Criterion
    {
        return $obs->trackingLinks > 0
            ? new Criterion('tracking', DiagnosticLevel::Improve, 'present', ['count' => $obs->trackingLinks, 'items' => $obs->items])
            : new Criterion('tracking', DiagnosticLevel::Good, 'ok');
    }

    /**
     * Contenu payant : pour un média mixte, chaque article devrait dire s'il est réservé aux
     * abonnés ou en accès libre ; c'est ce qui permet de respecter le choix des lecteurs qui
     * ne veulent pas d'articles réservés aux abonnés.
     */
    private function paywall(?PaywallStatus $status, ?FeedObservation $obs, ?Paywalled $feedPaywalled = null): Criterion
    {
        $paid = $obs === null ? 0 : $obs->paywallMarked;
        $free = $obs === null ? 0 : $obs->freeMarked;
        $params = ['paid' => $paid, 'free' => $free, 'items' => $obs === null ? 0 : $obs->items];

        return match (true) {
            $status === PaywallStatus::Free => new Criterion('paywall', DiagnosticLevel::Good, 'free_media'),
            // Flux des seuls articles réservés, ou des seuls libres, désigné par l'équipe (ADR 042).
            $feedPaywalled === Paywalled::Yes => new Criterion('paywall', DiagnosticLevel::Good, 'feed_paid'),
            $feedPaywalled === Paywalled::No => new Criterion('paywall', DiagnosticLevel::Good, 'feed_free'),
            $obs === null => $this->notObserved('paywall'),
            $paid + $free > 0 => new Criterion('paywall', DiagnosticLevel::Good, 'marked', $params),
            $status === PaywallStatus::Mixed => new Criterion('paywall', DiagnosticLevel::Improve, 'mixed_unmarked', $params),
            $status === PaywallStatus::Paid => new Criterion('paywall', DiagnosticLevel::Info, 'paid_media', $params),
            default => new Criterion('paywall', DiagnosticLevel::Info, 'unknown', $params),
        };
    }

    private function conditional(FeedObservation $obs, ?bool $notModifiedSeen = null): Criterion
    {
        return match (true) {
            // Une date de modification recalculée à chaque requête ne permet jamais de répondre 304.
            ! $obs->hasEtag && $obs->hasLastModified && $obs->volatileLastModified => new Criterion('conditional', DiagnosticLevel::Improve, 'volatile'),
            // Des en-têtes présents ne suffisent pas : le serveur doit aussi répondre 304 (Médor, Pioche!, Tikographie).
            ($obs->hasEtag || $obs->hasLastModified) && $notModifiedSeen === false => new Criterion('conditional', DiagnosticLevel::Improve, 'never_304'),
            $obs->hasEtag || $obs->hasLastModified => new Criterion('conditional', DiagnosticLevel::Good, 'ok'),
            default => new Criterion('conditional', DiagnosticLevel::Improve, 'none'),
        };
    }

    private function notObserved(string $key): Criterion
    {
        return new Criterion($key, DiagnosticLevel::Info, 'not_observed');
    }

    private function share(int $part, int $total): int
    {
        return $total === 0 ? 0 : (int) round(100 * $part / $total);
    }
}
