<?php

declare(strict_types=1);

/*
| Textes du diagnostic des flux (T29), affichés sur la fiche publique de chaque média (T31)
| et repris dans la campagne de contact. Lecteurs visés : les responsables des médias, pas
| forcément techniciens. Vouvoiement, phrases simples, pas de jargon sans explication.
|
| criteria.{critère}.label : nom du critère.
| criteria.{critère}.{cas}.text : ce qu'on a constaté (« :items » est remplacé par un nombre).
| criteria.{critère}.{cas}.advice : ce que le média peut faire (vide quand il n'y a rien à faire).
|
| À relire par l'équipe avant publication. Une autre instance peut adapter ce fichier.
*/

return [

    'status' => [
        'included' => 'Repris dans les lettres',
        'included_with_issues' => 'Repris, avec des points à améliorer',
        'not_included' => 'Pas encore repris',
    ],

    'levels' => [
        'good' => 'Bon',
        'improve' => 'À améliorer',
        'blocking' => 'Bloquant',
        'info' => 'À savoir',
    ],

    'not_observed' => [
        'text' => 'Nous n’avons pas encore pu observer ce point : le flux n’a pas été lu en entier depuis la mise en place du diagnostic.',
        'advice' => '',
    ],

    'platform' => [
        'text' => 'Ce flux est fabriqué par :platform : ce point dépend de la plateforme, pas de vous. Nous ne le comptons pas dans la note.',
        'advice' => '',
    ],

    'criteria' => [

        'feed' => [
            'label' => 'Flux RSS',
            'missing' => [
                'text' => 'Nous n’avons pas trouvé de flux RSS ou Atom pour ce média. Sans flux, nous ne pouvons pas reprendre ses articles.',
                'advice' => 'Un flux RSS est une adresse qui liste vos derniers articles dans un format lisible par les logiciels. La plupart des outils de publication en proposent un (WordPress : votre-site/feed/ ; SPIP : spip.php?page=backend). Activez-le, indiquez-le dans l’en-tête de vos pages, puis écrivez-nous son adresse.',
            ],
            'inactive' => [
                'text' => 'Nous ne lisons plus ce flux : nous l’avons désactivé, parce qu’il ne permettait pas de reprendre vos articles.',
                'advice' => 'Le relevé technique ci-dessous dit ce que nous avons constaté. Si le flux a été corrigé, ou si vous en avez un autre, écrivez-nous son adresse.',
            ],
        ],

        'readable' => [
            'label' => 'Flux lisible',
            'ok' => ['text' => 'Votre flux se lit sans erreur.', 'advice' => ''],
            'not_read' => ['text' => 'Nous n’avons pas encore lu votre flux.', 'advice' => ''],
            'intermittent' => [
                'text' => 'Nos dernières lectures ont échoué (:errors de suite). Cela peut venir d’une panne passagère de votre site.',
                'advice' => 'Si cela dure, vérifiez que l’adresse de votre flux s’ouvre bien dans un navigateur.',
            ],
            'bot_wall' => [
                'text' => 'Une protection anti-robots (Anubis, Cloudflare ou celle de votre hébergeur) répond à la place de votre flux par une page de vérification. Nous ne pouvons pas en lire les articles, et les applications de lecture de flux non plus.',
                'advice' => 'Pour les personnes qui gèrent votre site : laissez passer l’adresse du flux (et les fichiers .xml ou /feed/) dans les réglages de la protection. Un flux est fait pour être lu par des programmes.',
            ],
            'html_page' => [
                'text' => 'L’adresse de votre flux renvoie une page web, et non un flux RSS. Nous ne pouvons pas en lire les articles.',
                'advice' => 'Le flux a sans doute changé d’adresse, ou une extension (cache, sécurité, page de consentement) s’interpose. Ouvrez l’adresse dans un navigateur : vous devez voir une liste d’articles en XML. Envoyez-nous la bonne adresse si elle a changé.',
            ],
            'not_found' => [
                'text' => 'L’adresse de votre flux n’existe plus (erreur :status).',
                'advice' => 'Indiquez-nous la nouvelle adresse de votre flux. Si possible, redirigez l’ancienne vers la nouvelle : les autres lecteurs de votre flux en profiteront aussi.',
            ],
            'empty_body' => [
                'text' => 'Votre serveur répond, mais le flux est vide.',
                'advice' => 'Vérifiez dans votre outil de publication que le flux est activé et qu’il contient vos derniers articles.',
            ],
            'invalid_xml' => [
                'text' => 'Votre flux contient une erreur de syntaxe qui empêche de le lire : un caractère interdit, une balise mal fermée ou un fichier coupé.',
                'advice' => 'Passez l’adresse de votre flux dans un validateur (validator.w3.org/feed) : il indique la ligne en cause. Le problème vient souvent d’une extension ou d’un caractère spécial dans un titre.',
            ],
            'unreachable' => [
                'text' => 'Votre serveur ne répond pas quand nous lisons le flux (:errors tentatives de suite).',
                'advice' => 'Vérifiez que votre site est en ligne. Si un pare-feu bloque les lectures automatiques, autorisez notre robot : il s’annonce comme « LaCrue » et lit votre flux au plus toutes les :fetch_minutes min.',
            ],
            'forbidden' => [
                'text' => 'Votre serveur refuse de nous donner le flux (erreur :status).',
                'advice' => 'Un pare-feu ou un service anti-robots bloque sans doute les lectures automatiques. Autorisez notre robot, qui s’annonce comme « LaCrue ».',
            ],
            'other' => [
                'text' => 'Nos dernières lectures de votre flux ont échoué (:errors de suite).',
                'advice' => 'Écrivez-nous : nous vous dirons ce que nous voyons de notre côté.',
            ],
        ],

        'alive' => [
            'label' => 'Publications récentes',
            'ok' => ['text' => 'Dernier article le :last ; :count articles publiés ces 30 derniers jours.', 'advice' => ''],
            'unknown' => ['text' => 'Nous ne connaissons pas encore la date de votre dernier article.', 'advice' => ''],
            'slow' => [
                'text' => 'Votre dernier article date du :last (il y a :days jours).',
                'advice' => 'Si vous publiez toujours, vérifiez que vos nouveaux articles apparaissent bien dans le flux.',
            ],
            'silent' => [
                'text' => 'Votre flux n’a rien publié depuis le :last (il y a :days jours). Nous ne reprenons pas un flux inactif depuis plus de :silent_days jours.',
                'advice' => 'Si vous publiez toujours, votre flux n’est sans doute plus à jour, ou il a changé d’adresse : indiquez-nous la bonne.',
            ],
            'empty' => [
                'text' => 'Votre flux ne contient aucun article.',
                'advice' => 'Vérifiez dans votre outil de publication que le flux liste bien vos derniers articles.',
            ],
        ],

        'depth' => [
            'label' => 'Nombre d’articles dans le flux',
            'ok' => ['text' => 'Votre flux contient vos :items derniers articles.', 'advice' => ''],
            'few' => [
                'text' => 'Votre flux ne contient que :items articles. Si vous en publiez plusieurs entre deux de nos lectures, certains peuvent nous échapper.',
                'advice' => 'Réglez votre flux pour qu’il liste au moins vos 10 à 20 derniers articles.',
                'advice_wordpress' => 'Réglez votre flux pour qu’il liste au moins vos 10 à 20 derniers articles (WordPress : Réglages, Lecture).',
            ],
            'losing' => [
                'text' => 'Votre flux contient :items articles, mais vous en publiez parfois davantage entre deux de nos lectures, même rapprochées : certains nous échappent.',
                'advice' => 'Réglez votre flux pour qu’il liste au moins vos 20 à 30 derniers articles.',
                'advice_wordpress' => 'Réglez votre flux pour qu’il liste au moins vos 20 à 30 derniers articles (WordPress : Réglages, Lecture).',
            ],
            'full_day' => [
                'text' => 'Votre flux contient :items articles, et certains jours vous en publiez autant ou davantage (:busiest au plus) : le flux ne couvre alors qu’une journée, et les articles mis en ligne d’un coup peuvent en sortir avant que nous les lisions.',
                'advice' => 'Réglez votre flux pour qu’il liste au moins vos 20 à 30 derniers articles.',
                'advice_wordpress' => 'Réglez votre flux pour qu’il liste au moins vos 20 à 30 derniers articles (WordPress : Réglages, Lecture, « Les flux de syndication affichent les plus récents »).',
                'advice_spip' => 'Réglez votre flux pour qu’il liste au moins vos 20 à 30 derniers articles (SPIP : la boucle du squelette backend.html, critère {0,30}).',
            ],
            'busy_day' => [
                'text' => 'Votre flux contient :items articles, mais vous en publiez jusqu’à :busiest dans la même journée : quand ils sont mis en ligne d’un coup, ou avec une date antérieure, les premiers sortent du flux avant que nous les lisions.',
                'advice' => 'Réglez votre flux pour qu’il liste au moins vos 20 à 30 derniers articles.',
                'advice_wordpress' => 'Réglez votre flux pour qu’il liste au moins vos 20 à 30 derniers articles (WordPress : Réglages, Lecture, « Les flux de syndication affichent les plus récents »). En attendant, nous lisons aussi les pages suivantes de votre flux.',
            ],
            'none' => [
                'text' => 'Votre flux ne contient aucun article.',
                'advice' => 'Vérifiez dans votre outil de publication que le flux liste bien vos derniers articles.',
            ],
        ],

        'excerpt' => [
            'label' => 'Résumé des articles',
            'ok' => ['text' => 'Vos articles ont un résumé que nous pouvons afficher dans la lettre.', 'advice' => ''],
            'empty' => [
                'text' => ':empty articles sur :items n’ont pas de résumé exploitable : la lettre n’affiche alors que leur titre.',
                'advice' => 'Remplissez le champ « extrait » ou « chapô » de vos articles : une ou deux phrases qui donnent envie de lire. C’est ce texte que nous affichons sous le titre.',
            ],
            'full_text' => [
                'text' => ':full articles sur :items transmettent leur texte intégral dans le flux. Nous n’en affichons jamais plus de 200 caractères et renvoyons toujours vers votre site, mais votre texte complet circule dans le flux.',
                'advice' => 'Si vous préférez, réglez votre flux pour n’envoyer qu’un résumé.',
                'advice_wordpress' => 'Si vous préférez, réglez votre flux pour n’envoyer qu’un résumé (WordPress : Réglages, Lecture, « Extrait »).',
            ],
        ],

        'categories' => [
            'label' => 'Rubriques et catégories',
            'ok' => ['text' => ':classified % de vos articles de ces 30 jours sont rangés grâce à leur rubrique : nous nous en servons pour les proposer aux lecteurs intéressés par ce thème.', 'advice' => ''],
            'none' => [
                'text' => 'Vos articles ne portent aucune rubrique ni catégorie dans le flux. Nous les rangeons alors d’après leurs mots, ce qui est moins sûr.',
                'advice' => 'Faites apparaître la rubrique de chaque article dans le flux (balise « category »). La plupart des outils le font dès qu’une rubrique est choisie.',
            ],
            'single' => [
                'text' => 'Tous vos articles portent la même catégorie : elle ne nous dit pas de quoi parle chacun, et nous les rangeons d’après leurs mots.',
                'advice' => 'Faites apparaître dans le flux la rubrique propre à chaque article (balise « category »), en plus ou à la place de la catégorie commune.',
            ],
            'numbers' => [
                'text' => 'Les catégories de vos articles sont des numéros, des dates ou des codes de mise en page : elles ne disent pas de quoi parle l’article, et nous les rangeons d’après leurs mots.',
                'advice' => 'Faites apparaître dans le flux le nom de la rubrique de chaque article (balise « category »), et non son numéro.',
            ],
            'dominant' => [
                'text' => 'Presque tous vos articles portent la même étiquette, et peu en ont une autre : elle ne nous dit pas de quoi parle chacun.',
                'advice' => 'Faites apparaître dans le flux la rubrique propre à chaque article (balise « category »), en plus de l’étiquette commune.',
            ],
            'partial' => [
                'text' => 'Seulement :with articles sur :items portent une rubrique ou une catégorie.',
                'advice' => 'Donnez une rubrique à chaque article : c’est ce qui nous permet de le proposer aux lecteurs intéressés par ce thème.',
            ],
            'low_volume' => [
                'text' => 'Vous publiez peu d’articles : vos rubriques n’ont pas encore eu le temps de revenir assez souvent pour nous servir à les ranger. Nous les rangeons d’après leurs mots en attendant.',
                'advice' => '',
            ],
            'scattered' => [
                'text' => 'Vos articles portent surtout des mots-clés qui ne reviennent presque jamais : seulement :stable % d’entre eux ont une rubrique présente sur au moins trois articles. Des mots-clés aussi variés ne peuvent pas servir à les ranger, nous les rangeons d’après leurs mots.',
                'advice' => 'Gardez des mots-clés si vous voulez, mais ajoutez à chaque article une rubrique stable, choisie dans une courte liste (par exemple « Écologie », « Social », « Culture »).',
            ],
            'pending_review' => [
                'text' => 'Vos articles portent des rubriques stables, mais nous n’avons pas encore examiné leur correspondance avec nos thèmes. En attendant, ils sont rangés d’après leurs mots. Ce retard est de notre côté : ce point n’entre pas dans le score.',
                'advice' => '',
            ],
            'unmatched' => [
                'text' => 'Nous avons examiné vos rubriques, mais peu correspondent à nos thèmes : :classified % de vos articles de ces 30 jours sont rangés grâce à elles, les autres d’après leurs mots.',
                'advice' => 'Si une de vos rubriques devrait correspondre à un de nos thèmes, dites-le-nous : le tableau « Rangement par catégorie », plus bas, montre nos choix.',
            ],
            'no_recent' => [
                'text' => 'Nous n’avons pas reçu d’article avec une rubrique ces 30 derniers jours : nous ne pouvons pas encore juger de leur usage. Ce point n’entre pas dans le score.',
                'advice' => '',
            ],
        ],

        'image' => [
            'label' => 'Image',
            'ok' => ['text' => ':share % de vos articles ont une image : l’un d’eux peut ouvrir la lettre, avec son image.', 'advice' => ''],
            'none' => [
                'text' => 'Vos articles n’ont pas d’image dans le flux.',
                'advice' => 'Ce n’est pas indispensable. Si vous le souhaitez, joignez l’image principale de l’article au flux (balise « enclosure » ou « media:content », ou une image au début de l’extrait).',
            ],
            'rare' => [
                'text' => 'Peu de vos articles ont une image dans le flux (:with sur :items).',
                'advice' => 'Ce n’est pas indispensable. Si vous le souhaitez, joignez l’image principale de chaque article au flux.',
            ],
        ],

        'dates' => [
            'label' => 'Dates de publication',
            'ok' => ['text' => 'Les dates de vos articles sont présentes et cohérentes.', 'advice' => ''],
            'missing' => [
                'text' => ':missing articles sur :items n’ont pas de date de publication.',
                'advice' => 'Donnez une date à chaque article dans le flux (balise « pubDate »).',
            ],
            'future' => [
                'text' => ':future articles sont datés dans le futur.',
                'advice' => 'Vérifiez le fuseau horaire de votre outil de publication, ou les articles programmés qui apparaissent avant leur date.',
            ],
            'grouped' => [
                'text' => ':same articles portent exactement la même date et la même heure : une publication programmée, un numéro mis en ligne d’un coup, ou un import en lot.',
                'advice' => 'Si c’est un import ou une mise à jour, gardez la date de première publication de chaque article.',
            ],
            'unordered' => [
                'text' => 'Vos articles ne sont pas classés du plus récent au plus ancien dans le flux.',
                'advice' => 'Ce n’est pas gênant pour nous, mais d’autres lecteurs de flux peuvent manquer vos nouveautés. Classez le flux par date de publication.',
            ],
        ],

        'guid' => [
            'label' => 'Identifiant des articles',
            'ok' => ['text' => 'Chaque article a un identifiant stable : nous ne le reprenons jamais deux fois.', 'advice' => ''],
            'missing' => [
                'text' => ':without articles sur :items n’ont pas d’identifiant propre (balise « guid »). Nous utilisons alors leur adresse : si elle change, l’article peut nous revenir en double.',
                'advice' => 'Donnez à chaque article un identifiant qui ne change jamais (balise « guid »). La plupart des outils le font d’eux-mêmes.',
            ],
        ],

        'xml_start' => [
            'label' => 'Début du flux',
            'space' => [
                'text' => 'Votre flux commence par une ligne vide avant la déclaration « <?xml ». Nous le lisons quand même, mais des lecteurs de flux plus stricts le refusent.',
                'advice' => 'Pour les personnes qui gèrent votre site : cherchez un espace ou une ligne vide avant « <?php » ou après « ?> » dans un fichier du thème ou d’une extension (souvent functions.php).',
            ],
        ],

        'moved' => [
            'label' => 'Adresse du flux',
            'permanent' => [
                'text' => 'L’adresse de votre flux renvoie vers une nouvelle adresse (redirection permanente). Nous la suivons, et notre équipe mettra à jour l’adresse que nous lisons. Pensez à donner la nouvelle là où votre flux est annoncé.',
                'advice' => '',
            ],
        ],

        'enclosures' => [
            'label' => 'Fichiers joints',
            'mismatch' => [
                'text' => ':count fichiers joints déclarent un type qui ne correspond pas à leur extension (un son annoncé pour une vidéo, par exemple) : les applications de podcast peuvent mal les lire.',
                'advice' => 'Vérifiez le type (« audio/mpeg », « video/mp4 »…) donné à chaque fichier joint du flux (balise « enclosure »).',
            ],
        ],

        'episodes' => [
            'label' => 'Épisodes sans son',
            'no_audio' => [
                'text' => ':count de vos :items épisodes de ces 30 jours n’ont pas de fichier son dans le flux : nous ne pouvons pas les faire écouter depuis la lettre, ni les proposer aux applications de podcast.',
                'advice' => 'Joignez le fichier son de chaque épisode à son article dans le flux (balise « enclosure », type « audio/mpeg »).',
            ],
        ],

        'tracking' => [
            'label' => 'Liens vers les articles',
            'ok' => ['text' => 'Les liens de vos articles sont propres.', 'advice' => ''],
            'present' => [
                'text' => ':count liens sur :items portent des paramètres de suivi (par exemple utm_source ou xtor). Nous les retirons dès la lecture du flux et ajoutons les nôtres, qui vous indiquent dans vos statistiques que la visite vient de :instance.',
                'advice' => 'Rien d’obligatoire. Si ces paramètres ne vous servent pas, vous pouvez les retirer de votre flux.',
            ],
        ],

        'paywall' => [
            'label' => 'Articles réservés aux abonnés',
            'free_media' => ['text' => 'Vos articles sont en accès libre.', 'advice' => ''],
            'marked' => [
                'text' => 'Votre flux indique quels articles sont réservés aux abonnés (:paid) et lesquels sont en accès libre (:free) : nous le signalons dans la lettre et respectons le choix des lecteurs qui ne veulent pas d’articles réservés aux abonnés.',
                'advice' => '',
            ],
            'feed_paid' => [
                'text' => 'Ce flux ne donne que vos articles réservés aux abonnés : la lettre les signale comme tels.',
                'advice' => '',
            ],
            'feed_free' => [
                'text' => 'Ce flux ne donne que vos articles en accès libre : nous les proposons aussi aux lecteurs qui ne veulent pas d’articles réservés aux abonnés.',
                'advice' => '',
            ],
            'mixed_unmarked' => [
                'text' => 'Certains de vos articles sont réservés aux abonnés, mais le flux ne dit pas lesquels. Nous ne pouvons ni prévenir les lecteurs, ni respecter le choix de ceux qui ne veulent pas d’articles réservés aux abonnés.',
                'advice' => 'Ajoutez une catégorie « Réservé aux abonnés » aux articles concernés, ou « Accès libre » aux autres. Une seule des deux suffit, à condition d’être systématique. Un flux à part pour les articles réservés (ou pour les libres) convient aussi : dites-le-nous.',
            ],
            'paid_media' => [
                'text' => 'Tous vos articles sont réservés aux abonnés : la lettre les signale comme tels.',
                'advice' => 'Si certains articles sont en accès libre, ajoutez-leur une catégorie « Accès libre » : nous pourrons les proposer aussi aux lecteurs qui ne veulent pas d’articles réservés aux abonnés.',
            ],
            'unknown' => [
                'text' => 'Nous ne savons pas si certains de vos articles sont réservés aux abonnés.',
                'advice' => 'Si c’est le cas, dites-le-nous, et ajoutez une catégorie « Réservé aux abonnés » aux articles concernés (ou « Accès libre » aux autres).',
            ],
        ],

        'conditional' => [
            'label' => 'Lectures économes',
            'ok' => ['text' => 'Votre serveur nous signale quand le flux n’a pas changé : nous ne le téléchargeons pas pour rien.', 'advice' => ''],
            'none' => [
                'text' => 'Votre serveur ne signale pas quand le flux n’a pas changé : nous le téléchargeons en entier à chaque lecture.',
                'advice' => 'Pour les personnes qui gèrent votre site : activez les en-têtes « ETag » ou « Last-Modified » sur le flux (souvent fournis par une extension de cache). Votre serveur fait moins de travail, et nous aussi.',
            ],
            'never_304' => [
                'text' => 'Votre serveur envoie les en-têtes qui permettent de dire que le flux n’a pas changé, mais ne l’a jamais fait ces 30 derniers jours : nous le téléchargeons en entier à chaque lecture, même quand rien n’est nouveau.',
                'advice' => 'Pour les personnes qui gèrent votre site : vérifiez que le serveur répond « 304 Not Modified » quand la requête porte « If-None-Match » ou « If-Modified-Since » ; un cache ou une extension de sécurité peut l’en empêcher.',
            ],
            'volatile' => [
                'text' => 'Votre serveur donne au flux une date de modification égale à l’heure de chaque lecture : il ne peut jamais nous dire que rien n’a changé, et nous le téléchargeons en entier à chaque fois.',
                'advice' => 'Pour les personnes qui gèrent votre site : faites porter à l’en-tête « Last-Modified » la date du dernier article publié, ou ajoutez un en-tête « ETag » qui ne change qu’avec le contenu du flux.',
            ],
        ],

        'keywords' => [
            'label' => 'Mots-clés',
            'packed' => [
                'text' => 'Vos mots-clés arrivent tous dans une seule balise, séparés par des virgules. Nous les lisons un par un, mais un mot-clé qui contient lui-même une virgule serait coupé en deux.',
                'advice' => 'Mettez chaque mot-clé dans sa propre balise (« category » ou « dc:subject ») : c’est ce que font la plupart des outils de publication.',
            ],
        ],

        'language' => [
            'label' => 'Langue des articles',
            'other' => [
                'text' => ':count articles sur :items de votre flux ne sont pas en français (d’après leur adresse ou leur balise de langue). Ils n’entrent pas dans les lettres, qui ne gardent que les articles en français.',
                'advice' => 'Si vous publiez des traductions, un flux à part pour chaque langue permet de garder les articles en français sans mélange.',
            ],
        ],

        'sponsored' => [
            'label' => 'Contenus sponsorisés',
            'marked' => [
                'text' => ':count articles sur :items de votre flux sont signalés comme sponsorisés ou contenus de marque. Ils n’entrent pas dans les lettres, pour aucun lecteur.',
                'advice' => '',
            ],
        ],

        'platforms' => [
            'label' => 'Vidéos et podcasts',
            'video' => [
                'text' => 'Vos vidéos ne nous arrivent que par :platforms : aucun de vos propres flux n’en contient.',
                'advice' => 'Joindre vos vidéos à votre propre flux, ou les y ranger dans une rubrique « Vidéos », vous rend indépendant de la plateforme : si elle change ses règles ou ferme votre chaîne, vos vidéos arrivent toujours aux lecteurs.',
            ],
            'podcast' => [
                'text' => 'Vos épisodes ne nous arrivent que par :platforms : aucun de vos propres flux n’en contient.',
                'advice' => 'Un podcast est un flux RSS : joindre vos épisodes à votre propre flux, ou les y ranger dans une rubrique « Podcast », vous rend indépendant de la plateforme.',
            ],
            'both' => [
                'text' => 'Vos vidéos et vos épisodes ne nous arrivent que par :platforms : aucun de vos propres flux n’en contient.',
                'advice' => 'Les joindre à votre propre flux, ou les y ranger dans une rubrique « Vidéos » ou « Podcast », vous rend indépendant des plateformes : si l’une change ses règles ou ferme votre compte, vos contenus arrivent toujours aux lecteurs.',
            ],
        ],

        'investigation' => [
            'label' => 'Enquêtes et reportages',
            'ok' => ['text' => ':count articles sur :items de ces 30 jours sont reconnus comme enquêtes ou reportages : les lecteurs qui ne veulent que des enquêtes les reçoivent.', 'advice' => ''],
            'none' => [
                'text' => 'Aucun de vos :items articles de ces 30 jours n’est reconnu comme enquête ou reportage. Les lecteurs qui ne veulent que des enquêtes ne reçoivent donc pas vos articles.',
                'advice' => 'Si vous publiez des enquêtes ou des reportages, donnez-leur une rubrique ou une catégorie qui le dit (« Enquête », « Reportage ») : c’est ce que nous lisons en premier.',
            ],
        ],

        'newsletter' => [
            'label' => 'Infolettre',
            'ok' => ['text' => 'Sous chacun de vos articles, la lettre propose de s’abonner à votre infolettre.', 'advice' => ''],
            'none' => [
                'text' => 'Nous n’avons pas trouvé d’infolettre pour ce média : la lettre propose à la place de suivre votre flux RSS.',
                'advice' => 'Si vous avez une infolettre, envoyez-nous l’adresse de sa page d’inscription.',
            ],
        ],

    ],

];
