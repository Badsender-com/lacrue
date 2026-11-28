# 017 · Un ordre strict pour ranger un article

Statut : décidé (24 novembre 2026), révisé le 27 novembre 2026 par l'ADR 024 : une catégorie validée ne décide plus seule, les mots du titre sont lus avec elle, deux thèmes au plus. Précisé par l'ADR 023 : les rubriques de l'adresse comptent comme des catégories, et seul le dernier segment de l'adresse est lu comme des mots.

## Contexte

Un article recevait jusqu'ici les thèmes de trois sources à la fois : le thème du média (toujours ajouté), ceux de ses catégories validées et ceux des mots de son titre et de son adresse. Chaque thème avait un poids (catégorie 3, mots 2, média 1), mais la composition ne s'en servait pas : elle place l'article dans la première rubrique du lecteur qui correspond à l'un de ses thèmes, quelle qu'en soit la source. Une catégorie relue à la main (« Écologie ») pouvait donc être dépassée par un mot du titre ou par le thème général du média. La page « La règle » disait pourtant qu'un article ne prend le thème de son média que si rien d'autre ne le range.

## Décision

- **La première source qui donne un thème décide seule** : une catégorie validée ; sinon les mots du titre et de l'adresse ; sinon le thème du média.
- Une catégorie **ignorée** (trop large, comme « Actualités ») ne compte pas et laisse la place aux mots. Une catégorie **en attente** ne compte pas non plus.
- Un article peut garder plusieurs thèmes d'une même source (deux catégories validées, ou des mots de deux thèmes) ; la composition le place dans une seule rubrique, comme avant.
- Les lieux restent à part : ils rattachent l'article à une région pour les rubriques locales.
- Les articles déjà en base sont reclassés une fois (`lacrue:classify --all`), selon `docs/operations-de-masse.md`.

## Conséquences

- Une correspondance validée pèse davantage : elle décide seule du thème de tous les articles qui portent cette catégorie. La relecture des correspondances se fait par lots, avec un essai à blanc relu avant chaque enregistrement.
- Le thème du média ne range plus que les articles qu'aucune catégorie ni aucun mot ne sait ranger : les médias généralistes ne remplissent plus leurs thèmes par défaut avec tous leurs articles.
- Le poids enregistré avec chaque thème reste une information (et sert au diagnostic par la source), il ne départage rien.
- La sélection ne dépend toujours pas du lecteur : mêmes réglages, mêmes thèmes, même édition.
