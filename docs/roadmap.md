# Roadmap

## Le POC

**Ce qu'il doit prouver** : à partir des vrais flux des médias indépendants, on sait composer et envoyer une lettre juste pour un lecteur donné, avec une boucle complète testée par l'équipe et quelques testeurs.

**Critère de réussite** : pendant deux semaines, une dizaine de personnes reçoivent La Crue à leur rythme, et jugent que la sélection est pertinente, variée et lisible. Aucun article mal rangé de façon flagrante dans les envois relus.

Chaque étape se termine par quelque chose qu'on peut regarder. Le détail des tâches est dans `TASKS.md`.

| Étape | Ce qu'on obtient | Tâches |
|---|---|---|
| 0 · Fondations | Un projet Laravel qui s'installe en une commande, avec la base et les données de départ importées | T01 à T04 |
| 1 · Collecte | Les 177 flux lus à leur rythme, les articles propres en base | T05 à T08 |
| 2 · Classement | Chaque article rangé dans ses thèmes, avec la raison ; une page pour valider les correspondances | T09 à T13 |
| 2 bis · Les médias, côté public | Page publique des médias repris et à suivre, fiche de chaque média avec le diagnostic de son flux, export pour la campagne de contact, page « La règle » qui explique la sélection, fiche en deux parties avec un score de qualité du flux | T29 à T34 |
| 3 · Composition | `php artisan lacrue:preview` produit la lettre d'un profil donné, en HTML | T14 à T17 |
| 4 · Inscription | Formulaire, bienvenue immédiate, centre de préférences | T18 à T21 |
| 5 · Envoi | Envois automatiques à l'heure choisie, désinscription en un clic, en-têtes conformes | T22 à T24 |
| 6 · Mesure | Clics comptés par média et par jour | T25 |
| 7 · Test réel | Instance déployée, domaine d'envoi authentifié, dix testeurs, retours collectés | T26 à T28 |

Ordre conseillé : 0, 1, 2, 2 bis, 3 d'abord. L'étape 2 bis sert dès le démarrage : on peut contacter les médias pendant que la composition se construit. Dès l'étape 3, on peut juger la qualité de la sélection sans aucun abonné. Les étapes 4 à 6 sont plus classiques.

## Après le POC (v1)

Découpée en tâches T35 à T42 dans `TASKS.md` (« Étape 8 · v1 »).

- Reconfirmation tous les 60 jours et mise en pause automatique.
- Rapport mensuel envoyé à chaque média (clics, inscriptions transmises).
- Gestion des rebonds et des plaintes.
- Vérification des domaines liés sur les listes de réputation avant chaque envoi.
- Administration : logos des médias. Le reste est livré pendant le POC (médias, flux, statut payant, mot de La Crue, dictionnaire, correspondances, journal des modifications, serveur MCP d'administration, ADR 014 à 016).
- Relève adaptative à partir de l'observation des trous et des pics.
- Fuseau horaire par abonné.
- Documentation d'installation pour une instance tierce.

## Plus tard

- Tableau de bord public des indicateurs.
- Rappel périodique des infolettres des médias suivis en priorité.
- Agenda des luttes locales.
- Fédération entre instances (liste de médias et correspondances partagées).
- Enrichissement périodique du dictionnaire par analyse IA, hors du logiciel.

## Idées à trier

Zone tampon : idées notées au fil du POC, ni priorisées ni validées. À trier, puis à ranger dans une étape ou à écarter.

- **Compte Fediverse par média sans Mastodon.** Pour un média qui a un flux RSS valide mais pas de compte Mastodon, proposer de suivre un compte Fediverse de l'instance qui lui est dédié et qui publie ses nouveaux articles à chaque relève du flux. À articuler avec la mention « Mastodon : absent » de la fiche du média, et à proposer aussi au média lui-même.
- **Flux Fediverse aux critères de l'infolettre.** Dans la lettre et/ou sur la page de confirmation, proposer de suivre un flux Fediverse qui reprend exactement les réglages d'abonnement du lecteur. Points à creuser : la règle « même réglages, même édition, même sélection » et l'absence d'identifiant d'abonné (un flux par combinaison de réglages, pas par personne).
- **Lien discret par rubrique vers les préférences.** Dans chaque rubrique de la lettre, un lien « modifier ce thème » qui ouvre le centre de préférences (T21) à la bonne section. Le centre existe ; il reste à prévoir les ancres et le libellé.
- **Programme de bienvenue dans les premières lettres.** Après la confirmation de l'inscription, chacune des premières lettres porte un encadré exceptionnel, un seul par lettre, qui présente une chose à la fois : 1. découvrir l'annuaire des médias (`/medias`) ; 2. recommander La Crue à un proche (le bouton « Partager » existant) ; 3. suivre La Crue sur les réseaux sociaux (Mastodon, Bluesky, Instagram, LinkedIn, Facebook, WhatsApp) et interagir avec ses publications ; 4. utiliser « Plus ou moins de ce média » sous chaque article. D'autres étapes pourront s'ajouter. L'étape dépend seulement du rang de la lettre depuis la confirmation, jamais de ce que le lecteur a ouvert ou cliqué ; l'encadré ne change pas la sélection des articles. Tranché le 28 novembre 2026 : le programme suit le rythme réel des lettres (deux jours pour un lecteur à deux lettres par jour, quatre semaines pour un hebdomadaire) ; l'encadré « Vous lisez toujours ? » a la priorité : la lettre qui le porte n'a pas d'encadré de bienvenue, et l'étape attend la lettre suivante ; le programme ne se passe pas ; l'encart remplace le titre 1 de la lettre, avec un libellé par sujet. Textes : `docs/refonte-lettre/textes.md`, n° 55 à 58. Mis en place le 28 novembre 2026 (`WelcomeProgram`).
- **La Crue Remix.** Des flux RSS publics qui remixent les articles des médias par thème et/ou par type de contenu (articles, podcasts, vidéos). Points à creuser : les mêmes règles que la lettre (titre, extrait, lien vers le média, jamais le texte complet) et la combinaison des critères.
- **Application mobile.** Une application qui montre les derniers articles publiés, thème par thème, et permet de se composer un fil de médias sur mesure. Points à creuser : les préférences déclarées, jamais déduites de la lecture, aucun pistage, et l'article toujours lu sur le site du média.
- **Les curations de La Crue.** Des infolettres, flux ou chaînes dans l'application dont les contenus sont choisis par une personne sur une thématique précise. L'idéal : des personnalités connues qui s'y collent. Points à creuser : la place de ces sélections humaines à côté de la règle de sélection automatique, et leur présentation au lecteur (qui choisit, sur quels médias).

## Idées réalisées

Idées sorties de la liste à trier, parce qu’elles ont été livrées pendant le POC.

- **Plusieurs flux RSS par média** (24 novembre 2026). Un média peut avoir un flux d'articles, de podcast et de vidéo, chacun avec son format par défaut ; un article présent dans deux flux du même média n'est gardé qu'une fois. L'annuaire montre chaque sorte de flux, la fiche liste tous les flux actifs avec un bouton « Copier », un diagnostic par flux et un relevé technique, et le média prend le diagnostic de son meilleur flux actif.
- **Écarter un média depuis un article** (23 novembre 2026). Sous chaque article de la lettre, un lien « Plus ou moins de ce média » ouvre une page du centre de préférences : plus de ce média (prioritaire), normal, ou ne plus le recevoir. Rien ne change à la visite du lien, il faut confirmer ; le lien porte la clé du centre de préférences, le lien vers l'article reste sans identifiant.
- **Bouton de partage dans la lettre** (24 novembre 2026). En tête de chaque lettre, un bouton « Partager » : un `mailto:` sans destinataire, avec un objet et un texte déjà écrits qui mènent à la page d'inscription. Aucun identifiant, aucun service tiers, rien n'est compté.
