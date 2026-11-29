@extends('public.layout')

{{-- Page de démonstration du socle (T45b, étape 2), servie seulement en local : jamais en production. --}}
@section('title', 'Socle du site')

@section('content')
    <div class="lc-tete-page">
        <p class="lc-libelle">Refonte du site · étape 2</p>
        <h1>Le socle du site</h1>
        <p class="chapo">Les couleurs, les polices et les composants du design system, tels que les pages les utiliseront. Rien ici n’est encore en ligne.</p>
    </div>

    <div class="lc-deux-colonnes lc-section">
        <div class="lc-pile lc-pile--large">

            <section aria-labelledby="s-titres">
                <h2 id="s-titres">Titres et texte</h2>
                <div class="lc-texte">
                    <h3>Un intertitre de niveau 3</h3>
                    <p>Le texte courant est en Schibsted Grotesk, 17 px, sur une colonne de 680 px au plus (environ 72 caractères). Les titres sont en Space Grotesk. Un <a class="lc-lien" href="#">lien courant</a> est toujours souligné ; un <a class="lc-lien lc-lien--action" href="#">lien d’action</a> est en latérite foncée ; un <a class="lc-lien lc-lien--discret" href="#">lien discret</a> sert aux mentions secondaires.</p>
                    <p class="texte-petit">Texte petit, 15 px : aides, notes, tableaux, pied de page.</p>
                </div>
            </section>

            <section aria-labelledby="s-boutons">
                <h2 id="s-boutons">Boutons</h2>
                <div class="lc-ligne">
                    <a class="lc-bouton lc-bouton--primaire" href="#">Recevoir la lettre</a>
                    <a class="lc-bouton lc-bouton--secondaire" href="#">Voir les médias</a>
                </div>
                <p class="lc-aide" style="margin-top:12px">Un seul bouton primaire par écran. Angles droits partout.</p>
            </section>

            <section aria-labelledby="s-etapes">
                <h2 id="s-etapes">Étapes du parcours</h2>
                <div class="lc-etapes"><p class="label" style="margin:0">Étape 2 sur 3</p>
                    <ol><li class="est-fait">Inscription</li><li aria-current="step">Confirmation</li><li>Lettres suivantes</li></ol>
                </div>
            </section>

            <section aria-labelledby="s-messages">
                <h2 id="s-messages">Messages</h2>
                <div class="lc-pile">
                    <div class="lc-message lc-message--succes" role="status">@include('public.partials.icon', ['name' => 'valider'])<div><p class="lc-message-titre">Inscription enregistrée</p><p>Votre première lettre part dans les minutes qui viennent.</p></div></div>
                    <div class="lc-message lc-message--erreur" role="alert">@include('public.partials.icon', ['name' => 'info'])<div><p class="lc-message-titre">Deux points à corriger</p><ol><li><a class="lc-lien" href="#email">Votre adresse email</a> n’est pas complète.</li><li><a class="lc-lien" href="#themes">Quels thèmes ?</a> : choisissez-en au moins un.</li></ol></div></div>
                    <div class="lc-message lc-message--info" role="status">@include('public.partials.icon', ['name' => 'info'])<div><p class="lc-message-titre">Vous ne voyez rien ?</p><p>Regardez dans les indésirables ou l’onglet “Promotions”.</p></div></div>
                </div>
            </section>

            <section aria-labelledby="s-formulaire">
                <h2 id="s-formulaire">Formulaire</h2>
                <form class="lc-pile lc-pile--large" action="#">
                    <label class="lc-groupe"><span class="lc-label">Votre adresse email</span><input class="lc-champ" id="email" type="email" placeholder="vous@exemple.fr" autocomplete="email"></label>
                    <div class="lc-groupe"><label class="lc-label" for="email-erreur">Adresse avec une erreur</label><input class="lc-champ" id="email-erreur" type="email" value="vous@exemple" aria-invalid="true" aria-describedby="e1"><p class="lc-message-champ" id="e1">@include('public.partials.icon', ['name' => 'info', 'small' => true])L’adresse n’est pas complète : il manque la fin, par exemple « .fr ».</p></div>
                    <fieldset class="lc-groupe"><legend class="lc-label">À quel rythme ?</legend>
                        <div class="lc-grille-2">
                            <label class="lc-carte"><input class="lc-coche" type="radio" name="rythme" checked>Une fois par jour</label>
                            <label class="lc-carte"><input class="lc-coche" type="radio" name="rythme">Deux fois par jour</label>
                            <label class="lc-carte"><input class="lc-coche" type="radio" name="rythme">Une fois par semaine</label>
                        </div>
                    </fieldset>
                    <fieldset class="lc-groupe" id="themes"><legend class="lc-label">Quels thèmes ? <small>(au moins un)</small></legend>
                        <div class="lc-grille-2">
                            <label class="lc-carte"><input class="lc-coche" type="checkbox" checked>Écologie et climat</label>
                            <label class="lc-carte"><input class="lc-coche" type="checkbox">Racisme, migrations et extrême droite</label>
                        </div>
                    </fieldset>
                    <div style="display:grid;grid-template-columns:160px minmax(0,1fr);gap:16px">
                        <label class="lc-groupe"><span class="lc-label">Heure d’envoi</span><span class="lc-select"><select class="lc-champ"><option>8 h</option><option>18 h 30</option></select>@include('public.partials.icon', ['name' => 'chevron', 'small' => true])</span></label>
                        <label class="lc-groupe"><span class="lc-label">Fuseau horaire</span><span class="lc-select"><select class="lc-champ"><option>Selon les régions et territoires cochés (heure de Paris par défaut)</option></select>@include('public.partials.icon', ['name' => 'chevron', 'small' => true])</span></label>
                    </div>
                    <label class="lc-option"><input class="lc-coche" type="checkbox"><span><strong>Aussi les médias locaux d’autres régions</strong><span>Sans cette case, un média local n’apparaît dans vos lettres que si vous avez choisi sa région.</span></span></label>
                    <div class="lc-consentement">
                        <p class="lc-ligne" style="margin:0;gap:8px">@include('public.partials.icon', ['name' => 'prive', 'small' => true])<span class="lc-libelle" style="color:var(--encre)">Facultatif · mesure des clics</span></p>
                        <label class="lc-option"><input class="lc-coche" type="checkbox"><span><strong>J’accepte que mes clics soient comptés</strong><span>Texte du consentement : repris de la page d’inscription au moment de sa refonte.</span></span></label>
                    </div>
                    <div><button class="lc-bouton lc-bouton--primaire" type="submit">Recevoir ma première lettre</button></div>
                </form>
            </section>

            <section aria-labelledby="s-listes">
                <h2 id="s-listes">Listes</h2>
                <div class="lc-pile">
                    <ol class="lc-liste lc-liste--num"><li><span><b>Les articles frais.</b> Ceux publiés dans les 3 derniers jours.</span></li><li><span><b>Vos réglages.</b> Vos thèmes, vos territoires et régions.</span></li></ol>
                    <ul class="lc-liste lc-liste--puces"><li><span>La lettre ne montre que le titre, un court extrait et le nom du média.</span></li><li><span>Les préférences sont déclarées, jamais déduites.</span></li></ul>
                    <ul class="lc-liste lc-liste--jamais"><li><span>Pas de pixel d’ouverture.</span></li><li><span>Pas de sélection selon votre comportement.</span></li></ul>
                </div>
            </section>

            <section aria-labelledby="s-chiffres">
                <h2 id="s-chiffres">Chiffres clés</h2>
                <div class="lc-chiffres">
                    <div class="lc-chiffre"><strong>173</strong><span>médias repris</span></div><div class="lc-chiffre"><strong>14</strong><span>thèmes</span></div><div class="lc-chiffre"><strong>0</strong><span>intelligence artificielle</span></div>
                </div>
                <p class="lc-aide" style="margin-top:12px">Chiffres de démonstration : sur les pages, ils viendront du code.</p>
            </section>

            <section aria-labelledby="s-medias">
                <h2 id="s-medias">Recherche et ligne de média</h2>
                <div class="lc-recherche" role="search"><label class="lc-label" for="q">Chercher un média</label>
                    <div class="lc-recherche-ligne"><input class="lc-champ" id="q" type="search" placeholder="Nom du média"><button class="lc-bouton lc-bouton--primaire" type="button">@include('public.partials.icon', ['name' => 'chercher', 'small' => true])Chercher</button></div>
                    <div><button class="lc-bouton lc-bouton--secondaire" type="button" aria-expanded="false">@include('public.partials.icon', ['name' => 'filtres', 'small' => true])Filtres : thème, territoire, format</button></div>
                </div>
                <p class="lc-compteur" role="status" style="margin:12px 0 24px">173 médias sur 173</p>
                <p class="lc-index">A</p>
                <article class="lc-media"><div><h3><a href="#">À bâbord !</a></h3><div class="lc-ligne"><span class="lc-etiquette">Politique et institutions</span><span class="lc-etiquette lc-etiquette--pays">Québec</span></div></div><p class="lc-media-liens"><a class="lc-lien" href="#">Site</a><span class="lc-sep"> · </span><a class="lc-lien" href="#">S’abonner à son infolettre</a><span class="lc-sep"> · </span><a class="lc-lien" href="#">Flux RSS</a></p></article>
                <article class="lc-media"><div><h3><a href="#">Alter</a></h3><div class="lc-ligne"><span class="lc-etiquette">Luttes et mouvements</span><span class="lc-etiquette lc-etiquette--local">Local · Auvergne-Rhône-Alpes</span><span class="lc-etiquette lc-etiquette--format">Réservé aux abonnés</span></div></div><p class="lc-media-liens"><a class="lc-lien" href="#">Site</a><span class="lc-sep"> · </span><a class="lc-lien" href="#">Flux RSS</a></p></article>
            </section>

            <section aria-labelledby="s-tableau">
                <h2 id="s-tableau">Tableau</h2>
                <table class="lc-table"><thead><tr><th scope="col">Date</th><th scope="col">Origine</th><th scope="col">Ce qui change</th></tr></thead><tbody>
                    <tr><td class="lc-date">26 nov. 2026</td><td><span class="lc-etiquette">T45a</span></td><td>Nouvelle lettre : polices et logo chargés depuis le domaine de l’instance.</td></tr>
                </tbody></table>
            </section>
        </div>

        <aside class="lc-pile lc-pile--large" aria-label="Colonne latérale">
            <nav aria-labelledby="som"><p class="lc-libelle" id="som" style="color:var(--encre);margin-bottom:8px">Sur cette page</p>
                <ol class="lc-sommaire">
                    <li><a class="lc-lien" href="#s-titres">Titres et texte</a></li><li><a class="lc-lien" href="#s-boutons">Boutons</a></li><li><a class="lc-lien" href="#s-etapes">Étapes du parcours</a></li><li><a class="lc-lien" href="#s-messages">Messages</a></li><li><a class="lc-lien" href="#s-formulaire">Formulaire</a></li><li><a class="lc-lien" href="#s-listes">Listes</a></li><li><a class="lc-lien" href="#s-chiffres">Chiffres clés</a></li><li><a class="lc-lien" href="#s-medias">Recherche et ligne de média</a></li><li><a class="lc-lien" href="#s-tableau">Tableau</a></li>
                </ol>
            </nav>
            <aside class="lc-encart"><h2>@include('public.partials.icon', ['name' => 'lettre'])Ce que vous recevez</h2><p>Pour chaque article : le titre, un extrait d’environ 200 caractères, le nom du média et un lien vers l’article, sur son site. Jamais l’article entier.</p></aside>
            <div>
                <div class="lc-argument">@include('public.partials.icon', ['name' => 'media'])<div><h3>173 médias indépendants</h3><p>Francophones, avec leur flux RSS. <a class="lc-lien" href="#">La liste et les critères sont publics</a>.</p></div></div>
                <div class="lc-argument">@include('public.partials.icon', ['name' => 'regle'])<div><h3>Rien n’est trié pour vous retenir</h3><p>Un tirage équilibré entre les médias, affiché par date. La même règle pour tous.</p></div></div>
                <div class="lc-argument">@include('public.partials.icon', ['name' => 'prive'])<div><h3>Ni publicité ni pistage</h3><p>Aucun suivi des ouvertures. Désinscription en un clic, pause depuis vos réglages.</p></div></div>
            </div>
        </aside>
    </div>
@endsection
