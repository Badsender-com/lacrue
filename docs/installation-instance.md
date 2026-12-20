# Installer sa propre instance

Ce guide s'adresse à une structure qui veut faire tourner sa propre méta-infolettre avec LaCrue : son nom, son domaine, sa liste de médias. Il suppose de savoir administrer un petit serveur web en PHP, ou de savoir déployer sur une plateforme comme Clever Cloud.

Pour travailler sur le code en local, voir plutôt le `README.md` (Docker). Pour l'instance La Crue elle-même, voir `docs/deploiement-clever-cloud.md`.

## Ce qu'il faut

- **PHP 8.3** ou plus, avec les extensions `pdo_sqlite` (ou `pdo_pgsql`), `mbstring`, `xml`, `curl`, `intl`, `zip` et `gd` avec JPEG (facultative : sans elle, les images sont copiées sans être réduites, ADR 019). Composer 2.
- **Une base** : SQLite suffit pour quelques milliers d'abonnés ; PostgreSQL si la plateforme n'a pas de disque persistant (Clever Cloud).
- **Un cron** qui lance une commande chaque minute, et **un processus** qui reste allumé pour la file d'envoi (le « worker »).
- **Un nom de domaine en HTTPS** : les liens de confirmation et de désinscription sont signés avec l'adresse du site.
- **Un compte SMTP** sur un domaine d'envoi à vous, avec SPF, DKIM et DMARC. N'importe quel relais convient ; s'il propose un suivi des ouvertures ou des clics, **désactivez-le** : LaCrue n'en met aucun, et le relais ne doit pas en ajouter.
- **Une adresse de contact** qui reçoit vraiment les messages : elle est donnée aux lecteurs, aux médias, et dans l'en-tête du robot qui lit les flux.

Aucun autre service n'est nécessaire : ni Redis, ni Node, ni service d'analyse.

## Avant d'installer : ce qui est propre à chaque instance

LaCrue est sous licence AGPL-3.0 : une instance qui modifie le logiciel publie ses modifications pour ses lecteurs. Le plus simple est donc de **partir d'une copie (fork) du dépôt**, d'y faire les changements ci-dessous, et de donner l'adresse de cette copie dans `LACRUE_SOURCE_URL`.

| À changer | Où | Pourquoi |
|---|---|---|
| Nom, domaine, adresse de contact, fuseau | variables d'environnement (tableau plus bas) | le nom s'affiche partout ; le domaine sert aux liens des lettres |
| Qui porte l'instance | `LACRUE_PUBLISHER` (« porté par … ») et `LACRUE_PUBLISHER_DESCRIPTION` | pied de page du site, page d'inscription, pied de la lettre |
| Logo | `resources/views/public/partials/logo.blade.php` (site), `public/img/` et `resources/views/mail/partials/bar.blade.php` (lettre) | le nom et le logo La Crue sont réservés à l'instance de Badsender (`public/img/NOTICE.md`) |
| Couleurs | jetons en tête de `public/css/lacrue.css` (site, clair et sombre) ; couleurs écrites dans les gabarits de `resources/views/mail/` (lettre) | vérifiez les contrastes (4,5:1 au moins pour le texte) |
| Mentions légales et registre des traitements | `docs/vie-privee.md`, rendu tel quel sur `/confidentialite` | **obligatoire** : responsable du traitement, hébergeur, relais d'envoi, durées. Les marqueurs entre accolades (`{contact_email}`…) sont remplacés par la configuration |
| Liste des médias | `data/medias.csv` (même en-tête), ou rien : on les ajoute ensuite dans l'administration | la liste de La Crue vient du relevé de Communivers, reprise avec son accord : demandez le vôtre si vous partez de la même liste |
| Mots du classement et lieux | `data/dictionnaire.json`, `data/lieux.json` | listes de départ ; les mots se corrigent ensuite dans l'administration |

La page « La règle » (`/la-regle`) prend ses chiffres dans la configuration et la base : elle reste juste sans retouche, tant que vous ne changez pas le code de la sélection. Si vous le changez, réécrivez aussi son texte (`resources/views/public/rule.blade.php`).

## Variables d'environnement

Copiez `.env.example` vers `.env` et remplissez au moins :

| Variable | Valeur |
|---|---|
| `APP_NAME` | le nom de l'instance |
| `APP_ENV`, `APP_DEBUG` | `production`, `false` |
| `APP_KEY` | générée une fois (`php artisan key:generate`, ou `echo "base64:$(openssl rand -base64 32)"`), jamais changée ensuite |
| `APP_URL` | l'adresse réelle du site, en `https://` |
| `APP_LOCALE`, `APP_FALLBACK_LOCALE` | `fr` |
| `DB_CONNECTION` | `sqlite` (fichier `database/database.sqlite`) ou `pgsql` avec `DB_URL` |
| `SESSION_DRIVER`, `CACHE_STORE`, `QUEUE_CONNECTION` | `database` |
| `SESSION_SECURE_COOKIE` | `true` (cookie de session envoyé seulement en HTTPS ; vrai par défaut quand `APP_ENV=production`) |
| `LOG_LEVEL` | `info` (sinon `debug`, trop bavard en production) |
| `LACRUE_REPUTATION_LISTS` | `spamhaus-dbl,surbl,uribl` par défaut : listes de domaines de spam vérifiées avant les lettres (ADR 047). Gratuites sous conditions de volume ; Spamhaus réserve l'accès gratuit à un usage non commercial et refuse les résolveurs DNS publics. Vide : aucune vérification |
| `MAIL_REQUIRE_TLS` | `true` par défaut en production : le relais doit accepter STARTTLS, sinon aucun email ne part (`false` seulement pour un relais local sans TLS) |
| `LACRUE_INSTANCE_NAME` | le nom affiché dans les pages et les lettres |
| `LACRUE_DOMAIN` | le domaine du site, sans `https://` |
| `LACRUE_CONTACT_EMAIL` | l'adresse de contact publique |
| `LACRUE_TIMEZONE` | le fuseau de l'instance (`Europe/Paris` par défaut) : compteurs, tirage au sort, calendriers |
| `LACRUE_PUBLISHER`, `LACRUE_PUBLISHER_DESCRIPTION` | qui porte l'instance (« l’association Exemple ») ; la précision est facultative |
| `LACRUE_SOURCE_URL` | l'adresse de votre copie du code (lien en pied de page et sur « La règle ») |
| `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD` | le relais SMTP |
| `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` | l'expéditeur, sur votre domaine d'envoi |
| `LACRUE_BETA_NOTICE` | `false` pour retirer le bandeau « La Crue change vite » |

Les autres réglages (rythme de lecture des flux, fraîcheur des articles, limites d'inscription, désinscription par email en IMAP, réseaux sociaux de l'instance, webhook de rebonds) sont décrits dans `.env.example`, avec leur valeur par défaut. Les secrets (`APP_KEY`, `MAIL_PASSWORD`, mot de passe IMAP, secret du webhook) ne vont jamais dans le dépôt.

## Installer sur un serveur de base

```bash
git clone https://github.com/<vous>/<votre-copie>.git lacrue
cd lacrue
composer install --no-dev --optimize-autoloader
cp .env.example .env        # puis remplir .env (voir plus haut)
php artisan key:generate
touch database/database.sqlite
php artisan migrate --force
php artisan lacrue:install  # charge data/ si la base est vide : médias et correspondances
php artisan config:cache && php artisan route:cache && php artisan view:cache
php artisan lacrue:admin-user vous@exemple.fr
```

Puis :

- **Serveur web** : la racine du site est le dossier `public/`. Le serveur web doit pouvoir écrire dans `storage/`, `bootstrap/cache/` et le fichier SQLite (et son dossier).
- **Cron**, chaque minute, sous l'utilisateur du serveur web :
  ```
  * * * * * cd /chemin/vers/lacrue && php artisan schedule:run >> /dev/null 2>&1
  ```
  Le planificateur lance la collecte des flux, les envois à l'heure de chaque lecteur, les purges et les rappels.
- **Worker**, toujours allumé (systemd, supervisord…) : `php artisan queue:work --max-time=3600`, relancé quand il s'arrête. Il envoie les lettres.
- **Compte d'administration** : la commande `lacrue:admin-user` affiche un mot de passe provisoire une seule fois ; à la première connexion sur `/admin`, la personne active le second facteur et change son mot de passe.

## Installer sur Clever Cloud

Le dépôt contient ce qu'il faut (`clevercloud/` : cron, worker, fin de build qui lance les migrations et `lacrue:install`). Suivez `docs/deploiement-clever-cloud.md` en remplaçant les valeurs propres à La Crue (nom, domaine, expéditeur, relais d'envoi) par les vôtres. Sur Clever Cloud, le disque n'est pas persistant : prenez l'add-on PostgreSQL.

## Après l'installation

1. Ouvrez `/admin` : la page « Flux » montre la première collecte, qui démarre dans la minute.
2. Relisez les médias dans l'administration (thèmes, région, statut payant, flux) et les catégories proposées : c'est ce qui fait la qualité du classement.
3. Envoyez-vous des lettres de test : `php artisan lacrue:preview data/profils-exemple.json --profil=1 --envoyer=vous@exemple.fr`. Vérifiez l'authentification (SPF, DKIM, DMARC) dans les en-têtes et l'arrivée en boîte de réception chez plusieurs messageries.
4. Relisez `/confidentialite` et `/la-regle` : ce sont les deux pages qui engagent l'instance devant ses lecteurs.
5. Facultatif : le serveur MCP d'administration (`/mcp/admin`, ADR 015) permet d'entretenir médias et mots avec un assistant. Il demande des clés OAuth (`php artisan passport:keys`, ou `PASSPORT_PRIVATE_KEY` et `PASSPORT_PUBLIC_KEY`).

## Mettre à jour

```bash
git pull                      # ou fusionnez les changements du dépôt LaCrue dans votre copie
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan config:cache && php artisan route:cache && php artisan view:cache
php artisan queue:restart
```

Lisez les nouvelles décisions (`docs/decisions/`) : certaines changent la règle de sélection ou les données gardées, donc vos pages publiques.
