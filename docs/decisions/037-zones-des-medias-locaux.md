# 037 · Zones des médias locaux : départements, provinces, cantons

Statut : décidé (11 décembre 2026).

## Contexte

Une fiche média ne connaît qu'un pays et, pour la France, une région. Pour proposer plus tard une inscription locale plus fine, et aller chercher de plus petits médias locaux, il faut savoir où chacun publie, au grain du département (ou de son équivalent ailleurs). En production, 65 médias français sur 178 ont une région ; aucun média belge, suisse ou québécois n'a de découpage local.

## Décision

- **Une liste de zones par média** (`media.subdivisions`, JSON) : un média peut couvrir plusieurs départements (Télé Millevaches), voire plusieurs régions. Vide pour un média national ou thématique. Trente zones au plus (`Subdivisions::MAX`, douze jusqu'au 19 décembre 2026 : L'Empaillé en vise 21), de quoi couvrir une grande région entière.
- **Codes ISO 3166-2**, les mêmes pour tous les pays : `FR-38` (Isère), `FR-2A`, `FR-974`, `BE-WLG` (province de Liège), `CH-GE` (Genève). Le Québec n'ayant pas de code ISO pour ses régions administratives, on prend leur numéro officiel : `QC-06` (Montréal).
- **Référentiel dans `data/lieux.json`** (`App\Domain\Media\Subdivisions`) : les départements français viennent de la liste des régions déjà présente ; les autres pays de la clé `subdivisions` (Belgique : 10 provinces et Bruxelles-Capitale ; Suisse : 26 cantons ; Québec : 17 régions). Un code absent du référentiel est refusé.
- **Autres pays francophones** (Luxembourg, Maghreb, Afrique…) : leurs découpages s'ajoutent au fichier, au plus tard quand on ajoute un média local de ce pays, et alors en entier (tous les découpages du pays, pas seulement celui du média).
- **Réglage** : page « Suivi » de l'administration (codes séparés par des virgules) et serveur MCP (`update-media`, `subdivisions` ; `reference-data` donne les codes par pays ; `get-media` les rend avec leur nom). Colonne `zones` de l'export CSV, relue à l'import. Chaque changement passe au journal (ADR 014).
- **Relevé** : l'agent `revue-media` propose les zones de chaque média (mentions légales, page « À propos », rubriques géographiques, lieux des articles), avec leur source ; l'équipe valide.
- **Affichage** : la fiche publique dit « Média local : Isère, Drôme ».

## Conséquences

- La sélection et l'inscription ne changent pas : les zones servent plus tard (inscription locale plus fine). La page « La règle » sera mise à jour à ce moment-là.
- Aucune donnée personnelle : le registre vie privée n'est pas concerné.
- Les noms des provinces, cantons et régions du Québec ne servent pas encore à reconnaître les lieux dans les articles (`PlaceMatcher`) ; c'est une piste pour plus tard.
