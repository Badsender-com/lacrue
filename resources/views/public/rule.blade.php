@extends('public.layout')

@section('title', 'Comment les articles sont choisis')
@section('description', 'La règle publique qui choisit les articles de la lettre, la même pour tous : d’où viennent les médias, comment les articles sont rangés, comment chaque lettre est composée.')
@section('canonical', rtrim((string) config('app.url'), '/').'/la-regle')

@php
    $n = static fn (int $count, string $one, string $many): string => number_format($count, 0, ',', ' ').' '.($count > 1 ? $many : $one);
    $hours = static fn (float $h): string => rtrim(rtrim(number_format($h, 1, ',', ''), '0'), ',').' heures';
    $volumes = $f['volumes'];
    $lastVolume = array_pop($volumes);
    $sections = [
        'medias' => 'D’où viennent les médias',
        'flux' => 'Comment les flux sont lus',
        'classement' => 'Comment un article est rangé',
        'composition' => 'Comment une lettre est composée',
        'ia' => 'Ce que fait l’intelligence artificielle, et ce qu’elle ne fait pas',
        'jamais' => 'Ce que nous ne faisons jamais',
        'mesure' => 'Ce qui est mesuré',
        'reconfirmation' => 'Vous lisez toujours ?',
        'code' => 'Le code et les listes',
    ];
    $links = \App\Domain\Instance\InstanceLinks::fromConfig();
    $source = $links->source();
@endphp

@push('styles')
<style>
    .regle-chiffres { margin: var(--espace-6) 0 0; padding: 0; list-style: none; max-width: var(--contenu-site); }
    .regle-corps h2 { scroll-margin-top: var(--espace-3); }
    .regle-sommaire .lc-libelle { color: var(--encre); margin-bottom: var(--espace-1); }
    .regle-sommaire .lc-sommaire a { display: inline-flex; align-items: center; min-height: var(--zone-clic); }
    @media (min-width: 900px) {
        .regle-colonnes > .regle-corps { grid-column: 1; grid-row: 1; }
        .regle-colonnes > .regle-sommaire { grid-column: 2; grid-row: 1; position: sticky; top: var(--espace-4); }
    }
</style>
@endpush

@section('content')
    <div class="lc-tete-page">
        <p class="lc-libelle">La règle</p>
        <h1>Comment les articles sont choisis</h1>
        <p class="chapo">Voici la règle entière. Deux personnes qui ont les mêmes réglages reçoivent la même lettre, et rien ne dépend de ce que vous lisez ou cliquez. Vous pouvez la vérifier, la critiquer, la recopier.</p>
    </div>

    <ul class="lc-chiffres regle-chiffres lc-section" aria-label="En chiffres">
        <li class="lc-chiffre"><strong>{{ number_format($f['included'], 0, ',', ' ') }}</strong><span>{{ $f['included'] > 1 ? 'médias repris' : 'média repris' }}</span></li>
        <li class="lc-chiffre"><strong>{{ count($f['themes']) }}</strong><span>thèmes</span></li>
        <li class="lc-chiffre"><strong>{{ number_format($f['wordRoots'], 0, ',', ' ') }}</strong><span>racines de mots</span></li>
        <li class="lc-chiffre"><strong>0</strong><span>appel à une IA pour composer une lettre</span></li>
    </ul>

    <div class="lc-deux-colonnes lc-section regle-colonnes">
        <nav class="regle-sommaire" aria-labelledby="sur-cette-page">
            <p class="lc-libelle" id="sur-cette-page">Sur cette page</p>
            <ol class="lc-sommaire">
                @foreach ($sections as $id => $label)
                    <li><a class="lc-lien" href="#{{ $id }}">{{ $label }}</a></li>
                @endforeach
            </ol>
        </nav>

        <div class="lc-pile lc-pile--large regle-corps">
            <section aria-labelledby="medias">
                <h2 id="medias">{{ $sections['medias'] }}</h2>
                <div class="lc-texte">
                    <p>La liste part d’un relevé public de médias indépendants francophones. C’est l’équipe qui décide des médias que nous reprenons. Un média est repris à deux conditions : il publie un flux RSS que nous pouvons lire (le fil d’articles que publie le média), et il publie encore. Nous ne reprenons pas un média qui diffuse des contenus contraires aux connaissances scientifiques établies (sur les vaccins ou le climat, par exemple) ou des thèses complotistes : la lettre renvoie vers des médias qui informent. Un média que nous écartons n’apparaît ni dans les lettres ni dans la liste des médias, et n’a pas de fiche. Un flux sans nouvel article depuis {{ $f['silentDays'] }} jours est signalé comme muet dans le diagnostic du média.</p>
                    <p>Aujourd’hui, nous reprenons <strong>{{ $n($f['included'], 'média', 'médias') }}</strong>.@if ($f['toFollow'] > 0) Nous aimerions en reprendre {{ $n($f['toFollow'], 'autre', 'autres') }} : leur flux manque ou ne se lit pas encore.@endif Chaque média a sa fiche publique, avec le diagnostic de son flux : <a class="lc-lien" href="{{ route('media.index') }}">Voir les médias que nous reprenons</a>.</p>
                </div>
            </section>

            <section aria-labelledby="flux">
                <h2 id="flux">{{ $sections['flux'] }}</h2>
                <div class="lc-texte">
                    <ul class="lc-liste lc-liste--puces">
                        <li><span>Nous relisons chaque flux au rythme du média qui le publie : jamais plus souvent que toutes les {{ $f['fetchMin'] }}, jamais moins souvent que toutes les {{ $f['fetchMax'] }}. L’intervalle se choisit parmi ces paliers : {{ implode(', ', $f['fetchSteps']) }}. Nous demandons au serveur du média de ne rien renvoyer si rien n’a changé.</span></li>
                        <li><span>Pour choisir le palier, nous regardons les articles parus dans le flux ces {{ $f['fetchHistoryDays'] }} derniers jours. Nous retenons le palier le plus long pendant lequel il n’a jamais paru plus de la moitié des articles que le flux affiche. Ainsi, d’une lecture à l’autre, le flux contient encore des articles déjà vus : aucun ne passe entre deux lectures. Une rafale d’articles publiés en même temps ne rapproche pas les lectures : lire plus souvent ne la verrait pas mieux.</span></li>
                        <li><span>Quand une lecture ne trouve que des articles nouveaux, nous avons pu en manquer : le flux est aussitôt relu plus souvent. Quand le média publie moins, l’intervalle ne s’allonge que d’un palier à la fois, et seulement après {{ $f['fetchSlowerAfterReads'] }} lectures de suite qui le permettent, pour ne pas changer de rythme à chaque lecture.</span></li>
                        <li><span>Certains médias publient plus d’articles en une matinée que leur flux n’en montre, ou mettent en ligne des articles datés de plus tôt : ceux-là sortent du flux avant toute lecture. Quand le flux d’un site WordPress ne couvre que les dernières {{ $f['shortFeedHours'] }} heures, nous lisons aussi ses pages suivantes, {{ $f['olderPages'] }} au plus, et nous le signalons au média sur sa fiche.</span></li>
                        <li><span>Après une erreur de lecture, le flux est relu de moins en moins souvent (l’attente double à chaque erreur, jusqu’à {{ $f['fetchErrorMax'] }}). Si le serveur du média demande d’attendre (en-tête “Retry-After”), nous attendons, jusqu’à {{ $f['fetchRetryAfterMax'] }}.</span></li>
                        <li><span>Après {{ $f['errorThreshold'] }} erreurs de lecture de suite, le flux est signalé à l’équipe.</span></li>
                        <li><span>D’un article, nous ne gardons que le titre, un extrait d’environ {{ $f['excerptLength'] }} caractères, la date, l’adresse de l’image s’il y en a une, les catégories que lui donne son média et le lien. Jamais le texte complet, même quand le flux le donne : l’article se lit sur le site du média. Nous retirons de l’extrait les mentions que les sites y ajoutent (“Lire la suite”, “Article réservé aux abonnés, connectez-vous”), et ce qui le précède sans être le texte : le titre répété, une signature, une légende de photo, le nom d’une rubrique. Un marqueur entre crochets en tête du titre (“[Podcast]”, “[Vidéo]”) est retiré du titre et nous donne le format. Un article est marqué “Abonnés” quand son média est entièrement payant, ou, pour un média dont une partie seulement est réservée, quand son flux le dit : une catégorie d’accès réservé (“Édition abonnés”, “Contenu exclusif”), une indication propre à l’article, le message d’accès réservé qui termine son résumé, un texte coupé avant la fin chez Substack (un texte entier y compte comme libre), ou le flux des articles réservés de ce média, que notre équipe a désigné comme tel ; le titre ne compte pas : “288 000 abonnés sur Instagram” ne parle pas d’accès. Si vous demandez à ne pas recevoir d’articles réservés aux abonnés, vous ne recevez que ceux dont nous savons qu’ils sont libres : un article d’un tel média dont rien ne dit s’il est libre ne vous est pas envoyé.</span></li>
                        <li><span>L’image affichée dans la lettre est une copie allégée, faite à l’avance par notre serveur et servie depuis notre site : le serveur du média ne voit pas qui lit la lettre. La copie fait {{ number_format($f['imageWidth'], 0, ',', ' ') }} pixels de large au plus, sans les informations cachées dans le fichier (comme le lieu de la prise de vue). Une image que nous n’avons pas pu copier (SVG, fichier trop lourd, serveur injoignable) n’est pas affichée. Les copies sont effacées {{ $f['imageRetentionDays'] }} jours après la dernière lettre qui les a montrées.</span></li>
                        <li><span>Quand un média publie dans le même flux des pages que nous ne reprenons pas, par exemple ses traductions dans une autre langue à des adresses qui commencent par “/en/”, nous pouvons écarter ces adresses pour ce flux : elles ne sont pas lues. C’est un début d’adresse, réglé à la main par l’équipe pour un flux donné.</span></li>
                        <li><span>Nous retirons les paramètres de suivi que certains sites ajoutent à leurs liens. Un article dont le lien ne mène pas à une page d’un site public (par exemple une adresse restée sur l’ordinateur du média, ou un épisode sans lien vers sa page) n’est pas repris : il serait impossible à ouvrir. Chez Buzzsprout, qui ne donne pas ce lien, la page de l’épisode se déduit de l’adresse de son fichier son. Un lien qui renvoie seulement à la page d’accueil du média compte comme absent ; nous prenons alors l’identifiant de l’article quand c’est l’adresse de sa page. Quand un média corrige le titre d’un article et que son adresse change, nous mettons à jour l’article déjà collecté au lieu de le reprendre une seconde fois. Un même article vu dans deux flux du média (son site et son podcast, par exemple) n’est repris qu’une fois, et reçoit ce que le second flux apporte (le fichier son d’un épisode, son auteur).</span></li>
                    </ul>
                </div>
            </section>

            <section aria-labelledby="classement">
                <h2 id="classement">{{ $sections['classement'] }}</h2>
                <div class="lc-texte">
                    <p>Chaque article reçoit un ou deux des {{ count($f['themes']) }} thèmes : {{ implode(', ', array_slice($f['themes'], 0, -1)) }} et {{ end($f['themes']) }}. Le rangement n’appelle aucune intelligence artificielle. Il lit les catégories de l’article, les mots de son titre et ceux de son extrait, et garde {{ $f['maxThemes'] }} thèmes au plus. La table des catégories, les thèmes des médias et la liste de départ des mots ont, eux, été préparés avec un assistant d’IA (<a class="lc-lien" href="#ia">voir plus bas</a>).</p>
                    <ol class="lc-liste lc-liste--num">
                        <li><span><strong>Les catégories de l’article</strong>, telles que le média les donne dans son flux (pour les sites faits avec SPIP, la rubrique indiquée à la fin de l’extrait compte aussi ; quand un média met tous ses mots-clés dans une seule balise, séparés par des virgules, nous les lisons un par un), et les rubriques de son adresse (dans «&nbsp;/monde/le-titre&nbsp;», la rubrique est «&nbsp;monde&nbsp;»), traduites en thèmes par une table de correspondances, préparée avec un assistant d’IA et validée par l’équipe : {{ $n($f['mappings'], 'correspondance de catégorie validée', 'correspondances de catégorie validées') }} à ce jour. La fiche de chaque média, dans <a class="lc-lien" href="{{ route('media.index') }}">la liste des médias</a>, montre ses catégories et le thème où chacune range ses articles.</span></li>
                        <li><span><strong>Les mots du titre et de l’extrait de l’article</strong>, et ceux de la fin de son adresse, qui reprend le titre, comparés à une liste publique de {{ number_format($f['wordRoots'], 0, ',', ' ') }} racines de mots, thème par thème, et des mots exclus quand une racine en attrape un à tort («&nbsp;livreurs&nbsp;» pour la racine «&nbsp;livre&nbsp;») (<a class="lc-lien" href="{{ route('rule.words') }}">Voir les mots du classement</a>). Ils sont lus même quand une catégorie range déjà l’article : une rubrique comme «&nbsp;Monde&nbsp;» dit où le média range l’article, le titre et l’extrait disent plus souvent de quoi il parle. Nous ne lisons que l’extrait gardé à la collecte, jamais le texte complet de l’article. Une catégorie que nous avons ignorée (trop large, comme «&nbsp;Actualités&nbsp;») ne compte pas. Les rubriques qui changent à chaque numéro ou chaque jour («&nbsp;Édition du 24 novembre&nbsp;», «&nbsp;Numéro 23&nbsp;») sont ignorées d’office, comme les catégories qui ont la forme d’un nom d’auteur («&nbsp;Marcoux, Julie&nbsp;»). Le chemin d’une adresse de plateforme (YouTube, Ausha, Spotify…) ne donne pas de rubrique, et le numéro de saison d’une série est retiré («&nbsp;/face-a-face-saison-5/&nbsp;» compte comme «&nbsp;/face-a-face/&nbsp;»).</span></li>
                        <li><span><strong>{{ $f['maxThemes'] }} thèmes au plus.</strong> Quand catégories et mots en donnent davantage, nous gardons d’abord les thèmes que donnent à la fois une catégorie et les mots. S’il n’y en a pas, la première place va au thème que donnent le plus de catégories de l’article : ce que le média dit de son article passe avant un mot du titre. Viennent ensuite les thèmes des mots : ceux du titre avant ceux de l’extrait seul, puis celui qui a le plus de mots reconnus. Viennent enfin les autres thèmes des catégories. Le nom du média ne compte pas comme un mot (“Mediacités” ne parle pas des médias), et un média qui parle de son propre pays n’est pas rangé en International pour autant (un média québécois sur le Québec). À égalité, l’ordre alphabétique départage.</span></li>
                        <li><span><strong>Sinon, le thème du média</strong>, quand ni catégorie ni mot du titre ou de l’extrait ne range l’article : son thème principal, choisi pour chaque média avec l’aide d’un assistant d’IA et validé par l’équipe. Pour une série au sujet stable (une émission de cinéma, par exemple), l’équipe peut donner son thème au flux de la série, qui passe alors avant celui du média. Un média qui ne traite qu’un sujet (la santé, les féminismes) garde toujours ce thème, avec au plus un thème trouvé par les mots.</span></li>
                    </ol>
                    <p>À part, <strong>les lieux cités</strong> rattachent un article à l’une des {{ $f['regions'] }} régions, pour le proposer dans une rubrique locale. L’article d’un média local est rattaché à la région du média, sauf quand il ne cite que des lieux d’autres régions, ou quand le média le range dans une rubrique de textes venus d’ailleurs (“Ailleurs”, “À lire ailleurs”, “Infos globales”), que son flux nous la donne ou que nous la suivions à part. Nous les comparons à une liste de {{ number_format($f['placeNames'], 0, ',', ' ') }} noms de lieux. Un nom qui est aussi un mot courant ne compte que s’il est écrit avec sa majuscule : “la Réunion” est l’île, “la réunion de bureau” n’est pas un lieu. Un lieu qui est aussi un prénom ou un nom de famille (Aude, Nancy, Digne…) ne compte pas à côté d’un autre nom : “Aude Lancelin” n’est pas l’Aude, “dans l’Aude” l’est. Le nom des habitants des outre-mer compte comme le lieu : “les Guyanais”, “l’agriculture réunionnaise”. Les listes de mots sont publiques, avec la date de chaque changement ; la liste des lieux est un fichier fourni avec le logiciel.</p>
                    <p><strong>Les enquêtes</strong> sont repérées par les catégories et les rubriques que le média leur donne (“Enquêtes”, “Reportages”), ou par le flux de cette rubrique quand nous le suivons, toujours retenues, et par les mots du titre (“enquête”, “investigation”, “révélations”, “reportage”). Un titre qui parle d’une procédure ou d’une enquête menée par d’autres (“le parquet ouvre une enquête”, “sous enquête”, “enquête préliminaire”, “selon une enquête de…”, “commission d’enquête”, “l’enquête piétine”, “s’obstine à enquêter”, “la censure de l’enquête”), ou qui cite le titre d’une œuvre (“sur <cite>Enquête sur…</cite>”), ne suffit pas, pas plus qu’une enquête réclamée, une réaction à une enquête déjà publiée (“réagit à notre enquête”) ou un questionnaire aux lecteurs. Une catégorie qui nomme une procédure (“Enquête sociale”, “Commission d’enquête”) ne compte pas non plus. Un documentaire n’est pas compté comme une enquête : le mot sert surtout aux critiques de films. <strong>Le format</strong> (podcast, vidéo) vient du fichier son ou vidéo joint à l’article, du format du flux, ou d’une catégorie ou d’une rubrique de l’adresse (“Podcast”, “/podcasts/”, “Vidéos”, “Sur les ondes”), ou d’un marqueur entre crochets dans le titre (“[Podcast]”), jamais des autres mots du titre. Un sujet qui contient un de ces mots n’est pas un format : “Jeux vidéo”, “Radio France”, “DVD”. Une vidéo jointe à un article qui a un résumé ne fait pas de lui une vidéo, sauf si son lien mène à une plateforme vidéo. Quand un épisode de podcast renvoie vers une page du site déjà collectée, ou qu’il porte le même titre qu’un article du même média publié le même jour, nous ne le reprenons pas une seconde fois : il donne à l’article son fichier son et en fait un podcast. Certains médias publient leurs podcasts ou leurs vidéos seulement sur une plateforme (YouTube, Ausha, Acast…) : ces épisodes peuvent entrer dans la lettre, et le lien le dit (“Regarder sur YouTube”). Quand une chaîne ou un podcast sur une plateforme reprend des articles déjà publiés sur le site, l’équipe le tient hors des lettres : il reste donné sur la fiche du média. De même pour une chaîne dans une autre langue quand son flux ne dit pas laquelle.</p>
                </div>
            </section>

            <section aria-labelledby="composition">
                <h2 id="composition">{{ $sections['composition'] }}</h2>
                <div class="lc-texte">
                    <ol class="lc-liste lc-liste--num">
                        <li><span><strong>Les articles frais.</strong> Ceux publiés dans les {{ $f['windowDaily'] }} derniers jours pour une lettre par jour{{ $f['windowTwiceDaily'] !== $f['windowDaily'] ? ', les '.$f['windowTwiceDaily'].' derniers jours pour deux lettres par jour' : ' ou deux lettres par jour' }}, les {{ $f['windowWeekly'] }} derniers jours pour une lettre par semaine. Ceux qui ne sont pas encore parus dans une lettre de même rythme passent devant.</span></li>
                        <li><span><strong>Les mêmes exclusions pour tous.</strong>@if ($f['languages'] !== []) Nous ne gardons que les articles {{ 'en '.implode(' ou en ', $f['languages']) }}. La langue d’un article se lit dans la balise de langue que son flux lui donne, dans un marqueur de son titre (“[EN]”), dans une catégorie (“En Català”) ou dans son adresse (“/en/” pour l’anglais), jamais en devinant d’après le texte ; notre équipe peut régler la langue d’un flux qui ne la dit pas, ou corriger celle d’un article. Un article dont la langue n’est pas indiquée est gardé.@endif Les contenus sponsorisés et les appels aux dons publiés dans les flux n’entrent pas dans la lettre : un article dont le titre ou une catégorie contient une de ces mentions (écrites sans accents, comme nous les comparons) : {{ implode(', ', array_map(static fn (string $w): string => '“'.$w.'”', $f['sponsoredMarkers'])) }}@if ($f['sponsoredOpenings'] !== []) ; un article dont l’extrait commence par une mention comme {{ implode(', ', array_map(static fn (string $w): string => '“'.$w.'”', array_slice($f['sponsoredOpenings'], 0, 3))) }} (seul le début de l’extrait compte : un article qui parle de publicité reste un article)@endif ; une dépêche d’agence, que le média reprend sans l’écrire : son flux la signe d’une agence (seule, ou “la rédaction avec” une agence) ou elle commence par une ligne comme “Madrid (AFP) –”@if ($f['agencies'] !== []) (agences reconnues : {{ implode(', ', array_map(static fn (string $w): string => '“'.$w.'”', $f['agencies'])) }})@endif, parce que la lettre renvoie vers le travail propre des médias ; et un article rangé par son média dans une catégorie que l’équipe a mise hors sélection, comme les appels aux dons d’un média ({{ $n($f['excludedCategories'], 'catégorie', 'catégories') }} à ce jour, montrées sur la fiche de chaque média). Notre équipe peut aussi retirer un article précis, publié deux fois ou dont la page n’existe plus.@if ($f['reputationLists'] !== []) Enfin, chaque heure, nous vérifions que les adresses vers lesquelles la lettre renvoie (articles, sites, infolettres et flux des médias) ne sont pas inscrites sur des listes publiques de domaines qui servent au spam ou à l’hameçonnage ({{ implode(', ', $f['reputationLists']) }}), par une simple requête DNS qui ne transmet que le nom du domaine. Un domaine inscrit, le plus souvent un site piraté, ne reçoit plus aucun lien de la lettre tant qu’il y reste ; le résultat est gardé {{ $f['reputationTtlHours'] }} heures. Si une liste ne répond pas, la lettre part quand même.@endif</span></li>
                        <li><span><strong>Vos réglages.</strong> Vos thèmes, vos pays, vos zones locales, vos formats, les enquêtes seulement si vous l’avez demandé, les articles réservés aux abonnés retirés si vous l’avez demandé, les médias que vous avez écartés. Un média local, de France ou d’ailleurs, n’entre que si vous avez choisi sa zone (sa région, l’un des départements où il publie, sa province, son canton…), sauf si vous avez demandé les médias locaux d’ailleurs ou si vous le suivez en priorité. Il entre alors même si vous n’avez pas coché son pays : le choix des pays vaut pour les médias nationaux.</span></li>
                        <li><span><strong>Une rubrique par thème</strong>, dans l’ordre que vous avez choisi (si vous avez choisi tous les thèmes : les plus fournis d’abord), puis une rubrique par zone locale choisie : une région française, une province belge, un canton suisse, une région du Québec. Tous les pays sont proposés au même niveau. Un article classé dans deux thèmes n’apparaît qu’une fois, dans le premier. Un article d’un média local qui entre dans un de vos thèmes va dans ce thème, avant la rubrique de sa zone ; il porte alors l’étiquette “Local”, pour que vous reconnaissiez le local où qu’il soit rangé.</span></li>
                        <li><span><strong>Vos départements d’abord.</strong> Sous une région, vous pouvez préciser des départements. Passent alors en premier dans la rubrique de la région les articles qui citent l’un de ces départements, par son nom ou celui de sa préfecture (“Isère”, “Grenoble”), et ceux des médias locaux qui y publient (leurs zones sont indiquées sur leur fiche), même rangés dans une région voisine. Le reste de la région complète la rubrique, toujours à raison d’un article par média. Les autres villes du département ne sont pas encore reconnues comme telles : elles rattachent l’article à la région seulement. Hors de France, une rubrique locale reçoit les articles de ses médias locaux, et ceux des médias du même pays qui citent la zone par son nom ou l’une de ses villes (“Lausanne” pour Vaud, “Schaerbeek” pour Bruxelles-Capitale, “Rimouski” pour le Bas-Saint-Laurent). Écrit par un média d’un autre pays, ce nom ne situe pas l’article : dans un média français, “Bruxelles” parle le plus souvent de l’Union européenne, “Genève” des Nations unies.</span></li>
                        <li><span><strong>Un article par média et par rubrique.</strong> Quand un média a plusieurs articles dans une rubrique, nous en tirons un au sort. Les plus récents ont plus de chances : la chance d’un article diminue de moitié toutes les {{ $hours($f['halfLifeHours']) }}.</span></li>
                        <li><span><strong>Vos médias prioritaires d’abord, dans une limite.</strong> Les médias que vous suivez en priorité passent avant les autres, à tour de rôle : d’abord ceux qui n’ont encore rien dans la lettre. Chacun a au plus {{ $f['priorityMaxPerSection'] }} articles par rubrique{{ $f['priorityLetterSharePercent'] > 0 ? ' et environ '.$f['priorityLetterSharePercent'].' % de la lettre ; ce plafond se consomme dans l’ordre des rubriques' : '' }}. Au-delà, ils redeviennent des médias comme les autres. Si vous en suivez beaucoup et que la lettre est courte, tous ne trouvent pas place à chaque envoi.</span></li>
                        <li><span><strong>Une part toujours tirée au sort.</strong> Dans chaque rubrique qui a au moins deux places, environ {{ $f['randomSharePercent'] }} % des places (au moins une) restent tirées au sort parmi les médias que vous ne suivez pas en priorité, tant qu’ils ont des articles. Vous découvrez ainsi toujours des médias que vous n’avez pas choisis.</span></li>
                        <li><span><strong>Une place pour chacun.</strong> Quand il y a plus de médias que de places, ceux qui ont encore un article jamais paru dans la rubrique passent en premier, puis ceux qui sont absents des lettres depuis le plus longtemps ; à égalité, l’ordre est tiré au sort.</span></li>
                        <li><span><strong>Un tirage reproductible.</strong> Le tirage dépend du moment de l’envoi (jour et heure, comptés en {{ $f['instanceZone'] }} quel que soit votre fuseau), de la rubrique et du média. Il ne dépend jamais de vous : à réglages égaux et à la même heure d’envoi, même lettre. Votre fuseau horaire ne change que l’heure de départ de la lettre et les dates qu’elle affiche. Deux lettres qui partent au même instant, l’une à 13 h à Paris, l’autre à 7 h à Montréal (en hiver), ont la même sélection.</span></li>
                        <li><span><strong>À votre heure.</strong> Les heures d’envoi suivent le fuseau que vous avez choisi, avec ses changements d’heure ({{ $f['proposedZones'] }} fuseaux proposés, d’autres dans vos préférences). Vous recevez au plus une lettre par jour de votre fuseau, deux si vous en avez demandé deux. Le jour où vous changez de fuseau ou d’heure, vous ne recevez pas de lettre en double. Si votre nouvelle heure est déjà passée ce jour-là et que vous n’avez pas encore reçu de lettre, elle part dans les minutes qui suivent.</span></li>
                        <li><span><strong>Le volume que vous avez choisi</strong> ({{ implode(', ', $volumes) }} ou {{ $lastVolume }} articles au plus), réparti entre les rubriques selon le nombre d’articles disponibles, une place au moins pour chacune.</span></li>
                        <li><span><strong>La mise en page.</strong> Dans chaque rubrique, les articles sont rangés par date, du plus récent au plus ancien. Le premier article de la lettre qui a une image dans son flux passe en tête de sa rubrique et porte la seule image de la lettre. Si nous n’avons pas pu copier cette image, il garde cette place, sans image : la sélection ne dépend pas des copies. En bas, un média à découvrir, choisi à tour de rôle dans vos thèmes.</span></li>
                        <li><span><strong>Rien d’envoyé à vide.</strong> S’il n’y a aucun article, il n’y a pas de lettre.</span></li>
                        <li><span><strong>La première lettre.</strong> Elle reprend la dernière lettre partie avec vos réglages, celle du dernier créneau d’envoi avant votre inscription. Une fois votre inscription confirmée, ses articles comptent comme parus : la lettre suivante ne les reprend que s’il n’y a pas assez d’articles nouveaux.</span></li>
                    </ol>
                </div>
            </section>

            <section aria-labelledby="ia">
                <h2 id="ia">{{ $sections['ia'] }}</h2>
                <div class="lc-texte">
                    <ul class="lc-liste lc-liste--puces">
                        <li><span><strong>Au quotidien, rien.</strong> La lecture des flux, le rangement des articles et la composition des lettres suivent les listes et les règles décrites sur cette page. Une fois qu’une correspondance de catégorie existe, aucune IA n’intervient plus pour ranger un article.</span></li>
                        <li><span><strong>Pour préparer les données, oui.</strong> Les thèmes des médias, la table des catégories, la liste de départ des mots et les réglages de certains flux ont été préparés avec un assistant d’IA (Claude, d’Anthropic), puis validés par l’équipe. Cet assistant passe par un accès d’administration qui ne voit aucune donnée d’abonné. Chaque décision reste lisible : sur la fiche de chaque média et dans <a class="lc-lien" href="{{ route('rule.words') }}">l’historique des mots</a>. La liste des médias, elle, a été établie par l’équipe.</span></li>
                        <li><span><strong>Pour écrire le logiciel, en partie.</strong> Le code est écrit avec l’aide d’un assistant de programmation ; l’équipe le relit et le teste avant chaque mise en ligne.</span></li>
                    </ul>
                </div>
            </section>

            <section aria-labelledby="jamais">
                <h2 id="jamais">{{ $sections['jamais'] }}</h2>
                <div class="lc-texte">
                    <ul class="lc-liste lc-liste--jamais">
                        <li><span>Pas de pixel d’ouverture : nous ne savons pas si vous ouvrez la lettre.</span></li>
                        <li><span>Pas de profil : vos préférences sont celles que vous déclarez, jamais déduites de vos clics.</span></li>
                        <li><span>Pas de sélection selon votre comportement, ni de tri pour vous retenir.</span></li>
                        <li><span>Pas d’intelligence artificielle dans les lettres : aucune IA ne choisit, ne range ni ne résume vos articles quand une lettre est composée.</span></li>
                        <li><span>Pas d’article complet dans la lettre : l’article se lit sur le site du média.</span></li>
                        <li><span>Pas de publicité, et votre adresse n’est jamais transmise aux médias.</span></li>
                        <li><span>Pas de cookie sur ce site, et pas de mesure d’audience.</span></li>
                    </ul>
                </div>
            </section>

            <section aria-labelledby="mesure">
                <h2 id="mesure">{{ $sections['mesure'] }}</h2>
                <div class="lc-texte">
                    <p>Si vous l’avez accepté, nous comptons vos clics : un nombre de visites par média et par jour, sans savoir qui a cliqué ni sur quoi. Les liens comptés sont les mêmes pour tous les lecteurs d’un même jour. Si vous ne l’avez pas accepté, les liens mènent directement au média.</p>
                    <p>Nous comptons aussi, chaque jour, les inscriptions, les confirmations et les désinscriptions, sans rien garder sur les personnes. Sans confirmation au bout de {{ $f['pendingDays'] }} jours, nous effaçons l’inscription.</p>
                    <p>Chaque média repris voit sur sa <a class="lc-lien" href="{{ route('media.index') }}">fiche publique</a> ce que la lettre lui apporte, mois par mois, {{ $f['reportMonths'] > 1 ? 'sur les '.$f['reportMonths'].' derniers mois' : 'pour le mois en cours' }} : les clics vers ses articles et vers son infolettre, et le nombre de lettres où il est paru. Ce sont des totaux par média et par mois ; sous {{ $f['reportMinCount'] }}, la fiche écrit “moins de {{ $f['reportMinCount'] }}”, pour qu’aucun nombre ne désigne un lecteur.</p>
                    <p>Le détail des données que nous gardons, et pour combien de temps, est dans la page <a class="lc-lien" href="{{ route('privacy') }}">Mentions légales et vie privée</a>.</p>
                </div>
            </section>

            <section aria-labelledby="reconfirmation">
                <h2 id="reconfirmation">{{ $sections['reconfirmation'] }}</h2>
                <div class="lc-texte">
                    <p>Comme nous ne savons pas si vous ouvrez la lettre, nous vous le demandons. {{ $f['reconfirmBannerDays'] }} jours après votre dernière confirmation, un bandeau “Vous lisez toujours ?” apparaît en tête de lettre. Un clic sur “Oui, je lis toujours” suffit ; toute action enregistrée dans vos préférences compte aussi.</p>
                    <p>Sans réponse {{ $f['reconfirmPauseDays'] }} jours après la première lettre qui vous a posé la question, nous mettons vos envois en pause. Nous vous écrivons une dernière fois pour vous dire comment les reprendre. Sans nouvelle de vous, nous effaçons votre adresse {{ $f['reconfirmEraseMonths'] }} mois plus tard. Ce bandeau ne change rien au choix des articles.</p>
                </div>
            </section>

            <section aria-labelledby="code">
                <h2 id="code">{{ $sections['code'] }}</h2>
                <div class="lc-texte">
                    <p>{{ config('lacrue.instance_name', config('app.name')) }} tourne avec LaCrue, un logiciel libre sous licence AGPL : chacun peut lire son code, l’installer et le modifier ; une instance qui le modifie publie ses modifications sous la même licence.@if ($source) Le code est <a class="lc-lien" href="{{ $source['url'] }}" rel="noopener">{{ $source['label'] }}</a>.@endif</p>
                    <p>Les listes de départ du classement y sont aussi : les mots des thèmes, les marqueurs et les rubriques ignorées (@if ($url = $links->sourceFile('data/dictionnaire.json'))<a class="lc-lien" href="{{ $url }}" rel="noopener"><code>data/dictionnaire.json</code></a>@else<code>data/dictionnaire.json</code>@endif), et les lieux (@if ($url = $links->sourceFile('data/lieux.json'))<a class="lc-lien" href="{{ $url }}" rel="noopener"><code>data/lieux.json</code></a>@else<code>data/lieux.json</code>@endif). Depuis, l’équipe ajuste les mots ici même : ceux en usage aujourd’hui, avec la date de chaque changement, sont sur la page <a class="lc-lien" href="{{ route('rule.words') }}">des mots du classement</a>.</p>
                </div>
            </section>
        </div>
    </div>
@endsection
