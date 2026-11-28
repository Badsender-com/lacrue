# Flux de test

Flux écrits à la main d'après la structure de vrais flux du relevé, observés le 21 novembre 2026 (WordPress, SPIP, Atom de Narval et de Socialter). Les textes sont inventés : pas de contenu de média dans le dépôt.

| Fichier | Ce qu'il reproduit |
|---|---|
| `wordpress.xml` | RSS 2.0 WordPress : `category` en CDATA (dont « Non classé »), `content:encoded` intégral, image dans `description`, « The post … appeared first on … », lien avec paramètres UTM, un épisode avec fichier audio |
| `spip.xml` | RSS 2.0 SPIP : `dc:subject` multiples, `dc:date`, entités numériques (`&#233;`), une entité encodée deux fois, extrait coupé par « (…) », image en `enclosure` |
| `atom.xml` | Atom : `category term/label`, image en `link rel="enclosure"`, `published` et `updated`, élément `image` non standard (Socialter), contenu échappé deux fois, logo du flux |
| `sans-categories.xml` | RSS sans catégories ni `guid`, image en `media:content`, vidéo en `media:content` |
| `dates-desordonnees.xml` | dates hors ordre chronologique, une date dans le futur, une absente, une illisible |
| `page-html.html` | une page HTML renvoyée à la place du flux |
