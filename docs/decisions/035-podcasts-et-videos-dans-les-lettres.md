# 035 · Podcasts et vidéos dans les lettres, même sur une plateforme

Statut : décidé (11 décembre 2026). Révise l'ADR 033.

## Contexte

L'ADR 033 a créé le rôle « écoute » : un flux de podcast qui double le site est montré sur la fiche sans créer d'article. Il a ensuite servi à tous les podcasts et chaînes vidéo ajoutés lors de la recherche du 7 décembre, avec la règle « la lettre ne renvoie que vers une page du média ». Deux limites sont apparues :

- certains médias ne publient rien sur leur site : Clutch n'a que sa chaîne YouTube, Greenletter Club que son podcast sur Ausha. Avec cette règle, ils sortiraient des lettres ;
- le rôle mélangeait deux choses : éviter un doublon (une émission vue par le flux du site et par le podcast) et choisir ce qui entre dans la lettre. L'équipe ne voyait plus à quoi il servait.

## Décision

- **Trois formats de flux** restent : article, podcast, vidéo (et revue). Les chaînes YouTube et PeerTube sont des flux vidéo.
- **Liens plateforme** (`feeds.platform_links`) : vrai quand la majorité des éléments du flux mènent ailleurs que sur le site du média (YouTube, Ausha, Acast, SoundCloud…). La collecte le tient à chaque lecture (`LinkPlatform`) ; un sous-domaine du site reste le site.
- **Un podcast ou une vidéo sur une plateforme peut entrer dans la lettre**, que le média ait un flux d'articles ou non, tant qu'il ne fait pas doublon avec ses articles. La lettre nomme la plateforme dans le lien : « Regarder sur YouTube », « Écouter sur Ausha ». Le décompte des clics ne change pas (par média et par jour).
- **Le doublon de même page se règle seul** : un élément au guid inconnu dont la page est déjà un article du média est fusionné avec lui (son fichier son, format podcast, catégories), au lieu de créer un second article. Il n'y a plus de rôle à choisir pour le podcast d'une émission du site.
- **Le doublon sur une plateforme se décide à la main** : un interrupteur « hors lettres » (`feeds.outside_letters`, qui remplace `feeds.role`) tient hors des lettres un flux qui reprend sur une plateforme les articles du site (une chaîne YouTube qui reprend les enquêtes du site, par exemple). Le flux reste sur la fiche et donne leur son aux articles connus de même page. On ne cherche pas à reconnaître ce doublon épisode par épisode : les adresses diffèrent et les titres changent d'une plateforme à l'autre.
- Un flux hors lettres n'envoie plus rien dans les lettres, pas même les articles qu'il avait collectés avant de passer hors lettres : la sélection les écarte.
- Hors lettres sert aussi pour une chaîne dans une autre langue que celle de l'instance quand son flux ne déclare pas sa langue (Nawaat, en arabe) : l'ADR 026 interdit de la deviner d'après le texte.
- Réglages : administration (page « Suivi », case « Hors lettres ») et serveur MCP (`add-feed`, `update-feed`, paramètre `outside_letters` ; `get-media` donne aussi `platform_links`).
- Les flux en « écoute » deviennent « hors lettres » à la migration ; l'équipe repasse ensuite chacun d'eux.

## Conséquences

- Une lettre peut envoyer un lecteur sur YouTube ou sur un hébergeur de podcast. Le lien le dit avant le clic. Aucune donnée du lecteur n'est transmise par LaCrue : le lien ne porte aucun identifiant d'abonné, comme les autres.
- La page « La règle » et `docs/concept.md` le disent.
- Un flux passé de « hors lettres » à la collecte habituelle crée ses articles à sa première lecture, avec leur date de publication (ADR 008) : ses archives n'entrent pas dans les lettres du jour.
- L'agent `revue-media` propose `outside_letters` seulement pour un doublon sur une plateforme.
