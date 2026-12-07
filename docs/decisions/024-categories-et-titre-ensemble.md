# 024 · Catégories et titre ensemble, deux thèmes au plus

> Ordre des thèmes révisé par l'ADR 030 : sans thème commun, la catégorie la plus citée passe en premier.

Statut : décidé (27 novembre 2026). Révise l'ADR 017 sur un point : une catégorie validée ne décide plus seule. Complété par l'ADR 025 : l'extrait est lu avec le titre.

## Contexte

Depuis l'ADR 017, la première source qui donnait un thème décidait seule : une catégorie validée, sinon les mots du titre, sinon le thème du média. Le contrôle du classement (`docs/classement-diagnostic.md`) a comparé ce rangement à une lecture du titre et du chapo de 1 800 articles, faite hors du logiciel. Deux constats :

- les articles rangés par une catégorie validée sont plus souvent à côté (18 %) que ceux rangés par les mots du titre (8 %) : une rubrique comme « Monde » ou « Société » dit où le média range l'article, pas toujours de quoi il parle ;
- quand une catégorie est validée, les mots du titre ne sont pas lus, alors qu'ils désignent souvent le sujet.

Quatre variantes ont été simulées sur 600 articles qui n'avaient servi à aucun réglage, sans rien changer en production :

| Règle | Thème principal retrouvé | À côté | Thèmes justes | Thèmes par article |
| --- | --- | --- | --- | --- |
| ADR 017 : la première source décide seule | 61,7 % | 19,8 % | 69 % | 1,38 |
| Catégories et titre ensemble, sans plafond | 67,8 % | 15,3 % | 69 % | 1,58 |
| Catégories et titre ensemble, deux thèmes au plus | 65,8 % | 15,7 % | 72 % | 1,42 |
| Catégories et titre ensemble, un seul thème | 55,2 % | 20,6 % | 78 % | 1,03 |

## Décision

- Les **catégories validées** (flux et rubriques d'adresse, ADR 023) et les **mots du titre** (et du dernier segment de l'adresse) sont lus tous les deux, et leurs thèmes s'additionnent.
- Un article garde **deux thèmes au plus** (`Classifier::MAX_THEMES`). Quand il y en a davantage, on garde dans cet ordre :
  1. les thèmes que donnent à la fois une catégorie et les mots du titre ;
  2. les thèmes des mots du titre, celui qui a le plus de racines reconnues d'abord ;
  3. les thèmes des catégories.
  À égalité, l'ordre alphabétique des identifiants de thème départage : le résultat ne dépend ni de l'ordre des catégories dans le flux, ni du lecteur.
- Le **thème par défaut du média** ne sert toujours que si ni catégorie ni mot ne range l'article. Ses deux thèmes, quand le média en a deux, sont gardés.
- Un thème gardé est enregistré une fois par source qui le donne (`article_themes.source` : `category`, `keywords`), pour que le diagnostic par source reste possible.
- Le reste de l'ADR 017 tient : une catégorie ignorée ou en attente ne compte pas ; les lieux restent à part ; le poids enregistré ne départage rien.
- Les articles déjà en base sont reclassés une fois (`lacrue:classify --all`), selon `docs/operations-de-masse.md` : environ 1 150 articles sur 5 650 changent de thèmes.

## Conséquences

- Une correspondance validée ne suffit plus à écarter un mot du titre : un mot ambigu du dictionnaire pèse sur davantage d'articles. Les mots se relisent à chaque contrôle du classement.
- Un article n'a jamais plus de deux thèmes hors thème par défaut : les 338 articles qui en avaient trois ou plus n'en gardent que deux.
- Aucun appel à une IA dans le logiciel (ADR 003) : la lecture de contrôle se fait hors du logiciel et ne sert qu'à mesurer.
- La sélection ne dépend toujours pas du lecteur : mêmes réglages, mêmes thèmes, même édition.
- Les pages « La règle », « Les mots du classement » et la fiche d'un média sont mises à jour dans le même commit.
