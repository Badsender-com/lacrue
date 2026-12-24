# 038 · Inscription locale par département

Statut : décidé (12 décembre 2026). Complété par l'ADR 048 : l'actualité locale est rangée par pays, et les zones des autres pays sont proposées au même niveau que les régions françaises.

## Contexte

Depuis l'ADR 037, chaque média local a ses zones (départements, provinces, cantons, régions du Québec). Un lecteur ne pouvait pourtant choisir qu'une région, et la rubrique locale tirait au sort parmi tous les médias de la région : un lecteur de l'Aude recevait autant de Montpellier que de Carcassonne. L'équipe voulait un choix plus fin, sans alourdir le formulaire d'inscription.

## Décision

- **Choix replié sous la région** (maquette « Z1 ») : une région cochée montre « Toute la région · préciser des départements » ; un clic ouvre les départements de cette région en cases à cocher. Rien ne change pour qui ne précise rien. Les régions d'un seul département (outre-mer) n'ont rien à préciser. Le même bloc sert à l'inscription et dans les réglages (`public.partials.region-choices`). Sans JavaScript, chaque région montre son dépliant.
- **Priorité, pas filtre** : la rubrique reste celle de la région. Les médias locaux dont les zones touchent les départements choisis sont tirés d'abord, puis le reste de la région complète, toujours un article par média (`EditionComposer`). Un lecteur ne doit rien rater de son département ; les départements voisins ne le gênent pas, et une rubrique filtrée serait souvent vide.
- **Médias rangés dans une région voisine** : un média dont une zone est un département choisi entre dans la rubrique de la région de ce département, même s'il est rangé ailleurs (Pyrénées Magazine, rangé en Occitanie, pour un lecteur qui choisit les Pyrénées-Atlantiques), et passe le filtre des médias locaux.
- **Stockage** : `subscriber_preferences.subdivisions` (JSON, codes « FR-38 »). Un département dont la région n'est plus cochée est oublié à l'enregistrement.
- **Articles qui citent un département** (ajouté le même jour) : le classement relève aussi les départements cités, par leur nom ou leur préfecture (`PlaceMatcher::subdivisions`, « Grenoble » → `FR-38`), dans `articles.subdivisions`. L'article d'un média national qui cite Grenoble passe d'abord pour un lecteur qui a choisi l'Isère, comme un média local de l'Isère. Les autres villes de `data/lieux.json` ne sont rangées que par région : elles ne désignent pas encore un département.
- **Hors périmètre pour l'instant** : les zones de Belgique, de Suisse et du Québec ne sont pas encore proposées aux lecteurs (pas de région au-dessus d'elles dans la liste).

## Conséquences

- « La règle » le dit ; le registre vie privée ajoute ce réglage déclaré.
- Les zones des médias (ADR 037) deviennent un critère de sélection : leur relevé par l'agent `revue-media` (viser large en cas de doute) compte désormais pour les lecteurs.
