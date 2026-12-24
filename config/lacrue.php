<?php

declare(strict_types=1);

/*
| Configuration d'une instance LaCrue. Une autre instance change ces valeurs
| (ou les variables d'environnement) sans toucher au code.
| Thèmes et régions sont lus dans les fichiers de data/ : ils ne sont pas recopiés ici.
*/

$readJson = static function (string $path): array {
    $json = is_file($path) ? file_get_contents($path) : false;

    return $json === false ? [] : (array) json_decode($json, true);
};

$dictionaryPath = env('LACRUE_DICTIONARY_PATH', base_path('data/dictionnaire.json'));
$placesPath = env('LACRUE_PLACES_PATH', base_path('data/lieux.json'));

return [

    // Nom affiché dans l'interface et les emails.
    'instance_name' => (env('LACRUE_INSTANCE_NAME') ?: 'La Crue'),

    // Qui porte l'instance, dit dans le pied de page du site, l'inscription et la lettre
    // (« porté par l’équipe de Badsender »), avec une précision facultative pour la lettre.
    'publisher' => (env('LACRUE_PUBLISHER') ?: 'l’équipe de Badsender'),
    'publisher_description' => env('LACRUE_PUBLISHER_DESCRIPTION', 'des spécialistes de l’email'),

    // Domaine public de l'instance (site, préférences, redirections /r/{code}).
    'domain' => (env('LACRUE_DOMAIN') ?: 'lacrue.media'),

    // Comptes de l'instance sur les réseaux sociaux (pied de page du site, programme de bienvenue),
    // dans l'ordre d'affichage. Adresses https:// publiques, sans paramètre de suivi ; un réseau
    // vide n'est pas affiché, et l'encart disparaît si aucun compte n'est renseigné.
    'social' => [
        'Mastodon' => env('LACRUE_SOCIAL_MASTODON'),
        'Bluesky' => env('LACRUE_SOCIAL_BLUESKY'),
        'Instagram' => env('LACRUE_SOCIAL_INSTAGRAM'),
        'LinkedIn' => env('LACRUE_SOCIAL_LINKEDIN'),
        'Facebook' => env('LACRUE_SOCIAL_FACEBOOK'),
        'WhatsApp' => env('LACRUE_SOCIAL_WHATSAPP'),
    ],

    // Code source du logiciel, lié depuis le pied de page du site. Une instance qui modifie
    // le logiciel indique ici l'adresse de sa propre version.
    'source_url' => (env('LACRUE_SOURCE_URL') ?: 'https://github.com/Badsender-com/lacrue'),

    // Adresse de contact publique de l'instance (fiches des médias, robot de collecte).
    'contact_email' => (env('LACRUE_CONTACT_EMAIL') ?: 'contact@lacrue.media'),

    // Bandeau « le service change vite, des bugs sont possibles » sur les pages publiques et
    // dans les emails (T43). À couper quand l'instance est stable.
    'beta_notice' => (bool) env('LACRUE_BETA_NOTICE', true),

    // Fuseau dans lequel les heures d'envoi sont choisies et affichées (stockage en UTC).
    'timezone' => (env('LACRUE_TIMEZONE') ?: 'Europe/Paris'),

    // Fuseaux proposés au lecteur (T41, ADR 022), dans l'ordre de la liste : identifiant IANA =>
    // libellé et « heure de … » affiché dans la lettre. Le centre de préférences propose en plus
    // tous les fuseaux IANA (« Autre fuseau ») ; toute autre valeur est refusée.
    'timezones' => [
        'Europe/Paris' => ['label' => 'France métropolitaine', 'short' => 'heure de Paris'],
        'Europe/Brussels' => ['label' => 'Belgique', 'short' => 'heure de Bruxelles'],
        'Europe/Zurich' => ['label' => 'Suisse', 'short' => 'heure de Genève'],
        'America/Toronto' => ['label' => 'Québec (Montréal)', 'short' => 'heure de Montréal'],
        'Africa/Tunis' => ['label' => 'Tunisie (Tunis)', 'short' => 'heure de Tunis'],
        'Africa/Algiers' => ['label' => 'Algérie (Alger)', 'short' => 'heure d’Alger'],
        'Africa/Casablanca' => ['label' => 'Maroc (Casablanca)', 'short' => 'heure de Casablanca'],
        'America/Guadeloupe' => ['label' => 'Guadeloupe', 'short' => 'heure de la Guadeloupe'],
        'America/Martinique' => ['label' => 'Martinique', 'short' => 'heure de la Martinique'],
        'America/Cayenne' => ['label' => 'Guyane', 'short' => 'heure de la Guyane'],
        'Indian/Reunion' => ['label' => 'La Réunion', 'short' => 'heure de La Réunion'],
        'Indian/Mayotte' => ['label' => 'Mayotte', 'short' => 'heure de Mayotte'],
    ],

    // Fuseau par défaut déduit d'une région cochée (outre-mer) ; une région absente d'ici compte
    // pour le fuseau de l'instance. Voir aussi « timezone » dans « countries ».
    'region_timezones' => [
        'guadeloupe' => 'America/Guadeloupe',
        'martinique' => 'America/Martinique',
        'guyane' => 'America/Cayenne',
        'la-reunion' => 'Indian/Reunion',
        'mayotte' => 'Indian/Mayotte',
    ],

    'data' => [
        'medias' => env('LACRUE_MEDIAS_PATH', base_path('data/medias.csv')),
        'medias_without_feed' => env('LACRUE_MEDIAS_WITHOUT_FEED_PATH', base_path('data/medias-sans-flux.csv')),
        'dictionary' => $dictionaryPath,
        'places' => $placesPath,
        'category_mappings' => env('LACRUE_MAPPINGS_PATH', base_path('data/correspondances-proposees.csv')),
        'disposable_domains' => env('LACRUE_DISPOSABLE_DOMAINS_PATH', base_path('data/domaines-jetables.txt')),
    ],

    // slug => libellé, dans l'ordre du dictionnaire.
    'themes' => array_column($readJson($dictionaryPath)['themes'] ?? [], 'label', 'slug'),

    // Territoires proposés au lecteur. « codes » : valeurs de la colonne pays des médias.
    // « timezone » : fuseau proposé par défaut quand ce territoire est le seul coché (T41) ;
    // null quand le territoire en couvrirait plusieurs.
    // Un pays par case, rangés par ordre alphabétique : aucun pays n'est mis devant les autres (ADR 048).
    'countries' => [
        'dz' => ['label' => 'Algérie', 'codes' => ['DZ'], 'timezone' => 'Africa/Algiers'],
        'be' => ['label' => 'Belgique', 'codes' => ['BE'], 'timezone' => 'Europe/Brussels'],
        'fr' => ['label' => 'France', 'codes' => ['FR'], 'timezone' => 'Europe/Paris'],
        'ma' => ['label' => 'Maroc', 'codes' => ['MA'], 'timezone' => 'Africa/Casablanca'],
        'qc' => ['label' => 'Québec', 'codes' => ['QC'], 'timezone' => 'America/Toronto'],
        'ch' => ['label' => 'Suisse', 'codes' => ['CH'], 'timezone' => 'Europe/Zurich'],
        'tn' => ['label' => 'Tunisie', 'codes' => ['TN'], 'timezone' => 'Africa/Tunis'],
    ],

    // Nom affiché des valeurs de la colonne pays des médias.
    'country_labels' => [
        'FR' => 'France', 'BE' => 'Belgique', 'CH' => 'Suisse', 'QC' => 'Québec',
        'TN' => 'Tunisie', 'MA' => 'Maroc', 'DZ' => 'Algérie', 'INT' => 'International', 'EU' => 'Union européenne',
    ],

    // slug => libellé ; une rubrique locale par région choisie.
    'regions' => array_column($readJson($placesPath)['regions'] ?? [], 'label', 'slug'),

    // Lecture des flux (T05). Le user-agent nomme le projet et donne un contact,
    // pour qu'un média puisse nous joindre plutôt que nous bloquer.
    'fetch' => [
        'contact' => (env('LACRUE_CONTACT_EMAIL') ?: 'contact@lacrue.media'),
        'user_agent' => env('LACRUE_USER_AGENT', 'LaCrue/0.1 (+https://'.(env('LACRUE_DOMAIN') ?: 'lacrue.media').'; '.(env('LACRUE_CONTACT_EMAIL') ?: 'contact@lacrue.media').')'),
        'timeout' => (int) env('LACRUE_FETCH_TIMEOUT', 20),
        'connect_timeout' => (int) env('LACRUE_FETCH_CONNECT_TIMEOUT', 10),
        'max_redirects' => 5,
        'max_bytes' => 10 * 1024 * 1024,
        // Au-delà de ce nombre d'erreurs consécutives, le flux est signalé dans l'administration.
        'error_threshold' => (int) env('LACRUE_FETCH_ERROR_THRESHOLD', 3),
        // Un flux sans nouvel article depuis ce nombre de jours est dit muet.
        'silent_after_days' => (int) env('LACRUE_FEED_SILENT_DAYS', 183),
        // Relève adaptative (T40, ADR 021) : l'intervalle de chaque flux suit son rythme, par paliers,
        // entre une borne basse et une borne haute (jamais sous 5 minutes, par respect des serveurs).
        'interval' => [
            'min_minutes' => (int) env('LACRUE_FETCH_MIN_MINUTES', 15),
            'max_minutes' => (int) env('LACRUE_FETCH_MAX_MINUTES', 720),
            // Paliers possibles ; seuls ceux compris entre les bornes servent (les bornes en sont toujours).
            'steps' => [15, 30, 60, 120, 240, 360, 720, 1440],
            // Intervalle d'un flux ajouté (import, administration) avant sa première lecture.
            'initial_minutes' => (int) env('LACRUE_FETCH_INITIAL_MINUTES', 360),
            // Historique regardé pour mesurer le rythme d'un flux.
            'history_days' => (int) env('LACRUE_FETCH_HISTORY_DAYS', 7),
            // Pour espacer d'un palier, il faut ce nombre de lectures de suite qui le permettent.
            'slower_after_reads' => (int) env('LACRUE_FETCH_SLOWER_AFTER_READS', 3),
            // Reprise après erreur : l'attente double à chaque échec, jusqu'à ce plafond
            // (ou l'intervalle normal du flux s'il est plus long).
            'error_max_minutes' => (int) env('LACRUE_FETCH_ERROR_MAX_MINUTES', 360),
            // Attente demandée par le serveur (en-tête Retry-After) : respectée jusqu'à ce plafond.
            'retry_after_max_minutes' => (int) env('LACRUE_FETCH_RETRY_AFTER_MAX_MINUTES', 1440),
        ],
    ],

    // Fraîcheur des articles (ADR 008) : fenêtre en jours par rythme, demi-vie du poids de tirage.
    'freshness' => [
        'window_days' => [
            'daily' => (int) env('LACRUE_FRESHNESS_DAILY_DAYS', 3),
            'twice_daily' => (int) env('LACRUE_FRESHNESS_TWICE_DAILY_DAYS', 3),
            'weekly' => (int) env('LACRUE_FRESHNESS_WEEKLY_DAYS', 10),
        ],
        'half_life_hours' => (float) env('LACRUE_FRESHNESS_HALF_LIFE_HOURS', 24),
    ],

    // Sélection : part des places de chaque rubrique toujours tirée au sort parmi les médias non
    // prioritaires, même si le lecteur suit beaucoup de médias en priorité (au moins une place dès
    // qu'une rubrique en a deux).
    'selection' => [
        'random_share_percent' => (int) env('LACRUE_SELECTION_RANDOM_SHARE_PERCENT', 33),
        // Média suivi en priorité : toujours présent et en premier, mais au plus N articles par rubrique
        // (les autres médias : un seul) et environ N % de la lettre ; au-delà, il redevient un média comme
        // les autres. Simulations du 23 novembre 2026 : sans plafond, un média prolifique (Mediapart)
        // prenait 40 % de la lettre.
        'priority_max_per_section' => (int) env('LACRUE_SELECTION_PRIORITY_MAX_PER_SECTION', 2),
        'priority_letter_share_percent' => (int) env('LACRUE_SELECTION_PRIORITY_LETTER_SHARE_PERCENT', 15),
        // Langues des articles repris dans les lettres (ADR 026), codes sur deux lettres séparés par des
        // virgules ; un article de langue inconnue passe toujours. Vide : toutes les langues.
        'languages' => array_values(array_filter(array_map('trim', explode(',', (string) env('LACRUE_SELECTION_LANGUAGES', 'fr'))))),
    ],

    // Désinscription par email (ADR 011) : List-Unsubscribe propose lacrue-unsub+<numéro>.<empreinte>@<domaine>,
    // une boîte relevée chaque heure en IMAP (lacrue:process-unsubscribe-mail). Sans hôte IMAP,
    // pas d'adresse dans l'en-tête : seul le lien en un clic est proposé.
    'unsubscribe_mail' => [
        'address' => env('LACRUE_UNSUBSCRIBE_MAILBOX', 'lacrue-unsub@'.(env('LACRUE_DOMAIN') ?: 'lacrue.media')),
        'imap' => [
            'host' => env('LACRUE_UNSUBSCRIBE_IMAP_HOST', ''),
            'port' => (int) env('LACRUE_UNSUBSCRIBE_IMAP_PORT', 993),
            'encryption' => env('LACRUE_UNSUBSCRIBE_IMAP_ENCRYPTION', 'ssl'),
            'username' => env('LACRUE_UNSUBSCRIBE_IMAP_USERNAME', ''),
            'password' => env('LACRUE_UNSUBSCRIBE_IMAP_PASSWORD', ''),
            'folder' => env('LACRUE_UNSUBSCRIBE_IMAP_FOLDER', 'INBOX'),
        ],
    ],
    // Rebonds temporaires (T35) : l'abonné est effacé après des rebonds sur N jours différents
    // en M jours. Les rebonds définitifs et les plaintes effacent tout de suite.
    'delivery' => [
        'soft_bounce_days' => (int) env('LACRUE_SOFT_BOUNCE_DAYS', 5),
        'soft_bounce_window_days' => (int) env('LACRUE_SOFT_BOUNCE_WINDOW_DAYS', 30),
    ],
    // Reconfirmation (T36, ADR 018) : bandeau « Vous lisez toujours ? » en tête de lettre à partir de
    // N jours après la dernière confirmation ; sans clic N jours après la première lettre qui l'a
    // posé, pause et dernier message ; adresse effacée N mois après le début de cette pause.
    'reconfirm' => [
        'banner_after_days' => (int) env('LACRUE_RECONFIRM_BANNER_AFTER_DAYS', 60),
        'pause_after_days' => (int) env('LACRUE_RECONFIRM_PAUSE_AFTER_DAYS', 30),
        'erase_after_months' => (int) env('LACRUE_RECONFIRM_ERASE_AFTER_MONTHS', 6),
    ],
    'mail' => [
        // x-campaign-id, x-campaign-type et x-campaign-tags (classement Sweego, Feedback-ID par type
        // de lettre), ignorés par un autre SMTP.
        'campaign_headers' => filter_var(env('LACRUE_MAIL_CAMPAIGN_HEADERS', true), FILTER_VALIDATE_BOOLEAN),
    ],

    // Envois planifiés (T22) : débit maximum de la file, et rattrapage d'une passe manquée
    // (une heure d'envoi passée depuis moins de N minutes et pas encore envoyée part quand même).
    'send' => [
        'per_minute' => (int) env('LACRUE_SEND_PER_MINUTE', 300),
        'catch_up_minutes' => (int) env('LACRUE_SEND_CATCH_UP_MINUTES', 15),
        // Envois en échec (failed_jobs, avec l'adresse) effacés après ce nombre d'heures.
        'failed_retention_hours' => (int) env('LACRUE_SEND_FAILED_RETENTION_HOURS', 168),
        // Éditions envoyées (ce que chaque abonné a reçu) effacées après ce nombre de jours.
        'editions_retention_days' => (int) env('LACRUE_SEND_EDITIONS_RETENTION_DAYS', 90),
        // Liens comptés (/r/{code}, sans rien sur l'abonné) effacés après ce nombre de jours : au-delà,
        // le lien d'une vieille lettre mène à la page « Ce lien n'est plus valable ».
        'links_retention_days' => (int) env('LACRUE_SEND_LINKS_RETENTION_DAYS', 365),
    ],

    // Rapport mensuel aux médias (T38, ADR 020), publié sur la fiche de chaque média repris
    // (/medias/{slug}#rapport) : clics vers ses articles, vers son infolettre, lettres où il est paru.
    // Un nombre sous le seuil s'affiche « moins de N » (0 compris), pour qu'aucun chiffre ne désigne
    // un lecteur ; le seuil ne descend pas sous 1. Les mois montrés : le mois en cours et les N-1 d'avant.
    'media_report' => [
        'min_count' => (int) env('LACRUE_MEDIA_REPORT_MIN_COUNT', 10),
        'months' => (int) env('LACRUE_MEDIA_REPORT_MONTHS', 6),
    ],

    // Images servies par l'instance (T39, ADR 019) : image de l'article de tête et logos des médias,
    // copiés à l'avance par lacrue:cache-images, jamais chargés chez le média à l'ouverture de la lettre.
    'images' => [
        'timeout' => (int) env('LACRUE_IMAGES_TIMEOUT', 10),
        'connect_timeout' => (int) env('LACRUE_IMAGES_CONNECT_TIMEOUT', 5),
        'max_redirects' => 3,
        // Fichier lu au plus (coupé pendant le transfert au-delà).
        'max_bytes' => 5 * 1024 * 1024,
        // Image refusée au-delà (une petite image peut annoncer des dimensions énormes).
        'max_pixels' => 25_000_000,
        // Largeur de la copie : 520 px affichés dans la lettre, le double pour les écrans denses.
        'max_width' => 1040,
        'jpeg_quality' => 80,
        // Sans l'extension GD : original gardé seulement s'il pèse moins que ce plafond.
        'max_original_bytes' => 300 * 1024,
        // Échec : nouvel essai au plus tôt après N heures, au plus M essais.
        'retry_after_hours' => 6,
        'max_attempts' => 3,
        // Une passe copie au plus N images et s'arrête après N secondes (le reste attend la suivante).
        'per_pass' => 200,
        'pass_seconds' => 240,
        // Copies effacées N jours après la dernière édition qui les a utilisées (comme les éditions).
        'retention_days' => (int) env('LACRUE_IMAGES_RETENTION_DAYS', (int) env('LACRUE_SEND_EDITIONS_RETENTION_DAYS', 90)),
    ],

    // Réputation des domaines (T37, ADR 047) : les domaines des articles, des sites et des infolettres
    // sont vérifiés à l'avance, par DNS, sur des listes de domaines de spam ; un domaine inscrit ne
    // part plus dans les lettres. Vide (LACRUE_REPUTATION_LISTS=) : aucune vérification.
    'reputation' => [
        'lists' => array_values(array_filter(array_map('trim', explode(',', (string) env('LACRUE_REPUTATION_LISTS', 'spamhaus-dbl,surbl,uribl'))))),
        // Un résultat est gardé N heures ; une liste qui n'a pas répondu est réessayée après M minutes.
        'ttl_hours' => (int) env('LACRUE_REPUTATION_TTL_HOURS', 6),
        'retry_minutes' => 60,
        // Une passe vérifie au plus N domaines et s'arrête après N secondes (le reste attend la suivante).
        'per_pass' => 300,
        'pass_seconds' => 240,
        // Domaines suivis : articles collectés depuis N jours (la plus longue fenêtre de fraîcheur).
        'article_days' => 10,
        // Domaines plus vérifiés depuis N jours (plus aucun article, média retiré) : effacés.
        'forget_days' => 30,
    ],

    // Nombres maximum d'articles par envoi proposés au lecteur.
    'volumes' => [10, 20, 30],

    // Retours des testeurs (T27) : formulaire anonyme sur /retour. Le lien en pied de lettre n'apparaît
    // que pendant un test ; les retours sont effacés après N jours (docs/vie-privee.md).
    'feedback' => [
        'link_in_letters' => filter_var(env('LACRUE_FEEDBACK_LINK', false), FILTER_VALIDATE_BOOLEAN),
        'retention_days' => (int) env('LACRUE_FEEDBACK_RETENTION_DAYS', 180),
        'max_length' => 2000,
        'per_minute' => 5,
        'per_day' => 30,
    ],

    // Journal des modifications de l'administration et du serveur MCP (ADR 014) : nom de la personne
    // qui modifie, jamais de donnée d'abonné. Effacé après N jours (docs/vie-privee.md).
    'admin_journal' => [
        'retention_days' => (int) env('LACRUE_ADMIN_JOURNAL_RETENTION_DAYS', 365),
    ],

    // Navigateurs de confiance de l'administration (ADR 039) : après un second facteur réussi,
    // la case « Faire confiance à ce navigateur » le saute pendant N jours (0 : pas de case).
    // Le mot de passe reste toujours demandé.
    'admin_trusted_browsers' => [
        'days' => (int) env('LACRUE_ADMIN_TRUSTED_BROWSER_DAYS', 30),
    ],

    // Inscription (T18) : heures d'envoi proposées (heure de l'instance, toutes les 30 minutes),
    // et valeurs déjà choisies dans le formulaire.
    'signup' => [
        'hours' => array_map(
            static fn (int $minutes): string => sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60),
            range(6 * 60, 22 * 60, 30),
        ),
        'default_times' => ['07:00', '18:30'],
        'default_weekly_day' => 6,
        'default_max_items' => 20,

        // Bienvenue qui confirme (ADR 007) : inscription non confirmée effacée après N jours,
        // pas de seconde lettre de bienvenue avant N heures.
        'pending_days' => (int) env('LACRUE_SIGNUP_PENDING_DAYS', 7),
        'welcome_cooldown_hours' => (int) env('LACRUE_SIGNUP_WELCOME_COOLDOWN_HOURS', 24),

        // Protections contre les robots (T19).
        'check_mx' => filter_var(env('LACRUE_SIGNUP_CHECK_MX', true), FILTER_VALIDATE_BOOLEAN),
        'min_seconds' => (int) env('LACRUE_SIGNUP_MIN_SECONDS', 3),
        'max_seconds' => (int) env('LACRUE_SIGNUP_MAX_SECONDS', 86400),
        'per_minute' => (int) env('LACRUE_SIGNUP_PER_MINUTE', 10),
        'per_day' => (int) env('LACRUE_SIGNUP_PER_DAY', 50),

        // Plafond de l'instance entière, toutes IP confondues (T46) : au-delà, les nouvelles
        // inscriptions sont refusées jusqu'à l'heure ou au jour suivant. Large pour ne pas gêner
        // un afflux réel, assez bas pour qu'un robot ne fasse pas partir des milliers de lettres.
        'global_per_hour' => (int) env('LACRUE_SIGNUP_GLOBAL_PER_HOUR', 200),
        'global_per_day' => (int) env('LACRUE_SIGNUP_GLOBAL_PER_DAY', 1000),
    ],

];
