<?php

declare(strict_types=1);

namespace App\Domain\Subscriptions;

use App\Models\Subscriber;

/**
 * Désinscription par email (ADR 011) : chaque lettre propose dans List-Unsubscribe une adresse
 * propre à l'abonné, `lacrue-unsub+<numéro>.<empreinte>@lacrue.media`. L'empreinte (HMAC avec
 * APP_KEY du numéro et de la clé de l'abonné) empêche d'en fabriquer une pour quelqu'un d'autre ;
 * elle ne vaut plus une fois l'abonné effacé. La boîte est relevée chaque heure (IMAP).
 */
final class UnsubscribeMail
{
    /**
     * L'adresse n'est proposée que si la relève IMAP est entièrement configurée (serveur,
     * identifiant, mot de passe) : on ne promet pas une désinscription que rien ne traiterait.
     */
    public function enabled(): bool
    {
        foreach (['host', 'username', 'password'] as $key) {
            if (trim((string) config('lacrue.unsubscribe_mail.imap.'.$key)) === '') {
                return false;
            }
        }

        return $this->parts() !== null;
    }

    public function addressFor(Subscriber $subscriber): ?string
    {
        $parts = $this->parts();
        if (! $this->enabled() || $parts === null) {
            return null;
        }
        [$local, $domain] = $parts;

        return "{$local}+{$subscriber->id}.{$this->fingerprint($subscriber)}@{$domain}";
    }

    /**
     * L'abonné désigné par l'un des destinataires d'un message reçu, si l'adresse est bien la
     * nôtre et l'empreinte juste.
     *
     * @param  list<string>  $recipients
     * @return array{found: bool, subscriber: ?Subscriber} found : une adresse personnelle bien formée a été vue
     */
    public function resolve(array $recipients): array
    {
        $parts = $this->parts();
        if ($parts === null) {
            return ['found' => false, 'subscriber' => null];
        }
        [$local, $domain] = $parts;
        $pattern = '/^'.preg_quote($local, '/').'\+(\d{1,12})\.([0-9a-f]{16})@'.preg_quote($domain, '/').'$/i';

        $found = false;
        foreach ($recipients as $recipient) {
            if (preg_match($pattern, trim($recipient), $m) !== 1) {
                continue;
            }
            $found = true;
            $subscriber = Subscriber::query()->find((int) $m[1]);
            if ($subscriber instanceof Subscriber && hash_equals($this->fingerprint($subscriber), strtolower($m[2]))) {
                return ['found' => true, 'subscriber' => $subscriber];
            }
        }

        return ['found' => $found, 'subscriber' => null];
    }

    /**
     * Vrai si un destinataire désigne un numéro d'abonné qui n'existe plus (déjà effacé).
     *
     * @param  list<string>  $recipients
     */
    public function pointsToErased(array $recipients): bool
    {
        $parts = $this->parts();
        if ($parts === null) {
            return false;
        }
        [$local, $domain] = $parts;
        foreach ($recipients as $recipient) {
            if (preg_match('/^'.preg_quote($local, '/').'\+(\d{1,12})\.[0-9a-f]{16}@'.preg_quote($domain, '/').'$/i', trim($recipient), $m) === 1
                && Subscriber::query()->whereKey((int) $m[1])->doesntExist()) {
                return true;
            }
        }

        return false;
    }

    private function fingerprint(Subscriber $subscriber): string
    {
        return substr(hash_hmac('sha256', "unsubscribe-mail|{$subscriber->id}|{$subscriber->preferences_key}", (string) config('app.key')), 0, 16);
    }

    /** @return array{0: string, 1: string}|null partie locale et domaine de la boîte */
    private function parts(): ?array
    {
        $address = strtolower(trim((string) config('lacrue.unsubscribe_mail.address')));
        if (preg_match('/^([a-z0-9._-]+)@([a-z0-9.-]+\.[a-z]{2,})$/', $address, $m) !== 1) {
            return null;
        }

        return [$m[1], $m[2]];
    }
}
