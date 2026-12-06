# LaCrue · instructions pour Claude Code

LaCrue est un logiciel libre de méta-infolettre : il lit les flux RSS de médias indépendants, range les articles par thèmes, et envoie à chaque abonné une lettre composée selon ses réglages, pour le renvoyer vers les médias. Le logiciel s'appelle **LaCrue** (en un mot dans le code : namespace, commandes, configuration) ; sa première instance, **La Crue**, est hébergée par Badsender. D'autres structures pourront déployer leur propre instance, avec leur propre nom et leur liste de médias.

L'instance La Crue est déployée sur **Clever Cloud**, sous le domaine **lacrue.media** (ADR 005) : tout ce qui est écrit doit y fonctionner (disque non persistant, PostgreSQL, cron et worker Clever Cloud) ; les emails partent par le relais SMTP de Sweego (ADR 006), suivi Sweego toujours désactivé, tout en restant installable sur un serveur de base avec SQLite.

On construit le **POC** : une boucle complète (collecte, classement, inscription, composition, envoi, mesure) testée par une dizaine de personnes.

## À lire avant de coder

1. `docs/concept.md` : ce que fait le produit et les règles qui ne se discutent pas.
2. `docs/architecture.md` : socle, modèle de données, algorithmes.
3. `TASKS.md` : la liste des tâches, dans l'ordre.
4. `docs/decisions/` : les choix déjà faits, et pourquoi.
5. `docs/audit-flux.md` : ce qu'on sait des vrais flux.

## Règles du produit (non négociables)

- Jamais le texte complet d'un article dans l'email : titre, extrait d'environ 200 caractères, nom du média, lien vers le média.
- Aucun pixel d'ouverture. Aucun identifiant d'abonné dans les liens d'articles. Les clics se comptent par média et par jour, rien d'autre.
- Préférences déclarées, jamais déduites du comportement.
- La sélection ne dépend jamais du lecteur : même réglages, même édition, même sélection.
- Aucun appel à un modèle d'IA, aucun classifieur entraîné dans le logiciel. Le classement passe par des listes de mots dans `data/`.
- Aucun service externe obligatoire (pas de SaaS, pas de Redis, pas de Node en production). SQLite par défaut.

Si une tâche semble demander d'enfreindre une de ces règles, s'arrêter et poser la question plutôt que de trouver un contournement.

## Façon de travailler

- Une tâche de `TASKS.md` à la fois, dans l'ordre, en respectant les dépendances. Cocher la case quand ses critères « Fait quand » sont remplis.
- Tests d'abord pour le cœur métier (`app/Domain`) : normalisation, classement, diversité, composition. Ces classes ne dépendent ni des contrôleurs ni de la base quand c'est possible.
- Une nouvelle dépendance Composer doit se justifier dans le message de commit.
- Une décision d'architecture nouvelle ou un écart avec `docs/architecture.md` : ajouter un fichier dans `docs/decisions/` et mettre la doc à jour.
- Les données de départ (`data/*.csv`, `data/*.json`) sont la source de vérité initiale ; ne pas les recopier en dur dans le code. Une fois en base, les médias, leurs flux et les mots du dictionnaire se modifient dans l'administration ou par le serveur MCP (ADR 014, 016), pas dans le fichier.
- Revue d'une fiche média (logo, réseaux, statut payant, flux, catégories) : agent `revue-media` (`.claude/agents/revue-media.md`). Il propose en lecture seule ; il n'applique que ce qu'une personne de l'équipe a approuvé.

## Sécurité

Le dépôt sera public : tout ce qui y entre doit pouvoir être lu par n'importe qui. Détails et versions dans `SECURITY.md`.

- Suivre la skill CodeGuard (`.claude/skills/codeguard/`). Toujours : `codeguard-1-hardcoded-credentials`, `codeguard-1-crypto-algorithms`, `codeguard-1-digital-certificates`. Selon la tâche :
  - formulaires, routes, pages publiques, administration : `codeguard-0-input-validation-injection`, `codeguard-0-api-web-services`, `codeguard-0-client-side-web-security`, `codeguard-0-session-management-and-cookies`, `codeguard-0-authentication-mfa`, `codeguard-0-authorization-access-control` ;
  - lecture des flux RSS (contenu tiers, XML, requêtes sortantes) : `codeguard-0-xml-and-serialization`, `codeguard-0-input-validation-injection`, `codeguard-0-framework-and-languages` ;
  - abonnés, adresses email, clics, journaux : `codeguard-0-privacy-data-protection`, `codeguard-0-logging`, `codeguard-0-data-storage` ;
  - Docker, CI, Clever Cloud, dépendances Composer : `codeguard-0-devops-ci-cd-containers`, `codeguard-0-supply-chain-security`, `codeguard-0-iac-security`.
- Ne jamais écrire de secret en dur ; tout passe par des variables d'environnement (`.env` en local, jamais versionné ; variables Clever Cloud en production ; secrets GitHub en CI). Ne jamais afficher la valeur d'un secret, même en vérification.
- `/security-review` avant un commit important (authentification, inscription, envoi, collecte, CI) ; `differential-review` (plugin Trail of Bits) avant d'ouvrir une PR.
- Toute nouvelle dépendance (Composer, action GitHub, image Docker) se justifie dans le message de commit ; les actions GitHub sont épinglées par SHA.
- Le crochet `pre-commit` (gitleaks) doit rester actif : `git config core.hooksPath .githooks`.

## Pages publiques à tenir à jour

Deux pages engagent l'instance devant ses lecteurs. Toute modification de code se demande, avant le commit, si elle les touche ; si oui, la mise à jour fait partie du même commit (pas d'une tâche « plus tard »).

- **« La règle », comment les articles sont choisis** (`/la-regle`, T32). Concernée par tout changement de la collecte, du classement ou de la composition : `app/Domain/Feeds`, `app/Domain/Classification`, `app/Domain/Selection`, `data/dictionnaire.json`, `data/lieux.json`, les réglages de `config/lacrue.php` (fraîcheur, volumes, rythmes, territoires), les critères d'entrée d'un média. Les chiffres de la page viennent du code et de la configuration (`App\Domain\Selection\RuleFacts`), jamais recopiés ; le texte est dans `resources/views/public/rule.blade.php`. Garder aussi `docs/concept.md` à jour.
- **« Mentions légales et vie privée »** (`/confidentialite`, T34), dont la source est `docs/vie-privee.md`. Elle sert de registre des traitements et de documentation en cas de contrôle de la CNIL : elle doit rester complète et exacte. Concernée par tout changement qui touche une donnée personnelle ou ce qu'en voit un tiers : adresse email, réglages, clés et liens personnels, adresse IP (même en cache), journaux, cookies, compteurs, durées de conservation, effacements, envois, sous-traitants (hébergeur, relais SMTP), en-têtes des emails, mesure des clics. À chaque fois : mettre à jour la fiche du traitement concerné (données, finalité, base légale, durée, destinataires, sécurité) et **ajouter une ligne datée à l'historique** en bas du fichier (date, tâche ou commit, ce qui change pour la vie privée). Ne rien affirmer qui ne soit pas dans le code ou vérifié ; ce qui reste à confirmer est marqué « À confirmer ».
- `/security-review` vérifie aussi ces deux points : une modification qui touche ces sujets sans mettre à jour la page concernée est à reprendre.

## Conventions

- PHP 8.3+, Laravel, typage strict (`declare(strict_types=1);`), Larastan niveau 6, style Pint par défaut.
- Code, noms de classes, de tables et de colonnes en anglais (`docs/architecture.md` décrit les tables en français pour la lecture : traduire, par exemple `premiere_vue` → `first_seen_at`).
- Textes visibles par les lecteurs en français : vouvoiement (sauf le message de recommandation que le lecteur envoie à un proche, `ShareLink`, qui tutoie), phrases simples, ton direct, pas de formules marketing (« découvrez », « incontournable », « exclusif »). Pas de tiret cadratin ; guillemets “ ” dans l'interface.
- Accessibilité : vrais `<label>`, navigation au clavier, contrastes suffisants, zones de clic d'au moins 44 px, corps de texte à 16 px dans l'email.
- Heures : stockées en UTC, affichées et choisies dans le fuseau du lecteur (heure de Paris par défaut, ADR 022) ; compteurs, tirage au sort et calendriers de l'instance en heure de Paris.

## Commandes

```bash
docker compose up -d              # application :8080, planificateur, worker, Mailpit :8025
docker compose exec -u www-data app php artisan …   # sans PHP sur le poste (www-data = votre UID)
composer lint                     # Pint (vérification) + Larastan
php artisan migrate --seed        # base et données de départ (arrêter scheduler et worker avant un migrate:fresh)
php artisan lacrue:import-medias data/medias.csv   # amorçage ; ensuite la base fait foi (ADR 014)
php artisan lacrue:export-medias data/medias.csv   # réécrit le fichier depuis la base
php artisan lacrue:fetch      # une passe de collecte
php artisan lacrue:classify --all
php artisan lacrue:preview data/profils-exemple.json   # ou l'email d'un abonné ; HTML et texte dans storage/previews
php artisan lacrue:preview data/profils-exemple.json --profil=1 --envoyer=vous@exemple.fr   # lettre de test « [Test] », rien n'est enregistré
php artisan test
php artisan lacrue:admin-user vous@exemple.fr   # compte d'administration (mot de passe provisoire, second facteur à la connexion)
# administration : http://localhost:8080/admin ; serveur MCP : http://localhost:8080/mcp/admin (ADR 015)
php artisan passport:keys        # clés OAuth du serveur MCP en local (storage/oauth-*.key, jamais versionnées)
vendor/bin/pint && vendor/bin/phpstan analyse
```

Ces commandes n'existent pas encore toutes : elles sont créées au fil des tâches.
