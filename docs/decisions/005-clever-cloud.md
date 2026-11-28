# 005 · L'instance La Crue sur Clever Cloud, avec PostgreSQL

Statut : décidé (21 novembre 2026)

## Contexte

L'instance La Crue, hébergée par Badsender, sera déployée sur Clever Cloud, sous le domaine `lacrue.media`. Une application Clever Cloud n'a pas de disque persistant : il est remis à zéro à chaque déploiement ou redémarrage. Le stockage persistant passe par des add-ons (FS Bucket, monté en réseau ; Cellar, compatible S3 ; bases de données gérées). SQLite en mode WAL demande un disque local : il ne fonctionne pas de façon fiable sur un montage réseau.

## Décision

- L'instance La Crue utilise l'application **PHP native** de Clever Cloud (pas d'image Docker) et une base **PostgreSQL** (add-on Clever Cloud, sauvegardes quotidiennes incluses).
- Le **logiciel** ne change pas de cap : SQLite reste la base par défaut pour les autres instances (ADR 004), PostgreSQL est l'option déjà prévue. La CI teste les deux.
- Rien ne doit dépendre du disque local en production : journaux sur la sortie d'erreur, sessions, cache et file en base, aperçus (`storage/previews`) réservés au développement ; les fichiers à garder (logos éventuels) vont en base, dans le dépôt ou sur Cellar.
- Planificateur : `clevercloud/cron.json` lance chaque minute `clevercloud/cron.sh` (`schedule:run` dans un shell `bash -l`, car le cron de Clever Cloud n'a aucune variable d'environnement). Worker de file : `CC_WORKER_COMMAND=./clevercloud/worker.sh` avec `CC_WORKER_RESTART=always`. Migrations et données de départ : `CC_POST_BUILD_HOOK=./clevercloud/post_build.sh`.
- Domaine : `lacrue.media` pour le site, le centre de préférences et les redirections `/r/{code}`. Envoi depuis un sous-domaine dédié (à fixer), avec SPF, DKIM et DMARC alignés. HTTPS géré par Clever Cloud ; l'application fait confiance au proxy pour les URL signées.

## Conséquences

- Aucune requête propre à SQLite dans le code (déjà la règle de l'ADR 004) : la production le vérifie tous les jours.
- `DB_URL` retombe sur `POSTGRESQL_ADDON_URI` : brancher l'add-on suffit à configurer la base.
- Docker (T02) sert au développement et aux instances autonomes, pas à la production La Crue.
- Une instance qui tourne sur plusieurs machines Clever Cloud exécuterait le cron sur chacune : les tâches planifiées utilisent `withoutOverlapping()` et `onOneServer()` (verrous dans le cache en base).
