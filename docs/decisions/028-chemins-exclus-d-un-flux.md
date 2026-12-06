# 028 · Chemins d'adresse exclus d'un flux

Statut : décidé (6 décembre 2026).

## Contexte

Un flux peut mêler aux articles des éléments que nous ne voulons pas reprendre, reconnaissables à leur adresse : les traductions de Vertige Media (« /en/… »), une rubrique de partenaires, une boutique. La langue (ADR 026) et les catégories hors sélection (ADR 027) ne couvrent pas tous les cas, et l'équipe veut pouvoir régler un flux précis sans attendre une nouvelle version du logiciel.

## Décision

- **Un réglage par flux** : `feeds.excluded_paths`, une liste de débuts de chemin (« /en/ », « /partenaires/ »), dix au plus, de cent caractères au plus chacun, qui commencent par « / » et ne contiennent que des caractères de chemin (lettres, chiffres, « . _ ~ % - / ») ; « / » seul (tout le flux) est refusé. Comparaison du début du chemin de l'adresse de l'article, sans tenir compte des majuscules (`App\Domain\Feeds\ExcludedPaths`).
- **Pas d'expression régulière saisie par l'équipe** : une comparaison de début de chaîne n'a rien à interpréter, donc aucun risque de motif qui s'emballe (ReDoS) ni d'erreur de syntaxe qui bloquerait la collecte. Une valeur mal formée lue en base est ignorée plutôt que de bloquer la lecture du flux.
- **Non collectés** plutôt que collectés puis jamais choisis. C'est le plus simple et le plus lisible : rien n'entre en base, rien à filtrer ensuite, et la page « La règle » peut dire « elles ne sont pas lues ». Retirer un chemin de la liste rend la main : les éléments encore présents dans le flux sont collectés à la lecture suivante. Contrepartie : un article déjà collecté avant le réglage reste en base ; l'essai du serveur MCP dit combien d'articles déjà collectés répondent au réglage, et ils sortent de la fenêtre de fraîcheur en dix jours au plus (ou de la sélection par la règle de langue, pour « /en/ »).
- Les éléments écartés ne comptent pas dans la taille du flux pour la relève adaptative (ADR 021) : ils ne sont jamais lus.
- **Réglage** dans l'administration (formulaire de chaque flux, page « Suivi » : « Adresses à ne pas collecter », séparées par des virgules) et par le serveur MCP (`update-feed` et `add-feed`, champ `excluded_paths`, essai à blanc sans `apply=true`). Chaque changement passe par `FeedEditor` et est noté au journal (`feed.update`, valeur avant et après).

## Conséquences

- La page « La règle », section « Comment les flux sont lus », le dit.
- Premier réglage à faire : « /en/ » sur le flux de Vertige Media.
- Aucune donnée personnelle en jeu.
