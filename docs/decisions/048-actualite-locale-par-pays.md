# 048 · Pays et actualité locale : tous les pays au même niveau

Statut : décidé (24 décembre 2026). Remplace en partie l'ADR 038 (choix des zones à l'inscription).

## Contexte

L'inscription proposait les 18 régions françaises pour l'actualité locale, et rien sur les pays : le choix des pays n'existait que dans le centre de préférences. La France passait ainsi devant les autres pays, alors que LaCrue reprend des médias de tous les pays francophones et que d'autres instances en auront d'autres.

Conséquence dans la composition : un média se reconnaissait local à sa région, et seuls les médias français ont une région. Les médias locaux d'autres pays, dont les zones sont relevées depuis l'ADR 037 (Stuut et ZIN TV à Bruxelles, Le Mouton Noir dans l'est du Québec), passaient pour des médias nationaux et partaient chez tous les lecteurs.

Écarté : faire de la Belgique, de la Suisse ou du Québec des « régions » de la liste française. Ce serait garder la France comme cadre et les autres pays comme ses annexes, et il faudrait revenir en arrière dès qu'arrivent d'autres médias locaux hors de France.

## Décision

- **Pays à l'inscription** : « Médias de quels pays ? », les mêmes cases que dans le centre de préférences ; sans case cochée, tous les pays. Les pays sont rangés par ordre alphabétique, sur les deux pages.
- **Actualité locale rangée par pays** : un dépliant par pays qui a des zones dans `data/lieux.json`, par ordre alphabétique, et dans chacun ses zones au niveau que le pays utilise : en France les régions, avec leurs départements à préciser (ADR 038) ; en Belgique les provinces et Bruxelles-Capitale ; en Suisse les cantons ; au Québec les régions administratives. Chaque zone choisie ajoute une rubrique locale (« Local : Bruxelles-Capitale »). Un pays s'ajoute sans code : il suffit de mettre ses zones dans le fichier des lieux (ADR 037).
- **Un média local se reconnaît dans tous les pays** : rangé dans une région (France), ou publiant dans des zones qui sont des zones locales par elles-mêmes, c'est-à-dire sans région au-dessus d'elles dans le fichier des lieux (`Subdivisions::localZones`). Il est alors traité comme un média local français : il n'entre que chez les lecteurs qui ont choisi sa zone, qui ont coché « Aussi les médias locaux d'ailleurs », ou qui le suivent en priorité ; « Découvrir un média » suit la même règle. Hors de sa rubrique locale, il porte le nom de ses zones, comme un média local français porte celui de sa région.
- **Les choix locaux passent avant le choix des pays** : le média local d'une zone choisie entre même si son pays n'est pas coché (préférence déclarée). Les médias nationaux restent filtrés par les pays.
- **Inchangé** : un média français qui couvre plusieurs régions n'a pas de région (Mediacités, Rural) et reste national ; un média qui couvre tout son pays n'a pas de zone (règle de la revue des médias).
- **Stockage, sans migration** : `subscriber_preferences.regions` garde les régions françaises, `subscriber_preferences.subdivisions` les départements choisis et les zones des autres pays. `Subdivisions::readerAreas` en tire les rubriques locales du lecteur : ses régions, puis ses zones d'autres pays.

## Conséquences

- « La règle », `docs/concept.md` et le registre vie privée le disent (le choix des pays est demandé dès l'inscription).
- Les rubriques locales hors de France ne reçoivent d'abord que leurs médias locaux : les noms des provinces, cantons et régions du Québec ne servent pas encore à reconnaître les lieux dans les articles (ADR 037). C'est la suite logique, avec les mêmes listes de noms.
- La page publique des médias ne filtre encore que par région française.
