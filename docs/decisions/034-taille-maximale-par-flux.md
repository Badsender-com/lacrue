# 034 · Taille maximale réglée flux par flux

Statut : décidé (11 décembre 2026).

## Contexte

La collecte refuse un flux de plus de 10 Mo (`lacrue.fetch.max_bytes`) : un contenu tiers anormal ne doit ni ralentir la collecte ni épuiser la mémoire. Le podcast du Média (anchor.fm) donne ses 1 945 épisodes dans un seul flux de 14,7 Mo. Sa chaîne PeerTube, déjà suivie, a bien un flux audio, mais ce n'est pas le même catalogue : sur les 173 épisodes du podcast depuis juin, 60 seulement se retrouvent sur PeerTube sous le même titre. Pour ne rien perdre, il faut lire le podcast entier.

Deux voies ont été pesées : ne lire que le début du flux (moins de données, mais un XML coupé à refermer à la main, et l'hypothèse que les épisodes récents sont en tête), ou accorder à ce flux une limite plus haute. La seconde garde la lecture des contenus tiers simple : le flux est lu en entier, comme les autres.

## Décision

- **Taille maximale par flux** (`feeds.max_size_mb`, en Mo, vide par défaut) : quand elle est réglée, elle remplace la limite commune pour ce flux. Réglée dans l'administration (page « Suivi », champ « Taille maximale du flux ») et par le serveur MCP (`add-feed`, `update-feed`, paramètre `max_size_mb`, 0 pour revenir à la limite commune) ; `test-feed` accepte le même paramètre pour essayer un flux lourd ; `get-media` la donne.
- **Plafond de 20 Mo** (`Feed::MAX_SIZE_MB_CEILING`). Mesuré en production le 11 décembre 2026 : lire et traiter le flux de 14,7 Mo du Média prend 5 s et porte la mémoire du processus à 125 Mo, pour 161 Mo disponibles.
- Le flux reste lu en entier, avec les mêmes protections (garde-fou réseau, délais, redirections).

## Conséquences

- Un flux lourd coûte plus de bande passante à chaque lecture ; la relève adaptative (ADR 021) en espace la lecture selon son rythme, et la requête conditionnelle (ETag, Last-Modified) évite de le retélécharger quand il n'a pas changé.
- Relever le plafond demande de remesurer la mémoire disponible sur l'instance.
- Rien ne change pour les lecteurs ni pour la sélection ; aucune donnée personnelle en jeu.
