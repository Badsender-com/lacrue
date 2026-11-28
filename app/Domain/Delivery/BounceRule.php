<?php

declare(strict_types=1);

namespace App\Domain\Delivery;

/**
 * Classe un événement Sweego (T35). Seuls une adresse inexistante, un compte désactivé ou un
 * domaine sans réception effacent l'abonné ; un refus lié à l'expéditeur (codes x.7.x,
 * blocage pour spam ou politique) ne doit jamais retirer une adresse : il se corrige chez
 * l'expéditeur (doctrine Badsender, fiche Gmail).
 */
final class BounceRule
{
    private const SENDER_SIDE_WORDS = '/\b(spam|block(ed|list)?|policy|reputation|dmarc|spf|dkim|blacklist|rate|unsolicited)\b/i';

    public function classify(string $eventType, ?int $responseCode, string $details): DeliveryOutcome
    {
        if ($eventType === 'complaint') {
            return DeliveryOutcome::Erase;
        }
        if ($eventType !== 'hard_bounce' && $eventType !== 'soft_bounce') {
            return DeliveryOutcome::Ignore;
        }

        $enhanced = $this->enhancedCode($details);
        if ($enhanced !== null) {
            [$class, $subject] = $enhanced;
            if ($subject === 7 || ($class === 5 && in_array($subject, [3, 5, 6], true))) {
                return DeliveryOutcome::SenderSide;
            }
            if ($class === 4 || $eventType === 'soft_bounce') {
                return DeliveryOutcome::Soft;
            }

            // 5.1.x adresse, 5.2.1 compte désactivé, 5.4.x domaine introuvable ; 5.2.2 boîte pleine : passager.
            return $enhanced === [5, 2, 2] ? DeliveryOutcome::Soft : DeliveryOutcome::Erase;
        }

        if (preg_match(self::SENDER_SIDE_WORDS, $details) === 1) {
            return DeliveryOutcome::SenderSide;
        }
        if ($eventType === 'soft_bounce' || ($responseCode !== null && $responseCode < 500)) {
            return DeliveryOutcome::Soft;
        }
        if ($responseCode !== null && ! in_array($responseCode, [550, 551, 553], true)) {
            return DeliveryOutcome::SenderSide;
        }

        return DeliveryOutcome::Erase;
    }

    /**
     * Dernier code étendu (RFC 3463) du détail, par exemple 5.1.1 ; une adresse IP n'en est pas un.
     *
     * @return array{int, int, int}|null
     */
    private function enhancedCode(string $details): ?array
    {
        if (preg_match_all('/(?<![\d.])([245])\.(\d{1,3})\.(\d{1,3})(?![\d.])/', $details, $matches, PREG_SET_ORDER) < 1) {
            return null;
        }
        $last = end($matches);

        return [(int) $last[1], (int) $last[2], (int) $last[3]];
    }
}
