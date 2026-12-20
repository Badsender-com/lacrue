# Test du POC avec une dizaine de testeurs (T27)

> **Abandonné le 20 décembre 2026** : l'équipe a jugé que les essais faits pendant le POC et la revue des médias couvraient déjà ce test. Ce document reste comme trace de la préparation ; il n'a pas été mis à jour depuis le 24 novembre 2026.

Préparation de la tâche T27 de `TASKS.md` : une dizaine de personnes aux profils variés, deux semaines d'envois sans incident technique, le formulaire `/retour` lié en pied de lettre pendant le test. Le bilan qui suit est la tâche T28 (`docs/bilan-poc.md`).

Ce document est dans un dépôt public : il ne contient ni adresse email de personne (seulement l'adresse de contact publiée sur `/confidentialite`), ni nom de testeur, ni identifiant d'abonné. La correspondance entre une personne et un profil de la grille reste hors du dépôt (voir « Lancement », étape 6).

Ce qui est décrit ici a été vérifié dans le code au 24 novembre 2026 : réglages (`app/Http/Forms/SubscriptionForm.php`, `config/lacrue.php`), formulaire de retour (`resources/views/public/feedback/form.blade.php`), pied de lettre (`resources/views/mail/edition.blade.php`), commandes (`app/Console/Commands`, `routes/console.php`). Les points non vérifiables depuis le dépôt sont listés à la fin.

## 1. Message de recrutement

À envoyer par l'équipe, depuis sa propre messagerie. Remplacer les crochets avant l'envoi.

> **Objet** : Tester La Crue pendant deux semaines ?
>
> Bonjour,
>
> Nous préparons La Crue, une infolettre qui rassemble les articles de médias indépendants francophones, selon les thèmes, les régions et le rythme que vous choisissez. Chaque article y est présenté par son titre, un court extrait et le nom du média : la lecture se fait chez le média.
>
> Avant de l'ouvrir plus largement, nous cherchons une dizaine de personnes pour la recevoir pendant deux semaines, du [date de début] au [date de fin].
>
> **Ce que nous vous demandons**
>
> 1. Vous inscrire sur https://lacrue.media : votre adresse, un rythme (une fois par jour, deux fois par jour ou une fois par semaine), une heure, au moins un thème, et si vous le souhaitez une ou plusieurs régions. [Si vous êtes d'accord, nous vous proposons ce réglage de départ : … ]
> 2. Confirmer votre inscription : la première lettre arrive tout de suite et contient un bouton “Confirmer mon inscription”. Sans ce clic, rien d'autre ne part et votre adresse est effacée au bout de 7 jours.
> 3. Lire la lettre comme vous liriez n'importe quelle infolettre. Vous pouvez affiner vos réglages à tout moment avec le lien “Personnaliser ma lettre”, en haut de chaque lettre (pays, formats, nombre d'articles, médias à suivre ou à écarter).
> 4. Nous donner votre avis avec le lien “Votre avis sur la lettre”, en bas de chaque lettre. Trois questions facultatives, quelques minutes : les articles correspondent-ils à vos choix, des articles sont-ils mal rangés, autre chose. Une fois par semaine nous aide déjà beaucoup ; plus souvent si quelque chose vous frappe.
>
> Si une lettre arrive dans les indésirables, n'arrive pas à l'heure prévue, ou si un lien ne marche pas, dites-le dans le formulaire en précisant votre messagerie (Gmail, Outlook, Orange…). Le formulaire est anonyme : pour recevoir une réponse, écrivez à contact@lacrue.media.
>
> **Vos données** : votre adresse sert seulement à vous envoyer la lettre, elle n'est jamais transmise aux médias et elle est effacée dès que vous vous désinscrivez ; le formulaire d'avis ne garde ni votre adresse ni rien qui vous relie à votre inscription. Le détail est sur https://lacrue.media/confidentialite.
>
> Après les deux semaines, la lettre continue d'arriver : gardez-la si elle vous sert, ou désinscrivez-vous d'un clic en bas de n'importe quelle lettre.
>
> Merci,
> [prénom], pour l'équipe de La Crue

Vérifications faites pour ce texte :

- Rythmes, heure, thèmes (au moins un), régions facultatives : formulaire d'inscription. Pays, formats, volume, médias en priorité ou écartés : seulement dans le centre de préférences (`SubscriptionForm::normalize`, paramètre `$preferences`).
- Première lettre immédiate, bouton “Confirmer mon inscription”, effacement à 7 jours : `resources/views/public/signup.blade.php`, `config/lacrue.php` (`signup.pending_days`), ADR 007.
- “Personnaliser ma lettre” en haut, “Votre avis sur la lettre” en bas, “Me désinscrire” et “Faire une pause” en bas : `resources/views/mail/edition.blade.php` (même gabarit pour la lettre de bienvenue, `SendWelcomeLetter`).
- Formulaire anonyme, trois questions facultatives : `resources/views/public/feedback/form.blade.php`, fiche 7 de `docs/vie-privee.md`.
- Adresse jamais transmise aux médias : texte du formulaire d'inscription. Désinscription qui efface : `Preferences::unsubscribe()` supprime l'abonné, ses réglages et ses éditions.
- Ne pas promettre de réponse individuelle à un avis : le formulaire ne garde aucun moyen de recontacter la personne.

## 2. Grille des profils

Valeurs permises par le code :

| Réglage | Valeurs | Où |
|---|---|---|
| Rythme | une fois par jour, deux fois par jour, une fois par semaine | inscription |
| Heures | de 06:00 à 22:00, toutes les 30 minutes, heure de Paris ; deux heures différentes pour deux fois par jour | inscription |
| Jour (hebdo) | lundi à dimanche (samedi par défaut) | inscription |
| Thèmes | au moins un des 14 thèmes de `data/dictionnaire.json` | inscription |
| Régions | 18 régions de `data/lieux.json` (13 de métropole, 5 d'outre-mer), facultatives ; case “Aussi les médias locaux d'autres régions” | inscription |
| Médias payants | inclus avec mention (par défaut) ou exclus (“Pas de médias payants”) | inscription |
| Clics comptés | oui ou non (non par défaut) | inscription |
| Pays | France, Belgique, Suisse, Québec, Maghreb ; aucun coché = tous | préférences |
| Formats | articles, vidéos, podcasts et radio, revues ; aucun coché = tous ; “seulement les enquêtes” | préférences |
| Volume | 10, 20 ou 30 articles au plus (20 à l'inscription) | préférences |
| Médias | inclus, en priorité, écartés (lien “Plus ou moins de ce média” dans la lettre) | préférences |
| Pause | 1 semaine, 1 mois, 3 mois | préférences, lien en pied de lettre |

Médias locaux par région, d'après `data/operations/2026-11-23-regions-medias.csv` (la base fait foi depuis) : Occitanie 7, Nouvelle-Aquitaine 6, Auvergne-Rhône-Alpes 4, Bretagne 3, Provence-Alpes-Côte d'Azur 3, Normandie 2, et un seul en Guyane, Pays de la Loire, Île-de-France, Hauts-de-France, La Réunion, Grand Est. Les autres régions n'ont aucun média local : une rubrique locale n'y vit que des articles qui citent un lieu de la région.

La grille couvre chaque rythme, les heures extrêmes (06:00 et 22:00), deux heures proches, un hebdo en début de semaine, une région riche et une région pauvre en médias locaux, l'outre-mer, les pays hors France, un filtre de formats, “seulement les enquêtes” (qui peut donner une édition vide : à vérifier qu'aucune lettre vide ne part), les trois volumes, une pause et un changement de réglages en cours de test. La colonne « Messagerie » sert aussi à finir la vérification de T26 (boîte de réception chez Outlook et Orange).

| N° | Rythme et heures | Thèmes | Territoire | Autres réglages | En cours de test | Messagerie |
|---|---|---|---|---|---|---|
| 1 | une fois par jour, 07:00 | Écologie et climat, Social et travail | aucune région | défauts (20 articles), clics comptés | passe à deux fois par jour (07:00 et 18:30) la deuxième semaine | Gmail |
| 2 | une fois par jour, 06:00 | Santé | aucune région | 10 articles | pause d'une semaine pendant la première semaine, puis reprise | Outlook ou Hotmail |
| 3 | une fois par jour, 22:00 | les 14 thèmes | aucune région | 30 articles, clics comptés | | Orange |
| 4 | deux fois par jour, 07:00 et 18:30 | Luttes et mouvements, Politique et institutions | Auvergne-Rhône-Alpes | défauts | un média en priorité | Gmail |
| 5 | deux fois par jour, 12:00 et 12:30 | Justice, police et libertés ; Racisme, migrations et extrême droite | Occitanie, case “Aussi les médias locaux d'autres régions” | clics comptés | | iCloud |
| 6 | une fois par semaine, samedi 08:00 | les 14 thèmes | aucune région | “Pas de médias payants”, 30 articles | un média écarté | Orange |
| 7 | une fois par semaine, lundi 06:30 | Culture et idées (Culture et arts, Idées, histoire et sciences depuis l’ADR 046), Médias et numérique | aucune région | formats : vidéos, podcasts et radio | | autre (Free, SFR, La Poste, Proton…) |
| 8 | une fois par jour, 18:00 | International, Économie | pays : Belgique, Suisse, Québec, Maghreb (sans la France) | | | Outlook ou Hotmail |
| 9 | une fois par jour, 07:30 | Féminismes et genres, Éducation et jeunesse | Nouvelle-Aquitaine, Bretagne | “seulement les enquêtes” | retire “seulement les enquêtes” si aucune lettre ne part pendant trois jours | Gmail |
| 10 | deux fois par jour, 06:00 et 22:00 | Sport et grand air, Écologie et climat | La Réunion | 10 articles, “Pas de médias payants” | | Gmail, lu sur téléphone |

Avant d'inscrire les testeurs, un membre de l'équipe peut composer chaque profil sans rien envoyer avec `lacrue:preview` (fichier au format de `data/profils-exemple.json`, rangé hors du dépôt s'il nomme quelqu'un) pour repérer les profils qui donneraient des lettres trop maigres.

## 3. Lancement

### Prérequis

- T26 : Gmail et Outlook validés, `rua` du DMARC, `postmaster@` et `abuse@` en place (25 novembre 2026) , Google Postmaster Tools vérifié, `bonjour@` et `contact@` reçoivent les messages. Reste Orange, à vérifier avec la boîte d'un testeur.
- T32 et T34 cochées (pages « La règle » et « Vie privée » relues) : c'est le cas au 24 novembre 2026.
- Sauvegardes quotidiennes de l'add-on PostgreSQL visibles dans la console Clever Cloud.

### Étapes

1. **Activer le lien de retour** (depuis le dossier du dépôt, Clever Tools connecté à l'organisation LaCrue) :

   ```bash
   clever env set LACRUE_FEEDBACK_LINK true
   clever restart --without-cache
   ```

   Le `--without-cache` est indispensable : la configuration est mise en cache à la construction (`post_build.sh`), un `clever restart` simple garde l'ancienne valeur (`docs/deploiement-clever-cloud.md`, « Points d'attention »).

2. **Vérifier que la valeur est prise** :

   ```bash
   clever ssh
   php artisan tinker --execute="dump(config('lacrue.feedback.link_in_letters'));"   # doit afficher true
   ```

3. **Envoyer une lettre de test** à une boîte de l'équipe (rien n'est enregistré, objet préfixé « [Test] ») et vérifier, dans la version HTML et dans la version texte, le lien “Votre avis sur la lettre” en pied de lettre :

   ```bash
   php artisan lacrue:preview data/profils-exemple.json --profil=1 --envoyer=<boîte de l'équipe>
   ```

4. **Essayer le formulaire** : ouvrir https://lacrue.media/retour, envoyer une réponse d'essai (attendre quelques secondes avant d'envoyer : un envoi trop rapide est pris pour un robot), la retrouver dans `/admin/retours`, puis l'effacer depuis cette page.

5. **Vérifier la chaîne d'envoi** :
   - `php artisan schedule:list` : `lacrue:fetch` et `lacrue:send-due` chaque minute, les purges la nuit.
   - `clever logs` : le worker (`queue:work`) tourne, pas d'erreur répétée.
   - `php artisan queue:failed` : aucun envoi en échec en attente.
   - `/admin/flux` et `php artisan lacrue:diagnose` : pas de vague de flux en erreur.
   - Un membre de l'équipe s'inscrit avec un des profils de la grille, reçoit la lettre de bienvenue, confirme, puis reçoit la lettre suivante à l'heure prévue.

6. **Recruter** : envoyer le message de la partie 1. La correspondance entre une personne et un numéro de profil ne sert qu'à répartir les profils : la garder dans la messagerie de l'équipe, jamais dans le dépôt ni avec une adresse dans un tableau partagé, et l'effacer à la fin du test.

7. **Fixer le jour 1** : le premier jour où tous les testeurs inscrits ont confirmé. Les deux semaines courent à partir de ce jour. Le noter dans le journal (partie 4).

### Fin du test

```bash
clever env set LACRUE_FEEDBACK_LINK false
clever restart --without-cache
clever ssh
php artisan tinker --execute="dump(config('lacrue.feedback.link_in_letters'));"   # doit afficher false
```

Puis une lettre de test (`lacrue:preview … --envoyer=`) pour vérifier que le lien a disparu. La page `/retour` reste en ligne mais n'est plus liée ; les retours restent lisibles dans `/admin/retours` et sont effacés automatiquement après 180 jours (`lacrue:purge-feedback`). Si l'équipe veut remercier les testeurs dans la lettre, le mot de l'équipe (`/admin/mot`) paraît une fois dans la lettre suivante de chaque abonné, pas seulement des testeurs.

## 4. Suivi des deux semaines

### Chaque jour

Après le créneau du matin (le plus chargé : 06:00 à 08:00 dans la grille), compter cinq à dix minutes.

| Quoi | Comment | Ce qu'on cherche |
|---|---|---|
| Envois des dernières 24 heures | `clever ssh`, puis `php artisan tinker --execute="dump(App\Models\Edition::where('scheduled_for', '>=', now()->subDay())->toBase()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status')->all());"` | des `sent`, peut-être des `empty` (rien à envoyer) et des `cancelled` (abonné en pause) ; aucun `failed` |
| Éditions restées en file | `php artisan tinker --execute="dump(App\Models\Edition::where('status', 'composed')->where('scheduled_for', '<', now()->subMinutes(30))->count());"` | 0 |
| Envois en échec | `php artisan queue:failed` | liste vide. Les échecs gardent l'adresse dans la base et sont effacés après 7 jours (`queue:prune-failed`) : regarder chaque jour, ne jamais copier leur contenu ailleurs |
| Planificateur et worker | `clever logs` | pas d'erreur répétée, le worker redémarre chaque heure (`--max-time=3600`) |
| Flux | `php artisan lacrue:diagnose`, page `/admin/flux` | un flux en erreur trois fois de suite est signalé (`fetch.error_threshold`) ; noter lesquels pour T28 |
| Inscriptions et désinscriptions | page `/admin/inscriptions` ; `php artisan tinker --execute="dump(App\Models\Subscriber::where('status', 'active')->count());"` | les testeurs confirment ; le nombre d'abonnés actifs ne baisse pas sans raison. Seules les désinscriptions depuis la lettre de bienvenue sont comptées : une désinscription ordinaire efface l'abonné et ne laisse que la baisse du total |
| Retours | page `/admin/retours` | lire les nouveaux, noter les signalements d'indésirables, de retard ou de lien cassé |
| Clics | page `/admin/clics` | des visites vers les médias (seulement pour les testeurs qui ont accepté le comptage) |
| Délivrabilité | Google Postmaster Tools, si le domaine y est inscrit ; tableau de bord Sweego | Postmaster n'affiche des chiffres qu'au-delà d'un volume quotidien que dix testeurs n'atteindront sans doute pas ; le signalement des testeurs (partie 1) reste la source principale |

Toutes ces vérifications sont en lecture seule. Aucune ne doit afficher d'adresse email : ne pas lancer de requête qui liste des abonnés, et ne pas ouvrir le contenu des envois en échec (`failed_jobs.payload`) hors d'une enquête sur un incident.

### Journal

Une ligne par jour, dans un fichier ou un document de l'équipe, sans aucune donnée personnelle : date, envois (`sent`, `empty`, `cancelled`, `failed`), échecs de la file, flux en erreur, retours reçus, incident ou non. Ce journal alimente T28.

### Ce qui compte comme « incident technique »

Le critère de T27 est « deux semaines d'envois sans incident technique ». Est un incident :

1. une lettre due qui ne part pas : édition `failed`, édition restée `composed`, ou créneau manqué (planificateur ou worker arrêté plus longtemps que le rattrapage de 15 minutes, `send.catch_up_minutes`), sauf édition vide ou abonné en pause ;
2. une lettre partie en double, ou partie à une autre heure que celle choisie (au-delà du rattrapage) ;
3. une lettre refusée par la messagerie d'un testeur, ou une authentification SPF, DKIM ou DMARC en échec ;
4. une erreur serveur (page 500) ou une page inaccessible sur un parcours de testeur : inscription, confirmation, centre de préférences, pause, désinscription, `/retour`, liens `/r/…` ;
5. un lien de la lettre qui mène à une erreur (lien de désinscription, de préférences, d'article compté) ;
6. la collecte arrêtée pour tous les flux pendant plus d'une heure ;
7. une entorse aux règles du produit : texte complet d'un article dans la lettre, identifiant d'abonné dans un lien d'article, pixel ou lien réécrit par le relais ;
8. une fuite ou un affichage de donnée personnelle (adresse d'un abonné visible par un autre, dans une page ou un journal).

N'est pas un incident technique (mais va dans le bilan) : un flux de média en panne, un article mal rangé, un média trop ou pas assez présent, une édition vide parce qu'un filtre est très étroit, une lettre classée en indésirables chez un testeur quand l'authentification passe (signalement de délivrabilité, à suivre de près).

Règle validée par l'équipe le 24 novembre 2026 : après un incident, il est corrigé, noté dans le journal, et le compte des deux semaines repart du lendemain de la correction. Les points 7 et 8 arrêtent le test jusqu'à correction.

## 5. Pour le bilan (T28)

T28 attend une synthèse dans `docs/bilan-poc.md` et la mise à jour des tâches de la v1. Les sources :

- **Qualité de la sélection** : les réponses à “Les articles correspondent-ils à vos choix ?” (oui, en partie, non) et les remarques de `/admin/retours`, rapprochées des profils de la grille quand un testeur le précise.
- **Articles mal rangés** : la question dédiée du formulaire ; pour chaque cas, trouver la source du classement (catégorie du flux, mot du dictionnaire, thème par défaut du média) dans l'administration (`/admin/correspondances`, `/admin/dictionnaire`) et en tirer les corrections de mots ou de correspondances.
- **Médias trop ou pas assez présents** : `/admin/clics` (7 et 30 jours), les remarques des testeurs, et les profils 4 et 6 (médias en priorité ou écartés) pour juger les plafonds de `selection` dans `config/lacrue.php`.
- **Flux à problème** : le journal quotidien, `lacrue:diagnose` et `/admin/flux` en fin de test.
- **Règle de diversité et fraîcheur** : retours sur la répétition d'un même média, sur des articles trop anciens (fenêtres de 3 et 10 jours, ADR 008), sur les rubriques locales des régions pauvres en médias (profils 9 et 10).
- **Fonctionnement** : le journal (envois, échecs, incidents et leur correction), la délivrabilité par messagerie, les éditions vides (profil 9).
- **Rythmes, volumes, heures** : les remarques du champ “Autre chose ?”.

Toute correction du dictionnaire, de la règle ou des réglages qui en sortira touche la page « La règle » : la mettre à jour dans le même commit (CLAUDE.md).

## Points non vérifiés

- Ce que montre le tableau de bord Sweego quand le suivi est désactivé (rebonds, plaintes) : à confirmer. Aucun traitement automatique des rebonds n'existe dans le code.
- Seuil de volume de Google Postmaster Tools : à confirmer une fois le domaine inscrit.
- Mention dans `docs/vie-privee.md` de la liste de recrutement tenue par l'équipe (correspondance personne et profil) : à voir avec la personne chargée de la conformité.
