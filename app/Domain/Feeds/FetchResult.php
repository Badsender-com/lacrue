<?php

declare(strict_types=1);

namespace App\Domain\Feeds;

/** Résultat d'une requête sur un flux. */
final readonly class FetchResult
{
    public function __construct(
        public FetchStatus $status,
        public ?int $httpStatus,
        public int $durationMs,
        public ?string $body = null,
        public ?string $contentType = null,
        public ?string $etag = null,
        public ?string $lastModified = null,
        public ?string $error = null,
        /** Attente demandée par le serveur (en-tête Retry-After d'une réponse 429 ou 503), en secondes. */
        public ?int $retryAfterSeconds = null,
        /** Adresse vers laquelle le flux a déménagé (redirection permanente 301 ou 308), sinon null. */
        public ?string $movedTo = null,
    ) {}

    public function isOk(): bool
    {
        return $this->status === FetchStatus::Ok;
    }
}
