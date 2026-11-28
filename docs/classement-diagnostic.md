# Classement des articles · diagnostic du corpus

Analyse du 26 novembre 2026, sur les 5 646 articles en base de l'instance La Crue (186 médias), en lecture seule. Rien n'a été modifié. Les pistes restent déterministes : listes de mots et tables validées par une personne, aucun modèle (ADR 003).

## 1. Méthode

Trois contrôles, tous reproductibles par un script :

1. **Répartition** : d'où vient le thème de chaque article (catégorie validée, mots du titre et de l'adresse, thème par défaut du média).
2. **Contrôle croisé** : les 2 181 articles classés par une catégorie validée servent de référence. On leur applique le dictionnaire seul et on compare. Limite : une catégorie de média n'est pas une vérité, et un article a souvent deux sujets légitimes ; une précision basse désigne un mot à regarder, pas forcément une erreur.
3. **Chapo a posteriori** : le dictionnaire est appliqué au chapo, qui ne sert jamais au classement, pour voir s'il confirme la décision prise. Limite : ce contrôle hérite des défauts du dictionnaire. À la lecture d'un échantillon, la moitié environ des « contradictions » sont un second sujet légitime.

## 2. Ce que disent les chiffres

| Source du thème | Articles | Part | Le chapo confirme | Le chapo contredit nettement |
| --- | --- | --- | --- | --- |
| Catégorie validée | 2 181 | 39 % | 45 % | 6 % |
| Mots du titre ou de l'adresse | 2 138 | 38 % | 61 % | 4 % |
| Thème par défaut du média | 1 307 | 23 % | 25 % | 5 % |
| Aucun thème | 20 | | | |

Contrôle croisé : sur les articles de référence, le dictionnaire reconnaît quelque chose dans 65 % des cas, et tombe sur un thème de la catégorie dans 71 % de ces cas. Par thème, la précision va de 70 % (international, écologie) à 25 % (éducation, économie).

## 3. Faiblesses, de la plus coûteuse à la moins coûteuse

### 3.1 Les rubriques de l'adresse sont lues comme des mots

Le classement lit tout le chemin de l'adresse. Quand un site range ses articles dans une rubrique, le nom de la rubrique compte comme un mot du titre.

- Radio Parleur : toutes les adresses commencent par `/penser-les-luttes/`. 444 articles sont classés « Luttes et mouvements » pour cette seule raison ; c'est ce qui fait de « lutte » la racine la plus active du corpus (761 déclenchements, dont 538 par l'adresse). Sans ce segment, 208 de ces articles auraient un autre thème et 106 retomberaient au thème par défaut.
- La Clé des ondes : `/le-plat-de-resistance/` donne « Luttes » à 19 émissions. L'Humanité : `/en-debat/` donne « Culture et idées ». Arrêt sur images : `/chroniques/` aussi.
- À l'inverse, `/monde/`, `/politique/` ou `/police-justice/` (L'Humanité, Le Canard enchaîné, Mediapart) sont de bons signaux.

En tout : 170 rubriques d'adresse vues au moins 3 fois, sur 57 médias ; 52 déclenchent un thème, pour 986 articles.

### 3.2 Des racines attrapent des mots sans rapport

Une racine de plus de 3 lettres reconnaît tout mot qui commence par elle.

| Racine | Thème | Faux amis attrapés | Articles mal classés par ce seul mot |
| --- | --- | --- | --- |
| trans | Féminismes et genres | transition, transports, transformer, transfert | 41 |
| media | Médias et numérique | Mediapart, Mediacités, médiateur | 8 |
| livre | Culture et idées | livrer, livreur, livret | 5 |
| social | Social et travail | socialiste, socialisme | 4 |
| presse | Médias et numérique | pressent | 3 |

### 3.3 Des mots de forme pris pour des sujets

« débat », « chronique », « entretien », « essai » rangent en « Culture et idées » des articles qui parlent d'autre chose : ils disent la forme du papier, pas son sujet. Contre la référence : débat 1 bon sur 14, chronique 1 sur 12, entretien 5 sur 16, essai 3 sur 10.

### 3.4 Près d'un article sur quatre n'a que le thème de son média

- 782 de ces 1 307 articles viennent de flux **sans aucune catégorie** (Spectre, Politis, La Clé des ondes, Greenletter Club, The Conversation…) : valider des correspondances n'y changera rien. Seuls les mots du titre peuvent les classer.
- 732 reçoivent **deux thèmes par défaut** à la fois, donc deux rubriques possibles sans raison propre à l'article.
- Quelques thèmes par défaut sont à revoir (Mediapart en « Médias et numérique », Spectre en « Social » et « International »).
- Le chapo ne confirme le thème par défaut que dans 25 % des cas.

### 3.5 Le dictionnaire manque de noms propres et d'événements

Rappel faible : quand la catégorie dit « Politique », les mots ne le trouvent que dans 29 % des cas ; santé 17 %, économie 18 %. Mots fréquents dans les titres de référence, presque toujours liés à un seul thème, absents du dictionnaire : Mélenchon, Glucksmann, Lisnard, Tondelier, maires (politique) ; COP31, énergétique, pétrolier (écologie) ; génocide, Netanyahou, Poutine, Ukraine (international) ; cancer, malades (santé) ; gilets jaunes, lycéen (luttes) ; dessin (culture).

### 3.6 Une catégorie validée fait taire les mots

Ordre strict (ADR 017) : dès qu'une catégorie validée existe, le titre n'est plus lu. Une catégorie large l'emporte alors sur un titre précis. Exemples : « Soutien aux femmes de chambre de l'Imperator en lutte » classé seulement « International » ; « En Guyane, l'ONF va ouvrir 20 000 hectares de forêt primaire à l'exploitation » classé seulement « Luttes ».

### 3.7 Plusieurs thèmes, sans thème principal

419 articles ont 3 thèmes ou plus (jusqu'à 7). La composition place l'article dans la première rubrique du lecteur où il a sa place : un thème attrapé par un mot secondaire pèse autant que le sujet principal.

### 3.8 Les catégories en attente pèsent peu

4 524 catégories attendent une décision, mais 26 seulement ont au moins 3 articles (87 articles), et 155 au moins 2. C'est une longue traîne : une courte séance suffit, et elle ne changera pas le diagnostic.

## 4. Pistes, toutes déterministes

| | Piste | Ce que ça corrige | Coût |
| --- | --- | --- | --- |
| A | **Traiter les rubriques d'adresse comme des catégories** : elles passent par la table des correspondances, validée par une personne, et ne sont plus lues comme des mots. Seul le dernier segment (le titre dans l'adresse) reste lu. | 3.1 (986 articles) | Code, ADR, page « La règle » ; 170 rubriques à décider |
| B | **Racines exactes** : écrire les formes voulues au lieu d'un préfixe trop court (« transgenre », « transphob », « transidentit »…), ou permettre de marquer une racine « mot entier ». | 3.2 | Sans code pour le premier ; petit changement pour le second |
| C | **Retirer les mots de forme** des thèmes (débat, chronique, entretien, essai). | 3.3 | Dictionnaire seul |
| D | **Enrichir le dictionnaire** avec les mots candidats du contrôle croisé, relus un par un. Les noms propres vieillissent : à revoir à chaque audit. | 3.4, 3.5 | Dictionnaire seul |
| E | **Revoir les thèmes par défaut** d'une dizaine de médias, et n'en garder qu'un quand le second n'apporte rien. | 3.4 | Administration |
| F | **Un thème principal** : compter les racines reconnues, le titre avant l'adresse, et ne garder que les deux thèmes les plus appuyés. | 3.7 | Code, ADR, page « La règle » |
| G | **Laisser le titre compléter une catégorie** quand il porte au moins deux racines d'un même thème. | 3.6 | Code, ADR 017 à amender ; à mesurer avant |
| H | **Une commande d'audit** en lecture seule (`lacrue:audit-classement`) qui refait ces tableaux : précision de chaque racine, mots candidats, médias au thème par défaut, contradictions du chapo. Elle propose, une personne décide. | Le suivi dans le temps | Code |

Ordre conseillé : C et B (immédiat, sans code), puis A (le plus gros gain), D et E, H pour rendre l'exercice régulier, enfin F et G après mesure.

Sur H : c'est un comptage, pas un classifieur entraîné. Rien n'est appris ni appliqué automatiquement, la règle reste une liste de mots publique.

## 5. Contre-épreuve : lecture par une IA (26 novembre 2026)

Hors du logiciel, pour l'audit seulement. 1 200 articles tirés au hasard (400 par source de thème) ont été lus par une IA (Claude), titre et chapo, sans voir le classement de La Crue. Elle donne un thème principal, jusqu'à deux thèmes secondaires et une confiance. Limites : un seul lecteur par article, et l'IA n'est pas une vérité ; la frontière de « Culture et idées » (entretiens, livres, histoire) est celle où elle s'écarte le plus.

| Source du thème chez La Crue | Thème principal de l'IA retrouvé | Retrouvé seulement comme thème secondaire | À côté | Indéterminé |
| --- | --- | --- | --- | --- |
| Catégorie validée | 66 % | 17 % | 14 % | 4 % |
| Mots du titre ou de l'adresse | 64 % | 21 % | 14 % | 2 % |
| Thème par défaut du média | 35 % | 16 % | 46 % | 4 % |
| **Corpus entier (pondéré)** | **58 %** | **18 %** | **21 %** | **3 %** |

Ce que cette lecture confirme, et ce qu'elle ajoute :

- **Le thème par défaut est le vrai point faible** : près d'un article sur deux est à côté, et il porte en moyenne un thème de trop. Médias les plus touchés : Imagine, L'aut'journal, Politis, The Conversation, Spectre, Mediapart.
- **Catégories et mots se valent** (14 % à côté). Les mots ne sont donc pas moins fiables qu'une catégorie validée.
- **« Social et travail » sert de fourre-tout** : quand La Crue le donne, l'IA ne le reconnaît que dans 26 % des cas. Causes : des catégories larges comme « Société » validées vers ce thème, et des thèmes par défaut. « Luttes et mouvements » (45 %), « Politique » (53 %) et « International » (54 %) suivent.
- **« lutte » est la première racine en cause** dans les erreurs des mots (27 cas sur 56), par les adresses de Radio Parleur surtout (section 3.1).
- **Thèmes que La Crue manque** : santé (retrouvée dans 28 % des cas), économie (42 %), luttes (44 %), racisme et extrême droite (49 %).
- **Des catégories validées trop larges** : « Société » (L'Humanité) envoie en « Social » un article sur une enquête pour tentative de meurtre ; « Histoire » (Fondamental) envoie en « Culture » un article sur l'antisémitisme.

Piste ajoutée :

| | Piste | Ce que ça corrige | Coût |
| --- | --- | --- | --- |
| I | **Catégories « larges »** : marquer dans la table des correspondances les catégories fourre-tout (Société, Histoire, Actualités…). Elles ne décident que si les mots du titre ne disent rien. | 3.6, et le fourre-tout « Social » | Code, ADR 017 à amender, page « La règle » |

La piste E (thèmes par défaut) remonte en tête des priorités avec A : ce sont les deux corrections qui touchent le plus d'articles.

## 6. Suivi des corrections

Mesure refaite sur les mêmes 1 200 articles lus par l'IA, après chaque étape.

| Étape | Thème principal retrouvé | Secondaire seulement | À côté | Thèmes en trop par article |
| --- | --- | --- | --- | --- |
| Départ (26 novembre 2026) | 57,6 % | 18,2 % | 21,1 % | 0,58 |
| Rubriques d'adresse (ADR 023, 86 décisions) et 11 thèmes par défaut | 58,6 % | 18,6 % | 19,6 % | 0,47 |
| Dictionnaire : 20 racines retirées, 144 ajoutées (348 au total) | 62,5 % | 17,8 % | 16,6 % | 0,41 |

Étape 1, le 26 novembre 2026 :

- Pistes A et E appliquées. 34 rubriques d'adresse validées, 51 écartées, 9 laissées en attente ; la catégorie « Penser les luttes » de Radio Parleur (447 articles) écartée.
- Thèmes par défaut revus pour Spectre, La Clé des ondes, Climax, Le Média, Politis, The Conversation France, L'aut'journal, Presse-toi à gauche !, Mediapart, Café pédagogique et Le Courrier.
- Le gain vient surtout du thème par défaut (à côté : 182 → 150 sur 400). Plus d'articles retombent maintenant sur ce thème par défaut (1 427, soit 25 %) : c'est le dictionnaire qui doit les rattraper (pistes B, C, D).

Étape 2, le 27 novembre 2026 :

- Pistes B, C et D appliquées, chaque mot testé d'abord sur le corpus (nombre d'articles attrapés, mots réellement reconnus, justesse contre la lecture IA et les catégories validées). Les candidats trop larges ont été laissés de côté (« juge », « frontière », « festival », « ministre », « sexuel »…).
- Retirées : débat, chronique, essai, entretien ; monde ; assemblée ; vélo ; trans ; presse ; social, sociale, société, solidarité ; résistance, rassemblement, antifa ; jeunesse ; capitalisme ; droits ; mer. Remplacées par des formes précises quand il y en a (« assemblée nationale », « transgenre », « sécurité sociale », « journaliste »…).
- Ajoutées : des mots de sujet, des pays, et des noms propres d'actualité (personnalités politiques, chaînes). Ces noms vieillissent : à revoir à chaque audit.
- Par source, sur l'échantillon : à côté 182 → 125 pour le thème par défaut, 56 → 44 pour les mots, inchangé pour les catégories (54 → 53).
- **Réserve** : les mots ont été choisis en partie sur ce même échantillon, la mesure est donc optimiste. Un nouvel échantillon, lu à l'aveugle, donnera le vrai chiffre.
- Restent faibles : « Social et travail » (précision 40 %), « Luttes et mouvements » (rappel 47 %), santé (rappel 31 %), économie (rappel 49 %) ; et les catégories validées trop larges, que les pistes G et I traiteraient.
- Quelques faux amis repérés dans les essais, à corriger au prochain passage : « taxe » attrape « taxés de », « malad » attrape un nom de lieu (« La Maladière »).

## 7. Contrôle sur un échantillon neuf (27 novembre 2026)

600 autres articles, tirés au hasard hors du premier échantillon, lus à l'aveugle de la même façon. Pour chacun : son classement avant les corrections, et celui d'aujourd'hui. C'est le chiffre à retenir ; marge d'environ 4 points sur chaque pourcentage.

| | Thème principal retrouvé | Secondaire seulement | À côté | Thèmes en trop par article |
| --- | --- | --- | --- | --- |
| Avant les corrections | 57,8 % | 18,3 % | 21,7 % | 0,55 |
| Aujourd'hui | 60,3 % | 18,2 % | 19,3 % | 0,42 |

Le gain réel est donc d'environ la moitié de celui mesuré sur le premier échantillon (62,5 %), qui avait servi à choisir les mots.

| Source du thème, aujourd'hui | Articles | Principal retrouvé | À côté |
| --- | --- | --- | --- |
| Catégorie ou rubrique validée | 269 | 61 % | 18 % |
| Mots du titre | 212 | 73 % | 8 % |
| Thème par défaut du média | 117 | 37 % | 40 % |

- **Les mots sont devenus la source la plus fiable** : à côté dans 8 % des cas, contre 14 % avant.
- **Le thème par défaut reste mauvais** (40 % à côté) et pèse encore un article sur cinq : chaque mot ajouté qui en tire un article est un gain.
- **Les catégories validées plafonnent** (18 % à côté) : des catégories trop larges décident seules. C'est maintenant le premier chantier (pistes G et I).
- « Social et travail » reste le thème le moins sûr (précision 38 %), puis « Politique » (52 %).

## 8. Simulation des changements de règle (27 novembre 2026)

Rien n'est appliqué. Simulation fidèle au classement en production (5 648 articles sur 5 648 reproduits à l'identique), mesurée sur les 1 800 articles lus par l'IA, hors articles indéterminés. Chiffres de l'échantillon neuf (600), qui n'a servi à aucun réglage.

| Règle | Thème principal retrouvé | À côté | Thèmes justes | Thèmes par article |
| --- | --- | --- | --- | --- |
| Actuelle (la première source décide seule, ADR 017) | 61,7 % | 19,8 % | 69 % | 1,38 |
| Catégories « larges » rétrogradées derrière les mots (piste I) | 62 à 63 % | 18 à 19 % | | |
| Mots du titre d'abord, catégories ensuite | 63,7 % | 16,6 % | | |
| Catégories et mots ensemble, sans plafond (piste G) | 67,8 % | 15,3 % | 69 % | 1,58 |
| **Catégories et mots ensemble, deux thèmes au plus** | **65,8 %** | **15,7 %** | **72 %** | **1,42** |
| Idem, un seul thème | 55,2 % | 20,6 % | 78 % | 1,03 |

- **Marquer des catégories « larges » rapporte peu** (un point environ), pour un travail manuel de plus : piste I abandonnée.
- **Lire le titre même quand une catégorie est validée rapporte quatre points**, et autant de classements à côté en moins. Sans plafond, l'article reçoit trop de thèmes ; avec deux thèmes au plus, on garde l'essentiel du gain et la part de thèmes justes monte.
- Départage retenu pour le plafond : d'abord les thèmes donnés à la fois par une catégorie et par le titre, puis ceux du titre (le plus de mots reconnus d'abord), puis ceux des catégories. Les deux autres ordres testés donnent un point de moins, dans la marge.
- 1 152 articles sur 5 648 changeraient de thèmes ; les 338 articles à trois thèmes ou plus n'en auraient plus que deux (piste F réglée du même coup).
- Ce serait un amendement de l'ADR 017, et une mise à jour de la page « La règle ».

## 9. Règle appliquée : catégories et titre ensemble (27 novembre 2026)

La règle « catégories et mots ensemble, deux thèmes au plus » est en production (ADR 024), et les 5 715 articles ont été reclassés après un essai à blanc.

- **La production reproduit la simulation** : les thèmes enregistrés sont ceux de la simulation pour les 5 715 articles, sans exception.
- **Échantillon neuf (600 articles)** : thème principal retrouvé 65,8 % (61,7 % avant), à côté 15,7 % (19,8 %), thèmes justes 72 % (69 %), 1,42 thème par article.
- **Premier échantillon (1 200 articles, pondéré)** : thème principal retrouvé 68,3 %, à côté 14,6 %, thèmes justes 73 %. Chiffre optimiste : les mots du dictionnaire ont été réglés sur cet échantillon.
- Plus aucun article n'a trois thèmes ou plus (338 avant).

Point faible connu : à égalité (deux thèmes du titre avec une racine chacun, par exemple), c'est l'ordre alphabétique des identifiants qui départage. Exemple relevé à l'essai : « Mouvement lycéen : les médias refusent la critique » garde Culture et Éducation, et perd Médias. Piste simulée le même jour : à égalité, préférer un thème par défaut du média.

| Départage à égalité | Thème principal retrouvé (neuf) | À côté (neuf) | Thème principal (premier échantillon) | Articles qui changeraient |
| --- | --- | --- | --- | --- |
| Ordre alphabétique (en production) | 65,8 % | 15,7 % | 68,3 % | |
| Thème du média à égalité de mots reconnus | 65,2 % | 16,2 % | 68,0 % | 97 |
| Thème du média avant le nombre de mots | 65,1 % | 16,4 % | 67,6 % | 188 |

Le départage par le thème du média ne gagne rien, et perd un demi-point (dans la marge) : le thème du média est souvent large, et prend la place d'un thème plus précis du titre. **Piste abandonnée, l'ordre alphabétique reste.** L'alphabet départage 372 articles sur 5 715 (6,5 %) : l'enjeu est petit. Le gain suivant est plutôt dans le dictionnaire (racines trop larges, section 3.2).

## 10. D'où viennent les articles encore à côté (27 novembre 2026)

Après la règle de l'ADR 024, 289 des 1 749 articles lus (hors indéterminés) restent classés à côté. Répartition selon ce qui a rangé l'article :

| Ce qui range l'article | Articles lus | À côté | Part des erreurs |
| --- | --- | --- | --- |
| Rien : thème par défaut du média | 453 | 183 (40 %) | 63 % |
| Mots du titre seuls | 614 | 52 (8 %) | 18 % |
| Catégorie validée seule | 205 | 38 (19 %) | 13 % |
| Catégorie validée et mots du titre | 477 | 16 (3 %) | 6 % |

- **Le thème par défaut est le problème principal.** Dans le corpus, 1 388 articles sur 5 715 (24 %) n'ont que lui.
- **Des thèmes par défaut sont faux** : Pratiques (santé, rangé en Médias), Fondamental, Là-bas si j'y suis, Imagine, Mediacités, Parallèle Sud, Guyaweb, Iaata, Le Moment : aucun de leurs articles lus n'a ce thème pour sujet principal.
- **Pour un média généraliste, aucun thème par défaut n'est juste** : Politis 12 %, Mediapart 13 %, Le Courrier 15 %, L'Humanité 4 %.
- Parmi les 183 articles « défaut, à côté » : 58 ont une catégorie en attente, 109 n'ont que des catégories ignorées, 16 n'en ont aucune.
- Thème le plus souvent manqué : Culture et idées (65 fois), puis Luttes, Médias, Justice, Écologie.

Pistes simulées (échantillon neuf ; rien n'est appliqué) :

| Piste | Thème principal retrouvé | À côté | Articles qui changeraient |
| --- | --- | --- | --- |
| Règle en production | 65,8 % | 15,7 % | |
| Ignorer les correspondances « Société » vers Social | 65,8 % | 15,7 % | 70 |
| « lutte contre » ne compte plus pour Luttes | 65,8 % | 15,7 % | 30 |
| Avant le thème du média : mots du dictionnaire dans les catégories en attente | 67,6 % | 14,0 % | 134 |
| Avant le thème du média : mots du dictionnaire dans le chapo | 68,7 % | 12,9 % | 785 |
| Les deux | 69,2 % | 12,3 % | 824 |
| Aucun thème par défaut (article non rangé) | 72,1 % des articles rangés | 9,0 % | 19 % des articles sortent des rubriques |

- « Société » et « lutte contre » : aucun effet mesurable, pistes abandonnées.
- Les catégories en attente : gain net pour peu d'articles, sans rien lire de plus que ce qu'on lit déjà.
- Le chapo en dernier recours : le plus gros gain. Il a été écarté jusqu'ici (le chapo sert au contrôle, pas au classement) ; ici il ne remplacerait que le thème par défaut, faux quatre fois sur dix.
- Corriger les thèmes par défaut faux ne se simule pas honnêtement sur l'échantillon qui les a révélés ; l'effet se mesurera au prochain contrôle.

## 11. Lire le chapo pour classer : cinq variantes simulées (27 novembre 2026)

5 300 articles sur 5 715 ont un chapo. Simulation sur l'échantillon neuf, toujours avec deux thèmes au plus ; rien n'est appliqué.

| Façon de lire le chapo | Thème principal retrouvé | À côté | Thèmes justes | Thèmes par article |
| --- | --- | --- | --- | --- |
| Pas lu (en production) | 65,8 % | 15,7 % | 72 % | 1,42 |
| Dernier recours, deux mots reconnus au moins | 66,4 % | 14,1 % | 73 % | 1,42 |
| Dernier recours (à la place du thème du média) | 68,7 % | 12,9 % | 72 % | 1,46 |
| Dernier recours, et départage entre thèmes à égalité | 68,8 % | 12,8 % | 73 % | 1,46 |
| Titre et chapo ensemble, le titre compte double | 71,7 % | 11,1 % | 70 % | 1,70 |
| Titre et chapo ensemble, à égalité | 72,1 % | 10,6 % | 70 % | 1,70 |

- Lire le chapo avec le titre retire un tiers des articles à côté (15,7 % vers 10,6 %) et retrouve le thème principal 6 points plus souvent.
- Le prix : davantage d'articles reçoivent un second thème (1,70 par article contre 1,42), et ce second thème est un peu moins souvent juste (70 % contre 72 %).
- Exiger deux mots reconnus dans le chapo fait perdre presque tout le gain.
- Réserve : la lecture de référence a été faite sur le titre et le chapo. Une règle qui lit le chapo est donc jugée sur le texte qu'elle lit ; le gain réel pour un lecteur qui ouvre l'article est sans doute un peu plus faible.

## 12. Règle appliquée : l'extrait lu avec le titre (27 novembre 2026)

La variante « titre et extrait ensemble, à égalité » est en production (ADR 025). Essai à blanc : 2 435 articles sur 5 714 changeaient de thèmes. Les 5 720 articles ont été reclassés.

- **La production reproduit la simulation** pour les 5 720 articles, sans exception.
- **Échantillon neuf** : thème principal retrouvé 72,1 % (65,8 % avant), à côté 10,6 % (15,7 %), thèmes justes 70 % (72 %), 1,70 thème par article (1,42).
- **Premier échantillon (pondéré)** : thème principal retrouvé 74,7 %, à côté 10,2 %, thèmes justes 71 %.
- **Articles rangés par le seul thème de leur média** : 458 sur 5 720 (8 %), contre 1 388 (24 %).

Depuis le premier contrôle sur l'échantillon neuf (57,8 % et 21,7 % avant toute correction), le thème principal est retrouvé 14 points plus souvent et les articles à côté sont divisés par deux.

Restent à faire : corriger les thèmes par défaut faux (section 10), qui ne pèsent plus que sur 8 % des articles ; relire les racines du dictionnaire les plus bruyantes dans les extraits, au prochain contrôle.

## 13. Thèmes par défaut corrigés pour huit médias (27 novembre 2026)

Changés dans l'administration (serveur MCP, noté au journal), après essai à blanc ; les articles de chaque média ont été reclassés.

| Média | Avant | Après |
| --- | --- | --- |
| Pratiques | Médias et numérique | Santé |
| Fondamental | Culture et idées | Politique et institutions, Justice, police et libertés |
| Là-bas si j'y suis | International | Culture et idées |
| Imagine | Médias et numérique | Écologie et climat, Santé |
| Mediacités | Luttes et mouvements | Politique et institutions, Justice, police et libertés |
| Parallèle Sud | Social et travail | Écologie et climat, Culture et idées |
| Guyaweb | Social et travail | Justice, police et libertés, Politique et institutions |
| Iaata | Justice, police et libertés | Luttes et mouvements, Justice, police et libertés |

Le Moment reste en International : ses articles lus sont trop dispersés pour trancher. L'effet ne se mesure pas sur les échantillons qui ont révélé ces erreurs : il se lira au prochain contrôle, sur des articles neufs. Depuis l'ADR 025, le thème par défaut ne décide plus que pour 8 % des articles.

## 14. Contrôle sur 600 articles jamais lus (27 novembre 2026)

Troisième échantillon : 600 articles tirés au hasard parmi les 3 495 qui ont un extrait et n'ont servi à aucun des deux premiers contrôles (5 799 articles en base). Même méthode : lecture du titre et de l'extrait, un thème principal et deux secondaires au plus, sans voir le classement de l'instance. 12 articles sont impossibles à ranger ; les chiffres portent sur les 588 autres, à 3,6 points près.

| Règle | Thème principal retrouvé | Secondaire seulement | À côté | Thèmes justes | Thèmes par article |
| --- | --- | --- | --- | --- | --- |
| ADR 017 (simulée) | 61,7 % | 17,3 % | 20,9 % | 67 % | 1,40 |
| ADR 024 (simulée) | 66,2 % | 17,0 % | 16,8 % | 71 % | 1,45 |
| Production (ADR 025, thèmes par défaut corrigés) | 70,4 % | 16,8 % | 12,8 % | 69 % | 1,70 |

- **Les gains se confirment sur des articles qui n'ont servi à aucun réglage** : 9 points de mieux sur le thème principal, 8 points de moins à côté. Le niveau est un peu sous celui de l'échantillon précédent (72,1 % et 10,6 %), dans la marge.
- **La production reproduit la simulation** pour les 5 799 articles.
- **Les huit thèmes par défaut corrigés** ne changent presque rien ici (70,2 % avant, 70,4 % après) : 22 articles de ces médias dans l'échantillon, dont 3 rangés par défaut.

D'où vient le classement, et ce qu'il vaut :

| Origine | Articles | Thème principal retrouvé | À côté |
| --- | --- | --- | --- |
| Catégorie et mots d'accord | 205 | 84 % | 2 % |
| Mots seuls | 330 | 66 % | 16 % |
| Catégorie seule | 26 | 65 % | 15 % |
| Thème par défaut du média | 26 | 31 % | 50 % |

Les 75 articles à côté viennent des mots seuls (52), du thème par défaut (13), des catégories (9), et d'un article sans thème.

Ce qui ressort :

- **Un mot isolé suffit à ranger un article.** « politique » (6 articles à côté), « lutte » (4), « europe » (3), « economi » (3), « genre » (2, dont un genre musical), « livre » (2), « gauche » (un œil gauche), « energie » (une énergie sans limites), « montagne », « expo » (dans « exporte »).
- **Économie est le thème faible** : retrouvé 19 fois sur 41, juste 27 fois sur 56. Les articles sur une entreprise ou une filière (LVMH, Nvidia, ArcelorMittal, CMA CGM, la grande distribution, la viticulture) n'ont pas de mot du dictionnaire ; « economi », « industrie », « finance » et « budget » accrochent des articles qui parlent d'autre chose.
- **Politique et institutions** est donné trop largement : juste 60 fois sur 111.
- **Podcasts et émissions** : Radio Parleur (8 à côté) et Spectre (6) ont des titres d'émission et des extraits qui présentent l'invité plus que le sujet.
- **Le thème par défaut** se trompe encore une fois sur deux, mais sur 5 % des articles de l'échantillon.

Thèmes les mieux retrouvés : écologie (81 %), culture (79 %), international (79 %). Les moins bien : économie (46 %), luttes (60 %), racisme et migrations (60 %).

## 15. Mots isolés et Économie : variantes simulées (27 novembre 2026)

Chaque racine du dictionnaire a été mesurée sur les deux premiers échantillons : combien de fois elle tire, combien de fois son thème est juste. Sept racines tirent au moins 6 fois et sont justes moins de 45 fois sur 100 : « politique » (45 sur 120), « gouvernement » (19 sur 47), « industrie » (8 sur 27), « parlement » (6 sur 15), « institution » (4 sur 12), « montagne » (3 sur 13), « partis » (2 sur 7). Le troisième échantillon, qui n'a pas servi à les choisir, donne les mêmes ordres de grandeur.

Thème principal retrouvé / à côté / thèmes justes :

| Variante | Échantillon 1 (pondéré) | Échantillon 2 | Échantillon 3 (jamais lu) |
| --- | --- | --- | --- |
| Actuel | 74,7 % / 10,1 % / 71 % | 72,4 % / 10,2 % / 70 % | 70,4 % / 12,8 % / 69 % |
| Les sept racines retirées | 75,9 % / 10,3 % / 72 % | 73,6 % / 9,2 % / 72 % | 71,3 % / 12,2 % / 71 % |
| Les sept racines comptées après les autres thèmes | 75,5 % / 9,9 % / 72 % | 73,1 % / 9,7 % / 71 % | 71,3 % / 12,4 % / 70 % |
| Les sept racines en dernier recours | 75,3 % / 10,2 % / 72 % | 72,9 % / 9,7 % / 72 % | 71,1 % / 12,6 % / 71 % |
| Douze racines comptées après les autres (avec « lutte », « europe », « expo », « critique », « science ») | 75,7 % / 9,4 % / 72 % | 73,6 % / 9,4 % / 71 % | 71,4 % / 12,2 % / 70 % |
| Économie : mots tirés des échantillons 1 et 2 | 74,9 % / 10,1 % / 71 % | 72,1 % / 10,1 % / 70 % | 70,4 % / 12,6 % / 69 % |

- **Tout se joue à un point près**, dans la marge de mesure. Le dictionnaire approche de son plafond.
- **Retirer les sept racines** est la variante la plus simple et la seule qui gagne sur les trois échantillons (0,9 à 1,2 point sur le thème principal). Sur le troisième, Politique et institutions passe de 60 justes sur 111 à 53 sur 78, en ne perdant qu'un article sur les 30 retrouvés. Aucun changement de code : c'est une modification du dictionnaire.
- **Économie** : les mots qui ressortent des échantillons 1 et 2 (« milliard », « déficit », « austérité », « profits », « plus riches », « oligarch », « capitalis ») retrouvent 4 articles de plus sur 65, mais donnent le thème à tort presque aussi souvent ; « capitalis » est juste 2 fois sur 10 sur l'échantillon 3. Les articles manqués parlent d'une entreprise ou d'une filière par son nom : une liste de mots ne les attrape pas.

## 16. Sept racines retirées, noms d'entreprises simulés (27 novembre 2026)

**Appliqué.** Les sept racines de la section 15 sont retirées du dictionnaire (administration, noté au journal) et tous les articles reclassés. La production reproduit la simulation pour les 5 912 articles. Sur le troisième échantillon : thème principal retrouvé 71,3 % (70,4 % avant), à côté 12,2 % (12,8 %), thèmes justes 71 % (69 %), 1,65 thème par article (1,70).

**Simulé, pas appliqué : des noms d'entreprises pour Économie.** Une liste de 47 noms sans ambiguïté (LVMH, Arnault, TotalEnergies, ArcelorMittal, Stellantis, Nvidia, CMA CGM, Saadé, McDonald's, Burger King, Uber, Ikea, Auchan, Bouygues…) et quelques mots (« pdg », « milliardaire », « grande distribution », « agroalimentaire »).

| Variante | Échantillon 1 (pondéré) | Échantillon 2 | Échantillon 3 |
| --- | --- | --- | --- |
| Actuel | 75,9 % / 10,3 % · Économie retrouvée 28 sur 45 | 73,6 % / 9,2 % · 16 sur 20 | 71,3 % / 12,2 % · 19 sur 41 |
| Avec les noms d'entreprises | 75,9 % / 10,3 % · 29 sur 45 | 73,6 % / 9,4 % · 17 sur 20 | 72,3 % / 11,7 % · 25 sur 41 |
| Avec les noms et les mots | 75,9 % / 10,3 % · 29 sur 45 | 73,6 % / 9,2 % · 17 sur 20 | 72,4 % / 11,6 % · 26 sur 41 |

- **Les noms sont précis** : parmi les articles lus où un nom tire, Économie est attendue presque à chaque fois (LVMH 3 sur 3, Arnault 5 sur 6, Nvidia 3 sur 3, ArcelorMittal 2 sur 2, Saadé 2 sur 2).
- **Chaque nom tire rarement** : 60 articles changent sur 5 912, Économie passe de 446 à 506 articles. Le gain de l'échantillon 3 est flatté, la liste s'inspirant en partie de ses articles manqués ; les échantillons 1 et 2 gagnent un article chacun.
- **À écarter** : « amazon » (attrape l'Amazonie), « vinci », « leclerc », « carrefour » (noms communs ou homonymes) ; « milliardaire » (6 justes sur 13 : souvent un sujet de médias ou de politique) ; « agro industri » (1 sur 4).
- La liste ne vaut que si elle est entretenue, comme celle des personnalités politiques.

## 17. Noms d'entreprises ajoutés à Économie (27 novembre 2026)

**Appliqué.** 47 racines ajoutées au thème Économie (administration, noté au journal), puis tous les articles reclassés (5 931). La production reproduit la simulation pour tous les articles.

Deux écarts avec la liste de la section 16, trouvés à l'essai à blanc :

- « arnault » devient « bernard arnault » : la racine seule attrapait le député Raphaël Arnault.
- « dassault » est retiré : son seul article du corpus parlait du lycée Daguin-Dassault.

Sur le troisième échantillon : thème principal retrouvé 72,3 % (71,3 % avant), à côté 11,7 % (12,2 %), thèmes justes 71 %, 1,65 thème par article. Économie est retrouvée 25 fois sur 41 (19 avant) et donnée à raison 32 fois sur 55 (26 sur 49 avant).

À surveiller : « uber » attrape surtout « ubérisation » (voulu), « michelin » et « thales » peuvent tirer hors sujet (guide, philosophe). L'essai à blanc de l'administration montre les articles touchés avant chaque ajout.
