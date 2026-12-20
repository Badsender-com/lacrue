# Déploiement sur Clever Cloud

Instance La Crue · domaine `lacrue.media` · décisions : ADR 005 (Clever Cloud, PostgreSQL), ADR 006 (Sweego).
Vérifié le 21 novembre 2026 contre la documentation de Clever Cloud (guide Laravel, CRON, workers).

## Ce que contient le dépôt

| Fichier | Rôle |
|---|---|
| `clevercloud/cron.json` | une ligne : `clevercloud/cron.sh` chaque minute |
| `clevercloud/cron.sh` | `php artisan schedule:run` dans un shell `bash -l` : le cron de Clever Cloud n'a aucune variable d'environnement, ce shell les charge |
| `clevercloud/post_build.sh` | fin de build : migrations, données de départ au premier déploiement (`lacrue:install`, sans effet ensuite), caches Laravel |
| `clevercloud/worker.sh` | worker de la file (`queue:work`), qui s'arrête de lui-même toutes les heures |

Le planificateur lance `lacrue:fetch` chaque minute (sans chevauchement, sur un seul serveur) ; la collecte classe les articles et met à jour le suivi des médias. Il lance aussi `lacrue:process-unsubscribe-mail` chaque heure (désinscriptions par email), `lacrue:send-due` chaque minute (lettres dont l'heure est arrivée) et `lacrue:purge-pending` chaque jour à 4 h (inscriptions non confirmées depuis 7 jours). Le worker envoie les lettres de bienvenue et les éditions, au plus `LACRUE_SEND_PER_MINUTE` par minute (300 par défaut).

## Alpha : étapes

Premier déploiement fait le 21 novembre 2026 : organisation « LaCrue », application `lacrue`, base `lacrue-db`, d'abord servie sur son adresse provisoire `*.cleverapps.io`. Le fichier `.clever.json` (lien local vers l'application) n'est pas versionné. Domaine branché le 22 novembre 2026 : `lacrue.media` (9 enregistrements A vers les répartiteurs de Paris, pas d'AAAA : Clever Cloud ne publie pas d'IPv6) et `www.lacrue.media` (CNAME `domain.par.clever-cloud.com.`), certificats Let's Encrypt automatiques, `APP_URL=https://lacrue.media`.

Avec [Clever Tools](https://www.clever.cloud/developers/doc/cli/) (`npm i -g clever-tools`, puis `clever login`), depuis le dossier du dépôt. Remplacer `ORGA` par l'identifiant de l'organisation.

### 1. Application et base

```bash
clever create -t php --org ORGA --region par lacrue
clever addon create postgresql-addon lacrue-db --org ORGA --region par --plan xxs_sml --link lacrue
```

La taille `xxs_sml` (1 Go, 45 connexions, sauvegardes) suffit pour l'alpha (177 flux, environ 400 articles par jour) ; l'offre gratuite `dev` (5 connexions) ne suffit pas pour le site, le worker et le planificateur ensemble. L'add-on PostgreSQL fournit `POSTGRESQL_ADDON_URI`, que `config/database.php` lit quand `DB_URL` est vide.

### 2. Variables d'environnement

Générer la clé une fois, sur votre poste : `echo "base64:$(openssl rand -base64 32)"`.

| Variable | Valeur |
|---|---|
| `CC_PHP_VERSION` | `8.3` |
| `CC_WEBROOT` | `/public` |
| `CC_POST_BUILD_HOOK` | `./clevercloud/post_build.sh` |
| `CC_WORKER_COMMAND` | `./clevercloud/worker.sh` |
| `CC_WORKER_RESTART` | `always` (le worker s'arrête de lui-même chaque heure ; sans cela, il ne repartirait pas) |
| `APP_NAME` | `La Crue` |
| `APP_ENV` | `production` |
| `APP_DEBUG` | `false` |
| `APP_KEY` | la clé générée ci-dessus, jamais changée ensuite |
| `APP_URL` | `https://lacrue.media` (ou l'adresse `*.cleverapps.io` tant que le domaine n'est pas branché). Les liens signés des lettres (confirmation, désinscription) sont construits avec : elle doit être l'adresse réelle du site |
| `APP_LOCALE`, `APP_FALLBACK_LOCALE` | `fr` |
| `DB_CONNECTION` | `pgsql` |
| `LOG_CHANNEL` | `stderr` |
| `SESSION_DRIVER`, `CACHE_STORE`, `QUEUE_CONNECTION` | `database` |
| `SESSION_SECURE_COOKIE` | `true` (cookie de session envoyé seulement en HTTPS ; vrai par défaut quand `APP_ENV=production`) |
| `LOG_LEVEL` | `info` (sinon `debug`, trop bavard en production) |
| `LACRUE_REPUTATION_LISTS` | `spamhaus-dbl,surbl,uribl` par défaut : listes de domaines de spam vérifiées avant les lettres (ADR 047). Gratuites sous conditions de volume ; Spamhaus réserve l'accès gratuit à un usage non commercial et refuse les résolveurs DNS publics. Vide : aucune vérification |
| `MAIL_REQUIRE_TLS` | `true` par défaut en production : le relais doit accepter STARTTLS, sinon aucun email ne part (`false` seulement pour un relais local sans TLS) |
| `LACRUE_CONTACT_EMAIL` | adresse de contact publique, qui doit exister (fiches des médias, robot de collecte) |
| `MAIL_MAILER` | `smtp` |
| `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD` | accès SMTP Sweego (port 587 ou 2525, STARTTLS) |
| `MAIL_FROM_ADDRESS` | une adresse du sous-domaine vérifié dans Sweego |
| `MAIL_FROM_NAME` | `La Crue` |
| `LACRUE_UNSUBSCRIBE_MAILBOX` | `lacrue-unsub@lacrue.media` (par défaut) : boîte des désinscriptions par email (ADR 011). **À créer avant le premier envoi**, avec le sous-adressage « + » actif (`lacrue-unsub+…@` livré dans la même boîte) |
| `PASSPORT_PRIVATE_KEY`, `PASSPORT_PUBLIC_KEY` | clés OAuth du serveur MCP d'administration (ADR 015), au format PEM, générées une fois sur un poste (`php artisan passport:keys`, puis copiées depuis `storage/oauth-*.key` et effacées du poste). Les changer déconnecte Claude |
| `MCP_REDIRECT_DOMAINS` | facultatif : adresses de retour OAuth permises (par défaut claude.ai, claude.com et le poste local) |
| `SWEEGO_WEBHOOK_SECRET` | secret du webhook Sweego (T35), donné par Sweego à la création du webhook (Paramètres, Webhooks : adresse `https://lacrue.media/webhooks/sweego`, événements Soft Bounce, Hard Bounce et Spam-complaints, domaine d'envoi). Sans lui, la route n'existe pas. C'est un secret |
| `LACRUE_UNSUBSCRIBE_IMAP_HOST`, `_PORT`, `_ENCRYPTION`, `_USERNAME`, `_PASSWORD`, `_FOLDER` | accès IMAP à cette boîte (993, `ssl`, `INBOX` par défaut). Sans hôte, l'en-tête ne propose que le lien en un clic. Le mot de passe est un secret |
| `LACRUE_SOCIAL_MASTODON`, `_BLUESKY`, `_INSTAGRAM`, `_LINKEDIN`, `_FACEBOOK`, `_WHATSAPP` | adresses publiques (https://) des comptes de l'instance, montrées dans l'encart « Les réseaux » du programme de bienvenue, sans paramètre de suivi. Un réseau vide n'est pas affiché ; sans aucun compte, l'encart est sauté. Ce ne sont pas des secrets |

Les secrets (`APP_KEY`, `MAIL_PASSWORD`, `LACRUE_UNSUBSCRIBE_IMAP_PASSWORD`, `PASSPORT_PRIVATE_KEY`, `SWEEGO_WEBHOOK_SECRET`) se saisissent dans la console Clever Cloud ou avec `clever env set`, jamais dans le dépôt.

### 3. Premier déploiement

```bash
clever deploy
clever logs
```

À vérifier dans les journaux :
- la fin du build : `Instance prête : 201 médias.` (premier déploiement), puis `Médias déjà présents : rien à charger.` les fois suivantes ;
- `Starting crons setup` et `Importing cronjobs` ;
- dans la minute qui suit, la première passe de collecte (`177 flux lus en …`), qui prend deux à trois minutes ;
- `https://<adresse>/up` répond, `/medias` affiche les médias, `/admin` mène à la connexion.

Puis créer les comptes de l'équipe (ADR 010), un par personne : `clever ssh`, puis `php artisan lacrue:admin-user prenom@exemple.fr --name="Prénom"`. Le mot de passe provisoire s'affiche une fois ; à la première connexion, la personne active le second facteur (application d'authentification) et change son mot de passe.

### 4. Domaine

```bash
clever domain add lacrue.media
clever domain add www.lacrue.media
```

Puis les enregistrements DNS indiqués par Clever Cloud ; le certificat HTTPS est automatique. Mettre `APP_URL` à `https://lacrue.media` et redéployer.

### 5. Avant le premier envoi réel (après T22 et T23)

- Dans Sweego, **suivi des ouvertures et des clics désactivé** pour le domaine (ADR 006). Envoyer un message réel et vérifier qu'aucun lien n'est réécrit et qu'aucun pixel n'est ajouté.
- SPF, DKIM et DMARC. Sweego signe en DKIM avec le domaine de l'expéditeur (`d=lacrue.media`) et utilise un sous-domaine pour le Return-Path (`swg.lacrue.media`, SPF `include:spf.swg-srv.net`) : avec `aspf=s`, seul DKIM est aligné, avec `aspf=r` les deux le sont. Prévoir une adresse `rua` pour les rapports DMARC, et les boîtes `postmaster@` et `abuse@`.
- Test d'affichage dans Gmail, Outlook et Apple Mail (T16).

## Ce que l'alpha permet aujourd'hui

Collecte des flux, classement, diagnostic, pages publiques `/medias` et fiches des médias (campagne de contact), administration (flux, suivi, médias, correspondances). L'inscription et les envois arrivent avec les tâches T18 à T25.

## Points d'attention

- **Après un changement de variable d'environnement : `clever restart --without-cache`.** La configuration est mise en cache à la fin de la construction (`php artisan optimize`, dans `post_build.sh`) ; un `clever restart` simple réutilise le cache de construction, ne relance pas ce script, et l'application garde l'ancienne valeur.

- Le disque d'une application Clever Cloud est effacé à chaque déploiement : rien ne doit y être gardé (journaux sur la sortie d'erreur, sessions et cache en base).
- Avec plusieurs instances, chacune exécute le cron ; les tâches planifiées utilisent `withoutOverlapping()` et `onOneServer()`, avec des verrous dans le cache en base.
- La base contient les données de l'équipe (thèmes, correspondances validées, notes de suivi) : vérifier les sauvegardes de l'add-on PostgreSQL.
- Opérations de masse (médias, classement, abonnés) : jamais de SQL à la main ; voir `docs/operations-de-masse.md` (essai à blanc, copie locale, sauvegarde, `clever ssh`).
