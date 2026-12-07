# Opérations de masse sur la base de production

Comment modifier beaucoup de données d'un coup (médias, thèmes, classement, abonnés) sur l'instance en production, sans rien casser ni rien perdre.

## Les règles

1. **Jamais de SQL à la main sur la production.** Une opération de masse est une commande artisan versionnée dans le dépôt, relue et testée comme le reste du code.
2. **Toujours un essai à blanc d'abord.** La commande accepte `--dry-run` : elle dit ce qui changerait (« 14 médias écartés, 2 300 articles reclassés ») sans rien enregistrer, puis on la relance sans l'option.
3. **Relançable sans risque.** Une seconde exécution ne change rien de plus ; une coupure au milieu se rattrape en relançant. Les écritures se font dans une transaction quand le volume le permet.
4. **Des vérifications avant d'agir.** La commande vérifie ce qu'elle suppose (tel média existe, tel thème est encore utilisé) et s'arrête sans rien écrire si ce n'est pas le cas.
5. **Le travail de l'équipe n'est jamais écrasé.** Qui fait foi entre les fichiers de `data/` et l'administration : ADR 013.

Commandes déjà prêtes : `lacrue:import-medias --dry-run`, `lacrue:apply-media-themes` et `lacrue:apply-media-regions` (fichiers versionnés dans `data/operations/`), `lacrue:classify --all [--dry-run]` (reclasse selon le dictionnaire et les correspondances, sans toucher aux thèmes posés à la main ; l’essai dit combien d’articles changeraient de thèmes), `lacrue:diagnose` (état des flux), `lacrue:split-packed-categories --media=slug [--dry-run]` (découpe les mots-clés collés par des virgules d'un média dont le flux les met dans une seule balise, comme Mediapart, et supprime ses correspondances en attente qui les portaient ; les correspondances validées ou écartées restent ; lancer ensuite `lacrue:classify --all`), `lacrue:fill-article-languages [--media=slug] [--dry-run]` (remplit la langue des articles déjà collectés d'après leur adresse, sans jamais changer une langue déjà posée ; l'essai dit, par média, combien d'articles sortiraient des lettres), `lacrue:merge-corrected-articles [--days=60] [--dry-run]` (fusionne les articles collectés deux fois parce que le média a corrigé leur titre et leur adresse ; garde la ligne qu'une lettre cite déjà, laisse la paire si les deux le sont ; chaque fusion passe au journal).

## Écrire une commande d'opération de masse

- Nom `lacrue:<verbe>-<objet>`, option `--dry-run`, et des options explicites pour la cible (`--media=slug`, `--theme=…`) plutôt qu'un traitement de tout par défaut.
- Tout faire dans `DB::beginTransaction()`, puis `DB::rollBack()` en essai et `DB::commit()` sinon (voir `ImportMedias`).
- Afficher un résumé chiffré, et la liste des cas particuliers (avertissements).
- Un test : l'essai n'écrit rien, l'exécution fait ce qu'elle annonce, une seconde exécution ne change rien.
- Si l'opération touche des données personnelles (abonnés, adresses, réglages) : mettre à jour `docs/vie-privee.md` dans le même commit (CLAUDE.md).
- Si elle touche la sélection (classement, dictionnaire, médias repris) : vérifier la page « La règle ».

## Répéter sur une copie de la production

Une opération risquée se répète d'abord sur une copie de la base de production, sur le poste d'un membre de l'équipe.

1. **Récupérer une sauvegarde** : console Clever Cloud › add-on `lacrue-db` › Sauvegardes › télécharger la plus récente. Ranger le fichier **hors du dépôt** (par exemple `~/lacrue-copies/`) ; les fichiers `*.dump`, `*.sql` et `*.sql.gz` sont de toute façon ignorés par git.
2. **Démarrer la base de copie** (PostgreSQL 18, la version de l'add-on de production, sans port ouvert sur le poste ; une sauvegarde faite par une version plus récente que `pg_restore` ne se restaure pas) :

   ```bash
   docker compose --profile copie-prod up -d prodcopy
   ```

3. **Charger la sauvegarde** : copier le fichier dans le conteneur (pg_restore a parfois besoin de relire l'archive dans le désordre, ce qu'une entrée standard ne permet pas), restaurer, puis effacer la copie du conteneur.

   ```bash
   docker compose cp ~/lacrue-copies/sauvegarde.dump prodcopy:/tmp/sauvegarde.dump
   ```

   ```bash
   docker compose exec prodcopy pg_restore --no-owner --no-acl --clean --if-exists -U lacrue -d lacrue /tmp/sauvegarde.dump
   ```

   ```bash
   docker compose exec prodcopy rm /tmp/sauvegarde.dump
   ```

   (Pour un fichier `.sql` : `docker compose exec -T prodcopy psql -U lacrue -d lacrue < fichier.sql`.)

4. **Lancer la commande sur la copie** :

   ```bash
   docker compose run --rm -T -u www-data -e DB_CONNECTION=pgsql -e DB_URL=pgsql://lacrue@prodcopy:5432/lacrue -e LACRUE_PREPARE=0 app php artisan lacrue:import-medias --dry-run
   ```

   Avec `LACRUE_PREPARE=0`, aucune migration n'est jouée : si le code a des migrations plus récentes que la production, les jouer d'abord sur la copie (`php artisan migrate --force`, même préfixe de commande), comme le fera le déploiement.

   Comparer avant et après : chiffres de la commande, `lacrue:diagnose`, et au besoin l'application elle-même pointée sur la copie.

5. **Effacer la copie** une fois l'opération faite : elle contient les adresses des abonnés.

   ```bash
   docker compose --profile copie-prod down
   docker volume rm lacrue_lacrue-prodcopy
   rm ~/lacrue-copies/sauvegarde.dump
   ```

## Exécuter en production

1. **Sauvegarde juste avant.** Les sauvegardes quotidiennes de l'add-on ne suffisent pas pour une opération risquée : en déclencher une depuis la console Clever Cloud (ou télécharger la plus récente) juste avant.
2. **Déployer le code de la commande** : `git push`, puis `clever deploy`.
3. **Lancer la commande** depuis le poste, dans une session SSH sur l'application :

   ```bash
   clever ssh
   php artisan lacrue:<commande> --dry-run
   php artisan lacrue:<commande>
   ```

   Pour un changement qui doit accompagner une version du code (renommer un thème partout, par exemple), une migration de données, jouée au déploiement, remplace la commande à la main ; elle suit les mêmes règles (relançable, vérifications, test).
4. **Vérifier** : `php artisan lacrue:diagnose`, les pages publiques (`/medias`, `/la-regle`), l'administration.
5. **En cas de problème** : restaurer la sauvegarde de l'étape 1 depuis la console Clever Cloud, après avoir arrêté le planificateur et le worker pour qu'aucun envoi ne parte pendant la restauration.
