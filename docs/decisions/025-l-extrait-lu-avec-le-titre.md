# 025 · L'extrait est lu avec le titre

Statut : décidé (27 novembre 2026). Complète l'ADR 024.

## Contexte

Après l'ADR 024, 15,7 % des articles lus au contrôle restaient classés à côté (`docs/classement-diagnostic.md`, sections 10 et 11). Près des deux tiers d'entre eux sont des articles que ni catégorie ni titre ne range : ils prennent le thème par défaut de leur média, faux quatre fois sur dix. Un titre est court et souvent allusif ; l'extrait (le chapo, environ 200 caractères, déjà collecté et affiché dans la lettre) dit plus souvent de quoi parle l'article.

Jusqu'ici, l'extrait ne servait qu'au contrôle a posteriori. Cinq façons de le lire ont été simulées sur 600 articles qui n'avaient servi à aucun réglage :

| Façon de lire l'extrait | Thème principal retrouvé | À côté | Thèmes justes | Thèmes par article |
| --- | --- | --- | --- | --- |
| Pas lu (ADR 024) | 65,8 % | 15,7 % | 72 % | 1,42 |
| Dernier recours, à la place du thème du média | 68,7 % | 12,9 % | 72 % | 1,46 |
| Dernier recours, et départage à égalité | 68,8 % | 12,8 % | 73 % | 1,46 |
| Titre et extrait ensemble, le titre compte double | 71,7 % | 11,1 % | 70 % | 1,70 |
| Titre et extrait ensemble, à égalité | 72,1 % | 10,6 % | 70 % | 1,70 |

## Décision

- Les mots de l'**extrait** sont comparés au dictionnaire comme ceux du titre et du dernier segment de l'adresse. Les trois forment une seule source, « mots » (`article_themes.source` : `keywords`).
- Pour départager (ADR 024 : deux thèmes au plus), on compte les racines reconnues dans le titre et l'adresse, plus celles reconnues dans l'extrait : une racine présente dans le titre et dans l'extrait compte deux fois.
- Le reste de l'ADR 024 tient : catégories validées et mots s'additionnent ; d'abord les thèmes donnés par les deux, puis ceux des mots, puis ceux des catégories ; le thème du média seulement si rien ne range l'article.
- On ne lit que l'extrait enregistré, jamais le texte complet de l'article, que le logiciel ne garde pas.
- Les lieux, le genre enquête, le format et le statut payant ne lisent pas l'extrait : rien ne change pour eux.
- Les articles déjà en base sont reclassés une fois (`lacrue:classify --all`), après un essai à blanc.

## Conséquences

- Moins d'articles n'ont que le thème de leur média.
- Davantage d'articles reçoivent un second thème (1,70 par article contre 1,42 à la simulation), et ce second thème est un peu moins souvent juste (70 % contre 72 %).
- Un mot ambigu du dictionnaire pèse sur plus d'articles : un extrait a plus de mots qu'un titre. Les mots se relisent à chaque contrôle.
- Réserve sur la mesure : la lecture de contrôle a été faite sur le titre et l'extrait. La règle est donc jugée sur le texte qu'elle lit ; le gain réel est sans doute un peu plus faible.
- Aucun appel à une IA (ADR 003), aucune donnée sur les lecteurs : la sélection ne dépend toujours pas du lecteur.
- Les pages « La règle », « Les mots du classement » et la fiche d'un média sont mises à jour dans le même commit.
