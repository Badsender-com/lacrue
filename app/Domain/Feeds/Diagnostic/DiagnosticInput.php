<?php

declare(strict_types=1);

namespace App\Domain\Feeds\Diagnostic;

use App\Domain\Feeds\FeedObservation;
use App\Enums\AuditStatus;
use App\Enums\Paywalled;
use App\Enums\PaywallStatus;
use DateTimeInterface;

/** Ce que le diagnostic sait d'un média et de son flux. Aucune donnée sur les lecteurs. */
final readonly class DiagnosticInput
{
    public function __construct(
        public bool $hasFeed,
        public bool $isActive,
        public ?AuditStatus $auditStatus,
        public int $consecutiveErrors,
        public ?string $lastError,
        public ?int $lastHttpStatus,
        public ?DateTimeInterface $lastFetchedAt,
        public ?DateTimeInterface $lastPublishedAt,
        public ?FeedObservation $observation,
        public int $articlesLast30Days,
        public ?int $categoryClassifiedShare,
        public ?PaywallStatus $mediaPaywall,
        public bool $hasNewsletter,
        public DateTimeInterface $now,
        public int $errorThreshold = 3,
        public int $silentAfterDays = 183,
        /** Part des articles récents à catégorie dont une catégorie revient sur au moins trois articles. */
        public ?int $categoryStableShare = null,
        /** Parmi les articles récents à catégorie stable, part dont aucune catégorie stable n'attend de relecture. */
        public ?int $categoryReviewedShare = null,
        /** Plateforme qui fabrique le flux (YouTube, SoundCloud…), null pour un flux du média. */
        public ?string $platform = null,
        /** Articles des 30 derniers jours reconnus comme enquêtes ou reportages. */
        public int $investigationsLast30Days = 0,
        /**
         * Formats (video, podcast) que le média ne publie que par une plateforme, avec le nom des
         * plateformes : aucun flux propre au média n'en donne. Vide pour un flux de plateforme.
         *
         * @var array<string, list<string>>
         */
        public array $platformOnlyFormats = [],
        /** Outil de publication reconnu (wordpress, spip…), pour donner le bon conseil. */
        public ?string $cms = null,
        /** Le flux perd des articles : tous ceux lus étaient nouveaux, même à la lecture la plus rapprochée. */
        public bool $losingItems = false,
        /** Le plus d'articles de ce flux publiés le même jour ces 30 derniers jours (ADR 036). */
        public int $busiestDay = 0,
        /** Jours des 30 derniers où le flux a publié plus d'articles qu'il n'en montre (ADR 036). */
        public int $busyDays = 0,
        /**
         * Le serveur a-t-il déjà répondu « rien de nouveau » (304) ces 30 derniers jours ? Null : trop peu
         * de lectures sans article nouveau pour juger.
         */
        public ?bool $notModifiedSeen = null,
        /** Articles du flux publiés ces 30 derniers jours, par date de publication (pas de collecte). */
        public ?int $publishedLast30Days = null,
        /** Statut payant que l'équipe a déclaré pour tout le flux (flux des articles réservés, ADR 042). */
        public ?Paywalled $feedPaywalled = null,
        /** Jours des 30 derniers où le flux a publié autant d'articles qu'il n'en montre, ou plus. */
        public int $fullDays = 0,
        /** Articles de ce flux rangés en podcast ces 30 derniers jours, et ceux d'entre eux sans fichier son. */
        public int $podcastsLast30Days = 0,
        public int $podcastsWithoutAudio = 0,
    ) {}
}
