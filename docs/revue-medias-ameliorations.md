# Revue des médias : améliorations de l'instance à traiter

Ce que la revue des fiches (agent `revue-media`) révèle sur le logiciel lui-même, et non sur un média en particulier. On n'y touche pas pendant la revue : on les traitera une fois toutes les fiches revues, pour voir l'ensemble et décider des priorités. Chaque lot ajoute ce qu'il a trouvé ; un point déjà noté reçoit seulement les nouveaux exemples.

Les corrections propres à un média (fiche, flux, catégories) s'appliquent pendant la revue par le serveur MCP et ne vont pas ici.

## Collecte et flux

- **Lien vide** : un `<link/>` vide est résolu par SimplePie vers l'adresse de la chaîne. `test-feed` compte alors 0 élément sans lien et l'audit note « Liens vers les articles » comme bon. Risque : `mergeSamePages` (`FeedCollector`) fusionne un nouvel élément sans lien avec un ancien article de même adresse, et l'élément est perdu. Piste : dans `FeedParser`, traiter comme absent un lien égal à l'adresse de la chaîne, se rabattre sur le guid s'il est une adresse, sinon compter l'élément « sans lien » ; l'audit compte aussi les liens qui renvoient tous vers la même page. Exemple : Les Couilles sur la table (19 épisodes).
- **Éléments déjà connus jamais complétés** : `audio_url` et `author` ne sont remplis qu'à la première lecture d'un élément ; un champ ajouté plus tard par l'instance reste vide pour les éléments encore dans le flux. Piste : `??=` pour les éléments déjà connus du même flux. Exemples : Les Couilles sur la table (246 sur 247 sans son), Micros Rebelles (son et auteur vides jusqu'au 6-7 décembre), Mediacoop (enclosure audio présente, `audio_url` vide).
- **Image des épisodes** : `itunes:image` n'est pas lu par `FeedParser`. L'audit signale alors « pas d'image » à tort.
- **Auteurs absents** malgré un `dc:creator` dans le flux (ADR 040). Exemple : Mediatico. Inversement, des auteurs techniques à ignorer : « dev » chez lundimatin (liste possible : dev, admin, webmaster, rédaction). Un `dc:creator` qui est une marque (« Caisse d'Epargne », Mediatico) signale un contenu de marque.
- **Format figé au reclassement** : changer le format par défaut d'un flux ne reformate pas les articles déjà collectés sans `reformat_existing`. À rendre plus visible, ou à faire par défaut.
- **Annonces sans texte** : un média publie l'annonce d'un article (page vide), puis le texte des mois plus tard à la même adresse et à la même date ; le flux ne le montre jamais. Repérer ces annonces (extrait vide ou très court) et, si possible, les relire plus tard. Exemple : Le Postillon (10 annonces du N°82).
- **Articles en 404 ou en double** chez certains médias : Le Courrier (404 et doublons), Le Postillon (un article publié deux fois), L'Empaillé (un article devenu 404). Aucun outil ne permet de retirer un article un par un.
- **Extraits qui commencent par le titre** (`ArticleNormalizer` n'enlève que les mentions de fin, `TRAILING_MENTIONS`) : retirer le titre répété en tête de l'extrait, suivi d'un tiret et d'une date ; retirer le motif « par <auteur> Sur <site> » ; plus largement, un préfixe identique sur tous les éléments d'un flux. Exemples : MOB (50 à 80 caractères perdus sur 200), Made in Perpignan.
- **Pièce jointe audio dans un article** : un long texte avec un ou plusieurs courts mp3 joints devient un podcast, parfois de façon incohérente dans le même flux. Seuil possible : texte de plus de 5 000 caractères et fichiers de moins de 5 Mo, alors `article` avec son fichier son. Exemples : Marcelle (3 en podcast, 5 en article pour la même pièce jointe), Lisbeth. Un article classé podcast sans `audio_url` chez Manif'Est (catégorie « Podcast », pourtant dans `bruit`) : vérifier d'où vient le format.
- **Fusion des épisodes (ADR 035)** : les épisodes Acast ont pour lien `shows.acast.com/…`, pas la page du site, donc la fusion ne joue pas (L'Humanité, « Désir lesbien… » en double). Piste : fusionner aussi par titre identique, même jour, même média.
- **Buzzsprout** : les épisodes sans `<link>` ne créent rien, alors que la page d'épisode se déduit de l'adresse du fichier son (`buzzsprout.com/<show>/episodes/<id>`). Exemple : lundimatin.
- **Langue dans une catégorie** : « En Català » pourrait marquer la langue d'un article (Made in Perpignan). Aucun mécanisme ne lit la langue dans une catégorie.

## Catégories

- **Morceaux d'adresse pris pour des catégories** (`categoryRows`, `UrlSections`) :
  - noms d'auteurs dans les adresses (Le Monde diplomatique : /HALIMI/, /BREVILLE/…) ;
  - `category` à ajouter à la liste `bruit` ;
  - chemin chez les hébergeurs de podcasts (`podcasts.audiomeans.fr`…), qui n'est que le nom de l'émission suivi d'un identifiant ;
  - `/shorts/` des adresses YouTube, proposé à chaque média qui a une chaîne (Mediatico, lundimatin, Made in Perpignan) : ignorer les sections des adresses de plateforme (`LinkPlatform`) ;
  - `/index.php/` des permaliens WordPress (MOB, 14 articles) ;
  - suffixe de saison dans un nom de série (`-saison-N`, `-N` final) : chaque saison repart en attente (Les Jours : `/face-a-face-b-saison-5/`, `/this-is-america-5/`).
- **Noms de saison, de numéro ou de date** pris pour des catégories (« Été 2026 » ; rubriques-dates SPIP « 30 novembre » tirées de `rel="directory"` chez lundimatin). Piste : ignorer d'office la forme « jour mois [année] ».
- **Catégories trop longues** : au-delà de 80 à 100 caractères (bouts de phrase collés dans les étiquettes), à ignorer d'office pour le thème comme pour le genre (`CategoryMappingImporter`, lecture des catégories dans `Classifier`). Exemple : Mediacités, un fragment a fait passer un dessin pour une enquête.
- **Hashtags de régions** non lus : `nouvelleaquitaine`, `paysdelaloire`, `iledefrance`, `paysbasque`… Comparer aussi les catégories sans espaces ni traits d'union, ou ajouter ces formes à `data/lieux.json` (Lisbeth).
- **Formes à ajouter à `bruit`** : « sous la manchette », « premiere sous manchette », « infos locales » (sites SPIP du réseau Mutu, Manif'Est) ; « sans etiquette », catégorie WordPress par défaut en français (Marcelle, 2 017 articles). Motif d'arrondissement `^\((\d+)(er|ème)\) ` (Marseille Infos Autonomes, 10 des 19 refus) ; « Luberon (84) » porte un numéro de département qu'on pourrait lire.
- **`rubriques_ailleurs`** : ajouter « ca marche ailleurs » (Marcelle), la comparaison se faisant sur le nom normalisé entier (`DictionaryMatcher`, l. 218).
- **Suggestions de thème périmées ou fausses** dans les catégories en attente. Un lieu ne devrait jamais recevoir de thème suggéré (« outre-mer » en écologie et climat chez MOB) ; « Transports » reçoit Féminismes et genres chez Marsactu, origine à vérifier.
- **Correspondance 21 « Société »** rangée en Social et travail, douteuse ; peut-être partagée par plusieurs médias, à vérifier avant de la changer.
- **Thème par défaut par flux** : utile pour les flux d'émission d'une radio (Micros Rebelles : `cette-semaine-au-cine` en culture, `lecocide-capitaliste` en écologie).

## Classement

- **Racines trop larges du dictionnaire** (exclusions ou formes précises à essayer par `change-dictionary-words`) : critique (« font l'objet de critiques », MOB), media, genre (« genres musicaux », Micros Rebelles), science, travail, nature (« par nature », « de nature », « contre nature », « nature humaine »), terres, film, histoire (« Histoires invisibles », « une histoire collective », Médor), livre (« se livrent », Médor), idees, maternelle, fascisme/antifa, banque (« banquet », Mediabask), finance (« financement », Mediacoop), escalade (« l'escalade de la violence », Mediacités), justice (« rendre justice », Marcelle), vivant (« on est vivants », Marsactu), eau (« sous l'eau », « les pieds dans l'eau »), secheresse (nom d'un dessinateur et d'une série chez Les Jours), et chez L'Humanité autonomie (« allocation personnalisée d'autonomie »), mouvement (« liberté de mouvement »), ecolog (le parti « Les Écologistes »). À surveiller : `europe` (« concurrence européenne » ; « Métropole européenne de Lille » chez Mediacités), `guerre` (jeux de mots), `international` (« journée internationale de… » chez Mediabask, Marcelle, sans doute Manif'Est : l'exclusion toucherait aussi le 8 mars, à peser).
- **Nom du média lu comme un mot** : la racine `media` reconnaît « Mediacités » et « Mediatico » dans leurs propres textes (une dizaine d'articles rangés à tort en Médias et numérique). Piste : retirer le nom du média de son propre texte avant le classement, ou au moins exclure ces noms.
- **Média sur un seul sujet** : quand les mots trouvent un thème, le thème principal du média ne s'ajoute pas. Il faudrait un réglage pour toujours garder le thème principal d'un média qui ne traite qu'un sujet. Exemple : Les Couilles sur la table perd Féminismes et genres.
- **Mots de format** (`FormatWords`) : « radio » cherché dans toute la catégorie fait de « Radio Galère » (un lieu) un podcast ; `TITLE_MARKER` ne lit que « [Podcast] », pas « / podcast » ni « // … // podcast » des sites Mutu (Marseille Infos Autonomes).

## Genre enquête

- **`genres_exclusions` incomplet** : « (ciblé|visé) par deux enquêtes », « ouvre (enfin|aussi) une enquête », « commissions d'enquêtes » (le motif rate le pluriel), « impliqué dans l'enquête » (L'Humanité) ; « mener une enquête pour violence… », « enquête pour escroquerie… » (Marsactu, motifs proposés dans son rapport) ; « folle enquête », « enquêtes américaines » (Made in Perpignan) ; « l'impact des enquêtes de [média] » (Mediacités) ; « une enquête de X pour le média Y » (Micros Rebelles, sans règle simple).
- **Racines du genre** : `investigation` attrape « Off Investigation », `reportage` attrape « 35 ans de reportage » (L'Humanité).
- **Rubrique d'adresse `/enquete/`** au singulier donne toujours le genre ; chez L'Humanité c'est un mot-clé « affaires judiciaires ». Pouvoir l'écarter par média, ou ne compter que `/enquetes/`.
- **Extrait non lu pour le genre** (`Classifier.php`, l. 131 : titre, adresse, catégories) : les crédits « Enquête de… » en fin d'extrait sont perdus (Lisbeth). Lire l'extrait seulement pour une formule de crédit.
- **Genres non reconnus** : « Décryptages » (Made in Perpignan), « Entretien » (proposé à MOB). À décider.

## Dépêches et contenus de marque

- « La rédaction avec AFP » n'est pas reconnu comme dépêche (L'Humanité, ADR 040) : décider si « avec AFP » compte.
- Liste `sponsorise` : ajouter « infos partenaires », « article partenaire » (pas « partenaires » seul). « [Article Partenaire] » est en tête du `content:encoded`, pas de l'extrait : `sponsorise_debut_extrait` pourrait lire aussi les 200 premiers caractères du texte (Mediatico).
- Appels aux dons sur YouTube sans catégorie : impossibles à mettre hors sélection par `exclude`. Repérer des débuts de titre (« Sans le soutien de ses lecteurs… ») comme `sponsorise_debut_extrait` (Made in Perpignan).

## Lieux et zones

- **Limite de 12 zones** par média local, trop basse pour un média régional. Exemple : L'Empaillé (21 départements visés, 12 gardés en Occitanie).
- **Faux positifs de lieux** : « Accord de Paris » lu comme l'Île-de-France ; « Aube » donne un faux département ; « Nord » dans « Pays Basque Nord » ou « du Nord et du Sud » donne les Hauts-de-France (Mediabask, 5 articles en 30 jours : ajouter ces formes à `ignores`) ; une seule brève sur la Corse dans une infolettre donne la région Corse (MOB).
- **Provinces belges** non lues (`data/lieux.json`, clé `subdivisions` ; `PlaceMatcher`) : Médor étiquette ses articles par province. Cas ambigus : « Luxembourg » (province ou pays) et « Flandre » (région).

## Payant

- **Médias mixtes sans marqueur dans le flux** : leurs articles donnent `Paywalled::Unknown`, et `EditionComposer` (l. 144) n'écarte que `Yes` : ces articles passent chez les lecteurs qui excluent le payant. Exemples : Le Monde diplomatique (14 sur 20 coupés), Le Poulpe (45 sur 50 réservés), Mediabask (40 % réservés), L'Humanité (72 sur 100 payants ; passée en `paid` le 14/12/2026, ses 28 % d'articles libres ne vont donc plus aux lecteurs « sans payant »). Pistes :
  - un statut payant par défaut pour un flux, sur le modèle de `genre` (Marsactu : `/feed/` payant, `/bref/feed/` et podcasts libres) ;
  - un réglage par rubrique ;
  - lire le marqueur sur la page de l'article (Poool `"premium"`, JSON-LD `isAccessibleForFree`), ce qui demande d'ouvrir les pages : ADR à écrire.
- **Liste `payant`** : ajouter « reserve aux membres » et « membres » (Médor).

## Audit des flux

- **Podcasts et flux de plateforme** : « texte intégral » est un faux signal (ce sont des notes d'épisode) et « Enquêtes et reportages » ne convient pas à une émission d'entretiens ni à un flux de plateforme aux catégories neutralisées (Ausha chez Marsactu).
- **Lectures économes** (`FeedDiagnostic::conditional`, l. 388-394) : noté « bon » dès qu'un `ETag` ou un `Last-Modified` est présent, sans vérifier qu'un 304 a été reçu. Médor et Micros Rebelles répondent toujours 200. Piste : un indicateur « 304 déjà reçu » dans l'observation du flux.
- **Payant non signalé** : un média `mixed` ou `paid` dont le flux ne marque aucun article obtient 100/100, ou un critère « inconnu » qui pèse 1 point (Mediabask, Mediatico, Marcelle). Le critère devrait passer à « à améliorer ». Ajouter aussi un critère « contenus de marque signalés ».
- **Résumé des articles** : noté « bon » alors que l'extrait commence par le titre ou un même préfixe (Made in Perpignan, MOB).
- **Taille du flux** : comparer au pic quotidien, pas seulement au nombre d'éléments (Mediacités : 10 éléments, 13 au plus fort ; ADR 036) ; signaler un flux dont tous les éléments tiennent en un ou deux jours, surtout en SPIP sans pagination (lundimatin).
- **Publications récentes** : « 40 articles reçus ces 30 derniers jours » compte les articles anciens repris à la première collecte (Médor) : compter par date de publication.
- **Catégorie unique** : un flux qui donne la même catégorie à tous ses éléments équivaut à un flux sans catégorie (Mediacoop) ; un flux dont la seule rubrique est dans l'adresse (Les Jours) mérite aussi d'être dit.
- **Enquêtes comptées** avec leurs faux positifs (Mediacités : 26 sur 76) ; taxonomie de genre présente dans `/wp-json/wp/v2/taxonomies` mais absente du flux (Marsactu, 5 reportages tus).
- **Fichiers joints** : signaler une `enclosure` dont le type ne correspond pas à l'extension, ou de taille 0 (Marcelle) ; un logo de flux (`<image>`) qui renvoie du HTML (page anti-robots de Manif'Est).

## Fiche publique

- Marsactu : « Marsactu a 3 flux » mais la fiche en liste 4 (le flux inactif est-il compté à part ?).

## Historique

- 2026-12-13 : premier relevé, lot de Le Poing à Les Couilles sur la table (les lots précédents n'avaient pas été consignés).
- 2026-12-15 : lot 4, de Les Jours à MOB, avec le test du statut payant de L'Humanité (14/12/2026). Nouvelles sections « Genre enquête », « Dépêches et contenus de marque » et « Fiche publique » ; exemples ajoutés aux points déjà notés.
