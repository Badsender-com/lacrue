<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Bandeau « le service change vite, des bugs sont possibles » (T43), en tête de toutes les pages
 * publiques et de tous les emails. Un seul texte pour le site, la lettre HTML et la version texte.
 * Désactivable par instance : LACRUE_BETA_NOTICE=false.
 */
final class BetaNotice
{
    public static function enabled(): bool
    {
        return (bool) config('lacrue.beta_notice', true);
    }

    public static function lead(): string
    {
        return config('lacrue.instance_name').' change vite.';
    }

    public static function body(): string
    {
        return "Nous ajoutons souvent de nouvelles fonctions, et des bugs peuvent apparaître. Vous voyez un problème\u{202F}? Écrivez-nous à";
    }

    public static function email(): string
    {
        return (string) config('lacrue.contact_email');
    }

    /** mailto: avec un objet déjà écrit, sans rien qui identifie le lecteur. */
    public static function mailto(): string
    {
        return 'mailto:'.self::email().'?subject='.rawurlencode('Un problème sur '.config('lacrue.instance_name'));
    }

    /** Version texte, pour la partie text/plain des emails. */
    public static function plain(): string
    {
        return self::lead().' '.self::body().' '.self::email().'.';
    }
}
