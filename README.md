# LaCrue

Logiciel libre de méta-infolettre des médias indépendants.

LaCrue lit les flux RSS d'une liste de médias, range leurs articles par thèmes, et envoie à chaque abonné une lettre composée selon ses réglages : rythme et heures, thèmes, régions, formats, médias suivis ou écartés. Le but n'est pas de garder le lecteur, mais de le renvoyer chez les médias et vers leurs propres infolettres.

Le logiciel et sa première instance portent le même nom. Cette instance, **La Crue** ([lacrue.media](https://lacrue.media)), est hébergée par [Badsender](https://www.badsender.com) sur Clever Cloud, avec les médias indépendants recensés par [Communivers](https://communivers.fr/infolettre-medias-independants/), repris avec leur accord.

> L'info indépendante sort de son lit.

## Principes

- **Une passerelle, pas une destination** : titre, extrait court, nom du média, lien vers le média. Jamais l'article complet.
- **Pas d'algorithme d'engagement** : une règle de sélection publique ([la règle](https://lacrue.media/la-regle)), la même pour tous les lecteurs qui ont les mêmes réglages.
- **Pas de profilage** : préférences déclarées, jamais déduites ; aucun pixel d'ouverture ; des clics comptés par média et par jour, sans identifiant d'abonné, et seulement avec l'accord du lecteur.
- **Pas d'IA dans le logiciel** : un classement par listes de mots, lisible et corrigeable. Ces listes et une partie du code sont préparées avec un assistant d'IA, puis relues par l'équipe ; les pages publiques le disent.
- **Un serveur de base suffit** : PHP, SQLite, un cron, n'importe quel SMTP. Aucun service externe obligatoire.

## État

La Crue est en ligne depuis novembre 2026 et passe son premier test réel avec une dizaine de lecteurs. Ce qui fonctionne :

- collecte des flux (relève adaptée au rythme de chaque média), classement en 16 thèmes et en rubriques locales ;
- inscription sans compte, où la première lettre sert de confirmation ; centre de préférences, pause et désinscription en un clic (`List-Unsubscribe`) ;
- envois quotidiens, biquotidiens ou hebdomadaires, à l'heure du lecteur et dans son fuseau ;
- pages publiques : les médias repris et leur fiche, la règle de sélection, les mentions légales et le registre des traitements ;
- administration avec second facteur, et serveur MCP pour l'entretien des médias et du dictionnaire ;
- rebonds et plaintes traités par les webhooks du relais SMTP, reconfirmation des abonnés après 60 jours.

La suite est dans `TASKS.md` et `docs/roadmap.md`.

## Installer en local

Il faut Docker et Docker Compose ; PHP n'est pas nécessaire sur le poste.

```bash
git clone https://github.com/Badsender-com/lacrue.git
cd lacrue
docker compose up -d
```

Au premier démarrage, le conteneur installe les dépendances Composer, copie `.env.example` vers `.env`, génère la clé de l'application, crée la base SQLite et lance les migrations. Ensuite :

```bash
docker compose exec -u www-data app php artisan db:seed            # médias et correspondances de data/
docker compose exec -u www-data app php artisan lacrue:fetch       # une passe de collecte
docker compose exec -u www-data app php artisan lacrue:classify --all
docker compose exec -u www-data app php artisan lacrue:admin-user vous@exemple.fr
```

- Site : http://localhost:8080, administration : http://localhost:8080/admin
- Emails envoyés en local : Mailpit, http://localhost:8025
- Prévisualiser une lettre sans rien envoyer : `php artisan lacrue:preview data/profils-exemple.json` (fichiers dans `storage/previews`)
- Tests et qualité : `php artisan test`, `composer lint` (Pint et Larastan niveau 6)

Avant de committer, activer le crochet qui bloque les secrets : `git config core.hooksPath .githooks`.

## Déployer une instance

- **Serveur de base** : PHP 8.3 avec SQLite, un cron qui lance `php artisan schedule:run` chaque minute, un worker `php artisan queue:work`, un compte SMTP. Toute la configuration passe par les variables d'environnement décrites dans `.env.example`.
- **Clever Cloud** : c'est le choix de l'instance La Crue (PostgreSQL, cron et worker Clever Cloud, disque non persistant). Pas à pas dans `docs/deploiement-clever-cloud.md`.

Une autre structure peut déployer sa propre instance, avec son nom (`LACRUE_INSTANCE_NAME`, `LACRUE_DOMAIN`, `LACRUE_CONTACT_EMAIL`) et sa liste de médias (`data/medias.csv`, puis l'administration). Le nom et le logo La Crue (`public/img`) sont réservés à l'instance de Badsender : une autre instance les remplace. Le pas à pas est dans `docs/installation-instance.md`.

## Documentation

| Fichier | Contenu |
|---|---|
| `docs/concept.md` | le produit et ses règles |
| `docs/architecture.md` | le socle, le modèle de données, les algorithmes |
| `docs/decisions/` | les choix d'architecture (ADR) |
| `docs/roadmap.md`, `TASKS.md` | les étapes et les tâches |
| `docs/installation-instance.md` | installer sa propre instance (serveur de base ou Clever Cloud) |
| `docs/deploiement-clever-cloud.md` | le déploiement de l'instance La Crue |
| `docs/operations-de-masse.md` | la marche à suivre pour une modification de masse en production |
| `docs/vie-privee.md` | les mentions légales et le registre des traitements (page `/confidentialite`) |
| `docs/audit-flux.md` | ce qu'on sait des vrais flux RSS |
| `docs/security/threat-model.md`, `SECURITY.md` | le modèle de menace, les outils de sécurité, le signalement des failles |
| `data/` | la liste des médias, le dictionnaire de thèmes, les lieux, les correspondances (voir `data/README.md`) |

## Sécurité

Merci de ne pas ouvrir de ticket public pour une faille : utilisez le signalement privé de GitHub (onglet « Security ») ou écrivez à contact@lacrue.media. Détails dans `SECURITY.md`.

## Licence

Le code est sous licence [GNU Affero General Public License v3.0 ou ultérieure](LICENSE) (AGPL-3.0-or-later) : une instance qui modifie le logiciel doit publier ses modifications pour ses lecteurs.

Ne sont pas couverts par cette licence :

- les polices de `public/fonts`, sous SIL Open Font License 1.1 (`public/fonts/NOTICE.md`) ;
- les règles CodeGuard de `.claude/skills/codeguard`, sous CC BY 4.0 ;
- le nom et le logo La Crue (`public/img/NOTICE.md`).
