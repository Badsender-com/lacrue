<?php

declare(strict_types=1);

namespace App\Domain\Mail;

/** Tout ce qu'il faut au gabarit d'une édition (HTML et texte). */
final readonly class EditionView
{
    /**
     * @param  list<SectionView>  $sections
     * @param  array{name: string, url: string, newsletterUrl: string, description: ?string}|null  $discover
     */
    public function __construct(
        public string $instanceName,
        public string $subject,
        public string $preheader,
        public string $dateLabel,
        public int $articleCount,
        public int $mediaCount,
        public array $sections,
        public ?int $leadId,
        public ?array $discover,
        public ?string $projectMessage,
        public string $settingsLine,
        public string $frequencyLine,
        public EditionUrls $urls,
        public bool $welcome = false,
        public ?string $recipient = null,
        public ?string $subscribedOn = null,
        public ?string $expiresOn = null,
        /** Envoi suivant : en-tête Expires (T23). */
        public ?\DateTimeImmutable $expiresAt = null,
        /** Lien mailto: « Recommander par email », sans identifiant (ShareLink). */
        public ?string $shareMailto = null,
        /** Bandeau « Vous lisez toujours ? » (T36) : jour à partir duquel, sans réponse, les envois s'arrêtent. */
        public ?string $reconfirmBy = null,
        /** Heure locale de l'envoi (« 18 h 30 »), seulement pour deux lettres par jour (lettre refondue, T45a). */
        public ?string $timeLabel = null,
        /**
         * Jauge « Le niveau monte » (lettre refondue, T45a) : seulement dans les maquettes pour l'instant.
         *
         * @var array{readers: int, visits: int, next: int, percent: int}|null
         */
        public ?array $gauge = null,
        /** Encart du programme de bienvenue : il remplace le titre 1 ; jamais avec « Vous lisez toujours ? ». */
        public ?WelcomeStep $welcomeStep = null,
    ) {}

    /** Le bandeau de reconfirmation s'affiche : lettre planifiée seulement, jamais la lettre de bienvenue. */
    public function asksReconfirmation(): bool
    {
        return ! $this->welcome && $this->urls->reconfirm !== null;
    }
}
