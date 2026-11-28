# 011 · Désinscription par email, traitée automatiquement

Statut : décidé (21 novembre 2026). Complète l'ADR 006 (en-têtes `List-Unsubscribe`) et T23.

## Contexte

L'en-tête `List-Unsubscribe` peut proposer, à côté du lien en un clic, une adresse email : certaines messageries l'utilisent quand le lien n'est pas pris en charge. Une adresse commune, lue et traitée à la main, laisserait des désinscriptions en attente et obligerait l'équipe à chercher l'abonné à partir de l'adresse de l'expéditeur, qui n'est pas toujours celle de l'abonnement (alias, redirection).

## Décision

1. **Une adresse par abonné** dans `List-Unsubscribe` : `lacrue-unsub+<numéro>.<empreinte>@lacrue.media` (sous-adressage « + »). L'empreinte est un HMAC (avec `APP_KEY`) du numéro et de la clé de l'abonné : impossible d'en fabriquer une pour quelqu'un d'autre, et elle ne vaut plus une fois l'abonné effacé. L'adresse de l'abonné n'y figure pas.
2. **Relève automatique, chaque heure** (`lacrue:process-unsubscribe-mail`) par IMAP, avec `webklex/php-imap` (client IMAP en PHP, sans l'extension `imap` retirée de PHP 8.4). Pour chaque message non lu, les destinataires (To, Cc, Delivered-To, X-Original-To, Envelope-To) sont lus ; l'adresse personnelle désigne l'abonné, l'empreinte est vérifiée, l'abonné est effacé comme par le lien (une inscription en attente compte une désinscription depuis la lettre de bienvenue), puis le **message est supprimé** : il contient l'adresse de l'expéditeur.
3. Un message adressé à un abonné déjà effacé est supprimé sans autre action. Un message **sans adresse reconnue** (écrit à la main, empreinte fausse) est marqué lu et laissé à l'équipe.
4. **Sans relève IMAP entièrement configurée (serveur, identifiant, mot de passe), pas d'adresse dans l'en-tête** : on ne promet pas une désinscription qui ne serait pas traitée. Le lien en un clic reste.
5. Connexion IMAP chiffrée, certificat vérifié ; identifiants en variables d'environnement. La sortie de la commande ne donne que des nombres.

## Conséquences

- La boîte `lacrue-unsub@lacrue.media` doit exister et accepter le sous-adressage (`lacrue-unsub+…@` livré dans la même boîte), avec un accès IMAP dédié. Variables : `LACRUE_UNSUBSCRIBE_MAILBOX`, `LACRUE_UNSUBSCRIBE_IMAP_HOST`, `_PORT`, `_ENCRYPTION`, `_USERNAME`, `_PASSWORD`, `_FOLDER`.
- Nouvelle dépendance : `webklex/php-imap`.
- L'équipe regarde de temps en temps les messages marqués lus et non traités (réponses écrites à la main).
