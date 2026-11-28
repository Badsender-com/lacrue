# 009 · Formulaires publics sans session ni cookie

Statut : décidé (21 novembre 2026, T18).

## Contexte

Les pages publiques ne déposent aucun cookie (règle « pas de profilage », bandeau de bas de page). Le formulaire d'inscription est la première page publique qui reçoit des données. La façon habituelle de faire avec Laravel (jeton CSRF, redirection après erreur avec les messages en session) dépose un cookie de session à chaque visiteur.

## Décision

1. Le formulaire d'inscription, et plus tard les autres formulaires publics (confirmation, désinscription, centre de préférences), fonctionnent **sans session ni cookie**, dans le même groupe de routes que les autres pages publiques.
2. **Une erreur réaffiche directement le formulaire** dans la réponse au POST (statut 422), avec les choix déjà faits et chaque message à côté de son champ, plus un récapitulatif en tête qui reçoit le focus. Une inscription réussie redirige (303) vers une page fixe, `/inscription/merci`.
3. **Pas de jeton CSRF.** Ce qu'un site tiers pourrait faire en soumettant le formulaire à la place d'un visiteur, c'est inscrire une adresse : exactement ce que n'importe qui peut déjà faire, et ce contre quoi protègent la lettre de bienvenue qui confirme (ADR 007) et les protections contre les robots (T19 : champ piège, délai minimum signé, limite par IP, domaines jetables, MX). Les formulaires qui agissent sur un abonné existant (confirmation, désinscription, préférences) s'appuient sur une adresse signée ou une clé secrète propre à l'abonné, pas sur une session.
4. **La réponse ne révèle pas si une adresse est inscrite** : une adresse déjà inscrite (en attente, active, en pause) n'est pas modifiée et obtient la même page que les autres ; une adresse désinscrite repart en attente avec ses nouveaux choix.
5. L'adresse IP n'est pas gardée en base à l'inscription ; la limite par IP passe par le cache (`throttle`).

## Conséquences

- Aucun cookie sur tout le site public, formulaires compris ; la promesse du bas de page reste vraie.
- Chaque formulaire public doit prévoir l'affichage de ses erreurs dans la réponse au POST, sans s'appuyer sur `old()` ni `$errors` partagés par la session.
- L'administration garde la session et le jeton CSRF (authentification HTTP, formulaires internes).
