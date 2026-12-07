# 031 · Mots exclus d'un thème

Date : 7 décembre 2026. Complète l'ADR 016 (racines de mots en base).

## Contexte

Une racine de plus de trois lettres reconnaît tous les mots qui commencent par elle. C'est ce qui permet à « ecolog » de reconnaître « écologie » et « écologiques », mais certaines racines attrapent des mots sans rapport : « livre » (culture et idées) reconnaît « livreurs », et range en culture des articles sur les livreurs à vélo.

Remplacer la racine par des formes plus précises ne suffit pas. Le 7 décembre 2026, « livre » a été remplacée par « livres » et « libraire » : 54 articles ont perdu culture et idées, parce que « livre » au singulier n'était plus reconnu. Le changement a été annulé aussitôt.

## Décision

- Chaque thème peut avoir une liste de **mots exclus**. Un mot exclu ne compte pour aucune racine de ce thème, avec la même règle de début de mot que les racines : « livreur » écarte « livreur » et « livreurs », et laisse « livre » et « livres ». Un mot exclu de trois lettres ou moins doit être le mot entier.
- Un mot exclu n'empêche que son thème : « livreur » peut rester une racine d'un autre thème.
- Une racine de plusieurs mots ne peut pas enjamber un mot exclu.
- Les mots exclus sont en base (table `theme_word_exclusions`), comme les racines. Ils sont amorcés depuis la clé facultative `exclus` de chaque thème dans `data/dictionnaire.json`. Ensuite, la base fait foi : ils se modifient dans l'administration ou par l'outil MCP `change-dictionary-words` (paramètres `exclude` et `unexclude`), avec le même essai à blanc, le même reclassement des 30 derniers jours et la même entrée au journal (`dictionary.words`) que les racines.
- Un mot exclu est un seul mot, qu'une racine du thème reconnaîtrait ; sinon l'exclure ne changerait rien, et la demande est refusée. Exclure une racine elle-même est refusé aussi : il faut la retirer.
- La page publique « Les mots du classement » montre les mots exclus de chaque thème, et l'historique daté de leurs changements.

## Conséquences

- Pas d'expression régulière dans le dictionnaire des thèmes : une liste de mots, lisible par n'importe qui, comme les racines (ADR 003, pas d'IA).
- Une instance qui veut partir avec des exclusions les écrit dans `exclus` avant la première migration ; après, elle passe par l'administration.
