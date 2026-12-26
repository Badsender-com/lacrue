# 051 · Annuaire : seulement les médias repris, filtre par zone dans tous les pays

Statut : décidé (26 décembre 2026). Suite de l'ADR 048.

## Contexte

L'annuaire public (`/medias`) proposait une case « Afficher aussi les médias pas encore repris ». Ces médias viennent du relevé : l'équipe ne les a pas encore relus. Les montrer sur le site de l'instance, même à part, pouvait faire apparaître un média contraire à sa déontologie. Leurs fiches étaient aussi dans le plan du site et indexées.

Le filtre « Locaux » ne connaissait que les régions françaises : Stuut, ZIN TV ou Le Mouton Noir, locaux depuis l'ADR 048, passaient pour des médias nationaux.

## Décision

- **Annuaire** : seuls les médias repris sont listés. La case « pas encore repris », leur étiquette et leur raison disparaissent ; le paramètre `not_yet` est ignoré.
- **Fiche d'un média pas encore repris** : elle reste lisible par son adresse, pour que le média voie le diagnostic de son flux, mais elle porte `noindex, nofollow` et sort du plan du site. Un média écarté n'a toujours pas de fiche (ADR 041).
- **Filtre par zone** : le menu propose les zones des médias de la liste, rangées par pays dans l'ordre alphabétique : régions françaises, provinces belges, cantons suisses, régions du Québec. Un média local d'un autre pays porte l'étiquette « Local : » de ses zones et passe dans « Locaux ». Le paramètre reste `region`, pour que les anciens liens marchent.

## Conséquences

- La liste n'a plus besoin du diagnostic des médias pas encore repris : son cache se calcule plus vite.
- `docs/architecture.md` et les questions fréquentes de l'annuaire le disent.
