# ADR 045 · Retrait d'un article à la main

Date : 19 décembre 2026. Statut : accepté.

## Contexte

La revue des fiches des médias a trouvé des articles en double ou devenus introuvables : Le Courrier (pages en 404 et doublons), Le Postillon (un article publié deux fois), L'Empaillé (un article devenu 404). Aucun outil ne permettait d'en retirer un seul. Supprimer la ligne ne suffit pas : tant que l'élément reste dans le flux, la collecte le reprendrait comme un article nouveau.

## Décision

1. Un article peut être **retiré** par l'équipe : `articles.withdrawn_at` (moment du retrait) et `articles.withdrawn_reason` (raison, 200 caractères au plus, interne). La ligne est gardée : la collecte reconnaît son guid et ne le reprend pas.
2. Un article retiré n'entre dans aucune lettre (`EditionBuilder`) et n'est pas compté parmi les articles récents de la fiche publique du média. Les lettres déjà composées ne changent pas.
3. Le retrait et la remise passent par l'outil MCP `withdraw-article` (essai, puis `apply=true`), notés au journal d'administration avec la raison. `media-articles` donne l'identifiant de chaque article et montre le retrait.
4. Pour désactiver un flux, l'essai de `update-feed` compte les articles des 60 derniers jours venus de ce flux seul (`articles_only_from_this_feed`) : s'il en reste, des séries ou des rubriques seraient perdues (Spectre a perdu trois séries le 1er décembre sans que rien ne le signale).

## Conséquences

- Le retrait est une décision de l'équipe sur un article précis, jamais déduite du comportement des lecteurs ni appliquée par la collecte.
- « La règle » (`/la-regle`) dit qu'un article retiré par l'équipe, en double ou introuvable, n'entre pas dans les lettres.
