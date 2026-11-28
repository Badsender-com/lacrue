<?php

declare(strict_types=1);

namespace App\Domain\Delivery;

/**
 * Signature des webhooks Sweego (T35) : HMAC-SHA256 de « id.horodatage.corps », clé = secret
 * décodé du base64, résultat en base64. Un horodatage trop éloigné de l'heure du serveur est
 * refusé, pour qu'un envoi capturé ne puisse pas être rejoué plus tard.
 */
final class WebhookSignature
{
    public function __construct(
        private readonly string $secret,
        private readonly int $toleranceSeconds = 300,
    ) {}

    public function isValid(string $id, string $timestamp, string $signature, string $body, int $now): bool
    {
        // Format « Standard Webhooks » possible : préfixe whsec_ devant le base64.
        $secret = str_starts_with($this->secret, 'whsec_') ? substr($this->secret, 6) : $this->secret;
        $key = base64_decode($secret, true);
        if ($key === false || $key === '' || $id === '' || $signature === '') {
            return false;
        }
        if (! ctype_digit($timestamp) || abs($now - (int) $timestamp) > $this->toleranceSeconds) {
            return false;
        }

        $expected = base64_encode(hash_hmac('sha256', "{$id}.{$timestamp}.{$body}", $key, true));

        // Plusieurs signatures possibles, séparées par une espace, avec ou sans « v1, ».
        foreach (preg_split('/\s+/', trim($signature)) ?: [] as $candidate) {
            $candidate = str_starts_with($candidate, 'v1,') ? substr($candidate, 3) : $candidate;
            if (hash_equals($expected, $candidate)) {
                return true;
            }
        }

        return false;
    }
}
