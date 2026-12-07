# 029 · Genre d'un flux de rubrique, favicon ICO, chaînes non suivies

Statut : décidé (7 décembre 2026).

## Contexte

La revue de Bon Pote a relevé trois manques de l'instance :

- Le flux principal du site ne dit pas quels articles sont des enquêtes, mais le site a une rubrique « Enquêtes » avec son propre flux (`/format/enquetes/feed/`). Suivre ce flux ne servait à rien : ses articles sont les mêmes que ceux du flux principal (même guid) et rien ne les marquait.
- Le site n'a pas d'autre icône qu'un `favicon.ico`. L'instance refusait l'ICO ; or un ICO récent contient souvent un PNG entier.
- La chaîne YouTube du média était dans ses réseaux, mais aucun flux ne la lisait, et rien ne le montrait à l'équipe.

## Décision

- **Genre par défaut d'un flux** : `feeds.default_genre`, nul ou `enquete` (`Feed::GENRES`), réglé dans l'administration (page « Suivi ») et par le serveur MCP (`add-feed` et `update-feed`, paramètre `genre`). Chaque article collecté ou revu par ce flux reçoit `articles.declared_genre` ; un article déjà collecté par un autre flux du média (même guid) le reçoit quand le flux de rubrique le voit, puis il est reclassé. Le classement compte un article au `declared_genre` « enquete » comme une enquête, comme une catégorie « Enquêtes » : c'est le média qui le dit, par sa rubrique. Le genre posé reste quand on retire le réglage du flux (comme le format par défaut, il ne s'applique qu'à ce qui est collecté ensuite).
- **Favicon ICO** : à la copie, un fichier ICO est remplacé par le plus grand PNG qu'il contient (`App\Domain\Images\IcoImage`, lecture bornée de l'en-tête, rien n'est décodé), qui passe ensuite par la même inspection que toute image. Un ICO qui ne contient que des images BMP reste refusé. Le SVG reste refusé.
- **Chaînes non suivies** : une adresse YouTube, SoundCloud, Vimeo ou Dailymotion des réseaux du média, sans aucun flux (lu ou non) de cette plateforme, est signalée à l'équipe, sur la page « Suivi » et dans `get-media` (`unfollowed_channels`, `App\Domain\Media\UnfollowedChannels`). Jamais sur la fiche publique : c'est un réglage de l'instance, pas un reproche au média.

## Conséquences

- La page « La règle » dit qu'une rubrique « Enquêtes » suivie comme flux marque ses articles.
- L'agent `revue-media` propose un flux de rubrique avec `genre: enquete` et lit `unfollowed_channels`.
- Aucune donnée personnelle en jeu.
