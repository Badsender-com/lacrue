# 033 · Flux d'écoute : un podcast qui double le site

Statut : décidé (7 décembre 2026), révisé par l’ADR 035 (11 décembre 2026) : le rôle « écoute » devient l’interrupteur « hors lettres ».

## Contexte

Arrêt sur images publie ses émissions sur son site, que le flux principal donne avec le lien de la page, et dans un flux de podcast (`asi.xml`) avec le fichier MP3. Les deux flux décrivent les mêmes émissions avec des guid différents : collecté, le flux de podcast ferait entrer chaque émission deux fois dans les lettres. Ne pas le suivre perdait pourtant deux choses : l'adresse du podcast à donner aux lecteurs sur la fiche du média (pour l'ajouter à une application de podcast), et le fichier son, seul moyen sûr de savoir qu'une émission est un podcast depuis que « émission » ne dit plus le format (révision du 7 décembre, revue de Blast). L'équipe veut aussi garder ces fichiers pour plus tard : des flux « Remix » de podcasts par thème, avec plusieurs médias, et peut-être un lecteur dans une application.

## Décision

- **Rôle d'un flux** (`feeds.role`, enum `FeedRole`) : `letters` (par défaut, la collecte habituelle) ou `listen`. Réglé dans l'administration (page « Suivi ») et par le serveur MCP (`add-feed`, `update-feed`, paramètre `role`) ; lu par `get-media`.
- **Un flux d'écoute ne crée aucun article.** Il est lu par la collecte : chaque épisode qui a un fichier son et dont la page est un article déjà connu du même média (même adresse, au protocole, au « www » et à la barre finale près) donne à cet article son fichier son (`articles.audio_url`) et le format podcast s'il était un simple article (un format vidéo reste) ; l'article est reclassé. Un épisode sans article connu est laissé : il sera repris si sa page arrive par un autre flux avant qu'il sorte du flux d'écoute.
- **Fiche publique** : le flux d'écoute est montré parmi les flux du média, comme « Podcast » (il reçoit le format par défaut podcast), et dans l'annuaire comme « Flux du podcast ». Il n'a pas de diagnostic : il ne fournit pas d'articles aux lettres.
- **Lettre** : rien ne change. Elle renvoie vers la page de l'article, jamais vers le fichier son.
- **Chaînes vidéo** (révision du 7 décembre, recherche des podcasts et chaînes des médias) : un flux vidéo hors YouTube (PeerTube, flux vidéo du média) peut aussi être un flux d'écoute, avec le format par défaut vidéo : il est montré sur la fiche comme « Vidéo » et ne donne rien aux articles (certains flux vidéo déclarent leurs MP4 comme du son). Un podcast dont les épisodes renvoient vers un hébergeur (Ausha, Acast…) et non vers des pages du média est aussi un flux d'écoute : la lettre ne renvoie que vers des pages du média.
- **Fichier son des autres flux** : un flux d'articles garde aussi le premier fichier son joint à un article (`audio_url`), en http(s), 2048 caractères au plus.
- La relève d'un flux d'écoute suit les dates de ses épisodes (il n'a pas d'articles à lui).

## Conséquences

- `audio_url` prépare les flux « Remix » et un éventuel lecteur ; aucun des deux n'est construit. Faire jouer le son d'un média ailleurs que chez lui touchera la règle « renvoyer vers les médias » : à décider à ce moment-là.
- L'export CSV des médias (`lacrue:export-medias`) donne un flux d'écoute comme un flux « podcast » supplémentaire, sans son rôle ; un import ne crée des flux que pour un nouveau média.
- La page « La règle » dit qu'un flux de podcast qui double le site n'est suivi que pour l'écoute.
- L'agent `revue-media` propose `role: listen` pour un flux de podcast dont les épisodes renvoient vers des pages déjà collectées.
- Aucune donnée personnelle en jeu : l'adresse du fichier son est publiée par le média.
