# 050 · Organisations dont les médias sont membres

Statut : décidé (24 décembre 2026).

## Contexte

Un média porte un seul « réseau », en texte libre (`media.network`) : Coop-médias ou Mutu, d'après le relevé de Communivers. Or un média peut appartenir à plusieurs organisations (Coop-médias, Mutu, Syndicat de la presse pas pareille, Spiil…). Le texte libre permet aussi d'écrire le même nom de deux façons, et ne permet pas de lister simplement les membres d'une organisation.

Écarté : une liste de noms en JSON dans `media`, comme les réseaux sociaux. Elle ne garde ni le site de l'organisation ni une seule écriture de son nom, et se filtre mal à la fois sur SQLite et sur PostgreSQL.

## Décision

- **Modèle** : une table `organizations` (nom, slug, site) et une table de liaison `media_organization`. Un nom se reconnaît sans tenir compte de la casse ni des accents. Le slug ne change pas quand le nom change : les adresses filtrées de l'annuaire restent valables.
- **Reprise** : la migration fait de chaque valeur de `network` une organisation reliée à ses médias, puis retire la colonne. Le retour en arrière la recrée, avec les noms séparés par « ; ».
- **Public** : la fiche d'un média dit « Membre de », avec le site de l'organisation et un lien vers ses médias ; l'annuaire se filtre par organisation (un média passe s'il est membre d'au moins une de celles choisies). Seules les organisations qui ont un média dans la liste sont proposées.
- **Descriptif seulement** : ni la sélection, ni le classement, ni la rotation ne lisent les organisations. Les pages publiques le disent, et un test compare la sélection avant et après un rattachement (`tests/Feature/MediaOrganizationsTest.php`).
- **Écriture** : page `/admin/organisations` et outil MCP `save-organization` pour créer ou modifier une organisation ; fiche d'administration et `update-media` / `create-media` (`organizations`) pour y rattacher un média. Une organisation inconnue y est refusée, avec la liste de celles qui existent : une faute de frappe ne crée pas de doublon. Tout passe au journal.
- **CSV** : la colonne `reseau` garde son nom, avec plusieurs noms séparés par « ; ». Les fichiers existants se relisent sans changement. L'import crée les organisations absentes, remplit la liste d'un média qui n'en a aucune, et sinon signale celles qui manquent à la base sans les ajouter (ADR 014).
- **Source d'une adhésion** : dans la note de l'équipe, jamais publiée. L'agent `revue-media` ne propose que les adhésions montrées par une page de l'organisation ou du média.

## Conséquences

- Les valeurs Coop-médias et Mutu, jusque-là visibles de l'équipe seulement, deviennent publiques à la mise en ligne. Le site de chaque organisation est à renseigner ensuite.
- Le paramètre `network` des outils MCP n'existe plus : il est refusé avec une explication, pas ignoré. Les clients doivent relire la liste des outils. Certains gardent longtemps l'ancienne et envoient alors `organizations` comme un texte : `update-media` et `create-media` acceptent aussi la liste écrite en JSON dans un texte, avec les mêmes contrôles.
- Le CSV ne porte pas le site des organisations : une instance amorcée depuis le fichier le renseigne dans l'administration.
- Pas de suppression d'une organisation pour l'instant : sans média, elle n'apparaît nulle part en public.
- Aucune donnée personnelle : le registre vie privée ne change pas. Le choix des articles non plus, donc « La règle » non plus.
