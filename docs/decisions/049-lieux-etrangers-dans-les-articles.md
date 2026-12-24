# 049 · Lieux des autres pays dans les articles, et un pays par case

Statut : décidé (24 décembre 2026). Suite de l'ADR 048.

## Contexte

Depuis l'ADR 048, un lecteur peut choisir une province belge, un canton suisse ou une région du Québec. Ces rubriques ne recevaient que les articles des médias locaux de la zone : les noms de ces zones et de leurs villes n'étaient pas cherchés dans les articles, alors que les départements français le sont (ADR 038).

La liste des pays proposait aussi « Maghreb », une case pour trois pays : l'Algérie, le Maroc et la Tunisie passaient pour une seule région, ce qui ne tient pas avec l'idée de mettre tous les pays au même niveau.

## Décision

- **Noms des zones** : dans `data/lieux.json`, chaque zone d'un autre pays reçoit des « villes » : le nom de la zone quand il n'est pas ambigu, son chef-lieu et quelques villes (Lausanne et Montreux pour Vaud, Schaerbeek pour Bruxelles-Capitale, Rimouski pour le Bas-Saint-Laurent). Ils sont cherchés comme les départements (`PlaceMatcher::subdivisions`), le plus long d'abord, et rangés dans `articles.subdivisions`.
- **Jamais un nom français** : un nom qui est déjà un lieu français reste français (Laval, Jura) ; un nom trop courant n'y va pas (« Luxembourg » seul, « Waterloo », « Forest », « Jette », « Bulle ») ; certains n'ont de sens qu'avec leur majuscule (Lucerne, Capitale-Nationale). Un test vérifie qu'aucune ville d'une zone étrangère n'est un lieu français.
- **Seulement pour les médias du même pays** : la zone d'un autre pays ne situe que l'article d'un média de ce pays. Écrit par un média français, « Bruxelles » parle le plus souvent de l'Union européenne, « Genève » des Nations unies, « Davos » du forum. Les départements français restent reconnus pour tous les médias, comme avant.
- **Composition inchangée** : la rubrique d'une zone prend déjà les articles qui la citent (`ArticleCard::concerns`). Le choix des pays continue de filtrer les médias nationaux.
- **Un pays par case** : « Maghreb » devient Algérie, Maroc et Tunisie, chacun avec son fuseau horaire. Les préférences gardent les codes pays (DZ, MA, TN) : un lecteur qui avait coché « Maghreb » retrouve les trois cases cochées, sans migration.
- **Nombre de médias par pays** : à côté de chaque case, le nombre de médias repris de ce pays. Un pays sans média repris n'est pas proposé, sauf s'il était déjà choisi.

## Conséquences

- Après le déploiement, `lacrue:classify --all` range les noms des zones dans les articles déjà reçus.
- « La règle » et `docs/concept.md` le disent.
- Un nouveau pays avec des médias locaux se prépare dans `data/lieux.json` : ses zones et leurs « villes ».
