# Le concept, en version courte

La référence complète est la fiche concept, document de travail interne de l'équipe. Ce fichier en garde ce dont le code a besoin.

## En une phrase

Une infolettre qui rassemble, au rythme choisi par chaque lecteur et selon ses centres d'intérêt, les articles publiés par des médias indépendants, pour renvoyer ce lecteur vers les médias eux-mêmes et vers leurs propres infolettres.

- **LaCrue** est le logiciel libre. Une instance se configure sans toucher au code, et peut prendre un autre nom.
- **La Crue** est la première instance, hébergée par Badsender, avec les médias du relevé Communivers. Le logiciel et l'instance partagent le même nom.

## Les médias repris

L'équipe de l'instance décide des médias qu'elle reprend. Un média est repris s'il publie un flux RSS lisible et s'il publie encore. Il ne l'est pas s'il diffuse des contenus contraires aux connaissances scientifiques établies (vaccins, climat…) ou des thèses complotistes. Un média écarté n'est ni dans les lettres, ni dans la liste publique, et n'a pas de fiche ; la raison de l'écart reste interne (ADR 041).

## Les règles qui ne se discutent pas

Elles priment sur toute considération technique. Si une tâche semble demander de les contourner, on s'arrête et on pose la question.

1. **Une passerelle, pas une destination.** L'email ne montre que le titre, un extrait court (environ 200 caractères, nettoyé) et le nom du média. Jamais le texte complet, même quand le flux le fournit. L'article se lit sur le site du média.
2. **Pas d'algorithme d'engagement.** La sélection suit une règle publique, identique pour tous les lecteurs d'une même édition, qui ne dépend jamais du comportement du lecteur.
3. **Pas de profilage.** Préférences déclarées, jamais déduites. Pas de pixel d'ouverture. Les clics sont comptés par média et par jour, sans aucun identifiant d'abonné dans le lien, et seulement pour les abonnés qui l'ont accepté (les autres reçoivent des liens directs). Chaque média repris voit ces totaux, par mois, sur sa fiche publique, avec le nombre de lettres où il est paru ; sous un seuil (10 par défaut), un nombre s'affiche « moins de 10 » (T38, ADR 020).
4. **Pas d'IA dans le logiciel.** Le classement repose sur des listes de mots lisibles et corrigeables à la main. Ces listes, la table des catégories et les thèmes des médias sont préparés avec un assistant d'IA, hors du fonctionnement quotidien, puis validés par l'équipe ; les pages publiques le disent (ADR 003).
5. **Se déployer sur un serveur de base.** Technologies courantes, SQLite par défaut, installation en une commande, aucun service payant obligatoire, envoi par n'importe quel SMTP.

## Ce que le lecteur règle

| Réglage | Valeurs |
|---|---|
| Rythme | une fois par jour, deux fois par jour, une fois par semaine. Heures (et jour pour l'hebdo) choisies dès l'inscription, dans le fuseau horaire du lecteur (choisi dans une liste, proposé d'après la région d'outre-mer ou le pays cochés, Paris sinon ; jamais deviné de l'adresse IP ou de l'appareil). Le fuseau ne change que l'heure d'envoi et les dates de la lettre, pas la sélection |
| Thèmes | au moins un parmi les 16 thèmes (voir `data/dictionnaire.json`) |
| Territoires | dès l'inscription, tous les pays au même niveau, par ordre alphabétique (ADR 048) : pays des médias, un par case, avec le nombre de médias repris de chacun (Algérie, Belgique, France, Maroc, Québec, Suisse, Tunisie ; un pays sans média n'est pas proposé ; aucun = tous) ; actualité locale rangée par pays, chaque zone choisie ajoute une rubrique locale : régions françaises (et, sous une région, des départements à privilégier : les médias locaux qui y publient et les articles qui les citent passent d'abord), provinces belges, cantons suisses, régions du Québec ; un article y entre aussi quand un média du même pays cite la zone ou l'une de ses villes (ADR 049). Un média local, de n'importe quel pays, n'entre que chez les lecteurs de sa zone, sauf « médias locaux d'ailleurs » ou suivi en priorité ; il passe le choix des pays |
| Formats | articles, vidéos, podcasts et radio, revues ; option « seulement les enquêtes » |
| Articles réservés aux abonnés | inclus par défaut avec la mention « Réservé aux abonnés », ou retirés |
| Médias | tous par défaut ; certains en priorité, d'autres exclus |
| Volume | nombre maximum d'articles par envoi (10, 20, 30) |

## Les 16 thèmes

Écologie et climat · Social et travail · Villes, campagnes et transports · Politique et institutions · Justice, police et libertés · Racisme, migrations et extrême droite · International · Médias et numérique · Féminismes et genres · Luttes et mouvements · Économie · Santé · Éducation et jeunesse · Culture et arts · Idées, histoire et sciences · Sport et grand air (ADR 046 : « Culture et idées » scindé en deux, et un thème pour les villes, les campagnes et les transports, le 19 décembre 2026)

Le local n'est pas un thème : il vient du territoire du média. Les enquêtes ne sont pas un thème : c'est un genre, filtré à part.

## Classement d'un article

Catégories, titre et extrait sont lus ensemble ; un article garde deux thèmes au plus (ADR 024 et 025) :

1. Les catégories de l'article (avec, pour les flux SPIP, la rubrique donnée en lien à la fin de l'extrait) et les rubriques de son adresse (« /monde/ » dans « /monde/le-titre », ADR 023), via une table de correspondance par média (valeur vers thème), préparée avec un assistant d'IA, validée par l'équipe et publiée sur la fiche du média.
2. Les mots du titre, de l'extrait et du dernier segment de l'adresse (celui qui reprend le titre), via le dictionnaire de mots par thème.
3. S'il y a plus de deux thèmes : d'abord ceux que donnent à la fois une catégorie et les mots ; s'il n'y en a pas, le thème que donnent le plus de catégories (ADR 030) ; puis ceux des mots (ceux du titre avant ceux de l'extrait seul, puis le plus de mots reconnus, ADR 043), puis les autres thèmes des catégories. Le nom du média est retiré du texte, et les noms de son pays ne rangent pas en International.
4. Si ni catégorie ni mot ne range l'article : le thème déclaré par son flux (flux d'une série), sinon le thème principal du média, un seul (ADR 043). Un média sur un seul sujet garde toujours son thème principal, avec au plus un thème trouvé par les mots.

À part, les lieux cités, via un dictionnaire de lieux, rattachent un article à une région (rubriques locales). Un nom de lieu qui est aussi un mot courant ne compte qu'écrit avec sa majuscule (« Tours », « la Manche », « la Réunion » ; pas « la réunion de bureau »), et un lieu qui est aussi un prénom ou un nom de famille (Aude, Nancy, Digne…) ne compte pas quand il touche un autre nom à majuscule (« Aude Lancelin », « Lucas Digne »), sauf juste après une préposition de lieu (« à Nancy Métropole »). Le nom des habitants des outre-mer compte comme le lieu (« les Guyanais », « l'agriculture réunionnaise ») ; pas ceux de l'hexagone, trop souvent pris dans des noms d'équipes ou d'expressions.

Pour un flux, l'équipe peut écarter des débuts d'adresse (« /en/ » pour des traductions publiées dans le même flux) : ces éléments ne sont pas collectés (ADR 028).

## La règle de diversité

Dans chaque rubrique : un article par média au maximum, tiré au sort parmi ses articles frais, les plus récents ayant plus de chances (ADR 008). S'il y a plus de médias que de places, ceux qui étaient absents des dernières éditions passent en premier. Les médias suivis en priorité sont choisis avant les autres, à tour de rôle (ceux qui n'ont encore rien dans la lettre d'abord), jusqu'à 2 articles chacun par rubrique et environ 15 % de la lettre (au-delà, ils redeviennent des médias comme les autres), et une part des places de chaque rubrique (un tiers par défaut, `lacrue.selection.random_share_percent`, au moins une dès qu'elle en a deux places) reste tiré au sort parmi les autres médias, tant qu'ils ont des articles. Le tirage dépend de l'édition (graine = date + rubrique), jamais du lecteur. L'hebdo applique la même règle sur sept jours.

## Composer un envoi

1. Récupérer les articles frais : publiés dans les 3 derniers jours (10 pour l'hebdomadaire), qu'ils soient déjà parus ou non ; ceux qui ne sont pas encore parus passent devant (ADR 008).
2. Écarter, pour tous les lecteurs, les articles qui ne sont pas en français (langue lue dans le flux, un marqueur du titre, une catégorie ou l'adresse, ou réglée par l'équipe, jamais devinée d'après le texte ; une langue inconnue passe, ADR 044), les contenus sponsorisés (repérés par des mots du dictionnaire dans le titre, les catégories ou les tout premiers mots de l'extrait), les dépêches d'agence (auteur déclaré par le flux, ou extrait qui commence par « Madrid (AFP) – », ADR 040) les articles d'une catégorie que l'équipe a mise hors sélection, comme les appels aux dons d'un média, les articles que l'équipe a retirés un à un, en double ou introuvables (ADR 026, 027 et 045), et ceux d'un domaine inscrit sur une liste publique de domaines de spam ou d'hameçonnage (Spamhaus DBL, SURBL, URIBL), vérifiée à l'avance chaque heure ; une liste qui ne répond pas ne bloque rien (ADR 047). Puis filtrer selon ses thèmes, territoires, formats, articles réservés aux abonnés et médias exclus. Un média local (qui a une région) n'entre que si le lecteur a choisi sa région, a coché « Aussi les médias locaux d'autres régions », ou le suit en priorité.
3. Appliquer la règle de diversité.
4. Grouper par thème (ordre choisi par le lecteur, sinon par nombre d'articles), trier par date dans chaque thème. Un article classé dans deux thèmes n'apparaît qu'une fois, dans le premier.
5. Mettre en tête un article qui a une image (sinon, pas d'image). L'image affichée est une copie allégée servie par l'instance, jamais l'adresse du média ; sans copie, l'article reste en tête, sans image (ADR 019).
6. Ajouter « Découvrir un média » (rotation, dans les thèmes du lecteur) et le mot de La Crue s'il y en a un en attente.
7. Ne rien envoyer si l'envoi est vide.

La lettre de bienvenue reprend l'édition du dernier créneau d'envoi des réglages choisis, et, une fois l'inscription confirmée, ses articles comptent comme parus : la lettre suivante ne la répète pas (ADR 012).

## Ce que dit l'email

- Objet : des médias de la lettre, tirés au sort d'après l'édition (jamais d'après le lecteur), autant que 50 caractères le permettent : « Mediapart, Narval et 14 autres médias ». Il change à chaque lettre, pour que les messageries ne regroupent pas les éditions. Préentête : les rubriques et le nombre d'articles, « Écologie, social et local : 14 articles ».
- Titre 1 : « Le niveau monte : 16 médias à lire à la source » ; il ne répète ni l'objet ni le préentête.
- Programme de bienvenue : dans les quatre premières lettres après la confirmation, un encart remplace le titre 1, un sujet par lettre : l'annuaire des médias, partager La Crue, la suivre sur les réseaux, régler ses médias. L'étape dépend seulement du nombre de lettres déjà reçues avec un encart, jamais de la lecture ; « Vous lisez toujours ? » passe avant ; le programme ne se passe pas et ne change rien à la sélection.
- En haut : la date, le titre 1, un bandeau qui donne le nombre d'articles, rappelle les réglages et mène à « Personnaliser ma lettre » et à la règle, puis une phrase de sommaire (les quatre premières rubriques cliquables avec leur nombre d'articles, puis « et N autres »).
- Chaque article : média, format et date (pour un média local rangé ailleurs que dans la rubrique de sa région, une étiquette « Local »), titre (cliquable), extrait, « Lire sur [média] » (« Écouter » ou « Regarder » pour un podcast ou une vidéo ; quand le lien mène à une plateforme, son nom : « Regarder sur YouTube », ADR 035), « S'abonner à son infolettre » (ou son flux RSS s'il n'en a pas), étiquette « Abonnés » si besoin. Les étiquettes sont courtes à l'œil ; les lecteurs d'écran entendent la version longue (« Média local, Auvergne-Rhône-Alpes », « Réservé aux abonnés »), qui s'affiche aussi au survol et dans la version texte. Un article est réservé aux abonnés quand son média l'est entièrement (statut du média), ou, pour un média qui l'est en partie, quand le flux le signale : catégorie (« Édition abonnés », « Contenu exclusif »), indication propre à l'élément, message d'accès réservé en fin de résumé, mention dans l'extrait, ou statut donné par l'équipe au flux (ADR 042) ; le titre ne compte pas ; la fiche publique du média dit lequel des trois cas s'applique. Un lecteur qui retire les articles réservés ne reçoit que ceux qu'on sait libres : un article d'un média mixte dont rien ne dit le statut ne lui est pas envoyé.
- Bandeau « Vous lisez toujours ? » en tête de lettre, 60 jours après la dernière confirmation, avec un bouton (page du site, POST). Sans clic 30 jours après la première lettre qui l'a posé, les envois sont mis en pause et un dernier message explique comment reprendre ; l'adresse est effacée 6 mois après le début de la pause si rien ne bouge. Seul un clic déclaré compte : l'ouverture n'est jamais mesurée, et le bandeau ne change rien à la sélection (ADR 018).
- Pied : pourquoi on reçoit l'email, préférences, pause, désinscription, critères de sélection.
- En-têtes : List-Unsubscribe et List-Unsubscribe-Post, Expires calé sur l'envoi suivant.

## Inscription

La première lettre part tout de suite, composée selon les choix du lecteur : il juge sur pièce. Elle sert aussi de confirmation : un bouton « Confirmer mon inscription » mène à une page du site, et un lien secondaire permet de se désinscrire (« Je n'ai rien demandé »). Le nombre de ces désinscriptions, compté par jour, signale un formulaire utilisé contre des tiers. Tant qu'il n'a pas confirmé, rien d'autre ne part ; sans confirmation sous 7 jours, ses données sont supprimées (ADR 007). Une personne inscrite à son insu ne reçoit donc qu'un seul email.

## Hors du POC (mais à ne pas rendre impossible)

Rapport mensuel aux médias, tableau de bord public, vérification des domaines sur les listes de réputation, administration complète, fédération entre instances.
