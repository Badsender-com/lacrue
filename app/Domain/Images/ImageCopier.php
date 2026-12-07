<?php

declare(strict_types=1);

namespace App\Domain\Images;

use App\Models\ImageCopy;
use Carbon\CarbonImmutable;

/**
 * Copie les images à l'avance (commande lacrue:cache-images), pour que la lettre n'en contienne que
 * des copies servies par l'instance (ADR 019) : téléchargement sûr, contrôle sur les octets,
 * allègement, enregistrement en base.
 *
 * - Une image déjà copiée n'est jamais retéléchargée (idempotent).
 * - Un échec est noté : nouvel essai au plus tôt N heures après, et au plus M essais.
 * - Un serveur qui ne répond pas fait passer les autres images du même hôte à la passe suivante :
 *   un média lent ne retient pas les autres.
 */
final class ImageCopier
{
    public function __construct(
        private readonly ImageDownloader $downloader,
        private readonly ImageInspector $inspector,
        private readonly ImageSlimmer $slimmer,
        private readonly int $retryAfterHours = 6,
        private readonly int $maxAttempts = 3,
    ) {}

    /**
     * @param  iterable<string>  $sourceUrls
     * @param  float|null  $deadline  microtime(true) au-delà duquel la passe s'arrête (le reste attend la suivante)
     * @param  (callable(string, string): void)|null  $onFailure  adresse, raison
     * @return array{copied: int, known: int, failed: int, skipped: int}
     */
    public function copyAll(iterable $sourceUrls, ?float $deadline = null, ?callable $onFailure = null, ImagePurpose $purpose = ImagePurpose::Article): array
    {
        $stats = ['copied' => 0, 'known' => 0, 'failed' => 0, 'skipped' => 0];
        $unreachable = [];
        $seen = [];
        foreach ($sourceUrls as $url) {
            $hash = ImageUrls::hash($url, $purpose);
            if (isset($seen[$hash])) {
                continue;
            }
            $seen[$hash] = true;
            $host = strtolower((string) parse_url(trim($url), PHP_URL_HOST));
            if (isset($unreachable[$host]) || ($deadline !== null && microtime(true) > $deadline)) {
                $stats['skipped']++;

                continue;
            }

            $row = ImageCopy::query()->select(['hash', 'mime_type', 'attempts', 'attempted_at'])->selectRaw('content is not null as copied')->find($hash);
            if ($row !== null && ! $this->shouldTry($row)) {
                $stats[(bool) $row->getAttribute('copied') ? 'known' : 'skipped']++;

                continue;
            }

            try {
                $this->copy($url, $purpose);
                $stats['copied']++;
            } catch (ImageCopyFailed $e) {
                $stats['failed']++;
                if ($e->hostUnreachable) {
                    $unreachable[$host] = true;
                }
                if ($onFailure !== null) {
                    $onFailure($url, $e->getMessage());
                }
            }
        }

        return $stats;
    }

    /**
     * Adresses à essayer, dans l'ordre donné, sans celles déjà copiées ou en attente d'un nouvel
     * essai : une requête par paquet de 500, pas une par image.
     *
     * @param  iterable<string>  $sourceUrls
     * @return list<string>
     */
    public function pending(iterable $sourceUrls, int $limit, ImagePurpose $purpose = ImagePurpose::Article): array
    {
        $byHash = [];
        foreach ($sourceUrls as $url) {
            $url = trim($url);
            if ($url !== '') {
                $byHash[ImageUrls::hash($url, $purpose)] ??= $url;
            }
        }

        $pending = [];
        foreach (array_chunk($byHash, 500, true) as $chunk) {
            $rows = ImageCopy::query()->select(['hash', 'attempts', 'attempted_at'])->selectRaw('content is not null as copied')
                ->whereIn('hash', array_keys($chunk))->get()->keyBy('hash');
            foreach ($chunk as $hash => $url) {
                $row = $rows->get($hash);
                if ($row === null || $this->shouldTry($row)) {
                    $pending[] = $url;
                    if (count($pending) >= $limit) {
                        return $pending;
                    }
                }
            }
        }

        return $pending;
    }

    /**
     * Copie une image (ou rend la copie déjà faite). Un échec est noté en base puis relancé.
     *
     * @throws ImageCopyFailed
     */
    public function copy(string $sourceUrl, ImagePurpose $purpose = ImagePurpose::Article): ImageCopy
    {
        $sourceUrl = trim($sourceUrl);
        $hash = ImageUrls::hash($sourceUrl, $purpose);
        $existing = ImageCopy::query()->find($hash);
        if ($existing?->isCopied() === true) {
            return $existing;
        }

        $now = CarbonImmutable::now();
        try {
            if (strlen($sourceUrl) > 2048) {
                throw new ImageCopyFailed('Adresse trop longue.');
            }
            $bytes = $this->downloader->download($sourceUrl);
            $bytes = IcoImage::largestPng($bytes) ?? $bytes; // favicon.ico qui contient un PNG
            $slim = $this->slimmer->slim($bytes, $this->inspector->inspect($bytes), $purpose);
            // La copie est revérifiée : on ne sert jamais que ce qu'on sait être une image.
            $check = $this->inspector->inspect($slim->bytes);
            if ($check->type !== $slim->type) {
                throw new ImageCopyFailed('La copie ne correspond pas au format attendu.');
            }
        } catch (ImageCopyFailed $e) {
            ImageCopy::query()->updateOrCreate(['hash' => $hash], [
                'source_url' => $sourceUrl,
                'attempts' => min(255, ($existing->attempts ?? 0) + 1),
                'failure' => mb_substr($e->getMessage(), 0, 255),
                'attempted_at' => $now,
                'last_used_at' => $existing->last_used_at ?? $now,
            ]);

            throw $e;
        }

        return ImageCopy::query()->updateOrCreate(['hash' => $hash], [
            'source_url' => $sourceUrl,
            'mime_type' => $slim->type->value,
            'width' => $slim->width,
            'height' => $slim->height,
            'size' => strlen($slim->bytes),
            'content' => base64_encode($slim->bytes),
            'attempts' => min(255, ($existing->attempts ?? 0) + 1),
            'failure' => null,
            'attempted_at' => $now,
            'last_used_at' => $now,
        ]);
    }

    /** Une image sans copie se retente après un délai, et pas indéfiniment. */
    public function shouldTry(ImageCopy $row): bool
    {
        if ((bool) ($row->getAttribute('copied') ?? $row->isCopied())) {
            return false;
        }
        if ($row->attempts >= $this->maxAttempts) {
            return false;
        }

        return $row->attempted_at === null || $row->attempted_at->lte(CarbonImmutable::now()->subHours($this->retryAfterHours));
    }
}
