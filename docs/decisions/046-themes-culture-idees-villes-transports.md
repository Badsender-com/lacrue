# 046 · Culture et idées en deux thèmes, et un thème Villes, campagnes et transports

Statut : décidé (19 décembre 2026).

## Contexte

La revue des 194 médias suivis (`docs/revue-medias-ameliorations.md`) a fini par une revue des thèmes eux-mêmes, mesurée sur les 11 106 articles des 90 derniers jours et sur les rubriques des médias :

- **« Culture et idées » est le plus gros thème** (22 % des articles, 159 médias) et le moins homogène : les arts (cinéma, musique, livres, bande dessinée, théâtre) d'un côté, les idées (histoire, philosophie, sociologie, sciences, religion) de l'autre. Un lecteur qui veut l'un reçoit l'autre.
- **Un sujet n'a pas de thème** : les rubriques « transport(s) » (9 médias), « urbanisme » (7), « ville(s) » (15), « territoires » (5), « ruralité » étaient refusées faute de thème, ou rangées en écologie ou en social selon le média.
- Les autres thèmes tiennent : Médias et numérique (11 %) scindé donnerait deux thèmes maigres ; Santé (3 %) et Sport et grand air (2 %) sont petits mais cherchés pour eux-mêmes ; l'agriculture reste dans l'écologie (16 %).

## Décision

- **« Culture et idées » (`culture-et-idees`) devient deux thèmes** : « Culture et arts » (`culture-et-arts`) et « Idées, histoire et sciences » (`idees-histoire-et-sciences`). Les racines se partagent : histoire, historien, idées, philosophie, religion, science vont aux idées, avec trois racines nouvelles (`sociolog`, `anthropolog`, `intellectuel`) ; les autres restent à la culture. La racine `critique`, trop large, est retirée. Les mots exclus vont à la culture (ils écartent des faux sens de `livre`, `expo`, `dessin`).
- **Nouveau thème « Villes, campagnes et transports »** (`villes-campagnes-et-transports`) : urbanisme, aménagement du territoire, transports et mobilités, vélo, train, ruralité. Racines dans `data/dictionnaire.json` ; « voiture », essayée, est écartée (voiture de police, voiture-radar : un détail du récit, pas le sujet), et « metropolitan » est exclu (la racine « du metro »).
- **Les choix des lecteurs sont gardés** (préférences déclarées, jamais déduites) : qui suivait « Culture et idées » suit les deux thèmes qui en viennent, à la même place dans son ordre. Personne ne reçoit le nouveau thème d'office, sauf les lecteurs qui ont choisi tous les thèmes (liste vide).
- **Médias et flux** : le thème par défaut « Culture et idées » devient « Culture et arts » ; l'équipe passe aux idées, par `set-media-settings`, les médias dont les articles reclassés penchent de ce côté.
- **Rubriques** : celles qui étaient rangées en Culture et idées vont aux idées quand leur nom le dit (histoire, philosophie, sciences…), sinon à la culture. Celles qui disent la ville, les campagnes ou les transports passent au nouveau thème : validées si elles l'étaient (en écologie ou en social), reproposées à l'équipe si elles avaient été refusées faute de thème.
- **Rotation des médias** (`media_exposures`) : les deux thèmes héritent de l'historique de l'ancien.
- Tout passe par une migration (`2026_12_19_000500_split_culture_and_add_cities_theme`), réversible ; puis `lacrue:classify --all` reclasse les articles.

## Conséquences

- 16 thèmes au lieu de 14 : formulaire d'inscription, centre de préférences, « La règle » et `/la-regle/mots` suivent le fichier sans autre changement.
- Les lettres déjà envoyées gardent l'ancien libellé dans leurs sections ; rien n'est réécrit.
- Le classement des articles change : il faut relire, après le reclassement, la part de chaque thème et les médias passés aux idées.
