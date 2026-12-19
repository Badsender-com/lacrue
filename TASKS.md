# Tâches du POC

Chaque tâche est faite pour tenir dans une session de travail. Cocher la case quand les critères sont remplis et les tests passent. Ne pas commencer une tâche dont les dépendances ne sont pas cochées.

Rappel : `docs/concept.md` pour le quoi, `docs/architecture.md` pour le comment.

---

## Étape 0 · Fondations

- [x] **T01 · Initialiser le projet**
  Laravel (dernière version stable), PHP 8.3+, SQLite en mode WAL. Pest ou PHPUnit. Larastan au niveau 6, Pint pour le style.
  *Fait quand* : `composer install && php artisan migrate` fonctionne sur une machine neuve ; `php artisan test` passe ; la CI GitHub Actions lance tests, analyse statique et style.

- [x] **T02 · Docker et Mailpit**
  `docker compose up` lance l'application, le planificateur (cron chaque minute), le worker de file et Mailpit. Sert au développement (PHP n'a pas à être installé sur le poste) et aux instances sur un serveur de base ; la production La Crue est sur Clever Cloud (ADR 005).
  *Fait quand* : l'application répond sur `localhost:8080`, Mailpit sur `localhost:8025`, la base persiste dans un volume.
  *Dépend de* : T01

- [x] **T03 · Modèle de données**
  Migrations et modèles Eloquent pour toutes les tables de `docs/architecture.md`. Index sur `articles(media_id, guid)` (unique), `articles(premiere_vue)`, `feeds(prochaine_lecture)`.
  *Fait quand* : `php artisan migrate:fresh` passe sur SQLite et sur PostgreSQL (test en CI avec un service Postgres).
  *Dépend de* : T01

- [x] **T04 · Import des médias et des données de départ**
  Commande `lacrue:import-medias {csv}` qui lit `data/medias.csv` (crée ou met à jour médias, flux, thème par défaut proposé, région tirée de la colonne pays quand elle contient une ville). Seeder qui charge `data/dictionnaire.json` et `data/correspondances-proposees.csv` (statut `propose`).
  Configuration `config/lacrue.php` : nom de l'instance, thèmes, pays, régions.
  *Fait quand* : après import, 182 médias et 182 flux en base, les 5 flux cassés marqués inactifs, les 19 en sommeil actifs mais signalés ; relancer l'import ne crée pas de doublon.
  *Dépend de* : T03
  *Notes* : les correspondances au statut `bruit` sont chargées comme écartées (`rejected`, sans thème), car déjà ignorées par la liste de bruit ; les valeurs sont renormalisées par `Normalizer` (15 diffèrent de l'audit, surtout « œ » et « n° »). Quatre médias proposés en « Éducation et jeunesse », absent des 13 thèmes, restent sans thème par défaut. Lieux de la colonne pays : `data/lieux.json`.

## Étape 1 · Collecte

- [x] **T05 · Lire un flux**
  `FeedFetcher` (requête conditionnelle, user-agent avec contact, délai max, gestion 304 et erreurs) et `FeedParser` (SimplePie : guid, lien, titre, dates, catégories, extrait, contenu, image, fichier joint).
  *Fait quand* : tests sur fixtures enregistrées dans `tests/Fixtures/feeds/` : un WordPress, un SPIP, un Atom, un flux sans catégories, un flux aux dates désordonnées, une réponse HTML (erreur propre), un 304.
  *Dépend de* : T03
  *Notes* : les fixtures reproduisent la structure de vrais flux avec des textes inventés (pas de contenu de média dans le dépôt). SimplePie rend du texte HTML (« & » en « &amp; ») : T06 décode. Contact du user-agent : `LACRUE_CONTACT_EMAIL` (par défaut contact@lacrue.media, à confirmer).

- [x] **T06 · Nettoyer un article**
  `ArticleNormalizer` : décodage des entités (y compris numériques, deux passes), suppression des balises et des mentions de fin (« Lire la suite », « The post … appeared first on … », « […] »), coupe à 200 caractères sur une fin de mot, retrait des paramètres de suivi des liens (`utm_*`, `fbclid`, `xtor`…), format déduit du fichier joint.
  *Fait quand* : tests unitaires couvrant chaque cas, dont un extrait vide et un texte intégral de 10 000 caractères.
  *Dépend de* : T05
  *Notes* : essai sur 60 vrais flux (1 251 articles) : aucun paramètre UTM restant, 36 articles sans extrait exploitable (titre seul). Mentions retirées en plus de la liste : « L'article … est apparu en premier sur … », « … first appeared on … » sans « The post », signature du média, rubriques et mots-clés SPIP (`rel="directory"`, `rel="tag"`), modèles SPIP non calculés.

- [x] **T07 · Commande de collecte**
  `lacrue:fetch` : lit les flux dont `prochaine_lecture` est passée, insère les nouveaux articles avec `premiere_vue`, journalise dans `feed_fetches`, calcule le prochain intervalle (fenêtre / 2, entre 15 min et 6 h ; rapproché s'il n'y a aucun article en commun avec la lecture précédente). Planifiée chaque minute, sans chevauchement.
  *Fait quand* : sur les vrais flux, une première passe complète prend moins de 5 minutes ; une seconde passe immédiate ne crée aucun article ; les erreurs consécutives sont comptées.
  *Dépend de* : T04, T06
  *Notes* (21 novembre 2026) : première passe sur les 177 flux en 142 s, 3 093 articles ; seconde passe immédiate : aucun flux dû, aucun article. 2 flux encore en erreur (Tchak : 503 ; Voxeurop : XML tronqué). Le parseur répare les lignes vides avant `<?xml` et les caractères de contrôle, qui cassaient 4 flux. Après une erreur, l'intervalle double jusqu'à 6 h.

- [x] **T08 · État des flux**
  Page simple (protégée par un mot de passe d'administration en `.env`) qui liste les flux : dernière lecture, statut, nombre d'articles, intervalle, erreurs. Flux en erreur ou muets depuis six mois en tête.
  *Fait quand* : on repère les flux cassés en un coup d'œil.
  *Dépend de* : T07
  *Notes* : `/admin/flux`, authentification HTTP Basic à l'origine, remplacée le 21 novembre 2026 par des comptes individuels avec second facteur (ADR 010, `lacrue:admin-user`). États : en panne (3 erreurs de suite ou plus), en erreur, muet (rien de neuf depuis 183 jours), jamais lu, normal, inactif. Au 21 novembre 2026 : 2 en panne, 13 muets, 162 normaux, 5 inactifs.

## Étape 2 · Classement

- [x] **T09 · Normaliser et reconnaître les mots**
  `Normalizer` (minuscules, sans accents, ponctuation en espaces) et `DictionaryMatcher` (racines du dictionnaire ; racine de 3 lettres ou moins = mot entier ; liste de bruit).
  *Fait quand* : tests unitaires, dont « article » qui ne doit pas déclencher « art », et « Non classé » ignoré.
  *Dépend de* : T04
  *Notes* : racines de plusieurs mots reconnues dans l'ordre (« mega bassine » : « méga-bassines »), une racine longue ne se reconnaît qu'en début de mot (« racis » ne prend pas « antiracisme »). Sur les 3 136 articles collectés le 21 novembre 2026 : une piste de thème par le titre pour 53 %, par l'adresse pour 51 %, par titre, adresse ou catégorie pour 76 % ; 61 % des articles sans catégorie ont une piste ; 51 % des catégories hors bruit ont un thème. Manque repéré dans le dictionnaire (à relire, non modifié) : « nazi », « néonazi », « RN » pour Racisme, migrations et extrême droite.

- [x] **T10 · Classer un article**
  `Classifier` en quatre temps : thème par défaut du média, catégories via `category_mappings` validées, mots du titre et des segments d'adresse, lieux. Enregistre chaque thème avec sa source dans `article_themes`. Les catégories inconnues créent une ligne `propose` dans `category_mappings` avec la suggestion du dictionnaire. Détecte aussi `enquete`, le format et `payant`.
  *Fait quand* : tests unitaires sur des articles types ; le classement est appelé à la collecte ; commande `lacrue:classify --all` pour tout reclasser après une modification du dictionnaire.
  *Dépend de* : T07, T09
  *Notes* (21 novembre 2026, 3 136 articles, reclassés en 3 s) : 565 articles sans aucun thème (médias sans thème par défaut et sans mot reconnu), 1 332 avec le seul thème de leur média ; aucune catégorie ne compte encore, faute de correspondance validée (T12). 1 240 catégories nouvelles proposées (5 078 en attente). Poids : catégorie 3, mots 2, thème du média 1. Enquête aussi détectée par le titre. Lieux qui sont des mots courants (« Tours », « Nice », « Angers ») reconnus seulement avec leur majuscule.

- [x] **T11 · Dictionnaire de lieux**
  Régions de France, départements, préfectures et grandes villes, plus les pays du relevé. Fichier de données dans `data/`, pas de service externe.
  *Fait quand* : « Grenoble », « Isère » et « Auvergne-Rhône-Alpes » rattachent à la même région.
  *Dépend de* : T09
  *Notes* : `data/lieux.json`, liste maison : 18 régions, 101 départements et préfectures, villes et territoires, 6 pays (Belgique, Suisse, Québec, Tunisie, Maroc, Algérie). Le nom le plus long l'emporte (« Pays de la Loire » n'est pas la Loire). Noms qui sont aussi des mots courants : majuscule exigée. Neutralisés : Vienne, Saint-Denis, Valence, Loire (le fleuve), « Nord-Sud », « Corée du Nord »… Articles avec une région : 423 → 613 sur 3 136. Les pays cités sont reconnus (`PlaceMatcher::countries`) mais pas encore enregistrés : le filtre par pays de la composition passe par le pays du média. Certains médias locaux n'ont pas de région (Rue89 Strasbourg : « FR » sans ville dans le relevé) : à régler en T13.

- [x] **T12 · Valider les correspondances**
  Page d'administration : couples média · valeur au statut `propose`, triés par nombre d'articles, avec le thème suggéré ; boutons valider, changer de thème, ignorer. Validation en lot pour un média.
  *Fait quand* : on valide les 100 premiers couples en moins de 15 minutes.
  *Dépend de* : T10
  *Notes* : `/admin/correspondances`, 50 couples par page, deux titres d'articles en exemple par couple, thème suggéré présélectionné ; une seule validation pour toute la page (laisser, valider, écarter), choisir un thème coche « valider », bouton « valider toutes les suggestions de la page » ; filtre par média et par suggestion ; validation en lot des suggestions d'un média. Les articles concernés sont reclassés aussitôt (50 décisions : 0,6 s, 389 articles reclassés). Vérifié au navigateur en 1280, 800 et 375 px. Le chronométrage des 100 premiers couples par une personne reste à faire.

- [x] **T13 · Thèmes par défaut des médias**
  Page d'administration pour fixer un ou deux thèmes par défaut par média et son statut payant (gratuit, mixte, payant). Les médias sans proposition en tête (61 après l'import : 57 sans proposition et 4 en « Éducation et jeunesse »).
  *Fait quand* : chaque média actif a au moins un thème par défaut.
  *Dépend de* : T04
  *Notes* : `/admin/medias` livrée (thèmes, statut payant, et région d'un média local, utile pour Rue89 Strasbourg et les médias notés « FR » sans ville). Suggestion de thèmes d'après les articles déjà classés, avec un bouton « Reprendre », jamais appliquée sans enregistrement. Chaque modification reclasse les articles du média. Vérifiée au navigateur en 1280, 800 et 375 px. **Reste à faire par l'équipe** : choisir les thèmes des 61 médias sans thème, puis cocher la tâche. Le formulaire envoie environ 730 champs pour 182 médias (limite PHP `max_input_vars` : 1 000 par défaut) : à surveiller quand la liste grandira (T30).
  *Notes* (22 novembre 2026) : 80 médias sans thème en production, proposés d'après une visite de leur site et les thèmes trouvés dans leurs articles, validés par l'équipe : 71 reçoivent un ou deux thèmes, 9 sont écartés (pas des médias d'information, ou arrêtés), par `lacrue:apply-media-themes data/operations/2026-11-22-themes-medias.csv`. Nouveau thème « Éducation et jeunesse ». Thème principal reporté dans `data/medias.csv`.
  *Notes* (24 novembre 2026) : vérifié par le serveur MCP (`search-media`, thème manquant) : aucun média repris ou à suivre sans thème ; les 9 médias sans thème sont tous écartés. Tâche cochée.

## Étape 2 bis · Les médias, côté public

Une page publique liste les médias repris par l'instance **et** ceux qu'on aimerait reprendre sans le pouvoir, faute de flux exploitable. Chaque média a sa fiche, qui dit ce qui marche dans son flux et ce qu'il faudrait améliorer. Au démarrage, ces fiches servent de support à une campagne de contact vers les médias : on leur envoie le lien de leur fiche plutôt qu'une explication technique. Placée avant la composition, parce qu'elle sert dès le lancement ; elle ne dépend que de la collecte et du classement.

- [x] **T29 · Diagnostic du flux d'un média**
  `FeedDiagnostic` (cœur métier, sans base) : à partir de l'état du flux, du journal des lectures (`feed_fetches`) et des articles des 30 derniers jours, une liste de critères, chacun « bon », « à améliorer » ou « bloquant », avec une explication et un conseil concret, rédigés pour un responsable de média qui n'est pas technicien.
  Critères : flux trouvé et déclaré sur le site ; flux lisible (XML valide, pas une page HTML) ; flux vivant (dernière publication, rythme) ; nombre d'articles dans le flux (assez pour ne rien perdre entre deux lectures) ; extrait exploitable (ni vide, ni texte intégral, sans mentions parasites) ; catégories présentes et stables (part des articles catégorisés, part rangée par des correspondances validées, tags libres trop nombreux) ; image ; dates fiables (ordre, dates dans le futur, dates groupées) ; identifiant stable (`guid`) ; liens sans paramètres de suivi ; marqueurs de contenu payant pour un média mixte ; lecture conditionnelle (ETag, Last-Modified) ; lien vers l'infolettre du média.
  Un résumé : « Repris dans les lettres », « Repris, avec des points à améliorer », « Pas encore repris » et la raison principale.
  *Fait quand* : tests unitaires pour chaque critère et chaque niveau ; le diagnostic des 182 flux du relevé tourne en moins de 10 s ; les conseils sont relus par l'équipe.
  *Dépend de* : T07, T10
  *Notes* (21 novembre 2026) : livré, sauf la relecture des conseils par l'équipe (`lang/fr/diagnostic.php`). Chaque lecture complète d'un flux enregistre une observation (`feeds.observation`) ; le diagnostic la lit, sans requête réseau : 182 médias en 0,14 s. `lacrue:diagnose` (tableau) et `lacrue:diagnose --media=slug` (détail) ; `lacrue:fetch --force` pour une lecture complète, `--inactive` pour lire aussi les flux désactivés. Premier bilan : 82 repris, 80 repris avec des points à améliorer, 20 pas encore repris (13 muets, 7 en panne ou vides). Points les plus fréquents : mots-clés trop éparpillés (32), aucune catégorie (21), pas de lecture économe (21). Texte intégral dans le flux (78) et absence d'image (73) : « à savoir », pas « à améliorer », c'est un choix du média. Ajout demandé : marquage des articles payants ou en accès libre (critère « Articles réservés aux abonnés ») et marqueurs d'accès libre dans le dictionnaire (`libre`), pris en compte par le classement. Non vérifié pour l'instant : la déclaration du flux dans l'en-tête des pages du site (demanderait de lire la page d'accueil de chaque média).
  *Notes* (24 novembre 2026) : conseils relus et ajustés par l'équipe au fil des revues de novembre (catégories jugées à l'usage, flux désactivé bloquant, diagnostic par flux, motifs de bruit). Tâche cochée.

- [x] **T30 · Médias à suivre, sans flux exploitable**
  Ajouter à la base les médias du relevé Communivers qui n'ont pas de flux (201 relevés, 182 avec un flux dans `data/medias.csv`) : fichier `data/medias-sans-flux.csv` (ou lignes sans flux dans `medias.csv`), même import `lacrue:import-medias`. Statut de suivi d'un média : repris, à suivre (flux absent, cassé, vide, illisible, muet), écarté (avec raison). Les 5 flux cassés et les flux muets depuis six mois passent « à suivre » automatiquement, avec la raison tirée du diagnostic.
  Page d'administration : statut et raison de chaque média, note libre pour l'équipe (non publiée), date du dernier contact avec le média.
  *Fait quand* : après import, les médias sans flux apparaissent « à suivre » avec la raison « pas de flux RSS » ; un flux qui redevient lisible repasse « repris » sans intervention.
  *Dépend de* : T04, T29
  *Notes* (21 novembre 2026) : les 19 médias sans flux viennent du relevé Communivers publié (`data/medias-sans-flux.csv`) ; le même relevé donne l'adresse d'inscription à l'infolettre de 88 médias (colonne `inscription_infolettre`, ajoutée à `medias.csv`). Statut recalculé après chaque passe de collecte et chaque import (`FollowUp`) ; un média écarté le reste. `/admin/suivi` : raison et conseil du diagnostic, note de l'équipe (jamais publiée), date du dernier contact, écart avec raison (publiée). Bilan : 162 repris, 39 à suivre (19 sans flux, 13 muets, 7 en panne ou vides).

- [x] **T31 · Page « Les médias » et fiche publique de chaque média**
  Premier gabarit public de l'instance (repris ensuite par l'inscription et le centre de préférences) : identité La Crue (`docs/references.md`), accessible, sans traceur ni cookie.
  `/medias` : les médias repris, par thème et par région ; puis les médias « à suivre », avec la raison en une ligne et un lien vers leur fiche. Compteurs en tête (« 171 médias repris, 30 à suivre »).
  `/medias/{slug}` : nom, site, pays et région, infolettre (lien « S'abonner à son infolettre »), thèmes, rythme de publication observé ; le statut (« Repris dans les lettres », « Pas encore repris ») ; le diagnostic de T29, critère par critère, avec les conseils ; un encadré « Vous faites partie de ce média ? » qui explique la démarche et donne une adresse de contact. Rien sur les clics ni sur les lecteurs.
  Administration : export CSV pour la campagne de contact (média, site, statut, raison principale, adresse de la fiche, points à améliorer).
  *Notes* (23 novembre 2026) : `/medias` devient une seule liste alphabétique (un média n'apparaissait plus à deux endroits), avec des étiquettes (trois thèmes puis « +n », format quand il n'est pas seulement écrit, local et région, pays hors France, payant, « pas encore repris ») et, en tête, une recherche par nom et des filtres (thèmes, formats, portée et région, infolettre, flux RSS, Mastodon, sans abonnement, médias pas encore repris), et pour chaque média ses liens : site, infolettre, flux RSS principal, flux du podcast s'il est distinct, Mastodon. « À suivre » ne s'affiche plus côté public : « Pas encore repris ».
  *Fait quand* : la fiche d'un média sans flux, d'un flux cassé, d'un flux muet et d'un flux sain se lisent sans connaissance technique (relecture par une personne extérieure au projet) ; pages vérifiées au navigateur sur ordinateur et sur mobile ; l'export s'ouvre dans un tableur.
  *Dépend de* : T29, T30
  *Notes* (21 novembre 2026) : livré, sauf la relecture par une personne extérieure. Pages publiques sans session, cookie, police distante ni script tiers (test sur chaque page) ; polices de repli (Arial Narrow, Georgia) en attendant d'auto-héberger Archivo, Newsreader et IBM Plex Mono. Médias écartés : absents de la liste, fiche accessible avec la raison. Note de l'équipe et date de contact jamais publiées. Export `/admin/suivi/export.csv` : « ; », BOM UTF-8, formules neutralisées. Vérifié au navigateur en 1100, 800 et 375 px.
  *Notes* (24 novembre 2026) : relecture faite, confirmée par l'équipe. Tâche cochée.

- [x] **T32 · Page « La règle » : comment les articles sont choisis**
  Page publique `/la-regle`, liée depuis chaque lettre (« la règle », « Comment nous choisissons les articles ») et depuis `/medias`. Elle explique, en langage courant, toute la chaîne : d'où viennent les médias (relevé, critères d'entrée), comment les flux sont lus, comment un article est rangé (thème du média, catégories validées à la main, mots du titre et de l'adresse, lieux ; aucune IA), comment une lettre est composée (filtres du lecteur, rubriques, un article par média et par rubrique, rotation des médias absents, tirage au sort reproductible, fraîcheur des articles), ce qui n'est jamais fait (pas de pixel, pas de profil, pas de sélection selon le comportement), ce qui est mesuré (clics par média et par jour). Les chiffres viennent de la configuration et de la base (nombre de médias, de thèmes, fenêtres de fraîcheur, taille du dictionnaire), pas recopiés à la main ; lien vers le code source et vers `data/dictionnaire.json` quand le dépôt sera public.
  *Fait quand* : chaque paramètre de la sélection affiché sur la page vient du code ou de la configuration (un test le vérifie) ; relue par une personne extérieure au projet ; vérifiée au navigateur sur ordinateur et sur mobile.
  *Notes* (21 novembre 2026) : page livrée, `/la-regle`, liée depuis le menu, `/medias` et chaque lettre. Chiffres lus par `RuleFacts` (médias repris et à suivre, thèmes, racines de mots, correspondances validées, noms de lieux, régions, longueur d'extrait, intervalles de lecture, seuils, fenêtres de fraîcheur, demi-vie, volumes, délai d'effacement) ; un test vérifie qu'un changement de configuration change la page. Vérifiée au navigateur à 1280 et 375 px (pas de défilement horizontal, zones de clic de 44 px). **Reste** : relecture par une personne extérieure au projet, puis cocher ; lien vers le code source et `data/dictionnaire.json` quand le dépôt sera public.
  *Dépend de* : T15, T31 (gabarit public), et la règle de fraîcheur si elle est adoptée
  *Notes* (24 novembre 2026) : relecture faite, confirmée par l'équipe. Tâche cochée. Les liens vers le code source et `data/dictionnaire.json` restent à ajouter au passage du dépôt en public.

- [x] **T33 · Fiche média en deux parties, avec un score de qualité du flux**
  Revoir la fiche publique `/medias/{slug}` (T31) :
  1. **Présentation du média**, en haut : nom, description, site, pays et région, thèmes, lien vers l'infolettre, lien vers le flux RSS, lien vers le compte Mastodon, nombre d'articles reçus ces 30 derniers jours.
  2. **Diagnostic du flux**, en dessous : un **score de qualité pour la reprise** (sur 100, avec sa grille publique : poids de chaque critère du diagnostic T29, un critère bloquant plafonne le score), puis l'analyse critère par critère.
  Données à ajouter : description du média (champ saisi dans l'administration, `/admin/medias`, limitée à 300 caractères, affichée aussi dans « Découvrir un média » de la lettre) ; compte Mastodon (colonne du relevé Communivers, à reprendre dans `data/medias.csv` et `data/medias-sans-flux.csv`, modifiable dans l'administration). Le score apparaît aussi dans `/admin/suivi` et dans l'export de campagne.
  *Fait quand* : le score se calcule sans base de données, tests à l'appui (un flux sain proche de 100, un flux bloqué sous 40, chaque critère pèse ce que dit la grille) ; la grille est publiée sur la fiche ou sur « La règle » ; les deux parties se lisent séparément sur ordinateur et sur mobile (vérifié au navigateur).
  *Dépend de* : T29, T31
  *Notes* (21 novembre 2026) : `QualityScore` (grille : flux lisible 20, rubriques et catégories 18, publications récentes 15, résumé 15, nombre d'articles 10, dates 8, identifiant 8, lectures économes 3, liens 2, articles payants 1 ; à améliorer : 40 % des points ; un critère bloquant plafonne à 39 ; image et infolettre non notées). Grille publiée sur chaque fiche (« Comment ce score est calculé »). Premier bilan : médiane 91, 151 très bons, 11 bons, 39 insuffisants (les médias à suivre). Description, infolettre et Mastodon se saisissent dans `/admin/suivi` (un formulaire par média) plutôt que dans `/admin/medias`, dont le formulaire unique dépasserait la limite de champs de PHP. 39 comptes Mastodon repris du relevé Communivers (colonne `mastodon`). La description remplace le texte générique de « Découvrir un média » dans la lettre. Aucune description n'est encore saisie : elles restent à écrire, ou à demander aux médias pendant la campagne.

- [x] **T34 · Page « Mentions légales et vie privée »**
  Page publique `/confidentialite`, liée depuis le pied de chaque page et de chaque lettre, et depuis le formulaire d'inscription (« Données personnelles »). Rendue depuis `docs/vie-privee.md` (source unique, Markdown converti par `league/commonmark`, déjà présent avec Laravel) : responsable, principes, registre des traitements (finalité, données, base légale, durées, destinataires, sous-traitants, transferts, sécurité), cookies, droits, historique daté des modifications liées à la vie privée. Les durées et réglages affichés viennent de la configuration quand c'est possible (délai d'effacement, limites par IP).
  *Fait quand* : chaque « À compléter » et « À confirmer » de `docs/vie-privee.md` est levé (informations légales de Badsender, durées et lieux de traitement chez Clever Cloud et Sweego, durée de conservation des adresses désinscrites) ; un test vérifie que les durées affichées sont celles de la configuration ; relue par la personne chargée de la conformité ; vérifiée au navigateur sur ordinateur et sur mobile. La règle de mise à jour à chaque modification est dans `CLAUDE.md`.
  *Notes* (21 novembre 2026) : page livrée, `/confidentialite`, rendue depuis `docs/vie-privee.md` (Markdown, HTML brut écarté, liens dangereux refusés) ; marqueurs `{signup.pending_days}`, `{signup.per_minute}`, `{signup.per_day}` remplacés par la configuration (test) ; note interne de la source en commentaire HTML, absente de la page. Liée depuis le pied de chaque page, le formulaire d'inscription (« Données personnelles ») et le pied des lettres (HTML et texte). Vérifiée au navigateur à 375 px (tableaux sans débordement). **Reste** : lever les « À compléter » et « À confirmer » (informations légales de Badsender, Clever Cloud et Sweego, durées), relecture conformité, puis cocher.
  *Dépend de* : T31 (gabarit public) ; à faire avant le passage du dépôt en public et avant les premiers testeurs (T26).
  *Notes* (22 novembre 2026) : mentions légales et registre complétés (éditeur, directeur de la publication, hébergeur, contact sans délégué, sous-traitants, transfert vers la Suisse, durées des sauvegardes, journaux, compteurs et liens). Plus aucun point à compléter ou à confirmer (le chiffrement des sauvegardes n'est plus affirmé ni demandé), test à l'appui. **Reste** : relecture par la personne chargée de la conformité, puis cocher.
  *Notes* (24 novembre 2026) : relecture faite, confirmée par l'équipe. Tâche cochée.

## Étape 3 · Composition

- [x] **T14 · Règle de diversité**
  `DiversityPicker` : par rubrique, médias prioritaires d'abord, puis un article par média, médias les moins exposés récemment en premier, tirage au sort avec une graine `date d'édition + thème + média`. Mise à jour de `media_exposure`.
  *Fait quand* : tests unitaires ; même entrée et même graine = même sortie ; un média qui publie 50 articles n'en a jamais plus d'un par rubrique (hors priorité).
  *Dépend de* : T10
  *Notes* : `DiversityPicker` (pur) et `MediaExposures` (lecture des seules éditions antérieures, enregistrement une fois par média, rubrique et jour). Graine : SHA-256 de « date | rubrique | média », jamais le lecteur ; à égalité d'exposition, l'ordre des médias est tiré au sort, pas pris par identifiant. Mise à jour des expositions : appelée par la composition (T15). Essai sur les articles des dernières 24 heures : 389 à 510 candidats par thème, 6 médias différents retenus en 1 ms environ.

- [x] **T15 · Composer une édition**
  `EditionComposer` : période, filtres (thèmes, pays, régions, formats, enquêtes, payants, médias exclus), rubriques (thèmes puis régions), un article dans une seule rubrique, répartition du volume, article de tête avec image, « Découvrir un média », mot de La Crue, édition vide si rien.
  *Fait quand* : tests sur un jeu d'articles fixe et trois profils types (quotidien deux thèmes ; biquotidien une région ; hebdo tous thèmes sans payants).
  *Dépend de* : T14
  *Notes* : `EditionComposer` (pur) et `EditionBuilder` (lecture de la base, n'enregistre rien : l'enregistrement de l'édition et des expositions revient à T22). Graine des tirages : date et heure de l'édition, heure de Paris. Choix faits : les médias au territoire « International » ou « UE » passent quel que soit le pays choisi ; « tous les thèmes » range les rubriques du plus fourni au moins fourni ; un article local qui a sa place dans un thème choisi va dans ce thème, la rubrique locale reçoit le reste (ordre « thèmes puis régions » du plan) ; le média à découvrir n'est pas déjà dans l'édition. Essai sur les vrais articles : 20, 10 et 30 articles pour les trois profils, de 11, 9 et 25 médias. Une édition prend 0,4 à 0,5 s, surtout pour charger les articles de la période : à mettre en cache par période pour les envois en nombre (T22).

- [x] **T16 · Gabarit email**
  Gabarit Blade en tableaux, 600 px, une colonne, CSS en ligne, version texte. Structure des wireframes, identité La Crue (`docs/references.md`). Objet « Le niveau monte : {n} articles de {m} médias », preheader avec les rubriques.
  *Fait quand* : le rendu passe dans Mailpit et dans les principaux clients (test manuel Gmail, Outlook, Apple Mail) ; textes alternatifs sur les logos ; contraste suffisant ; corps de texte à 16 px.
  *Dépend de* : T15
  *Notes* (21 novembre 2026) : livré et vérifié dans Mailpit (navigateur, 760 et 375 px), sauf le test manuel dans Gmail, Outlook et Apple Mail, à faire avec le premier envoi réel. Structure des wireframes, règles de design email Badsender : 600 px, une colonne, tout en texte (marque comprise : pas de logo image, donc pas de texte alternatif à prévoir), une seule image (celle de l'article de tête, alt vide car le titre suit), boutons texte sur fond plein, polices web-safe (Arial, Georgia), ni noir ni blanc purs, corps 16 px, un point de rupture à 620 px, version texte. Lettre de bienvenue : bloc de confirmation en tête (ADR 007). Liens d'articles avec UTM, sans identifiant d'abonné (`UtmLinkBuilder`, remplacé en T25). Poids : 47 Ko de HTML pour 20 articles (Gmail coupe au-delà de 102 Ko). Limites connues : la hauteur de l'image de tête n'est bornée que là où `object-fit` est pris en charge (une couverture verticale reste haute dans Gmail) ; version en ligne et lien « ne plus recevoir ce thème » à brancher quand leurs pages existeront (T21, T22).

- [x] **T17 · Prévisualisation**
  `lacrue:preview {email|profil.json}` : compose sans envoyer, écrit le HTML et le texte dans `storage/previews`, affiche le nombre d'articles par rubrique et par média.
  Fait : options `--profil=` (nom ou numéro), `--date=` (heure de Paris), `--dossier=` ; aucune écriture en base (ni édition, ni rotation, ni articles parus) ; le nom du fichier d'un abonné ne contient pas son adresse. Exemple : `php artisan lacrue:preview data/profils-exemple.json`.
  *Fait quand* : l'équipe peut juger une lettre à partir des vrais flux sans avoir d'abonnés.
  *Dépend de* : T16

## Étape 4 · Inscription et préférences

- [x] **T18 · Formulaire d'inscription**
  Selon le wireframe : email, rythme et heures, thèmes, régions, médias payants, médias à écarter, consentement au comptage des clics. Accessible (étiquettes, clavier, contrastes).
  *Fait quand* : une inscription crée l'abonné « en attente » (ADR 007) et ses préférences ; les erreurs s'affichent à côté des champs ; la page qui suit l'inscription dit qu'une première lettre arrive, et qu'il faudra y confirmer l'inscription.
  Ajouter le statut `pending` et la colonne `confirmed_at` (migration).
  Fait : formulaire en page d'accueil, sans session ni cookie (ADR 009) ; liste des médias filtrée selon les thèmes et régions cochés (thèmes publiés depuis 30 jours), « déjà abonné » et « pas pour moi » écartent le média ; adresse déjà inscrite : rien ne change et même réponse ; heures toutes les 30 minutes de 6 h à 22 h (`config/lacrue.php`). La lettre de bienvenue arrive avec T20.
  *Dépend de* : T03

- [x] **T19 · Protection contre les robots**
  Champ piège, délai minimum de remplissage, limite par IP, liste locale de domaines jetables, vérification MX.
  *Fait quand* : tests pour chaque protection ; aucune donnée conservée pour une inscription refusée.
  Fait : champ piège et délai minimum par un jeton signé (heure d'affichage + HMAC, sans session) ; robot détecté : fausse acceptation, rien gardé ni journalisé ; formulaire ouvert plus de 24 h : renvoi demandé ; limite par IP dans le cache (10 par minute, 50 par jour) avec une page 429 en français ; domaines jetables dans `data/domaines-jetables.txt` (sous-domaines compris) ; vérification MX (ou A/AAAA, MX nul refusé), désactivable par `LACRUE_SIGNUP_CHECK_MX`. Réglages dans `config/lacrue.php`.
  *Dépend de* : T18

- [x] **T20 · Bienvenue qui confirme**
  Juste après l'inscription, une première lettre composée selon les choix part, avec une introduction de bienvenue et, en tête, un bloc de confirmation (ADR 007) : bouton principal « Confirmer mon inscription », lien secondaire « Je n'ai rien demandé : me désinscrire ». Le bouton mène à une page signée, propre à l'abonné, où un second bouton confirme (POST) : jamais de confirmation à l'ouverture de l'email ni à la simple visite du lien. Une adresse déjà en attente ne reçoit pas de seconde lettre de bienvenue avant 24 heures. `lacrue:purge-pending` (planifiée chaque jour) supprime les inscriptions non confirmées depuis 7 jours (réglable dans `config/lacrue.php`). La désinscription depuis le bloc suit la même règle (page, puis bouton) et supprime aussitôt l'abonné. Compteurs globaux par jour, sans rien d'individuel : inscriptions, confirmées, expirées, désinscriptions depuis la lettre de bienvenue ; affichés dans l'administration, avec la part de désinscriptions et d'expirations par rapport aux inscriptions (signal d'un formulaire utilisé contre des tiers).
  *Fait quand* : l'email arrive dans Mailpit en moins d'une minute ; la visite du lien seule ne confirme pas, le bouton de la page confirme ; un abonné non confirmé ne reçoit aucun envoi planifié ; après 7 jours sans confirmation, plus aucune donnée ne reste ; une seconde inscription de la même adresse dans les 24 heures ne renvoie rien ; une désinscription depuis la lettre de bienvenue supprime l'abonné et incrémente le seul compteur du jour.
  Fait : lettre envoyée par la file (`SendWelcomeLetter`), objet « Votre première lettre La Crue : confirmez votre inscription », en-tête `x-swg-dis-t-o: yes` ; elle part même sans article (message dédié) et ne laisse aucune trace dans la rotation ni les articles parus (réservées aux éditions planifiées, T22). Liens signés valables jusqu'à l'effacement (`WelcomeLinks`), pages sans session ni cookie (ADR 009), lien modifié ou expiré : page claire (403), inscription déjà effacée : 410. Adresse en attente depuis plus de 24 h : nouveaux choix et nouvelle lettre. `Subscriber::receivingEditions()` exclut les abonnés en attente et en pause (pour T22). Compteurs dans `signup_stats`, page `/admin/inscriptions`. Vérifié de bout en bout : lettre dans Mailpit en 4 s, visite du lien sans effet, confirmation par le bouton.
  *Dépend de* : T16, T18

- [x] **T21 · Centre de préférences**
  Accès sans mot de passe par `/preferences/{cle}`, y compris pour un abonné en attente (la confirmation est proposée en tête) ; mêmes réglages que l'inscription, plus médias prioritaires, pause (1 semaine, 1 mois, 3 mois), désinscription, suppression des données ; encart « abonnez-vous chez lui » pour un média prioritaire.
  *Fait quand* : chaque réglage modifié change la lettre suivante (vérifié avec la prévisualisation).
  Fait : `/preferences/{clé}` (clé de 64 caractères hexadécimaux), sans session ni cookie (ADR 009), sans cache, sans référent vers les sites des médias, non indexée ; adresse masquée. Réglages de l'inscription plus territoires, formats, enquêtes, volume, médias prioritaires ; encart « abonnez-vous chez lui » pour chaque média prioritaire qui a une infolettre ; prochain envoi affiché (`NextSend`, réutilisable par T22 et T23). Abonné en attente : confirmation en tête (bouton). Pause 1 semaine, 1 mois, 3 mois, puis reprise. Désinscription : statut désinscrit, réglages effacés, clé changée (le lien ne marche plus) ; une inscription jamais confirmée est effacée. Suppression des données : tout est effacé. Formulaire commun avec l'inscription (`SubscriptionForm`). Vérifié avec `lacrue:preview` : un changement de thèmes change la lettre suivante.
  *Dépend de* : T18

## Étape 5 · Envoi

- [x] **T22 · Envois planifiés**
  `lacrue:send-due` chaque minute : abonnés dont une heure d'envoi tombe dans la minute écoulée, composition, job d'envoi dans la file. Limite de débit configurable. Pas de double envoi si la commande est relancée.
  Enregistre l'édition (période = fenêtre de fraîcheur, ADR 008), ses éléments, les médias exposés (`MediaExposures::record`) et les articles parus (`ArticleExposures::record`). Les articles de la fenêtre sont chargés une fois par fenêtre, pas pour chaque abonné.
  *Fait quand* : un abonné biquotidien reçoit exactement deux lettres par jour, aux bonnes heures ; un abonné en pause n'en reçoit aucune ; un abonné en attente de confirmation n'en reçoit aucune (ADR 007).
  Fait : `lacrue:send-due` chaque minute (sans chevauchement, un seul serveur) ; rattrapage des heures passées depuis moins de 15 minutes (`lacrue.send.catch_up_minutes`), clé unique (abonné, heure) contre les doubles envois ; composition dans la commande, articles et expositions de chaque fenêtre lus une fois par passe (`EditionBuilder` les garde en mémoire) ; `EditionRecorder` enregistre en une transaction l'édition, ses articles, les médias exposés et les articles parus ; envoi par `SendEdition` dans la file, débit limité (`lacrue.send.per_minute`, 300 par défaut), statut « sent » ou « failed » ; édition vide enregistrée « empty », rien n'est envoyé. Vérifié de bout en bout avec le planificateur et le worker : lettre dans Mailpit à l'heure exacte, aucun double envoi aux passes suivantes. Lien de désinscription provisoire vers le centre de préférences, en un clic avec T23.
  *Dépend de* : T15, T20, T21

- [x] **T23 · Désinscription et en-têtes**
  `List-Unsubscribe` (URL signée et mailto), `List-Unsubscribe-Post: List-Unsubscribe=One-Click`, `Expires` calé sur l'envoi suivant, lien visible en pied.
  *Fait quand* : la désinscription en un clic fonctionne par POST sans confirmation ; les en-têtes sont présents dans Mailpit, ainsi que les en-têtes Sweego configurés (`x-swg-dis-t-o`, étiquettes).
  Fait : lien signé sans expiration mais lié à la clé de l'abonné (`UnsubscribeLinks`), POST en un clic sans confirmation (messageries), page à bouton pour le lien visible, second clic ou lien d'avant une réinscription : 410 ; signature vérifiée avant la recherche de l'abonné ; pas de limite par IP sur ce POST. En-têtes : `List-Unsubscribe` (adresse signée et `mailto:` personnel `lacrue-unsub+<numéro>.<empreinte>@`, boîte relevée chaque heure et traitée automatiquement, ADR 011), `List-Unsubscribe-Post`, `Expires` (envoi suivant, ou date d'effacement pour la lettre de bienvenue), `x-swg-dis-t-o`, `x-campaign-type`, `x-campaign-tags` (« edition », « bienvenue »). Lettre de bienvenue : désinscription en un clic par « Je n'ai rien demandé ». Vérifié dans Mailpit avec le planificateur et le worker, puis POST en un clic simulé : 200, abonné désinscrit, second POST 410.
  *Dépend de* : T22

- [x] **T24 · Mot de La Crue**
  Saisie d'un message dans l'administration ; il s'affiche une seule fois dans le prochain envoi de chaque abonné confirmé, quel que soit son rythme (jamais dans la lettre de bienvenue d'un abonné en attente) ; un seul message actif à la fois.
  *Fait quand* : test sur deux abonnés de rythmes différents.
  Fait : page `/admin/mot` (écrire, publier, retirer, nombre d'abonnés qui l'ont reçu, mots précédents), 600 caractères au plus, texte simple (retours à la ligne gardés). Publier un mot retire le précédent ; un nouveau mot part aussi à ceux qui avaient reçu l'ancien. `ProjectMessages` choisit le mot pas encore reçu ; `EditionRecorder` enregistre la livraison dans la même transaction que l'édition, sauf si l'édition est vide (le mot attend la lettre suivante). Jamais dans la lettre de bienvenue. Vérifié dans Mailpit avec le planificateur et le worker.
  *Dépend de* : T22

## Étape 6 · Mesure

- [x] **T25 · Redirection et comptage**
  `/r/{code}` : code partagé par article et par jour, sans identifiant d'abonné ; incrémente `click_counts` (média, jour, et clics « s'abonner à son infolettre » à part) ; redirige en 302 avec les paramètres UTM. Filtre simple des robots de sécurité.
  *Fait quand* : test qui vérifie qu'aucune donnée liée à l'abonné n'est écrite ; page d'administration avec les clics par média sur 7 et 30 jours.
  Fait : `RedirectLinkBuilder` (code de 12 caractères par article ou infolettre de média et par jour, partagé par tous les abonnés), seulement pour les abonnés qui ont accepté le comptage ; les autres gardent des liens directs avec UTM. `/r/{code}` compte le clic le jour du clic (`ClickCounter`, articles et infolettres à part), puis redirige en 302 ; ni cookie, ni IP, ni identifiant ; robots de sécurité, outils en ligne de commande, préchargements et requêtes HEAD redirigés sans être comptés. Page `/admin/clics` (7 et 30 jours). Vérifié de bout en bout : lettre dans Mailpit avec des liens comptés, clic au navigateur compté et redirigé vers l'article, appel `curl` redirigé sans être compté.
  *Dépend de* : T16

## Étape 7 · Test réel

- [x] **T26 · Déploiement**
  Clever Cloud (ADR 005, `docs/deploiement-clever-cloud.md`) : application PHP, add-on PostgreSQL avec sauvegardes quotidiennes, cron et worker, domaine lacrue.media en HTTPS, sous-domaine d'envoi dédié vérifié dans Sweego avec SPF, DKIM et DMARC alignés, envoi par le relais SMTP Sweego (ADR 006).
  *Fait quand* (en plus) : le suivi Sweego est désactivé et un message réel n'a ni lien réécrit ni pixel.
  *Fait quand* : un envoi de test obtient une authentification complète (vérifiée sur un outil d'en-têtes) et arrive en boîte de réception chez Gmail, Outlook et Orange.
  *Notes* (24 novembre 2026) : **Gmail validé** sur une édition réelle de production et sur les lettres de test : boîte de réception, SPF, DKIM et DMARC « pass ». From `bonjour@lacrue.media`, Return-Path sur un sous-domaine d'envoi Sweego (SPF aligné en relaxed), DKIM `d=lacrue.media` (2048 bits, aligné), DMARC `p=reject`, TLS sur les deux sauts. `List-Unsubscribe` (https et mailto) et `List-Unsubscribe-Post` signés par DKIM ; aucun pixel, aucun lien réécrit (liens comptés sur `lacrue.media/r/`) ; HTML sous le seuil de coupure de Gmail (102 Ko) ; vraie version texte.
  *Notes* (25 novembre 2026) : **Outlook (hotmail.com) validé** : une lettre de test « [Test] », sans historique, est d'abord allée en indésirable malgré une authentification complète (verdict de réputation d'un domaine neuf, pas un défaut technique) ; la lettre de bienvenue d'une vraie inscription par le site arrive en boîte de réception. Reste : Orange, par un testeur.
  *Notes* (25 novembre 2026, suite) : `postmaster@` et `abuse@` en place. DMARC publié avec `p=reject`, un `rua` et DKIM aligné en strict (SPF aligné en relaxé, en secours si DKIM casse). Google Postmaster Tools : domaine vérifié. `bonjour@` et `contact@` reçoivent bien les messages. Reste : Orange, par un testeur.
  *Dépend de* : T23
  *Note* (19 décembre 2026) : considérée comme faite par l'équipe ; l'essai chez Orange n'a pas été consigné.

- [x] **T27 · Testeurs**
  Une dizaine de personnes, profils variés (rythmes, thèmes, régions). Un court formulaire de retour, lié en pied d'email pendant le test.
  *Fait quand* : deux semaines d'envois sans incident technique.
  *Notes* (22 novembre 2026) : formulaire de retour livré, `/retour` : anonyme (ni email, ni IP, ni lien avec un abonné), trois questions facultatives (pertinence, articles mal rangés, remarques), mêmes parades contre les robots que l'inscription, retours effacés après 180 jours, lus dans `/admin/retours`. Lien « Votre avis sur la lettre » en pied de lettre avec `LACRUE_FEEDBACK_LINK=true` (puis `clever restart --without-cache`), à couper après le test. La lettre de bienvenue ne répète plus la lettre suivante (ADR 012). **Reste** : recruter les testeurs, activer le lien. Retours d'usage (23 novembre 2026) : choix par média retirés de l'inscription, lien « Plus ou moins de ce média » dans chaque lettre, une part de chaque rubrique toujours tirée au sort, médias locaux réservés par défaut aux lecteurs de leur région (case « Aussi les médias locaux d'autres régions »), 31 médias locaux reçoivent leur région.
  *Notes* (24 novembre 2026) : préparation écrite dans `docs/test-poc.md` : message de recrutement, grille de dix profils (rythmes, heures, thèmes, régions, messageries), lancement et fin du test, suivi quotidien, définition d'un incident technique, sources du bilan. Reprise du compte des deux semaines au lendemain de la correction d'un incident : validée. Reste à voir : une mention de la liste de recrutement dans le registre vie privée.
  *Dépend de* : T26
  *Notes* (25 novembre 2026) : lien « Votre avis sur la lettre » activé en production dès maintenant, avant l'arrivée des testeurs (`LACRUE_FEEDBACK_LINK=true`, redémarrage sans cache ; vérifié : configuration à `true`, lien présent dans un aperçu de lettre, `/retour` répond). Les retours reçus avant le premier testeur viennent de l'équipe : les effacer dans `/admin/retours` avant le début du test pour ne pas fausser le bilan. À couper après les deux semaines (`docs/test-poc.md`).
  *Note* (19 décembre 2026) : considérée comme faite par l'équipe.

- [x] **T28 · Bilan**
  Synthèse : qualité de la sélection, articles mal rangés, médias trop ou pas assez présents, flux à problème, ajustements du dictionnaire et de la règle de diversité.
  *Fait quand* : le bilan est écrit dans `docs/bilan-poc.md` et la liste des tâches de la v1 est mise à jour.
  *Dépend de* : T27
  *Note* (19 décembre 2026) : considérée comme faite par l'équipe ; `docs/bilan-poc.md` n'a pas été écrit, les ajustements ont suivi la revue des médias (`docs/revue-medias-ameliorations.md`).

## Étape 8 · v1

Découpage du 24 novembre 2026, d'après `docs/roadmap.md` (« Après le POC ») et les points reportés pendant le POC. L'ordre est une proposition : le bilan (T28) peut le changer. Une tâche peut commencer avant la fin du POC si elle ne change ni la sélection ni ce que reçoivent les testeurs pendant les deux semaines. Les décisions marquées « À trancher » se prennent avant de coder, et donnent un ADR quand elles changent l'architecture.

- [x] **T35 · Rebonds et plaintes**
  Route dédiée aux webhooks Sweego (ADR 006), signature vérifiée avant toute lecture. Rebond définitif (adresse inexistante, domaine sans réception) : l'abonné est effacé comme par une désinscription. Rebond temporaire : rien, sauf au-delà de N échecs sur une période (règle « jamais sur une occurrence isolée »). Plainte (« c'est du spam ») : désinscription immédiate. On garde seulement des compteurs par jour et par type, sans adresse.
  *Décidé* (24 novembre 2026) : événements Sweego `hard_bounce`, `soft_bounce` (avec `response_code` et le détail SMTP), `complaint`, signés en HMAC-SHA256 (`webhook-id`, `webhook-timestamp`, `webhook-signature`, secret en base64) ; rebonds temporaires sur 5 jours différents en 30 jours : effacement ; les codes 4.7.x (problème côté expéditeur) ne comptent jamais.
  *Fait quand* : tests pour une signature invalide (refusée, rien de lu), un rebond définitif, un rebond temporaire isolé, des rebonds temporaires répétés, une plainte ; aucune adresse dans les journaux ; registre vie privée à jour (nouveau destinataire de données : rien ; nouvelle donnée reçue : l'événement Sweego, gardé combien de temps).
  *Notes* (24 novembre 2026) : `POST /webhooks/sweego` (`SweegoWebhookController`, sans session ni jeton) : corps de 64 Ko au plus, signature vérifiée avant toute lecture (`WebhookSignature`, horodatage à 5 minutes près), chaque `webhook-id` traité une fois (cache, 24 h), route absente sans `SWEEGO_WEBHOOK_SECRET`. `BounceRule` (pur) : 5.1.x, 5.2.1, 5.4.x et 550/551/553 sans code étendu effacent ; 5.2.2 et 4.x.x comptent comme passagers ; x.7.x, 5.3.x, 5.5.x, 5.6.x, autres 5xx et mots de blocage (spam, policy, reputation…) : refus dû à l'expéditeur, l'abonné reste. `DeliveryEvents` efface par `Preferences::erase`, note les jours de refus passager (`subscriber_soft_bounces`, purgés par `lacrue:purge-soft-bounces` à 4 h 40) et compte par jour (`delivery_stats`, tableau « Rebonds et plaintes » dans `/admin/inscriptions`). **Reste** : créer le webhook dans Sweego (adresse, événements Soft Bounce, Hard Bounce, Spam-complaints) et saisir son secret dans `SWEEGO_WEBHOOK_SECRET` (`docs/deploiement-clever-cloud.md`).
  *Dépend de* : T23

- [x] **T36 · Reconfirmation tous les 60 jours**
  Tous les 60 jours après la dernière confirmation, un bandeau en tête de lettre (`docs/concept.md`) demande « Vous lisez toujours ? » avec un bouton (page à bouton, POST, même mécanisme que la confirmation, ADR 007). Sans réponse après N lettres ou N jours, l'abonné est mis en pause, avec un dernier message qui le dit et explique comment reprendre. La colonne `last_reconfirmed_at` (prévue dans `docs/architecture.md`) est créée. Ce n'est pas une préférence déduite du comportement : seul un clic déclaré compte, l'ouverture n'est jamais mesurée.
  *Décidé* (24 novembre 2026) : bandeau à partir de 60 jours après la dernière confirmation ; sans clic 30 jours plus tard, pause et dernier message pour reprendre ; adresse effacée 6 mois après le début de la pause si rien ne bouge.
  *Fait quand* : tests du calendrier (avant, pendant, après le délai), du bouton, de la pause ; « La règle » et le registre vie privée à jour ; vérifié au navigateur.
  *Notes* (25 novembre 2026) : validé par l'équipe : une action enregistrée par un bouton du centre de préférences vaut aussi réponse (ADR 018). Reste : vérification au navigateur, puis cocher.
  *Notes* (25 novembre 2026) : vérifié au navigateur en local (Mailpit), ordinateur et 375 px : bandeau en tête de lettre, page « Oui, je lis toujours » puis « C'est noté » ; 31 jours sans réponse simulés : pause, message « Vos lettres La Crue sont en pause », bandeau dans le centre de préférences (marge corrigée), reprise par le lien du message (reconfirmé, plus en pause). Tâche cochée.
  *Dépend de* : T20, T22
  *Note* (25 novembre 2026) : fait (ADR 018). Calendrier pur `ReconfirmationCalendar` (jours de Paris) ; le délai de 30 jours part de la première lettre qui a vraiment porté le bandeau (`reconfirmation_asked_at`) ; pause faute de réponse distincte (`reconfirmation_paused_at`) ; pendant une pause volontaire le calendrier ne court pas ; toute action enregistrée par un bouton du centre de préférences vaut réponse. Page `/je-lis-toujours/{abonné}` (lien signé, POST), commande `lacrue:reconfirmations` chaque jour à 5 h, dernier message par la file, compteurs dans `/admin/inscriptions`. Tests du calendrier, du bouton, de la pause, de l'effacement, de l'idempotence et du rattrapage ; « La règle » et le registre vie privée à jour. Reste : vérifier au navigateur (bandeau dans Mailpit, page à bouton, dernier message, centre de préférences en pause), puis cocher.

- [ ] **T37 · Domaines des liens sur les listes de réputation**
  Avant de composer une lettre, les domaines vers lesquels elle renvoie (sites des médias, images, infolettres) sont vérifiés sur des listes de réputation de domaines par requête DNS (pas de service tiers payant, pas de clé). Un domaine inscrit retire ses articles de la lettre et le signale dans l'administration et sur la fiche du média ; le résultat est gardé en cache quelques heures.
  *À trancher* : quelles listes (Spamhaus DBL refuse les requêtes passées par les résolveurs publics : vérifier ce que permet le résolveur de Clever Cloud, ou prendre une autre liste) ; quoi faire si la requête échoue (envoyer quand même, en le notant).
  *Fait quand* : tests avec un domaine de test inscrit (les listes publient des domaines de test) et un domaine sain ; une requête en échec n'arrête pas l'envoi ; « La règle » dit cette vérification.
  *Dépend de* : T15

- [ ] **T38 · Rapport mensuel aux médias**
  Chaque mois, pour chaque média repris : clics vers ses articles et vers son infolettre (déjà comptés par média et par jour, T25), nombre de lettres où il est paru. Aucune donnée d'abonné, aucun chiffre qui permettrait de reconnaître un lecteur (seuil minimum avant d'afficher un nombre).
  *Décidé* (24 novembre 2026) : chiffres du mois publiés sur la fiche publique du média (`/medias/{slug}`), avec un seuil minimum avant d'afficher un nombre ; aucune adresse de média gardée, l'équipe envoie le lien à la main. Reste à fixer : le seuil.
  *Fait quand* : un rapport de test pour un média, relu par l'équipe ; registre vie privée à jour si une adresse de média est gardée.
  *Notes* (25 novembre 2026) : seuil de 10 et période de 6 mois validés par l'équipe. Reste : relire un rapport de test et le vérifier au navigateur, puis cocher.
  *Notes* (25 novembre 2026) : fiche `/medias/vert#rapport` vérifiée au navigateur, ordinateur et 375 px (pas de défilement horizontal, aucune image extérieure). Reste : relecture du texte du rapport par l'équipe, puis cocher.
  *Dépend de* : T25, T31
  *Notes* (25 novembre 2026) : livré (ADR 020), sauf la relecture. Section « Les lettres et ce média, mois par mois » sur la fiche de chaque média **repris** (ancre `#rapport`) : par mois civil en heure de Paris, clics vers ses articles, clics vers son infolettre, lettres où il est paru ; le mois en cours et les 5 d'avant (`media_report.months` = 6), jamais avant le premier mois compté par l'instance ; mois en cours marqué « (en cours) ». Seuil `media_report.min_count` = 10 : en dessous, « moins de 10 », zéro compris (distinguer « aucun » trahirait un premier clic) ; aucun total publié. Limites expliquées sous le tableau (consentement, robots filtrés au mieux, un clic n'est pas une personne, clic daté du jour du clic, liens valables 365 jours, lettres de bienvenue et « Découvrir un média » non comptées). Lettres comptées à l'envoi dans `media_monthly_stats` (média, mois, nombre), une fois par lettre et par média, dans la transaction qui marque l'édition envoyée (un envoi rejoué ne compte pas deux fois), gardées après l'effacement des éditions ; la migration reprend les éditions envoyées encore gardées. Administration : `/admin/rapports` (dernier mois terminé par défaut, autres mois de la période, lien à envoyer à chaque média). Médias écartés ou à suivre : pas de rapport (compteurs gardés). Aucune adresse de média gardée. « La règle », registre vie privée, `docs/concept.md` et `docs/architecture.md` à jour. **Reste** : un rapport de test pour un média relu par l'équipe, vérifié au navigateur (ordinateur et 375 px) ; confirmer le seuil de 10 et la période de 6 mois.

- [x] **T39 · Images servies par l'instance**
  Logos des médias (administration) et image de l'article de tête servis depuis l'instance, pour que le serveur d'un média ne voie plus l'adresse IP des lecteurs (registre vie privée, ligne « Image de tête »). Copie redimensionnée et allégée de l'image au moment de la composition, sans requête vers le média à l'ouverture de la lettre.
  *Décidé* (24 novembre 2026) : copies allégées gardées en base (PostgreSQL ou SQLite), sans dépendance ni service en plus, effacées avec les éditions. Reste à voir : droits sur les images des médias (une vignette qui renvoie vers l'article).
  *Fait quand* : la lettre ne contient plus aucune adresse d'image hors du domaine de l'instance (test) ; poids de la lettre mesuré ; registre vie privée mis à jour.
  *Dépend de* : T16
  *Notes* (25 novembre 2026) : ADR 019. Copie à l'avance (`lacrue:cache-images`, toutes les 5 minutes : images des articles de la fenêtre de fraîcheur et logos), jamais pendant l'envoi ni à l'ouverture ; table `image_copies` (octets en base64), route `/i/{empreinte}.jpg` sans session ni cookie, purge `lacrue:purge-images` après 90 jours sans usage. Avec GD : 1040 px, JPEG sans métadonnées ; sans GD : JPEG ou PNG de 300 Ko au plus, métadonnées retirées. La tête reste « le premier article avec une image » au sens du flux : sans copie, il reste en tête sans image (la sélection ne dépend pas des copies). Poids : image de partage 1200 px 94 Ko → 52 Ko, photo 2048 px 439 Ko → 95 Ko ; HTML d'une lettre de test 14 Ko. Logos : champ dans « Suivi » et `update-media`, affichés sur la fiche publique ; pas encore dans la lettre (suite possible). À confirmer sur Clever Cloud : GD avec JPEG et WebP (`gd_info()`). Reste à voir : droits sur les images des médias.

- [x] **T40 · Relève adaptative**
  Intervalle de lecture de chaque flux ajusté à son rythme observé (`feeds.observation`) : plus souvent pour un flux qui publie beaucoup ou qui perd des articles entre deux lectures, moins pour un flux lent ; toujours dans des bornes de la configuration.
  *Fait quand* : tests sur des rythmes types ; aucun article perdu sur un flux rapide sur une semaine ; « La règle » donne les bornes (lues dans la configuration).
  *Dépend de* : T07, T29
  *Notes* (25 novembre 2026) : ADR 021. Paliers 15 min, 30 min, 1 h, 2 h, 4 h, 6 h, 12 h entre une borne basse (15 min, jamais sous 5) et une borne haute (12 h, contre 6 h avant), réglables (`fetch.interval`). Palier cible : le plus long pendant lequel, sur 7 jours d'historique, il n'a jamais paru plus de la moitié des articles affichés par le flux ; une rafale publiée d'un coup ne compte pas. Perte (aucun article déjà connu) : droit au palier cible ; plus souvent : un palier par lecture ; moins souvent : un palier après 3 lectures de suite qui le permettent. Erreurs : reprise inchangée (attente doublée jusqu'à 6 h, jamais plus souvent que l'intervalle normal), `Retry-After` respecté jusqu'à 24 h ; `ttl` et `sy:updatePeriod` non lus. Colonnes `feeds.fetch_pace` et `feeds.slower_reads` ; intervalles existants ramenés au palier le plus proche, prochaines lectures gardées. Visible dans `/admin/flux`, `feed-health` et « La règle ». Semaine simulée (flux de 15 articles, une quarantaine par jour et une rafale de 6 chaque matin) : aucun article perdu, 470 lectures (15 et 30 min). **À surveiller** après le déploiement : nombre de lectures par jour et flux passés en `loss` dans `/admin/flux`.

- [x] **T41 · Fuseau horaire par abonné**
  Le lecteur choisit son fuseau (déduit du pays coché par défaut, jamais de son adresse IP) ; heures d'envoi, dates affichées et `Expires` calculés dans ce fuseau ; stockage toujours en UTC.
  *Fait quand* : tests à Paris, Montréal et La Réunion, y compris un changement d'heure ; préférences vérifiées au navigateur.
  *Notes* (25 novembre 2026, suite) : vérifié au navigateur (inscription : 13 choix, préférences : 420 fuseaux, vrais libellés, 375 px sans défilement ; passage à Montréal : « Prochain envoi prévu : … (heure de Montréal) »). Revue de sécurité sans faille ; correctif : l'hebdomadaire n'envoie jamais deux lettres en moins de 6 jours, même après un changement de fuseau vers l'ouest (test). Tâche cochée.
  *Dépend de* : T21, T22
  *Notes* (25 novembre 2026, ADR 022) : colonne `subscriber_preferences.timezone` (fuseau de l'instance pour les abonnés existants : rien ne change pour eux). Champ « Fuseau horaire des heures d'envoi » à l'inscription (12 fuseaux : métropole, Belgique, Suisse, Québec, Tunis, Alger, Casablanca, Guadeloupe, Martinique, Guyane, La Réunion, Mayotte) et dans les préférences (en plus, tous les fuseaux IANA) ; « Selon mes territoires » par défaut : région d'outre-mer cochée, sinon seul pays coché, sinon Paris ; aucun script ne lit le fuseau de l'appareil. Heures d'envoi, dates de la lettre, `Expires`, « Votre lettre : … à 7 h (heure de Montréal) » et prochain envoi des préférences dans ce fuseau ; sélection, rotation des médias, compteurs et calendrier de reconfirmation en heure de l'instance. Jamais plus de lettres par jour local que le rythme n'en prévoit ; le jour d'un changement de fuseau ou d'heure, l'heure du jour déjà passée part à la passe suivante si la journée n'a rien reçu. Tests : Paris, Montréal (8 mars et 1er novembre), La Réunion, Casablanca (ramadan), hebdomadaire, deux fois par jour, rattrapage, changements de fuseau, liste blanche, formulaires. Reste : vérifier les préférences et l'inscription au navigateur (champ, clavier, lecteur d'écran, liste complète des fuseaux sur mobile), puis cocher.

- [x] **T43 · Bandeau « La Crue change vite »**
  Intercalée le 25 novembre 2026, à la demande de l'équipe. Sur toutes les pages publiques (erreurs comprises) et dans tous les emails (lettre, bienvenue, lettre de test, message de pause ; HTML et texte), un bandeau de couleur vive en tête : les fonctions changent vite, des bugs peuvent apparaître, écrivez-nous à l'adresse de contact. Un seul texte (`App\Support\BetaNotice`), désactivable par instance (`LACRUE_BETA_NOTICE=false`). L'administration n'est pas concernée.
  *Fait quand* : bandeau présent partout, absent quand il est désactivé (tests) ; vérifié au navigateur (clavier, 375 px) et dans une lettre de test ; registre vie privée à jour (messages reçus à l'adresse de contact).
  *Notes* (25 novembre 2026) : en production sur l'accueil, « La règle » et la page 404 ; absent de l'administration. Vérifié au navigateur (375 px sans défilement horizontal, lien atteint au clavier juste après « Aller au contenu », zone de clic de 46 px) et dans un aperçu de lettre. Registre : messages de contact gardés le temps de traiter la demande, chez Infomaniak ; tri manuel une fois par an des messages traités depuis plus de 12 mois (choix de l'équipe, RGPD art. 5.1.e et 13.2.a).

- [x] **T44 · Annuaire des médias : référencement**
  Décidée le 25 novembre 2026 : la page `/medias` doit remonter dans les moteurs de recherche et dans les réponses des assistants d'IA (SEO et GEO) sur « annuaire des médias indépendants », « liste de médias alternatifs » et des termes proches. Réécrire la balise `<title>`, la meta description, le titre `h1` et le texte visible ; compléter ce qui aide les moteurs à lire la page (adresse canonique malgré les filtres, données structurées, plan du site) sans changer les règles du produit (aucun script tiers, aucune mesure d'audience).
  *À trancher* : les textes (proposés avant de coder) ; la définition d'un « média indépendant » affichée sur la page ; ce qui entre dans la tâche en plus des textes.
  *Fait quand* : textes validés et en ligne ; balises vérifiées sur la page en production ; « La règle » toujours exacte.
  *Notes* (25 novembre 2026) : textes validés par l'équipe. `<title>` « Annuaire des médias indépendants et alternatifs », meta description et introduction avec le nombre de médias repris (lu en base), `h1` « Annuaire des médias indépendants ». Questions fréquentes en bas de page (`App\Domain\Media\DirectoryQuestions`) : les trois repères du Portail des médias indépendants (Basta!) cités et liés, les médias bénévoles, l'entrée dans la liste, comment proposer un média. Adresse canonique (fixée par `APP_URL`, jamais par l'en-tête Host) sur l'annuaire quels que soient les filtres, et sur l'accueil, « La règle », les mots, la vie privée et chaque fiche ; balises Open Graph sans image. Données structurées JSON-LD : `CollectionPage` avec la liste des médias repris (`NewsMediaOrganization`) et `FAQPage`, mêmes textes qu'à l'écran, balise fermante échappée. `/sitemap.xml` (pages publiques et toutes les fiches) et `robots.txt` servis par l'application (le fichier statique est retiré) : `/admin` et `/mcp` écartés, plan du site annoncé. En production : balises, canonique (y compris avec filtres), JSON-LD (173 médias repris, 4 questions), robots.txt et plan du site (206 adresses) vérifiés. Reste côté équipe : déclarer le plan du site dans Google Search Console et Bing Webmaster Tools.

- [ ] **T45a · Refonte de la lettre sur le design system**
  Design system et cadre des écrits livrés le 26 novembre 2026 (artefact « La Crue » d'Olivier). Lettre courante, première lettre, « Vous lisez toujours ? », message de pause et versions texte. Méthode (validée le 26 novembre) : 1. les textes (`docs/refonte-lettre/textes.md`), validés avant tout design ; 2. nouveau gabarit à côté de l'ancien, utilisé seulement par `lacrue:preview`, sur six cas réels, relu en local ; 3. contrôles (poids sous 102 Ko, sans images, mode sombre, mobile, contrastes) puis lettres de test sur Gmail, Outlook, Apple Mail et Orange ; 4. dossier pour Grégory (HTML des cas, version texte, contraintes) et report de ses retours ; 5. bascule sur feu vert seulement, avec un dernier BAT par un vrai envoi.
  Arbitrages déjà pris : sommaire en une phrase ; polices Space Grotesk et Schibsted Grotesk hébergées sur lacrue.media et chargées dans la lettre là où les messageries les affichent (repli Helvetica Neue, Arial ; fiche vie privée à mettre à jour à la bascule) ; logo en image servie par l'instance ; jauge en maquette seulement. Suivi des arbitrages : `docs/refonte-lettre/arbitrages.md`.
  *Notes* (26 novembre 2026) : étapes 1 à 3 faites (textes validés, maquettes relues, envois réels vers Gmail, Outlook.com et Badsender). Rubriques : piste A (trait), le surlignage n'étant pas rendu par Gmail. **Nouvelle lettre en production le 26 novembre**, avant les retours de Grégory (décision de Jonathan) : ses corrections suivront. Dossier pour Grégory : `docs/refonte-lettre/integration.md`. Restent : retours de Grégory, note de retour pour le design system.
  *Fait quand* : la nouvelle lettre part en production après validation des cinq étapes, l'ancien gabarit est supprimé, tests, « La règle » et `docs/vie-privee.md` à jour, et la note de retour pour le design system est remise.

- [ ] **T45b · Refonte du site sur le design system**
  Jetons et feuille de style commune, puis composants, puis pages publiques une par une (et administration), chaque page validée en local avant la suivante. Rédaction d'après le cadre des écrits.
  Méthode (validée le 26 novembre) : 1. textes (`docs/refonte-site/textes.md`, validés le 26 novembre avec les recommandations) ; 2. socle : `public/css/lacrue.css` (jetons, composants du design system, mise en page) et `resources/views/public/v2/` (gabarit, logo, icônes), montrés sur `/_socle`, page servie seulement en local ; 3. pages une par une, validées en local (clair, sombre, mobile) puis mises en ligne : parcours d'inscription, réglages, désinscription et liens expirés, la règle, les médias, vie privée, retour, erreurs ; 4. administration (couleurs et polices seulement) ; 5. écarts dans `docs/refonte-lettre/arbitrages.md`.
  *Notes* (26 novembre 2026) : étapes 1 à 4 faites ; **site refondu en ligne le 26 novembre** (commit 52fadac). Restent : version à la troisième personne des textes du diagnostic sur les fiches publiques (« votre flux ») ; deux passes de forme sur `docs/vie-privee.md` (cellules longues du registre, écriture inclusive) ; note de retour au design system (écarts dans `docs/refonte-lettre/arbitrages.md`).
  *Dépend de* : T45a.
  *Fait quand* : toutes les pages publiques sur le design system avec les textes validés (fait), les trois points restants traités, et la note de retour remise avec celle de la lettre.

La première phase de test externe (T27) démarre une fois T44, T45a et T45b terminées.

- [ ] **T42 · Dépôt public et installation d'une instance tierce**
  Licence choisie (AGPL envisagée), dépôt rendu public, liens vers le code source et `data/dictionnaire.json` sur « La règle », documentation d'installation (serveur de base avec SQLite et sur Clever Cloud), configuration d'une instance (nom, domaine, médias, couleurs).
  *Fait quand* : une personne extérieure installe une instance de test en suivant la documentation ; revue de sécurité du dépôt avant le passage en public (historique compris).
  *Dépend de* : T28
  *Notes* (28 novembre 2026) : préparation du passage en public faite : licence AGPL-3.0-or-later (`LICENSE`), textes OFL des polices, logo réservé à l'instance (`public/img/NOTICE.md`), README réécrit (état, installation, déploiement, licence), modèle de menace et `SECURITY.md` à jour, accord de Communivers pour la liste des médias. Identifiant d'application Clever, notes de délivrabilité détaillées et liens vers les documents de travail privés retirés des fichiers. Le dépôt public partira d'un nouveau dépôt avec un seul commit, l'actuel devenant une archive privée (procédure dans `SECURITY.md`). **Reste** : la publication elle-même (décision de l'équipe), les liens vers le code sur « La règle », le guide d'installation d'une instance tierce.
