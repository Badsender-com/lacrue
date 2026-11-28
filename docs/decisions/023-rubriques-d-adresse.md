# 023 · Les rubriques de l'adresse passent par les correspondances

Statut : décidé (26 novembre 2026).

## Contexte

Faute de catégorie validée, le classement comparait au dictionnaire les mots du titre et de **toute** l'adresse de l'article. Or beaucoup de sites rangent leurs articles dans une rubrique visible dans l'adresse, et son nom comptait alors comme un mot du titre.

Le diagnostic du 26 novembre 2026 (`docs/classement-diagnostic.md`) l'a mesuré sur les 5 646 articles de l'instance : 986 articles tenaient un thème d'une rubrique d'adresse. Parfois à raison (« /monde/ », « /politique/ »). Souvent à tort : toutes les adresses d'un média commencent par « /penser-les-luttes/ », et 444 de ses articles étaient classés « Luttes et mouvements » pour cette seule raison ; « /en-debat/ » ou « /chroniques/ » rangeaient en « Culture et idées » des articles sur d'autres sujets. Aucune personne n'avait relu ces rangements, alors qu'ils pèsent autant qu'une catégorie.

## Décision

- **Une rubrique d'adresse est une catégorie.** Les segments du chemin placés avant le dernier sont enregistrés à la collecte à côté des catégories du flux (`article_categories`, colonne `origin` : `feed` ou `url`), écrits entre barres (« /monde/ »). Ils passent par la table des correspondances du média : en attente tant qu'une personne ne les a pas validés ou écartés, avec la suggestion du dictionnaire.
- **Seul le dernier segment de l'adresse est lu comme des mots**, parce qu'il reprend le titre.
- Sont laissés de côté : les segments sans lettres (dates, numéros), ceux de moins de 3 caractères, et au-delà de quatre rubriques par adresse. Une rubrique qui répète une catégorie du flux (« /monde/ » et « Monde ») n'est pas enregistrée deux fois, et partage sa correspondance.
- Le genre (enquête) et le format (podcast, vidéo) continuent de lire toute l'adresse : ils ne rangent pas dans un thème.
- Le diagnostic d'un flux ne compte que les catégories lues dans le flux.
- Les articles déjà en base reçoivent leurs rubriques par une migration relançable, puis sont reclassés (`lacrue:classify --all`, avec essai à blanc, `docs/operations-de-masse.md`).

## Conséquences

- Tant qu'une rubrique d'adresse n'est pas validée, elle ne range plus rien : ses articles sont rangés par les mots du titre, sinon par le thème du média. Les rubriques les plus fréquentes sont donc à décider dès le déploiement.
- La fiche publique d'un média montre ces rubriques avec ses catégories ; la page « La règle » dit que l'adresse compte par sa rubrique.
- La règle reste déterministe et publique (ADR 003) : une table relue par une personne, et des listes de mots.
- Aucune donnée personnelle n'est concernée : une adresse d'article est une donnée du média.
