# Analyse technique

## Vue d'ensemble

Une seule application PHP qui fait tout : collecte des flux, classement, inscription et préférences, composition et envoi, comptage des clics. Une base SQLite. Un cron qui tourne toutes les minutes. Un SMTP au choix de l'hébergeur.

```
            ┌────────────┐   toutes les minutes   ┌──────────────┐
  flux RSS ─┤  Collecte  ├───────────────────────►│   Articles   │
            └────────────┘                        └──────┬───────┘
                                                         │ classement (listes de mots)
                                                         ▼
  lecteur ──► Inscription / préférences ──► Abonnés   Articles classés
                                              │          │
                                              ▼          ▼
                                     ┌─────────────────────────┐
                                     │  Composition (par heure │
                                     │  d'envoi, par abonné)   │
                                     └───────────┬─────────────┘
                                                 ▼
                                      File d'envoi ──► SMTP
                                                 │
                       clic ──► /r/{lien} ──► compteur média/jour ──► site du média
```

## Choix du socle

Décisions détaillées dans `docs/decisions/`.

- **PHP 8.3 ou plus** (choix de l'équipe : s'héberge partout, y compris sur un mutualisé).
- **Laravel** comme cadre (ADR 002). Il apporte d'origine tout ce dont le POC a besoin : migrations, planificateur (une seule ligne de cron), files d'attente sur la base de données (pas de Redis), envoi d'emails par Symfony Mailer, gabarits Blade, protection CSRF, limitation de débit, URL signées. Ça évite de réécrire de la plomberie. Contrepartie : un cadre plus lourd qu'un micro-framework, mais qui tourne sans problème sur un petit serveur.
- **SQLite** par défaut, PostgreSQL ou MySQL en option. Rien dans le code ne doit dépendre d'une fonction propre à SQLite.
- **Lecture des flux** : client HTTP de Laravel (Guzzle) pour les requêtes conditionnelles, puis **SimplePie** pour lire RSS et Atom (catégories multiples, `media:`, fichiers joints, dates).
- **Aucun service externe obligatoire**, aucune dépendance Node en production. Le CSS est intégré en ligne dans l'email au moment du rendu (`tijsverkoyen/css-to-inline-styles`, déjà présent avec Laravel).
- **Installation** : un `docker compose up` (image PHP + cron + SQLite dans un volume), ou à la main : `composer install`, `php artisan migrate --seed`, une ligne de cron. L'instance La Crue tourne sur Clever Cloud avec PostgreSQL (ADR 005).

## Organisation du code

```
app/
  Domain/
    Feeds/          collecte : FeedFetcher, FeedParser, ArticleNormalizer
    Classification/ Normalizer, DictionaryMatcher, CategoryMapper, PlaceMatcher, Classifier
    Selection/      DiversityPicker, EditionComposer
    Mail/           EditionMailable, LetterTexts, LinkRewriter
    Subscribers/    SubscriptionService, PreferenceTokens
  Console/Commands/ lacrue:fetch, lacrue:classify, lacrue:send-due, lacrue:reconfirmations, lacrue:import-medias, lacrue:preview
  Http/Controllers/ SubscribeController, PreferencesController, RedirectController, UnsubscribeController
config/lacrue.php  configuration de l'instance (nom, thèmes, territoires, identité, domaine d'envoi)
data/                  fichiers de départ issus de l'audit (médias, dictionnaire, correspondances)
resources/views/mail/  gabarit email (HTML + texte)
```

La logique métier vit dans `app/Domain`, sans dépendre des contrôleurs : elle doit se tester seule.

## Modèle de données

| Table | Rôle | Champs principaux |
|---|---|---|
| `media` | un média de la liste | slug, nom, site, pays, région, zones (départements, provinces, cantons d'un média local, ADR 037), réseau, url_inscription_infolettre, a_infolettre, statut_payant (gratuit, mixte, payant), logo, favicon, compte Mastodon, autres réseaux sociaux, pages de don et d'abonnement payant, actif |
| `media_themes` | thèmes par défaut | media_id, theme (slug), rang |
| `feeds` | un flux d'un média | media_id, url, format, intervalle_min, prochaine_lecture, etag, last_modified, dernier_statut, erreurs_consecutives, derniere_publication, chemins_exclus (ADR 028), genre_par_defaut (ADR 029), hors_region_du_media (ADR 032), hors_lettres (doublon du site sur une plateforme, ADR 035), liens_plateforme (ADR 035), taille_max_mo (ADR 034) |
| `feed_fetches` | journal des lectures | feed_id, date, statut_http, duree_ms, nb_articles, nb_nouveaux, erreur |
| `articles` | un article collecté | media_id, feed_id, guid, url (nettoyée), titre, extrait (nettoyé, coupé), image_url, format (article, podcast, video), date_publication (déclarée), premiere_vue, payant (oui, non, inconnu), enquete (booléen), langue (ADR 026), sponsorise et categorie_hors_selection (booléens, ADR 027) |
| `article_categories` | catégories brutes | article_id, valeur, valeur_normalisee |
| `article_themes` | résultat du classement | article_id, theme, source (defaut_media, categorie, mots, lieu), poids |
| `article_places` | régions rattachées | article_id, region |
| `category_mappings` | correspondance par média | media_id, valeur_normalisee, theme (ou null si ignorée ou hors sélection), statut (propose, valide, rejete, hors_selection), nb_articles, valide_par, valide_le |
| `subscribers` | un abonné | email, statut (en_attente, actif, pause, desinscrit), cle_preferences, inscrit_le, confirme_le (ADR 007), ip_inscription (purgée après N jours), consentement_clics, derniere_reconfirmation |
| `subscriber_preferences` | réglages | subscriber_id, rythme, heures (JSON, heure locale du lecteur), jour_hebdo, fuseau (identifiant IANA, ADR 022), themes (JSON ordonné), pays (JSON), regions (JSON), formats (JSON), seulement_enquetes, exclure_payants, medias_locaux_ailleurs, volume_max |
| `subscriber_media` | médias suivis ou exclus | subscriber_id, media_id, mode (prioritaire, exclu) |
| `editions` | un envoi composé | subscriber_id, prevu_le, periode_debut, periode_fin, statut (compose, envoye, vide, erreur), objet, nb_articles, nb_medias |
| `edition_items` | contenu d'un envoi | edition_id, article_id, rubrique, position |
| `media_exposure` | pour la rotation | media_id, theme, date_edition (sert à faire passer en premier les médias absents) |
| `links` | liens de redirection | code (court, aléatoire), url_cible, media_id ; un code par article et par jour, partagé entre tous les abonnés |
| `click_counts` | mesure anonyme | media_id, date, nb_clics, nb_clics_inscription |
| `media_monthly_stats` | rapport mensuel aux médias (T38, ADR 020) | media_id, mois, nb_lettres (lettres envoyées où le média est paru, comptées à l'envoi) |
| `project_messages` | mot de La Crue | texte, publie_le, actif |
| `project_message_deliveries` | une seule fois par abonné | message_id, subscriber_id |

### Noms dans le code

Les migrations (`database/migrations/2026_11_21_*`) et les modèles (`app/Models`) traduisent ce tableau en anglais. Les valeurs à choix fermé sont des enums PHP (`app/Enums`), stockées en texte (pas de type `enum` propre à un moteur).

| Ici | Dans le code |
|---|---|
| `media` (modèle `Media`) | slug, name, website_url, country, region, subdivisions (liste de codes ISO 3166-2 des zones d'un média local, `FR-38`, `BE-WLG`, `CH-GE`, `QC-06` ; référentiel `Subdivisions` lu dans `data/lieux.json`, ADR 037), network, has_newsletter, newsletter_url, paywall_status (`free`, `mixed`, `paid`), logo_url, favicon_url, mastodon_url, social_links (liste d'adresses https des autres réseaux ; `SocialLinks` en déduit le nom du réseau : Bluesky, YouTube, Instagram…), donation_url, subscription_url (abonnement payant, numérique ou papier), is_active ; suivi de l'équipe, jamais publié : follow_status, team_note, last_contacted_at, independence_status (`ok` rien à signaler, `watch` à surveiller, `alert` alerte ; null : pas encore vérifiée), independence_checked_at, reviewed_at (dernière revue de la fiche) |
| `media_themes` | media_id, theme, rank |
| `feeds` | media_id, url, format, cms, default_format, audit_status (`ok`, `broken`, `dormant`), is_active, interval_minutes, fetch_pace (`loss`, `busy`, `steady`, `calm`), slower_reads, next_fetch_at, last_fetched_at, etag, last_modified, last_http_status, consecutive_errors, last_published_at, excluded_paths (liste JSON de débuts de chemin non collectés, ADR 028), default_genre (`enquete` ou nul : flux d'une rubrique « Enquêtes », ADR 029), outside_media_region (flux d'une rubrique « Ailleurs » d'un média local, ADR 032), outside_letters (hors lettres : flux qui reprend sur une plateforme les articles du site, montré sur la fiche sans créer d'article, ADR 035), platform_links (ses éléments renvoient vers une plateforme plutôt que vers le site du média, tenu par la collecte, ADR 035), max_size_mb (taille maximale accordée à ce flux, en Mo, 20 au plus ; nul : la limite commune, ADR 034) |
| `feed_fetches` | feed_id, fetched_at, http_status, duration_ms, items_count, new_items_count, error |
| `articles` | media_id, feed_id, guid, url, title, excerpt, image_url, format (`article`, `video`, `podcast`, `magazine`), published_at, first_seen_at, paywalled (`yes`, `no`, `unknown`), is_investigation, language (code sur deux lettres, null si inconnue, ADR 026), is_sponsored, in_excluded_category (ADR 027), declared_genre (genre donné par un flux de rubrique, ADR 029), outside_media_region (vu dans un flux de rubrique « Ailleurs », ADR 032), audio_url (fichier son de l'article, ADR 033) |
| `article_categories` | article_id, value, normalized_value, origin (`feed` : lue dans le flux, rubrique SPIP comprise ; `url` : rubrique de l'adresse, ADR 023) |
| `article_themes` | article_id, theme, source (`media_default`, `category`, `keywords`, `place`), weight |
| `article_places` | article_id, region |
| `category_mappings` | media_id, value, normalized_value, theme, status (`proposed`, `validated`, `rejected`, `excluded` : hors sélection, ADR 027), articles_count, validated_by, validated_at |
| `subscribers` | email, status (`pending`, `active` ; `pending` par défaut, ADR 007 ; `paused` et `unsubscribed` existent dans l'énumération mais ne sont plus écrits : la pause passe par `paused_until`, la désinscription efface l'abonné), preferences_key, subscribed_at, confirmed_at, signup_ip (non rempli : ADR 009), clicks_consent, paused_until, last_reconfirmed_at, reconfirmation_asked_at (première lettre avec le bandeau « Vous lisez toujours ? »), reconfirmation_paused_at (pause faute de réponse, distincte de `paused_until`) : T36, ADR 018 ; welcome_steps_sent (encarts du programme de bienvenue déjà envoyés) |
| `delivery_stats` | day (heure de Paris), hard_bounces, soft_bounces, complaints, sender_side, erased : compteurs globaux des rebonds et plaintes, rien d'individuel (T35) |
| `subscriber_soft_bounces` | subscriber_id, day : jours de refus passager d'un abonné, effacés au-delà de 30 jours et avec lui (T35) |
| `signup_stats` | day (heure de Paris), signups (lettres de bienvenue envoyées), confirmed, expired, welcome_unsubscribes, reconfirmed, reconfirm_paused, reconfirm_erased : compteurs globaux, rien d'individuel (ADR 007, T20, T36) |
| `subscriber_preferences` | subscriber_id, frequency (`daily`, `twice_daily`, `weekly`), send_times, weekly_day (1 = lundi), timezone (IANA, fuseau de l'instance par défaut, T41), themes, countries, regions, formats, investigations_only, exclude_paywalled, other_local_media, max_items |
| `subscriber_media` | subscriber_id, media_id, mode (`priority`, `excluded`) |
| `editions` | subscriber_id, scheduled_for, period_start, period_end, status (`composed`, `sent`, `empty`, `failed`), subject, items_count, media_count |
| `edition_items` | edition_id, article_id, section, position |
| `media_exposures` | media_id, theme, edition_date |
| `links` | code, kind (`article`, `newsletter`), media_id, article_id, valid_on, target_url |
| `click_counts` | media_id, date, clicks, newsletter_clicks |
| `media_monthly_stats` | media_id, month (« AAAA-MM », heure de Paris), letters : tenu à l'envoi, survit à l'effacement des éditions, rien d'individuel (T38, ADR 020) |
| `project_messages` | body, published_at, is_active |
| `project_message_deliveries` | project_message_id, subscriber_id, delivered_at |
| `image_copies` | hash (SHA-256 de l'adresse d'origine, précédée de `logo:` ou `icon:` pour un logo ou un favicon ; clé), source_url, mime_type, width, height, size, content (octets en base64), attempts, failure, attempted_at, last_used_at : copies allégées des images de tête, des logos et des favicons, rien sur les abonnés (T39, ADR 019) |

Colonnes ajoutées en T03 par rapport au tableau du haut : `feeds.cms`, `default_format` (flux marqué podcast ou vidéo), `audit_status` et `is_active` (flux cassés ou en sommeil, T04), `last_fetched_at` (page d'état, T08) ; `category_mappings.value` (valeur affichée à la validation) ; `subscribers.paused_until` (pause, T21) ; `links.kind`, `article_id` et `valid_on` (un code par article et par jour, clics d'inscription à part).

Points d'attention :

- `media_exposures` garde une ligne par média, thème et date d'édition. La rotation ne lit que les dates **strictement antérieures** à l'édition en cours : sinon le premier abonné composé changerait l'ordre des suivants, et deux lecteurs aux mêmes réglages n'auraient plus la même sélection.
- `editions(subscriber_id, scheduled_for)` est unique : relancer `lacrue:send-due` ne crée pas de second envoi.
- Supprimer un abonné supprime en cascade ses réglages, ses médias, ses éditions et leurs éléments, et la trace des mots de La Crue reçus. Les liens et les compteurs de clics n'en dépendent pas.

- `articles.guid` + `media_id` en clé unique. À défaut de guid, l'url nettoyée.
- `premiere_vue` sert au tri et aux périodes d'envoi, parce que les dates des flux ne sont pas fiables (dates dans le futur, ordre faux, imports groupés vus à l'audit).
- `links` ne contient jamais d'identifiant d'abonné. C'est une contrainte du concept, pas une optimisation.
- Formats proposés au lecteur (`SubscriptionForm::offeredFormats`) : « Revues » seulement quand un flux actif a ce format par défaut ou qu'un article de ce format est arrivé ces 90 derniers jours ; un format qu'aucun média ne publie donnerait une lettre vide.
- `subscribers.cle_preferences` : jeton aléatoire long, qui donne accès au centre de préférences sans mot de passe. Les liens de désinscription utilisent une URL signée.

## Collecte

Commande `lacrue:fetch`, lancée chaque minute par le planificateur. Elle lit les flux actifs dont `prochaine_lecture` est passée, sauf ceux des médias écartés (lus seulement avec `--feed` ou `--inactive`).

1. Requête GET avec `If-None-Match` / `If-Modified-Since` si on a un ETag ou un Last-Modified. User-agent qui nomme le projet et donne une adresse de contact (`LaCrue/0.1 (+https://lacrue.media; contact@lacrue.media)`, réglable dans `config/lacrue.php`). Délai maximum 20 s, redirections suivies (5 au plus), corps limité à 10 Mo, sauf pour un flux auquel on a accordé une taille maximale (`max_size_mb`, 20 Mo au plus, ADR 034). Classe `FeedFetcher`.
2. Réponse 304 : rien à faire. Erreur : `erreurs_consecutives` + 1 ; au-delà d'un seuil, le flux est signalé dans l'administration. Une réponse en erreur qui porte un en-tête `Retry-After` (429, 503) donne l'attente demandée par le serveur.
3. Lecture avec SimplePie (`FeedParser`), sans découverte automatique ni tri par date : l'ordre du flux est gardé. Une page HTML, un corps vide ou un XML cassé donnent une erreur propre (`InvalidFeedException`). Les textes sortent en HTML (entités, « & » en « &amp; ») et sont décodés au nettoyage. Pour chaque item : guid, lien, titre, dates, catégories (`category`, `dc:subject`, `term` Atom), extrait, contenu, image (`media:content`, `media:thumbnail`, enclosure image, première image du contenu), fichier joint audio ou vidéo. Les flux SPIP donnent leur rubrique en lien `rel="directory"` à la fin de l'extrait, pas en catégorie : `FeedParser` la lit et la place en tête des catégories de l'article (les mots-clés `dc:subject`, très variés, suivent) ; le nettoyage la retire ensuite de l'extrait. Certains flux collent tous les mots-clés d'un article dans une seule balise `dc:subject`, séparés par des virgules (Mediapart : « A la Une, Gauche(s), Parti socialiste ») : quand aucun article du flux n'a plus d'une `dc:subject` et qu'au moins une contient une virgule, `FeedParser` découpe ces valeurs aux virgules (`PackedKeywords`). Un flux qui donne un mot-clé par balise (SPIP) n'est jamais découpé, car ses mots-clés contiennent parfois eux-mêmes une virgule (« Psychiatrie, santé mentale ») ; les balises `category` non plus. Les catégories collées enregistrées avant ce découpage se rattrapent avec `lacrue:split-packed-categories --media=slug`. Un article déjà connu reçoit les catégories que le flux lui donne désormais (une catégorie ajoutée par le média, ou une rubrique que la lecture ne savait pas encore trouver), et il est reclassé ; aucune catégorie n'est jamais retirée.
4. Normalisation (`ArticleNormalizer`) : décodage des entités HTML en deux passes (entités numériques et doubles encodages vus pendant l'audit), suppression des balises, des « Lire la suite », « The post … appeared first on … », « L'article … est apparu en premier sur … », de la signature du média et des rubriques et mots-clés ajoutés par SPIP, coupe à 200 caractères sur une fin de mot avec « … ». L'extrait vient de la description, à défaut du contenu ; s'il ne reste rien (ou seulement le titre), l'article n'a pas d'extrait et la lettre montre le titre seul. Retrait des paramètres `utm_*`, `fbclid`, `xtor`, `at_*` et autres paramètres de suivi des liens. Sans guid, l'adresse nettoyée sert de clé.
5. Langue (ADR 026, `ArticleLanguage`, sans lire le texte) : `xml:lang` de l'élément, sinon un segment de langue en tête du chemin de l'adresse (« /en/… », liste fermée de codes), sinon la langue déclarée par le flux ; sinon inconnue. L'adresse passe avant le flux, qui déclare une langue pour tous ses articles. `FeedItem::$language` et `ParsedFeed::$language` attendent encore d'être remplis par `FeedParser` : d'ici là, seule l'adresse donne la langue. Rattrapage des articles déjà collectés : `lacrue:fill-article-languages`.
6. Même page, autre flux (ADR 035) : un élément au guid inconnu dont la page est déjà un article du même média (même adresse au protocole, au « www » et à la barre finale près), le podcast d'une émission du site par exemple, n'est pas un nouvel article : il est fusionné avec l'article connu (catégories, genre, rubrique « Ailleurs »), lui donne son fichier son (`audio_url`) et le format podcast s'il était un simple article (pas depuis un flux vidéo). Un flux hors lettres (`outside_letters`, une chaîne qui reprend sur une plateforme les articles du site) ne crée aucun article : il ne fait que donner leur son aux articles connus de même page, sa relève suit les dates des épisodes, et le diagnostic ne le juge pas. Chaque lecture tient `platform_links` : vrai quand la majorité des éléments mènent ailleurs que sur le site du média (`LinkPlatform`). La lettre nomme alors la plateforme dans le lien (« Regarder sur YouTube »).
7. Chemins exclus (ADR 028) : un article dont l'adresse commence par un des débuts de chemin réglés pour le flux (`feeds.excluded_paths`, par exemple « /en/ » ; comparaison de début de chaîne, jamais d'expression régulière) n'est pas collecté, et ne compte pas dans la taille du flux pour la relève.
8. Insertion des nouveaux articles avec `premiere_vue = maintenant`, puis classement (étape suivante) dans la foulée. Un élément sans `<link>` n'est pas repris (SimplePie prendrait sinon l'adresse du fichier joint, un MP3, pour lien : `get_link()` et pas `get_permalink()`) ; `test-feed` le dit (`items_without_link`), et refuse un flux dont aucun élément n'a de lien. Un article republié après correction de son titre (nouvelle adresse et nouveau guid, même date de publication à la seconde, titre normalisé ressemblant à 80 % au moins et portant les mêmes nombres (« épisode 2 » et « épisode 3 » sont deux articles), ancien guid disparu du flux, même flux, collecté depuis moins de 30 jours) met à jour l'article connu au lieu d'en créer un second (`CorrectedArticle`). Les paires collectées avant ce rapprochement se fusionnent avec `lacrue:merge-corrected-articles`.
9. Pages suivantes (ADR 036) : pour un flux WordPress (`feeds.cms`) dont la lecture a trouvé du nouveau et dont la première page couvre moins de `FeedCollector::SHORT_FEED_HOURS` heures (48), la collecte lit `?paged=2`, puis les suivantes (`OLDER_PAGES`, 3 au plus) tant que la page lue reste dans cette fenêtre ; arrêt à la première erreur, page vide ou page identique. Les articles trouvés sont stockés comme les autres ; la relève ne juge que la première page.
10. Relève adaptative (T40, ADR 021), calcul pur dans `FetchInterval`, réglages dans `FetchPolicy` (`fetch.interval` de `config/lacrue.php`) :
   - **paliers** : 15 min, 30 min, 1 h, 2 h, 4 h, 6 h, 12 h (24 h possible), seuls ceux compris entre la borne basse (15 min, jamais sous 5 min) et la borne haute (12 h) servent ;
   - **palier cible** : sur les articles du flux collectés pendant les 7 derniers jours (`history_days`), avec pour chacun sa date de publication, ou son heure de collecte si la date manque ou tombe plus d'une heure après (`FetchInterval::moment`), on compte le plus grand nombre d'articles parus dans une même fenêtre de la durée de chaque palier ; le palier cible est le plus long pour lequel ce nombre ne dépasse pas la moitié des articles que le flux affiche. Une rafale (articles parus dans la durée du plus petit palier) relève ce plafond : lire plus souvent ne la verrait pas mieux. Flux vide ou sans historique : la borne haute ;
   - **perte** : quand aucun article d'une lecture complète n'était déjà connu, on va droit au palier cible, et au moins un palier plus bas (`fetch_pace = loss`) ;
   - **plus souvent** : palier cible plus court, ou plus de la moitié du flux renouvelée depuis la lecture précédente : un palier plus bas par lecture (`busy`). Première lecture d'un flux : droit au palier cible s'il est plus court que l'intervalle de départ (`initial_minutes`, 6 h) ;
   - **moins souvent** (hystérésis) : seulement après 3 lectures de suite dont le palier cible est plus long (`slower_after_reads`, compteur `feeds.slower_reads`), et d'un seul palier (`calm`) ;
   - un 304 compte comme une lecture : le rythme se lit dans l'historique, la taille du flux dans la dernière lecture complète (`feeds.observation`) ;
   - **erreurs** : l'intervalle normal ne bouge pas, seule la prochaine lecture est repoussée : l'attente double à chaque échec, jusqu'à 6 h (`error_max_minutes`, ou l'intervalle normal s'il est plus long) ; un `Retry-After` est respecté jusqu'à 24 h (`retry_after_max_minutes`). Les éléments `ttl` et `sy:updatePeriod` des flux ne sont pas lus.
   La migration T40 garde l'intervalle des flux existants, ramené au palier le plus proche, et leur prochaine lecture. L'intervalle et son état sont affichés dans `/admin/flux` et l'outil MCP `feed-health` ; « La règle » donne les bornes, les paliers et les seuils lus dans la configuration. Chaque lecture est journalisée dans `feed_fetches`.

L'audit (`docs/audit-flux.md`) montre que 170 flux sur 177 se contentent d'une lecture toutes les 6 heures. La charge est donc minime ; la relève adaptative espace encore les flux lents (jusqu'à 12 h) et ne rapproche que les flux rapides.

## Classement

`Classifier::classify(Article)`, pur et testable, sans base de données dans le cœur de l'algorithme.

1. **Normalisation** de chaque valeur : minuscules, sans accents, ponctuation remplacée par des espaces.
2. **Bruit** : les valeurs de la liste `bruit` (« non classe », « a la une »…) sont ignorées, ainsi que celles qui répondent à un motif de `bruit_motifs` (expressions régulières sur la valeur normalisée) : dates d'édition, numéros, codes de mise en page, des rubriques qui changent à chaque numéro ou chaque jour et ne demandent donc pas de relecture. Une valeur en forme de nom d'auteur (« Marcoux, Julie », avant normalisation, sans lieu connu de part et d'autre de la virgule) est ignorée de même.
3. **Catégories et rubriques d'adresse** (ADR 023) : à la collecte, les segments de l'adresse placés avant le dernier (`UrlSections` : quatre au plus, sans les dates, les numéros ni les segments de moins de 3 caractères) sont enregistrés à côté des catégories du flux, avec leur origine (`article_categories.origin` : `feed` ou `url`) et écrits « /monde/ ». Chaque valeur passe par `category_mappings` du média. Valeur validée : thème retenu. Valeur inconnue : on la crée avec le statut `propose` et le thème suggéré par le dictionnaire, pour la relecture humaine. Seules les valeurs validées comptent pour le classement.
4. **Mots du titre, de l'extrait et du dernier segment de l'adresse**, lus même quand une catégorie est validée (ADR 024 et 025) : le dictionnaire (`data/dictionnaire.json`) compare des racines aux mots normalisés. Une racine de 3 lettres ou moins doit correspondre à un mot entier (sinon « art » attrape « article »). Un mot exclu d'un thème ne compte pour aucune de ses racines (« livreur » pour « livre », ADR 031) ; racines et mots exclus sont en base (tables `theme_words` et `theme_word_exclusions`, ADR 016 et 031). De l'adresse, on ne lit que le dernier segment du chemin, celui qui reprend le titre : ni le nom de domaine, ni les rubriques.
5. **Thème par défaut** du média, seulement si ni les catégories ni les mots n'ont donné de thème (source `defaut_media`).
6. **Lieux**, à part des thèmes : un dictionnaire de lieux (régions, départements, grandes villes) rattache l'article à une ou plusieurs régions. Pour un média local, sa région est ajoutée, sauf quand l'article ne cite que des lieux d'autres régions (un média d'Occitanie qui parle de Marseille : l'article va en Provence-Alpes-Côte d'Azur seulement, ADR 030), ou quand un flux de rubrique « Ailleurs » du média l'a donné (`outside_media_region`, ADR 032). Les expressions de `ignores` (« Corée du Nord », « Nord-Kivu ») sont retirées du texte avant la recherche, et les noms de `hors_noms_composes` (« Nord ») ne valent pas quand un trait d'union les lie à un autre mot (« Rhénanie-du-Nord », « Nord-Ouest ») ; un nom composé de la liste (« Nord-Pas-de-Calais »), plus long, passe avant.
7. **Genres et formats** : `enquete` si une catégorie ou une rubrique d'adresse correspond au genre enquête, ou si un flux de rubrique au genre « enquete » a donné l'article (`declared_genre`, ADR 029) (c'est le média qui le dit : toujours retenu), ou si le titre ou le dernier segment de l'adresse y correspond sans répondre à un motif de `genres_exclusions.enquete` (expressions régulières sur le texte normalisé : « le parquet ouvre une enquête », « sous enquête », « enquête préliminaire », « l'enquête de police », « selon une enquête de… », « commission d'enquête », « l'enquête est / piétine… », le titre d'une œuvre « sur Enquête sur… »). Les reportages comptent comme enquêtes ; les documentaires non (le mot sert surtout aux critiques de films, ADR 030). Format podcast si un son est joint ; vidéo si une vidéo est jointe et que le flux est marqué « video » ou « podcast », ou que l'élément n'a pas de texte, ou que son lien mène à une plateforme vidéo (YouTube, Vimeo, Dailymotion) : dans un flux d'articles, une vidéo jointe à un article qui a un texte (Vert joint ainsi sa vidéo d'appel aux dons) ne fait pas une vidéo. Sinon le format par défaut du flux, ou une catégorie ou une rubrique d'adresse qui le dit (« podcast », « vidéo ») ; le dernier segment de l'adresse, qui porte le titre, n'est pas lu pour le format. Un sujet qui contient un mot de format n'en est pas un (« jeu vidéo », « Radio France », « DVD », `FormatWords::SUBJECTS`). « Sur les ondes », le mot-clé radio des sites du réseau Mutu, dit podcast. À défaut, un marqueur entre crochets dans le titre (« [Podcast] », « [Vidéo] », `FormatWords::titleMarker`) donne le format ; le reste du titre n'est pas lu. « Émission » ne dit pas le format : c'est du son chez une radio, de la vidéo chez une web TV (QG, Blast). Un fichier joint se reconnaît d'abord à son attribut `medium` (`media:content`), puis à son type MIME (PeerTube donne `type="audio/mp4" medium="video"` pour une vidéo), puis, pour une image sans l'un ni l'autre, à l'extension de son adresse (`Enclosure`).
8. **Payant** : statut du média (`payant` → oui, `gratuit` → non, `mixte` → selon les marqueurs du flux, sinon inconnu).
9. **Hors des lettres** (ADR 027) : `is_sponsored` si le titre ou les catégories portent un marqueur de la liste `sponsorise` du dictionnaire (mêmes règles que `payant`), ou si l'extrait commence par une mention de la liste `sponsorise_debut_extrait` (le reste de l'extrait n'est pas lu) ; `in_excluded_category` si l'article porte une catégorie dont la correspondance est hors sélection (`excluded`, comme « Vert vous parle »), même si elle est aussi du bruit. Le reste du classement n'en dépend pas.

Catégories validées et mots s'additionnent, deux thèmes au plus (`Classifier::MAX_THEMES`, ADR 024, qui révise l'ADR 017) : d'abord les thèmes que donnent les deux sources ; s'il n'y en a pas, le thème de catégorie le plus cité (ADR 030) ; puis ceux des mots (le plus de racines reconnues d'abord ; celles du titre et celles de l'extrait sont comptées chacune, ADR 025), puis les autres thèmes de catégorie ; à égalité, l'ordre alphabétique des identifiants. Le thème du média ne sert que si ni catégorie ni mot ne range l'article. Une catégorie ignorée ne compte pas. C'est la composition qui place l'article dans une seule rubrique. Un thème donné par les deux sources a deux lignes. Chaque thème est enregistré avec sa source et un poids (catégorie 3, mots 2, thème du média 1). Le cœur (`Classifier`) est pur ; `ArticleClassifier` lit la base, écrit le résultat et crée les correspondances proposées. Le classement est appelé à la collecte ; `lacrue:classify` classe les articles jamais classés, `--all` reclasse tout.

Le dictionnaire est un fichier de données, pas du code. L'enrichissement par une analyse IA ponctuelle se fait hors du logiciel, et produit une nouvelle version de ce fichier, relue par un humain.

## Diagnostic des flux

`FeedObserver` mesure chaque lecture complète d'un flux (articles sans résumé, texte intégral, catégories, images, dates, identifiants, liens avec paramètres de suivi, marqueurs payants et d'accès libre, en-têtes ETag et Last-Modified) et l'enregistre dans `feeds.observation`. `FeedDiagnostic` (pur) en tire une liste de critères « bon », « à améliorer », « bloquant » ou « à savoir », et un statut : repris, repris avec des points à améliorer, pas encore repris. Les textes (constat et conseil) sont dans `lang/fr/diagnostic.php`, pour être relus et adaptés par chaque instance. Sert à la fiche publique de chaque média (T31) et à la campagne de contact.

Trois critères tiennent compte de ce que le flux ne dit pas seul (décembre 2026) :
- « Nombre d'articles » est à améliorer quand le flux perd des articles : tous ceux lus étaient nouveaux (`fetch_pace = loss`) alors que la lecture est déjà au plus rapproché (`interval_minutes` au minimum de la configuration) ; ou quand le média a publié, au moins deux jours sur les 30 derniers, plus d'articles que son flux n'en montre (`busyDays`, `FeedDiagnostic::BUSY_DAYS`, cas `busy_day`, ADR 036). Le conseil propre à l'outil de publication se choisit sur `feeds.cms` en minuscules.
- « Dates de publication » ne parle d'import en lot que si le plus grand groupe d'articles à la même seconde fait au moins la moitié du flux (et au moins 3) : trois textes programmés à 17 h ne sont pas un import.
- « Lectures économes » est à améliorer quand, sans ETag, la date `Last-Modified` vaut l'heure de la lecture à deux minutes près (`FeedObservation::volatileLastModified`) : le serveur ne répond alors jamais 304.

Un conseil peut avoir une variante par outil de publication (`advice_wordpress` dans `lang/fr/diagnostic.php`) : `DiagnosticPresenter` la prend quand `feeds.cms` y correspond, sinon le conseil général. Un site SPIP ne reçoit plus de conseil WordPress.

Le critère « Résumé » est à améliorer dès qu'un article sur cinq n'a pas de résumé exploitable (`FeedDiagnostic::EMPTY_EXCERPT_SHARE`, 20 %) : il n'affiche alors que son titre dans la lettre.

Le critère « Rubriques et catégories » juge l'usage réel, pas la seule présence : sur les articles des 30 derniers jours du flux, il faut qu'au moins la moitié de ceux qui portent une catégorie en aient une stable (vue sur au moins trois articles du média, `FeedDiagnostic::STABLE_CATEGORY_ARTICLES`), sinon les mots-clés sont « éparpillés » ; il est « bon » quand au moins la moitié des articles sont rangés grâce à une catégorie validée. Des catégories stables que l'équipe n'a pas encore relues ne comptent pas dans le score (`QualityScore::UNSCORED_OUTCOMES`) : ce retard est le nôtre, pas un défaut du média.

Cinq points « à savoir », sans effet sur le score, disent au média ce que son flux permet de personnaliser : mots-clés collés dans une seule balise (`keywords`, signalé par `FeedParser` via `ParsedFeed::$packedKeywords`), articles des 30 derniers jours reconnus comme enquêtes ou reportages (`investigation`, « bon » s'il y en a, sinon « à savoir » : le filtre « enquêtes seulement » ne trouve pas ce média), articles dans une langue que l'instance ne garde pas (`language`) et contenus signalés comme sponsorisés (`sponsored`), écartés des lettres pour tous (ADR 026, 027), et vidéos ou épisodes que le média ne publie que par une plateforme (`platforms`, sur ses flux propres seulement : un flux de plateforme actif donne ce format, et aucun flux propre n'en donne, ni par son format par défaut ni par un article de ce format vu ces 90 derniers jours ; calculé par `DiagnosticInputFactory`). Publier de la vidéo ou du son est un choix du média : le point conseille de joindre ces contenus à son propre flux pour ne pas dépendre de la plateforme, sans le noter. Chacun ne paraît que s'il y a quelque chose à dire.

Un média qui a plusieurs flux (articles, podcast, vidéo) : `MediaDiagnostic` diagnostique chaque flux à part (les articles des 30 derniers jours sont comptés par flux) et donne au média le diagnostic de son meilleur flux actif : un flux repris avant un flux qui ne l'est pas, puis un flux propre au média avant un flux de plateforme audio ou vidéo (`FeedPlatform::format`, YouTube, SoundCloud…, toujours bien noté puisqu'on ne lui reproche pas ce que le média ne peut pas changer), puis le statut et le score ; sans flux actif, on regarde ses flux désactivés. Un média est donc repris dès qu'un de ses flux marche, et le choix ne dépend pas de l'ordre de la base (flux pris dans l'ordre d'ajout à qualité égale). La fiche publique montre un diagnostic par flux et les correspondances de catégories du média (validées, hors sélection, ignorées, en attente ; sans le nom de qui les a décidées).

## Pages publiques

`/medias` et `/medias/{slug}` (T31) : une liste alphabétique des médias repris (et, sur demande, de ceux pas encore repris, avec leur raison), chacun avec ses étiquettes (trois premiers thèmes, formats déduits des articles des 90 derniers jours, région, pays hors France, statut payant) et ses liens pour le suivre (site, infolettre, flux RSS principal, flux du podcast s'il est distinct, Mastodon ; adresses http ou https seulement) ; recherche par nom et filtres lus dans l'adresse (GET, `App\Domain\Media\DirectoryFilters`), appliqués par le serveur puis à la volée par un script en ligne quand JavaScript est là ; fiche de chaque média avec tous ses flux actifs (bouton « Copier » pour chaque adresse), le diagnostic de chaque flux et ses correspondances de catégories (sans score pour un média écarté : le badge « Écarté » et sa raison suffisent). Ces pages publiques passent sans session ni cookie (middlewares de session, de cookies et anti-falsification retirés), sans ressource extérieure ni mesure d'audience. Gabarit `resources/views/public/layout.blade.php`, repris par l'inscription et le centre de préférences. La fiche donne les pages pour soutenir le média (don, abonnement payant) quand elles sont connues, et liste les réseaux sociaux du média (Mastodon d'abord, puis les autres dans un ordre fixe) en simples liens : aucun bouton, aucune image ni script chargés depuis ces réseaux.

## Composition

Commande `lacrue:send-due`, chaque minute. Elle prend les abonnés actifs et confirmés (ADR 007) dont une heure d'envoi tombe dans la minute écoulée, lue dans le fuseau de l'abonné (T41, ADR 022 : `SendSlots`, `SendPlan` ; jamais plus de lettres par jour local que le rythme n'en prévoit ; le jour d'un changement de fuseau ou d'heure, l'heure du jour déjà passée part si la journée n'a rien reçu), et pour chacun :

1. **Fenêtre de fraîcheur** (ADR 008) : articles dont la date effective (publication, à défaut collecte) date de moins de 3 jours (10 pour l'hebdomadaire). À la première lecture d'un flux, ses archives gardent leur date de publication comme date de collecte.
2. **Candidats** : articles de la période (par `premiere_vue`) qui passent d'abord les règles de l'instance, les mêmes pour tous (`InstanceRules`, appliqué par `EditionBuilder` : langue dans `lacrue.selection.languages` ou inconnue, ni `is_sponsored` ni `in_excluded_category`, ADR 026 et 027), puis ses filtres : thèmes, pays, régions, formats, seulement enquêtes, payants exclus, médias exclus.
3. **Rubriques** : une par thème choisi, plus une par région choisie. Un article va dans la première rubrique, dans l'ordre du lecteur, où il a sa place. Un article de média local rangé hors de la rubrique de sa région porte l'étiquette « Local », comme « Abonnés » pour un article payant ; les lecteurs d'écran entendent « Média local, » suivi de la région (`mail.partials.tag`, `ItemView::$placeLabel`, calculé par `EditionViewFactory`) : un affichage, sans effet sur la sélection.
4. **Répartition du volume** : `volume_max` réparti entre rubriques au prorata des articles disponibles, avec un minimum d'un par rubrique non vide.
5. **Règle de diversité** (`DiversityPicker`), par rubrique :
   - grouper les candidats par média ;
   - médias prioritaires du lecteur d'abord, tous leurs articles dans la limite de la rubrique ;
   - puis les autres médias, ceux qui ont un article jamais paru dans la rubrique d'abord, puis triés par date de dernière exposition dans ce thème (les plus anciens d'abord), un article chacun, tiré au sort avec une graine `date d'édition + thème + média` (date et heure de l'envoi en heure de l'instance, quel que soit le fuseau du lecteur : elle ne dépend que de l'instant d'envoi) et un poids qui favorise les plus récents (demi-vie de 24 h) : deux lecteurs qui ont les mêmes réglages reçoivent la même sélection ;
   - tri final par date dans la rubrique.
6. **Article de tête** : le premier article avec une image (adresse donnée par le flux), déplacé en tête de sa rubrique et en tête de l'envoi. Le choix ne dépend pas de la copie de l'image : sans copie, l'article reste en tête, sans image (ADR 019).
7. **Découvrir un média** : un média des thèmes du lecteur, qui a une infolettre, que le lecteur ne suit pas en priorité et n'a pas exclu, choisi par rotation.
8. **Envoi vide** : on enregistre l'édition avec le statut `vide` et on n'envoie rien.
9. L'édition et ses éléments sont enregistrés, puis un job d'envoi part dans la file.

Commande `lacrue:preview {email|profil}` : compose sans envoyer et écrit le HTML dans `storage/previews`. C'est l'outil principal pour juger de la qualité pendant le POC.

## Email

- Gabarit Blade en tableaux, une colonne, 600 px, CSS intégré en ligne, version texte générée. Structure : voir les wireframes (lien dans `docs/references.md`).
- Gabarit d'après le design system « La Crue » (T45a, `resources/views/mail/edition.blade.php` et `edition.css`) : polices Space Grotesk et Schibsted Grotesk servies par l'instance (`public/fonts`, en-tête `Access-Control-Allow-Origin`), repli Helvetica Neue puis Arial ; logo en PNG servi par l'instance (`public/img`). Une seule image d'article : celle de l'article de tête, toujours une copie servie par l'instance. Mode sombre et point de rupture mobile dans le `<style>` (non mis en ligne). HTML minifié entre balises : une lettre de 30 articles reste sous les 102 Ko de Gmail. Maquettes : `lacrue:maquette-lettre`.
- Images servies par l'instance (T39, ADR 019) : `lacrue:cache-images` (toutes les 5 minutes) copie à l'avance les images des articles de la fenêtre de fraîcheur la plus longue, les logos et les favicons des médias. Téléchargement par `ImageDownloader` (garde-fou réseau à chaque saut de redirection, IP épinglée, délai de 10 s, 5 Mo au plus coupés pendant le transfert, pas de décompression) ; un ICO est remplacé par le plus grand PNG qu'il contient (`IcoImage`, ADR 029 ; un ICO en BMP seul est refusé) ; type vérifié sur les octets (`ImageInspector` : JPEG, PNG, WebP, GIF ; SVG refusé ; dimensions démesurées refusées) ; allègement par `ImageSlimmer` (avec GD : 1040 px de large au plus, première image d'un GIF, orientation EXIF appliquée, fond de la lettre sous la transparence, JPEG progressif qualité 80, sans métadonnées ; un logo est recadré sur son contenu et entouré d'une marge régulière de la couleur de son fond (`LogoFrame`, un quart du plus petit côté, 8 px au moins), en PNG, et un logo clair sur fond transparent, invisible sur du blanc, est refusé ; un favicon est réduit à 256 px de côté, en PNG avec sa transparence ; sans GD : JPEG ou PNG de 300 Ko au plus, métadonnées retirées par `MetadataStripper`). Copies en base (`image_copies`), servies par `GET /i/{empreinte}.{jpg|png|webp|gif}` (sans session ni cookie, type exact, `nosniff`, cache d'un an, `sandbox`), adresse absolue sur `APP_URL` dans la lettre (`ImageLibrary`). La composition et l'envoi ne téléchargent jamais rien : sans copie, pas d'image. Échec noté, retenté après 6 heures, 3 essais au plus ; un hôte qui ne répond pas laisse ses autres images à la passe suivante. `lacrue:purge-images` (chaque jour à 4 h 20) efface les copies inutilisées depuis `images.retention_days` jours (90, comme les éditions), sauf les logos et les favicons des médias.
- Objet et préentête (`LetterTexts`, d'après le cadre des écrits, revus le 28 novembre 2026) : objet « Mediapart, Narval et 14 autres médias », médias tirés au sort par `EditionViewFactory` (graine : créneau et articles de l'édition, jamais le lecteur), 50 caractères visés, un nom au moins ; préentête « Écologie, social et local : 34 articles ». Titre 1 : « Le niveau monte : 16 médias à lire à la source ». Le bandeau d'édition donne le nombre d'articles. Sommaire : une phrase, quatre rubriques nommées au plus puis « et N autres ».
- En-tête de lettre : un bouton « Partager », à droite du nom (`ShareLink`, `mailto:` sans destinataire, objet et texte déjà écrits, encodés selon la RFC 6068), qui ne mène qu'à la page d'inscription : aucun identifiant, rien n'est compté. Dans la version texte, « Partager … : » et l'adresse de la page d'inscription, en tête.
- En-têtes : `List-Unsubscribe` (lien et mailto), `List-Unsubscribe-Post: List-Unsubscribe=One-Click`, `Expires` calé sur l'envoi suivant. Pour Sweego (ADR 006) : `x-swg-dis-t-o: yes` et des étiquettes sans identifiant d'abonné, ajoutés par configuration.
- Liens d'articles : réécrits en `/r/{code}`, code partagé par article et par jour, sans identifiant d'abonné. Paramètres UTM ajoutés à l'url finale (`utm_source=lacrue&utm_medium=email`).
- Lien « Personnaliser ma lettre » : `/preferences/{cle}`. Lien de désinscription : URL signée.
- Lissage : les envois sont étalés naturellement par les heures choisies ; la file limite en plus le débit par minute (configurable).

## Inscription et préférences

- Formulaire : email, rythme et heures, thèmes, régions, médias payants, médias à écarter, consentement au comptage des clics.
- Protection contre les robots : champ piège, délai minimum de remplissage, limite par IP, refus des domaines jetables (liste locale), vérification MX du domaine.
- La lettre de bienvenue confirme l'inscription (ADR 007) : l'abonné est créé « en attente », la lettre de bienvenue, composée selon ses choix, part tout de suite avec un bouton « Confirmer mon inscription ». Aucune autre lettre tant qu'il n'a pas confirmé, par un bouton sur une page du site (POST, jamais à l'ouverture ni à la visite du lien). Sans confirmation sous 7 jours, l'abonné et ses préférences sont supprimés. Pas de seconde lettre de bienvenue avant 24 heures pour une même adresse en attente. La lettre de bienvenue reprend l'édition du dernier créneau d'envoi des réglages choisis (vide : composée à l'instant) ; rien n'est enregistré à l'envoi ; à la confirmation, ses articles sont enregistrés dans `article_exposures` pour ce créneau, jamais dans `media_exposures` (ADR 012).
- Centre de préférences sans mot de passe via la clé ; mêmes réglages, plus pause, désinscription et suppression des données.
- Programme de bienvenue (`WelcomeProgram`, pur) : les lettres planifiées qui suivent la confirmation portent un encart à la place du titre 1, dans l'ordre annuaire, partager, réseaux (sauté sans compte dans `lacrue.social`), réglages. L'étape vient de `subscribers.welcome_steps_sent`, que `SendEdition` incrémente dans la transaction qui marque l'édition envoyée (une lettre vide ou en échec ne compte pas). Une lettre qui porte « Vous lisez toujours ? » n'a pas d'encart. `lacrue:preview --etape=N` montre un encart. La sélection n'en dépend pas.
- Reconfirmation (T36, ADR 018) : `ReconfirmationCalendar` (pur, jours du calendrier de Paris) dit si le bandeau s'affiche, s'il faut mettre en pause, s'il faut effacer. Bandeau en tête des lettres planifiées à partir du 60e jour après la dernière confirmation (`last_reconfirmed_at`, ou `confirmed_at`) ; lien signé `/je-lis-toujours/{abonné}` vers une page à bouton (POST), comme l'ADR 007. `lacrue:send-due` note la première lettre qui pose la question (`reconfirmation_asked_at`) ; `lacrue:reconfirmations`, chaque jour à 5 h, met en pause 30 jours après (`reconfirmation_paused_at`, dernier message par la file `SendReconfirmationPause`) et efface 6 mois après le début de la pause. Toute action enregistrée par un bouton du centre de préférences vaut réponse. Ni la lettre de bienvenue ni `lacrue:preview` ne portent le bandeau ; la sélection n'en dépend pas.

## Mesure

`GET /r/{code}` : incrémente `click_counts` (média, jour), puis redirige en 302 vers l'url cible. Aucun cookie, aucun journal d'IP conservé au-delà des journaux techniques du serveur. Les clics des robots de sécurité des messageries sont filtrés au mieux, sans rien rattacher à un abonné : signatures de robots connues dans le user-agent, préchargements (en-têtes `Sec-Purpose`, `Purpose`, `X-Moz`) et toute requête autre que GET (`ClickCounter::countable`) ; aucune liste d'adresses IP.

Rapport mensuel aux médias (T38, ADR 020) : la fiche publique de chaque média repris (`/medias/{slug}#rapport`) donne, par mois civil en heure de Paris (`media_report.months`, 6 par défaut, le mois en cours marqué « en cours »), les clics vers ses articles et vers son infolettre (somme de `click_counts`) et le nombre de lettres envoyées où il est paru (`media_monthly_stats`, tenu par `App\Domain\Reports\MonthlyLetterCounter` dans la transaction qui marque l'édition envoyée, une fois par lettre et par média). Sous `media_report.min_count` (10 par défaut), un nombre s'affiche « moins de 10 », zéro compris ; aucun total n'est publié. Calcul sans base dans `MonthlyReportBuilder` ; lecture des compteurs dans `MediaReports` ; liste de tous les médias pour un mois et liens à envoyer dans `/admin/rapports`.

## Configuration d'une instance

`config/lacrue.php` (surchargé par `.env`) : nom de l'instance, adresse d'expédition, domaine des liens, thèmes et leur ordre, pays et régions proposés, volumes proposés, couleurs et logos, textes du mot d'accueil. La liste des médias s'amorce depuis un CSV (`lacrue:import-medias data/medias.csv`) ; ensuite la base fait foi (ADR 014) : relancé, l'import crée les médias absents et ne remplit qu'un champ vide des autres, en signalant les désaccords. `lacrue:export-medias` réécrit le fichier depuis la base. Chaque modification (administration, serveur MCP, commande) passe par `MediaEditor`, `MediaSettings` ou `FeedEditor` et est notée dans le journal `admin_changes`. Fiche d'un média dans l'administration : `/admin/medias/{id}/modifier` (`MediaEditController`, liens depuis « Suivi » et « Médias ») règle l'identité (nom, site, présentation, pays, région, zones, réseau), les thèmes par défaut, le logo, le favicon, les réseaux, l'infolettre, les pages de don et d'abonnement et le statut payant ; le contrôleur ne fait que mettre le formulaire en forme, `MediaEditor::update()` puis `MediaEditor::settings()` valident et journalisent, dans une seule transaction. Toute requête sortante passe le garde-fou `App\Domain\Network\OutboundUrlGuard`. Serveur MCP d'administration (ADR 015) : `routes/ai.php`, `app/Mcp` (serveur, outils, guides), OAuth par Passport ; les outils appellent les mêmes services que l'administration, et écrivent à blanc sans `apply=true`. Mots du dictionnaire en base (`theme_words`, ADR 016). Logo d'un média : adresse d'image (`logo_url`, administration « Suivi » et outil MCP `update-media`), copiée dès l'enregistrement (file d'attente, `CopyMediaImage`), recadrée avec une marge et servie par l'instance sur sa fiche publique ; favicon (`favicon_url`), copié de la même façon, gardé pour la lettre (ADR 019). Suivi interne des revues de fiche (jamais publié) : résultat de la vérification d'indépendance (`independence_status`, enum `IndependenceStatus`), sa date (`independence_checked_at`) et la date de la dernière revue (`reviewed_at`), écrits par `MediaEditor` (administration « Suivi », partie « Suivi des revues », et `update-media`), lus par `get-media` et `search-media` (filtres `independence`, `reviewed_before`, `missing: reviewed`) et par les onglets « Indépendance » de la page « Suivi » ; le détail reste dans `team_note`. Chaînes YouTube, SoundCloud, Vimeo ou Dailymotion des réseaux qu'aucun flux ne lit : signalées sur la page « Suivi » et par `get-media` (`unfollowed_channels`, `UnfollowedChannels`, ADR 029), jamais en public. `MediaEditor::INTERNAL_FIELDS` liste ces champs internes ; ni la fiche publique, ni l'annuaire, ni le JSON-LD, ni `lacrue:export-medias` ne les montrent (`tests/Feature/MediaIndependenceTest.php`). Opérations de masse : `docs/operations-de-masse.md`.

## Tests

- Tests unitaires sur le cœur : normalisation, classement, règle de diversité, construction de l'objet. Le tirage doit être déterministe pour une graine donnée.
- Tests de collecte sur des flux enregistrés (fixtures) : un WordPress, un SPIP, un Atom, un flux sans catégories, un flux aux dates désordonnées.
- Un test de bout en bout : import, collecte sur fixtures, inscription, composition, envoi vers un faux SMTP (Mailpit en local).

## Déploiement du POC

L'instance La Crue est déployée sur **Clever Cloud**, sous le domaine **lacrue.media** (ADR 005, détail dans `docs/deploiement-clever-cloud.md`) :

- application PHP native de Clever Cloud (pas de Docker en production), webroot `public/` ;
- base **PostgreSQL** (add-on Clever Cloud) : le disque d'une application Clever Cloud est effacé à chaque déploiement, et SQLite en mode WAL ne fonctionne pas sur un disque réseau ;
- planificateur par `clevercloud/cron.json` et `clevercloud/cron.sh` (chaque minute, environnement chargé par `bash -l`), worker de file par `CC_WORKER_COMMAND` (relancé après chaque arrêt), migrations et données de départ en fin de build ;
- journaux sur la sortie d'erreur, sessions, cache et file en base ;
- un sous-domaine d'envoi dédié de lacrue.media avec SPF, DKIM et DMARC alignés, Sweego en relais SMTP (ADR 006), suivi Sweego désactivé.

SQLite reste la base par défaut du logiciel : une autre instance sur un serveur de base s'installe avec Docker (`docker compose up`) ou à la main. Mailpit pour le développement.

## Questions encore ouvertes côté technique

- Sous-domaine d'envoi exact sous lacrue.media, et adresse d'expédition.
- Licence : AGPL envisagée, à confirmer avant de publier le dépôt.
- Dictionnaire de lieux : liste maison retenue pour le POC (`data/lieux.json`, T11). Les données ouvertes de l'INSEE resteraient possibles pour les communes, au prix d'homonymes nombreux.
