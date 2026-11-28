# Données de départ

Issues de l'audit des flux du 7 novembre 2026. Ce sont des propositions : tout ce qui est marqué « proposé » doit être relu.

| Fichier | Contenu |
|---|---|
| `medias.csv` | Les 182 médias du relevé Communivers qui ont un flux : site, pays (souvent avec la ville), réseau, infolettre oui/non, adresse d'inscription à l'infolettre et compte Mastodon quand le relevé les donne, autres réseaux sociaux (colonne `reseaux_sociaux`, adresses séparées par une espace, remplie par l'export), pages de don et d'abonnement payant (colonnes `don` et `abonnement`), adresse du flux, format, CMS, état à l'audit (`ok`, `casse`, `en_sommeil`), intervalle de relève estimé, thème par défaut proposé (souvent faux, à valider), statut payant (vide, à remplir), note |
| `dictionnaire.json` | Les 14 thèmes avec leurs racines de mots de départ, le genre « enquête », la liste de valeurs à ignorer (bruit) et les marqueurs de contenu payant |
| `correspondances-proposees.csv` | Les 4 052 couples média · valeur de catégorie vus à l'audit, triés par nombre d'articles, avec le thème suggéré par le dictionnaire. Statuts : `theme` (suggestion), `sans` (rien trouvé), `bruit` (à ignorer) |
| `profils-exemple.json` | Trois profils de lecteurs pour tester la composition |
| `medias-sans-flux.csv` | Les 19 médias du relevé Communivers sans flux RSS trouvé (relevé publié, lu le 21 novembre 2026) : à suivre, pour la page publique des médias (T30, T31) |
| `domaines-jetables.txt` | Domaines d'adresses jetables refusés à l'inscription (T19), un par ligne, sous-domaines compris. Liste de départ à compléter |
| `lieux.json` | Les 18 régions de France et les noms de lieux qui s'y rattachent (alias). Pour l'instant : villes et territoires de la colonne `pays` de `medias.csv` (T04) ; à compléter en T11 |

Chargement : `php artisan migrate --seed` importe `medias.csv` (commande `lacrue:import-medias`) puis `correspondances-proposees.csv` ; la migration amorce aussi les racines de mots des thèmes depuis `dictionnaire.json`. Ensuite, la base fait foi : médias, flux et mots du dictionnaire se modifient dans l'administration ou par le serveur MCP (ADR 014 et 016), et `lacrue:export-medias` réécrit `medias.csv` depuis la base. Les thèmes eux-mêmes, les genres et les lieux restent dans les fichiers.

La liste des médias vient du relevé de Communivers, repris avec son accord.
