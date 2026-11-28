# Refonte du site · étape 1 : les textes

Tous les textes que voit un lecteur sur le site, page par page : ce que le code écrit aujourd'hui, la réécriture proposée d'après le cadre des écrits (parties 1 à 4, 6 et 7) et le vocabulaire de la lettre validée le 26 novembre 2026, et pourquoi. **À valider avant tout design.**

L'inventaire est en deux fichiers :

- [A · Parcours du lecteur et cadre commun](parts/A-parcours.md) : en-tête et pied, inscription, merci, confirmation, réglages, réglage d'un média, désinscription, « Vous lisez toujours ? », liens expirés, erreurs, messages de validation (A1 à A181).
- [B · Pages de référence](parts/B-reference.md) : la règle, les mots du classement, l'annuaire et la fiche d'un média, le cadre de la page vie privée, le retour des testeurs (B1 à B173).

**Comment relire.** Statuts : **Inchangé** (le texte suit déjà le cadre), **Modifié** (nouveau texte, la règle est citée), **À trancher** (deux options, recommandation en premier). Réécrivez directement dans les fichiers ou répondez par numéro (« A60 : option B », « B12 : je préfère … »).

| Partie | Inchangé | Modifié | À trancher |
| --- | --- | --- | --- |
| A · Parcours | 84 | 90 | 7 |
| B · Référence | 95 | 71 | 7 |

---

## 1. Phrases inexactes aujourd'hui en ligne

Le site affichait ces phrases ; elles ne disaient pas ce que fait le code. **Corrigées le 26 novembre 2026**, sans attendre le design, après vérification dans le code (correction minimale du fait ; la réécriture complète reste celle des tableaux A et B). Restent en l'état : A121 (les deux boutons font la même chose : les explications le disent, la fusion est un choix à faire) et A156 (non vérifié).

**La règle (`/la-regle`)**

- **B29** (vérifié) : « Une rubrique par thème, dans l'ordre que vous avez choisi ». Avec « tous les thèmes », les rubriques sont rangées par nombre d'articles (`EditionComposer`).
- **B31** (vérifié) : « Une place pour chacun » ne cite que l'absence des dernières lettres. Le code fait d'abord passer les médias qui ont encore un article jamais paru dans la rubrique, puis les plus longtemps absents, tirage au sort à égalité (`DiversityPicker`).
- **B35** (vérifié) : l'article de tête est le premier qui a une image, placé en tête de **sa** rubrique (`EditionComposer::lead`), pas forcément en tête de la lettre, et avant les articles plus récents de cette rubrique.
- **B19** : « nous ne gardons que le titre, un extrait, la date, l'image et le lien ». Les catégories du flux sont gardées aussi (`article_categories`), et la page en parle plus bas.
- **B26, B58, B61** : « un fichier du logiciel, que n'importe qui peut relire ». Pas encore vrai : le dépôt sera public à T42.

**Médias**

- **B141** (vérifié) : « rangé d'après les mots de son titre et de son extrait ». Le classement lit le titre et l'adresse, jamais l'extrait.
- **B54** : le chapo des mots dit que les catégories sont comparées aux racines ; elles passent par la table relue à la main, les racines ne servent qu'à suggérer.
- **B122** : « améliorer sa place dans la lettre » laisse croire que le score du flux joue sur la sélection ; il n'est pas utilisé par `app/Domain/Selection`.
- **B148** : « nous ne mesurons rien de vos lecteurs », sur une fiche qui affiche le rapport de clics. Proposé : dire que nous comptons des clics, en totaux, sans rien sur les personnes.

**Parcours**

- **A121** (vérifié) : « Me désinscrire » et « Supprimer mes données » font la même chose (`Preferences::unsubscribe()` appelle `erase()`).
- **A138** : « Il ne reste rien de vous chez nous » : faux tant que les sauvegardes quotidiennes de la base (7 jours) contiennent l'adresse.
- **A50** : « Pause en un clic » : il faut ouvrir les réglages, choisir une durée, valider.
- **A59** : « Si vous étiez déjà inscrit, rien ne change » : faux pour une adresse en attente depuis plus de 24 heures, qui repart avec les nouveaux choix.
- **A157, A158** : « Votre adresse a été effacée », « Vous êtes déjà désinscrit » s'affichent aussi pour une inscription en attente ou réinscrite.

**Retour et vie privée**

- **B156, B157** : « toutes facultatives » alors qu'une erreur demande de répondre à au moins une question ; « nous ne gardons pas votre adresse IP » à nuancer (clé de compteur dans le cache, d'après le registre).
- `docs/vie-privee.md` : « Dernière mise à jour : 25 novembre 2026 », alors que l'historique a une ligne du 26 novembre.

## 2. Les choix à faire (« À trancher »)

Recommandation en premier ; le détail est dans chaque fichier.

- **A12** : première option du fuseau, « Selon les régions et territoires cochés » (à l'inscription, il n'y a que des régions).
- **A60** (merci) : « Une erreur dans l'adresse ? » au lieu de « Si ce n'était pas vous ».
- **A81** : titre de la page des réglages, garder « Vos réglages » plutôt que « Personnaliser votre lettre ».
- **A110, A124** : un seul trio pour le choix par média, dans le même ordre sur les deux pages : « Prioritaire · Normal · Ne plus recevoir ».
- **A121** : fusionner « Me désinscrire » et « Supprimer mes données » en un seul bouton (le registre de vie privée suivra).
- **A155** (lien expiré) : « Revenir à l'accueil · Voir les médias » plutôt que « S'inscrire de nouveau ».
- **B1** : titre de l'onglet de la règle, « Comment les articles sont choisis » plutôt que « La règle ».
- **B44** : ajouter « Pas de cookie sur ce site, et pas de mesure d'audience » à « Ce que nous ne faisons jamais ».
- **B50** : un intertitre « Vous lisez toujours ? » pour la reconfirmation, aujourd'hui sous « Ce qui est mesuré ».
- **B54** : corriger le chapo des mots du classement (voir plus haut).
- **B75** : filtre « Sans accès payant », et « Afficher aussi les médias pas encore repris » sorti du groupe « Accès ».
- **B141** : « titre et adresse » au lieu de « titre et extrait » (voir plus haut).
- **B148** : encart pour les médias, dire qu'on compte des clics en totaux.

## 3. À corriger dans le code, hors textes

- Le délai de « 7 jours » écrit en dur dans cinq vues, au lieu de `lacrue.signup.pending_days`.
- « 8 h 00 » au lieu de « 8 h » sur la page des réglages (A92).
- Deux boutons primaires sur la page des réglages quand l'inscription est en attente.
- Apostrophe droite dans « Provence-Alpes-Côte d'Azur » (`data/lieux.json`).
- La nouvelle phrase du consentement aux clics (A39, A114) devra être reprise mot pour mot dans `docs/vie-privee.md` (cadre, partie 7).

Les écarts avec le design system relevés ici (étapes du parcours, format des messages, sommaire en graduation) iront dans `docs/refonte-lettre/arbitrages.md`, pour la note à Olivier.

---

## Validation

Textes validés le 26 novembre 2026, avec les recommandations sur les 14 points à trancher (A12, A60, A81, A110 et A124, A121, A155, B1, B44, B50, B54, B75, B141, B148). Ils s'appliquent page par page, au moment de la refonte de chaque page (étape 3). A121 (un seul bouton d'effacement) demandera de reprendre `docs/vie-privee.md` dans le même commit.
