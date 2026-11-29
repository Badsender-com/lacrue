<?php

declare(strict_types=1);

/*
 * Messages de validation en français, pour les règles qui n'ont pas de message sur mesure
 * (formulaires de l'administration, outils du serveur MCP). Vouvoiement, phrases simples.
 */
return [
    'accepted' => 'Le champ « :attribute » doit être accepté.',
    'array' => 'Le champ « :attribute » doit être une liste.',
    'before_or_equal' => 'Le champ « :attribute » doit être une date antérieure ou égale au :date.',
    'boolean' => 'Le champ « :attribute » doit valoir vrai ou faux.',
    'date' => 'Le champ « :attribute » doit être une date.',
    'distinct' => 'Le champ « :attribute » contient une valeur en double.',
    'email' => 'Le champ « :attribute » doit être une adresse email.',
    'enum' => 'La valeur de « :attribute » n’est pas permise.',
    'exists' => 'La valeur de « :attribute » n’existe pas.',
    'in' => 'La valeur de « :attribute » n’est pas permise.',
    'integer' => 'Le champ « :attribute » doit être un nombre entier.',
    'max' => [
        'array' => 'Le champ « :attribute » contient au plus :max éléments.',
        'file' => 'Le fichier « :attribute » fait au plus :max kilo-octets.',
        'numeric' => 'Le champ « :attribute » vaut au plus :max.',
        'string' => 'Le champ « :attribute » fait au plus :max caractères.',
    ],
    'min' => [
        'array' => 'Le champ « :attribute » contient au moins :min éléments.',
        'file' => 'Le fichier « :attribute » fait au moins :min kilo-octets.',
        'numeric' => 'Le champ « :attribute » vaut au moins :min.',
        'string' => 'Le champ « :attribute » fait au moins :min caractères.',
    ],
    'numeric' => 'Le champ « :attribute » doit être un nombre.',
    'required' => 'Le champ « :attribute » est obligatoire.',
    'required_if' => 'Le champ « :attribute » est obligatoire quand « :other » vaut « :value ».',
    'string' => 'Le champ « :attribute » doit être un texte.',
    'unique' => 'Cette valeur de « :attribute » est déjà utilisée.',
    'url' => 'Le champ « :attribute » doit être une adresse web (http:// ou https://).',

    // Noms lisibles des champs (formulaires et outils MCP).
    'attributes' => [
        'name' => 'nom',
        'website_url' => 'site',
        'country' => 'pays',
        'region' => 'région',
        'themes' => 'thèmes',
        'paywall_status' => 'statut payant',
        'newsletter_url' => 'infolettre',
        'mastodon_url' => 'compte Mastodon',
        'favicon_url' => 'favicon',
        'donation_url' => 'page de don',
        'subscription_url' => 'page d’abonnement',
        'description' => 'description',
        'team_note' => 'note de l’équipe',
        'last_contacted_at' => 'dernier contact',
        'reason' => 'raison',
        'action' => 'action',
        'url' => 'adresse',
        'feed_id' => 'flux',
        'media' => 'média',
        'theme' => 'thème',
        'add' => 'racines à ajouter',
        'remove' => 'racines à retirer',
        'decisions' => 'décisions',
        'query' => 'recherche',
        'limit' => 'nombre de résultats',
        'days' => 'nombre de jours',
        'feeds' => 'flux',
        'excluded_reason' => 'raison de l’écart',
    ],

    // Valeurs lisibles, quand une règle cite la valeur d'un autre champ (required_if).
    'values' => [
        'action' => ['exclude' => 'écarter', 'validate' => 'valider'],
    ],
];
