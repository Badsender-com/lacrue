<?php

declare(strict_types=1);

namespace App\Domain\Mail;

/**
 * Lien « Recommander par email » de la lettre : un mailto: qui ouvre un message déjà écrit
 * (objet et texte), sans destinataire. Il ne mène qu'à la page d'inscription publique : aucun
 * identifiant d'abonné ni d'édition, aucun service tiers, rien n'est compté.
 * Encodage RFC 6068 : rawurlencode (espaces en %20, jamais « + »), retours à la ligne en %0D%0A.
 * Le message est écrit par le lecteur à un proche : il tutoie. Deux lignes vides à la fin, pour signer.
 */
final class ShareLink
{
    public static function mailto(string $instanceName, string $signupUrl): string
    {
        $subject = "Je te recommande {$instanceName}";
        $body = implode("\r\n", [
            'Bonjour,',
            '',
            "Je reçois {$instanceName}, une lettre gratuite qui rassemble des articles de médias indépendants, selon les thèmes et le rythme que l’on choisit. Elle renvoie vers les médias eux-mêmes, sans publicité ni suivi d’ouverture.",
            '',
            "Pour t’inscrire : {$signupUrl}",
            '',
            '',
        ]);

        return 'mailto:?subject='.rawurlencode($subject).'&body='.rawurlencode($body);
    }
}
