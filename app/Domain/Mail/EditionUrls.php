<?php

declare(strict_types=1);

namespace App\Domain\Mail;

/** Adresses propres à un abonné, glissées dans sa lettre (préférences, pause, désinscription, confirmation). */
final readonly class EditionUrls
{
    public function __construct(
        public string $preferences,
        public string $pause,
        public string $unsubscribe,
        public string $media,
        public string $rule,
        public ?string $webVersion = null,
        public ?string $confirm = null,
        public ?string $welcomeUnsubscribe = null,
        /** Adresse de désinscription par email (ADR 011), pour List-Unsubscribe ; null si non configurée. */
        public ?string $unsubscribeMail = null,
        /** Lien signé « Je lis toujours » (T36) : présent seulement quand le bandeau doit s'afficher. */
        public ?string $reconfirm = null,
    ) {}

    /** Page « plus ou moins de ce média » du centre de préférences : lien personnel, comme les préférences. */
    public function mediaChoice(int $mediaId): string
    {
        return $this->preferences.'/media/'.$mediaId;
    }
}
