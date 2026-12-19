# ADR 043 · Classement : titre d'abord, nom et pays du média, thèmes par défaut

Date : 19 décembre 2026. Statut : accepté. Révise sur ces points les ADR 024, 025 et 030.

## Contexte

La revue des fiches des médias a relevé plusieurs défauts du classement (`docs/revue-medias-ameliorations.md`, section « Classement ») :

- un mot de l'extrait l'emportait sur un mot du titre (Rue89 Bordeaux) ;
- le nom du média était lu comme un mot : la racine `media` rangeait en « Médias et numérique » les articles de Mediacités ou de Mediatico ;
- les racines `quebec` et `canada` rangeaient en International la moitié des articles des médias québécois ;
- un article sans mot reconnu recevait les deux thèmes par défaut du média, et le second rangeait à tort des émissions entières (Radio Cause Commune, Rue89 Bordeaux) ;
- un média sur un seul sujet perdait son thème dès que les mots en trouvaient deux autres (Pratiques, Les Couilles sur la table) ;
- une plateforme organisée en séries (Spectre) ne pouvait pas donner à chaque série son sujet.

## Décision

1. **Le titre d'abord.** Parmi les thèmes trouvés par les mots, ceux du titre (ou du dernier segment de l'adresse) passent avant ceux de l'extrait seul ; viennent ensuite le nombre de racines reconnues, puis l'ordre alphabétique. La place d'une catégorie (ADR 030) ne change pas.
2. **Le nom du média** est retiré du titre, de l'extrait et de l'adresse avant la recherche des thèmes.
3. **Le pays du média.** Une racine qui n'est qu'un nom du pays du média ne compte pas : son nom, ses alias et la liste `noms_du_pays` de `data/lieux.json` (« Canada », « Ottawa » pour le Québec). Le pays est lu dans les deux premières lettres du champ pays du média.
4. **Un seul thème par défaut.** Quand ni catégorie ni mot ne range l'article, il reçoit le thème déclaré par son flux (`feeds.default_theme`, réglé par `add-feed`, `update-feed` ou l'administration du suivi), sinon le thème principal du média. Le second thème du média sert encore à le présenter dans les choix des lecteurs.
5. **Média sur un seul sujet** (`media.single_subject`, réglé par `set-media-settings` ou la fiche d'administration) : son thème principal est toujours gardé, en premier, avec au plus le premier thème trouvé par catégories et mots.

## Conséquences

- Les articles des médias à deux thèmes et sans mot reconnu perdent le second thème : ils sortent des lettres des lecteurs qui n'ont choisi que ce second thème.
- Changer le thème d'un flux reclasse les articles de ce flux ; changer le réglage « seul sujet » reclasse ceux du média.
- Les thèmes par défaut restent un choix de l'équipe : le réglage « seul sujet » est à poser média par média.
- Aucune donnée personnelle.
