# Audit des flux RSS (7 novembre 2026)

Le détail complet, média par média, est un document de travail interne. Données brutes reprises dans `data/` (médias, dictionnaire, correspondances proposées).

## Ce qu'il faut retenir pour le code

- **182 flux** dans le relevé Communivers, **177 lisibles**. Cassés : L'Arrière-Cour (page HTML), Osons Comprendre (injoignable), Politis (vide), QG (404), Terre vivante (vide). **19 en sommeil** (rien depuis plus de 90 jours). Colonne `etat_audit` de `data/medias.csv`.
- **Environ 400 articles par jour** au total. 113 flux donnent exactement 10 articles ; de 1 à 300 selon les flux.
- **Relève** : 170 flux tiennent avec une lecture toutes les 6 heures. Les plus rapides : Démocratie (fenêtre de 1,9 h), Pyrénées Magazine, Le Courrier, Cric, Mediapart, L'Humanité.
- **Lectures conditionnelles possibles** : ETag sur 82 flux, Last-Modified sur 142. Un seul hub WebSub.
- **Formats** : RSS 2.0 sauf 3 Atom (Narval, Socialter, The Conversation France). 106 WordPress, 42 SPIP.
- **Dates peu fiables** : 8 flux hors ordre chronologique, 3 avec des dates groupées, 1 date dans le futur. D'où la `premiere_vue`.
- **Catégories** : 94 flux en tags libres (jusqu'à 303 valeurs pour un média), 60 en rubriques stables, 21 sans aucune catégorie. 67 % des articles ont au moins une catégorie.
- **Correspondance** : 4 052 couples média · valeur. Les mots-clés seuls rangent 46 % des articles. Environ 1 000 couples reviennent au moins deux fois : ce sont eux qu'il faut valider à la main au lancement.
- **Titres et adresses** : une piste de thème pour environ 6 articles sur 10 par les titres, plus d'un sur trois par l'adresse, et près de 2 sur 3 des articles sans catégorie.
- **Extraits** : HTML dans l'extrait pour 120 flux, « Lire la suite » pour 42, texte intégral pour 71, extrait vide pour 9. Nettoyage et coupe obligatoires.
- **Entités HTML** : des entités numériques (`&#233;`) restent dans certaines catégories. Les décoder deux fois si besoin.
- **Images** : 100 flux ont une image dans au moins la moitié des articles, 63 jamais. Logo déclaré dans 132 flux.
- **Formats joints** : audio dans 9 flux, vidéo dans 7.
- **Payant** : marqueurs dans le flux chez 6 médias seulement (Off Investigation, Fakir, Le Média, Rue89 Lyon, Strasbourg, Bordeaux). D'où un statut payant par média.
- **Liens** : paramètres UTM déjà présents chez 5 médias (à retirer). Liens vers un autre domaine chez Jef Klak, L'Alterpresse68, Mediabask.
- **Encodage** : aucun caractère cassé. **Doublons entre flux** : aucun.
- **Région** : la colonne `pays` du relevé contient souvent la ville (« FR (Rouen) »), point de départ pour la région des médias locaux.
