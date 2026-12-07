# 027 · Contenus sponsorisés et catégories hors sélection

Statut : décidé (6 décembre 2026).

## Contexte

Certains flux de médias repris contiennent autre chose que des articles : des publireportages et contenus de marque, et l'autopromotion du média lui-même (« Vert vous parle », la rubrique des appels aux dons de Vert). Ils entraient dans les lettres comme des articles. La Crue ne fait pas de publicité (page « La règle », « Ce que nous ne faisons jamais ») ; reprendre celle des autres n'a pas plus de sens.

## Décision

Deux repérages, faits au classement, qui tiennent un article hors de toutes les lettres :

1. **Contenu sponsorisé, par des mots.** Une liste `sponsorise` à la fin de `data/dictionnaire.json` (« publireportage », « contenu sponsorise », « contenu de marque », « partenariat remunere », « brand content »…), lue comme `payant` : dans le titre et les catégories, jamais dans l'extrait, avec les règles des mots du dictionnaire (racine, mots dans l'ordre, sans accents). Comme `payant`, la liste vit dans le fichier, pas en base (ADR 016 ne met en base que les mots des thèmes) : la changer demande un déploiement, puis `lacrue:classify --all`. Résultat : `articles.is_sponsored`.
2. **Catégorie hors sélection, décidée par l'équipe.** Un quatrième statut de correspondance, `excluded` (« hors sélection »), à côté de `proposed`, `validated` et `rejected`. Plutôt qu'un drapeau sur la correspondance : une catégorie hors sélection ne range dans aucun thème, comme une catégorie écartée ; un statut dit tout d'un mot, et la fiche publique du média le montre dans le même tableau. Un article qui porte une telle catégorie (du flux ou de son adresse) est marqué `articles.in_excluded_category`, même si la catégorie est aussi du « bruit ». Réglage dans `/admin/correspondances` (filtre « Statut » pour retrouver une catégorie déjà validée, choix « Hors sélection ») et par le serveur MCP (`review-mappings`, action `exclude` ; `media-mappings`, statut `excluded`). Le changement reclasse aussitôt les articles concernés et passe au journal (`mapping.exclude`).

Les deux drapeaux sont posés par le classement (`Classifier`, pur ; écrits par `ArticleClassifier`) ; le reste du classement ne change pas (un article sponsorisé garde ses thèmes). La sélection les écarte avant tout réglage du lecteur (`App\Domain\Selection\InstanceRules`, ADR 026) : la règle est la même pour tous.

## Conséquences

- La page « La règle » le dit (« Les contenus sponsorisés et les appels aux dons publiés dans les flux n'entrent pas dans la lettre. »), avec la liste des mentions lue dans le dictionnaire et le nombre de catégories hors sélection lu en base.
- La fiche publique d'un média montre ses catégories hors sélection (« Hors sélection »), sans le nom de qui l'a décidé.
- L'essai de `lacrue:classify --all --dry-run` dit combien d'articles seraient marqués, avec des exemples de titres : c'est là qu'on repère un mot trop large.
- « en partenariat avec » n'est pas dans la liste : il attraperait les partenariats entre rédactions (« Une enquête en partenariat avec Disclose »), qui sont des articles comme les autres. La liste est à relire après l'essai sur la base de production.
- Après le déploiement : `lacrue:classify --all --dry-run`, puis `lacrue:classify --all`, pour marquer les articles déjà collectés.
- Aucune donnée personnelle en jeu.

## Révision du 7 décembre 2026 : le début de l'extrait

La revue du Café pédagogique a trouvé 2 à 4 articles par mois « publiés dans le cadre d'un partenariat », signalés seulement par cette phrase en tête du texte, sans catégorie ni mention dans le titre ; l'un était déjà paru dans une lettre. Une seconde liste, `sponsorise_debut_extrait`, est lue au **tout début** de l'extrait seulement (la mention doit en être les premiers mots) : « article publié dans le cadre d'un partenariat », « publi-communiqué », « contenu sponsorisé »… Le reste de l'extrait n'est toujours pas lu, pour qu'un article qui parle de publicité reste un article. « publi communique » rejoint aussi la liste `sponsorise` (titre et catégories). Après le déploiement : `lacrue:classify --all --dry-run`, puis `lacrue:classify --all`.
