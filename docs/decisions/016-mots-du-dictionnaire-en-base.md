# 016 · Les mots du dictionnaire en base, publics avec leur historique

Statut : décidé (24 novembre 2026).

## Contexte

Les racines de mots qui rangent les articles (`data/dictionnaire.json`) sont la partie du classement qu'on ajuste le plus souvent. Le disque de Clever Cloud n'est pas persistant : une correction faite en production ne peut pas s'écrire dans le fichier, et passer par un commit pour chaque mot ralentit l'enrichissement. La règle publique promet pourtant que le classement est lisible et vérifiable par tous (ADR 003, page « La règle »).

## Décision

- **Les racines de mots des thèmes passent en base** (table `theme_words`), amorcées depuis le fichier à la migration. Un thème sans racine en base garde celles du fichier (un thème ajouté plus tard au fichier, par exemple).
- **Les thèmes restent dans le fichier** : créer, renommer, réordonner ou supprimer un thème touche les réglages des abonnés, les thèmes des médias et les rubriques ; cela reste une modification relue et versionnée. Genres, valeurs ignorées et marqueurs payants restent aussi dans le fichier.
- **Modifier** : `DictionaryEditor::change($theme, add, remove)`, depuis l'administration (« Dictionnaire ») ou le serveur MCP. Une racine est normalisée (minuscules, sans accents), de 2 à 40 caractères, quatre mots au plus ; une racine ne peut pas être dans deux thèmes ; un thème garde au moins une racine.
- **Effet visible avant d'enregistrer** : un changement reclasse les articles des 30 derniers jours ; en essai (transaction annulée), on voit combien changeraient de thème, avec dix exemples.
- **Transparence** : page publique `/la-regle/mots` avec les racines de chaque thème et l'historique daté des changements (ajouts, retraits), sans nom de personne. L'historique vient du journal des modifications (ADR 014), gardé 365 jours. `lacrue:export-medias` n'exporte pas les mots ; la liste complète reste lisible sur la page publique.
- Le dictionnaire est relu à chaque requête ou tâche (liaison `scoped`), pour qu'un mot ajouté serve aussitôt, y compris dans le worker.

## Conséquences

- `data/dictionnaire.json` n'est plus la référence des mots une fois la base amorcée ; pour remettre le dépôt à jour, recopier les mots depuis la page publique ou la base.
- La page « La règle » renvoie vers `/la-regle/mots`.
- Aucun appel à un modèle d'IA : le serveur MCP propose des outils, la décision reste humaine (ADR 003).

## Révision

7 décembre 2026 : chaque thème peut aussi avoir des mots exclus, en base comme les racines et modifiables par les mêmes outils (ADR 031).
