# 010 · Comptes d'administration individuels, second facteur obligatoire

Statut : décidé (21 novembre 2026). Remplace le mot de passe partagé `LACRUE_ADMIN_PASSWORD` (authentification HTTP Basic, T08).

## Contexte

L'administration servait par un seul mot de passe d'environnement, commun à toute l'équipe : impossible de savoir qui a validé une correspondance ou changé un thème, impossible de retirer l'accès d'une seule personne sans changer le mot de passe de tout le monde, aucun second facteur. L'administration montre des compteurs et permet d'envoyer un mot à tous les abonnés : elle doit être mieux protégée avant l'alpha.

## Décision

1. **Un compte par membre de l'équipe** (table `users` : nom, adresse, mot de passe haché). Pas d'inscription publique ni de réinitialisation par email : `php artisan lacrue:admin-user {email}` crée un compte ou réinitialise son mot de passe (mot de passe provisoire affiché une fois), `--reset-2fa` efface le second facteur et donne aussi un nouveau mot de passe provisoire (sinon, quelqu'un qui connaîtrait l'ancien pourrait enrôler son propre second facteur), `--delete` retire le compte ; chaque réinitialisation ferme les sessions ouvertes du compte.
2. **Second facteur obligatoire** : une application d'authentification (TOTP, RFC 6238), activée à la première connexion depuis `/admin/securite` après confirmation du mot de passe, avec des codes de secours affichés une fois. Tant qu'il n'est pas confirmé, le compte ne voit que cette page (`RequireTwoFactor`).
3. **Laravel Fortify** (paquet officiel de Laravel) fournit la connexion, le second facteur, la confirmation du mot de passe et le changement de mot de passe : ne pas écrire soi-même l'authentification (CodeGuard). Il apporte `pragmarx/google2fa` (codes TOTP) et `bacon/bacon-qr-code` (code QR en SVG, sans service externe). Vues en français dans `resources/views/admin/auth/`.
4. **Essais limités** : 5 connexions par minute pour une même adresse et une même IP, 5 codes par minute par connexion ; mot de passe de 12 caractères au moins, sans vérification auprès d'un service de fuites (aucun service externe, CLAUDE.md).
5. L'administration garde la session et le jeton CSRF ; le site public reste sans session ni cookie (ADR 009).

## Conséquences

- `LACRUE_ADMIN_PASSWORD` disparaît. Au déploiement, créer les comptes avec `lacrue:admin-user` (en local : `docker compose exec -u www-data app php artisan lacrue:admin-user …` ; sur Clever Cloud : `clever ssh`).
- Les comptes de l'équipe sont des données personnelles : décrits dans `docs/vie-privee.md` (traitement « Administration »).
- Hors POC : journal des actions par compte (qui a validé quoi), rôles.
