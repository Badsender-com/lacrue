# ADR 044 · Normalisation : début des extraits, marqueurs du titre, langue, fusion par titre

Date : 19 décembre 2026. Statut : accepté. Complète les ADR 026 (langue) et 035 (podcasts et vidéos).

## Contexte

La revue des fiches des médias a relevé des défauts de la normalisation (`docs/revue-medias-ameliorations.md`, section « Normalisation et langue ») :

- des extraits commencent par le titre répété (Rural), par un chapô suivi d'une date (MOB), par une signature (« PAR LAÏLA », « David Raccaud • »), par une légende de photo (Off Investigation) ou par le nom d'une rubrique en capitales (« KWAFÉ ZORDI ! », Parallèle Sud) : ces mots prennent la place du texte dans les 200 caractères de l'extrait. Chez Made in Perpignan, l'extrait ne contient que le titre, l'auteur et le nom du site ;
- « [Podcast] », « [Émission] » ou « [Vidéo] » restent en tête des titres affichés (Radio Cause Commune, Rabasse) ;
- la langue ne se lisait que dans la balise de l'élément, dans l'adresse ou dans le flux : pas dans une catégorie « En Català » (Made in Perpignan) ni dans un marqueur « [EN] » (Stuut), et l'équipe n'avait aucun moyen de corriger la langue d'un flux (podcast en breton sans langue, Splann!) ou d'un article (article anglais dans un flux français, The Conversation) ;
- un épisode publié sur une plateforme (Acast, Ausha, Spreaker) renvoie vers la plateforme et non vers la page du site : la fusion par la page (ADR 035) ne joue pas, et le même épisode arrive deux fois (L'Humanité, Radio Parleur, Parallèle Sud).

## Décision

1. **Début de l'extrait.** Sont retirés, dans cet ordre et une seule fois : un chapô suivi d'une date (« … – 17/12/26 ») ; le titre répété en tête, suivi éventuellement d'une date ; une signature seule avec le nom du site (« par Philippe Becker Sur MADE IN PERPIGNAN… ») ; une signature en capitales (« PAR LAÏLA ») ; une signature suivie d'une puce (« Nom • ») ; une légende de photo terminée par son agence (« | Photographie … / AFP ») ; un nom de rubrique en capitales suivi de « ! » ou « ? ». Chaque motif demande une forme précise : un « Par une ordonnance… » ou un « CGT : … » restent. Un extrait qui ne contient plus rien est retiré : la lettre montre le titre seul.
2. **« Abonnez-vous pour voir ce contenu »** en fin d'extrait est retiré et marque l'article comme réservé, comme les autres messages d'accès réservé (ADR 042).
3. **Marqueurs du titre.** Un marqueur entre crochets en tête du titre est retiré quand il donne un format (« [Podcast] », « [Émission] », « [Radio] », « [Audio] » : podcast ; « [Vidéo] » : vidéo ; « [Journal] » : magazine) ou une langue (« [EN] ») ; le format ne s'applique qu'à un élément qui n'en a pas d'autre (fichier joint, format du flux). Un lieu (« [Nancy] ») ou tout autre marqueur reste dans le titre.
4. **Langue.** Ordre : balise de l'élément, puis marqueur du titre, puis catégorie qui dit la langue (« En Català », « In English », « E brezhoneg » ; un nom de langue seul, qui peut être un sujet, ne compte pas), puis adresse, puis langue du flux. L'équipe peut régler la langue d'un flux (`feeds.default_language`, outil `update-feed language`) : elle remplace celle que déclare le flux, et les articles déjà collectés sans langue (ou avec l'ancienne langue réglée) la prennent. Elle peut aussi corriger la langue d'un article (outil `set-article-language`, noté au journal) ; la collecte ne revient pas sur la langue d'un article déjà connu.
5. **Fusion par le titre.** Un élément nouveau qui n'a pas la page d'un article connu est fusionné avec un article d'un autre flux du même média qui a le même titre, publié à un jour près. Les titres sont comparés sans casse, ponctuation ni espaces, et sans numéro d'épisode en tête (« S06E03 - », « #126 – », « Épisode 4 : ») ; un titre de moins de 15 lettres (« Édito », « Teaser ») ne fusionne pas. La fusion donne à l'article le fichier son et le format podcast, comme l'ADR 035, et l'adresse du site quand l'article n'avait que celle de la plateforme.

## Conséquences

- Ces règles valent pour les articles collectés ensuite : les extraits et titres déjà enregistrés ne sont pas réécrits.
- Deux épisodes différents d'un même média, publiés le même jour sous le même titre long dans deux flux, seraient fusionnés : le cas n'a pas été vu.
- Non traités ici : un préfixe commun à tous les éléments d'un flux, et la fusion d'une vidéo YouTube intégrée dans un article (Regards), qui demanderait de lire l'identifiant de la vidéo dans le texte de l'article.
- « La règle » (`/la-regle`) décrit le nettoyage de l'extrait, les marqueurs, la lecture de la langue et la fusion.
