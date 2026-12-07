# 032 · Rubrique « Ailleurs » d'un média local

Statut : décidé (7 décembre 2026).

## Contexte

Un article d'un média local reçoit la région du média, sauf quand il ne cite que des lieux d'autres régions (ADR 030). Les sites du réseau Mutu (Dijoncter, Bourrasque, Cric…) publient aussi des textes venus d'ailleurs, rangés dans une rubrique « Ailleurs », « À lire ailleurs » ou « Infos globales ». Ces textes citent rarement un lieu : ils recevaient la région du média et entraient dans sa rubrique locale, alors qu'ils ne parlent pas de cette région. Le flux principal de ces sites SPIP ne dit pas la rubrique d'un article ; chaque rubrique a en revanche son propre flux (`spip.php?page=backend&id_rubrique=N`), avec les mêmes guid que le flux principal.

## Décision

- **Réglage par flux** : `feeds.outside_media_region` (faux par défaut), réglé dans l'administration (page « Suivi », case montrée pour un média qui a une région) et par le serveur MCP (`add-feed` et `update-feed`, paramètre `outside_media_region`). Même mécanique que le genre d'un flux de rubrique (ADR 029) : chaque article collecté par ce flux reçoit `articles.outside_media_region` ; un article déjà collecté par un autre flux du média (même guid) le reçoit quand le flux de rubrique le voit, puis il est reclassé. La marque reste quand on retire le réglage du flux.
- **Classement** : un article marqué ne reçoit pas la région du média ; il garde les régions qu'il cite.

## Conséquences

- La page « La règle » dit qu'un article de la rubrique « Ailleurs » d'un média local n'est pas rattaché à la région du média.
- L'agent `revue-media` propose ce flux de rubrique pour un média local qui publie des textes d'ailleurs.
- Le média reste local : ses articles n'entrent dans une lettre que pour un lecteur qui a choisi sa région, ou les médias locaux d'autres régions, ou qui le suit en priorité. Seule la rubrique de la région change.
- Aucune donnée personnelle en jeu.
