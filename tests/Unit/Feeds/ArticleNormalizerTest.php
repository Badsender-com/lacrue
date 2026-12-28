<?php

declare(strict_types=1);

use App\Domain\Feeds\ArticleNormalizer;
use App\Domain\Feeds\Enclosure;
use App\Domain\Feeds\FeedItem;
use App\Domain\Feeds\FeedParser;
use App\Enums\ContentFormat;
use App\Enums\Paywalled;

function item(array $overrides = []): FeedItem
{
    $values = $overrides + [
        'guid' => 'https://media.example/article', 'link' => 'https://media.example/article',
        'title' => 'Un titre', 'publishedAt' => null, 'updatedAt' => null, 'categories' => [],
        'summary' => null, 'content' => null, 'imageUrl' => null, 'enclosures' => [],
    ];

    return new FeedItem(...$values);
}

beforeEach(function (): void {
    $this->normalizer = new ArticleNormalizer;
});

describe('Texte', function (): void {
    it('décode les entités, y compris numériques et encodées deux fois', function (string $input, string $expected): void {
        expect($this->normalizer->text($input))->toBe($expected);
    })->with([
        ['F&#233;minisme', 'Féminisme'],
        ['F&amp;#233;minisme', 'Féminisme'],
        ['Rock &amp; Roll', 'Rock & Roll'],
        ['&laquo;&nbsp;Pas une de plus&nbsp;&raquo;', '« Pas une de plus »'],
        ['L&#8217;eau &#8211; un bien commun', 'L’eau – un bien commun'],
    ]);

    it('retire les balises, y compris celles échappées dans le texte', function (string $input, string $expected): void {
        expect($this->normalizer->text($input))->toBe($expected);
    })->with([
        ['<p>Premier.</p><p>Second.</p>', 'Premier. Second.'],
        ['Une<br/>ligne<br />après', 'Une ligne après'],
        ['&lt;p class="p1"&gt;Des abysses&lt;/p&gt;', 'Des abysses'],
        ['<p>Texte<script>alert(1)</script></p><style>p{}</style>', 'Texte'],
        ['<p><img src="x.jpg" alt="" /></p>', ''],
    ]);

    it('regroupe les espaces, y compris insécables', function (): void {
        expect($this->normalizer->text("  Un \n\t texte\u{00A0}\u{202F}ici  "))->toBe('Un texte ici');
    });
});

describe('Extrait', function (): void {
    it('coupe à 200 caractères sur une fin de mot', function (): void {
        $text = str_repeat('Un mot de plus dans le texte. ', 20);

        $excerpt = $this->normalizer->excerpt(item(['summary' => $text]));

        expect(mb_strlen((string) $excerpt))->toBeLessThanOrEqual(201)
            ->and($excerpt)->toEndWith('…')
            ->and(mb_substr((string) $excerpt, -2, 1))->not->toBe(' ');
        expect(str_contains($text, mb_substr((string) $excerpt, 0, -1)))->toBeTrue();
    });

    it('réduit un texte intégral de 10 000 caractères à un extrait court', function (): void {
        $full = '<p>'.implode('</p><p>', array_fill(0, 200, 'Un paragraphe d’article complet, que la lettre ne reprend jamais.')).'</p>';
        expect(mb_strlen(strip_tags($full)))->toBeGreaterThan(10_000);

        $excerpt = $this->normalizer->excerpt(item(['content' => $full]));

        expect(mb_strlen((string) $excerpt))->toBeLessThanOrEqual(201)
            ->and($excerpt)->toStartWith('Un paragraphe d’article complet')
            ->and($excerpt)->not->toContain('<');
    });

    it('laisse intact un extrait court', function (): void {
        expect($this->normalizer->excerpt(item(['summary' => '<p>Court et clair.</p>'])))->toBe('Court et clair.');
    });

    it('donne null quand le flux ne fournit rien d’exploitable', function (?string $summary, ?string $content): void {
        expect($this->normalizer->excerpt(item(['summary' => $summary, 'content' => $content]), 'Un titre'))->toBeNull();
    })->with([
        'rien' => [null, null],
        'vide' => ['', ''],
        'image seule' => ['<p><img src="x.jpg" /></p>', null],
        'le titre répété' => ['<p>Un titre</p>', null],
    ]);

    it('prend le contenu quand l’extrait est vide', function (): void {
        expect($this->normalizer->excerpt(item(['summary' => ' ', 'content' => '<p>Le contenu.</p>'])))->toBe('Le contenu.');
    });

    it('retire les mentions de fin des CMS', function (string $summary, string $expected): void {
        expect($this->normalizer->excerpt(item(['title' => 'Grève à la papeterie', 'summary' => $summary]), 'Grève à la papeterie', 'Le Courrier'))
            ->toBe($expected);
    })->with([
        'WordPress anglais' => ['Après neuf jours de grève. The post Grève à la papeterie appeared first on Le Courrier.', 'Après neuf jours de grève.'],
        'WordPress, autre ordre' => ['Après neuf jours de grève. The post Grève à la papeterie first appeared on Le Courrier.', 'Après neuf jours de grève.'],
        'sans « The post »' => ['Après neuf jours de grève. Grève à la papeterie first appeared on Le Courrier.', 'Après neuf jours de grève.'],
        'WordPress français' => ['Après neuf jours de grève. L’article Grève à la papeterie est apparu en premier sur Le Courrier.', 'Après neuf jours de grève.'],
        'Cet article' => ['Après neuf jours de grève. Cet article Grève à la papeterie est apparu en premier sur Le Courrier.', 'Après neuf jours de grève.'],
        'Lire la suite' => ['Après neuf jours de grève. Lire la suite »', 'Après neuf jours de grève.'],
        '[Lire la suite]' => ['Après neuf jours de grève [Lire la suite]', 'Après neuf jours de grève'],
        'Read more' => ['Après neuf jours de grève. Read more', 'Après neuf jours de grève.'],
        '[…]' => ['Après neuf jours de grève, les salariés […]', 'Après neuf jours de grève, les salariés…'],
        '[...]' => ['Après neuf jours de grève, les salariés [...]', 'Après neuf jours de grève, les salariés…'],
        '(…)' => ['Après neuf jours de grève, les salariés (…)', 'Après neuf jours de grève, les salariés…'],
        '(…) après une phrase' => ['Après neuf jours de grève. (…)', 'Après neuf jours de grève.'],
        'signature du média' => ['Après neuf jours de grève. Le Courrier - L’info des vallées', 'Après neuf jours de grève.'],
        'un article de … disponible sur' => ['Après neuf jours de grève, un article de Camille Martin disponible sur Le Courrier', 'Après neuf jours de grève'],
        'accès réservé, WooCommerce' => ['Après neuf jours de grève. Article réservé aux abonnés fakir ! Connectez-vous sur log in', 'Après neuf jours de grève.'],
        'contenu réservé aux membres' => ['Après neuf jours de grève. Ce contenu est réservé aux membres.', 'Après neuf jours de grève.'],
        'message anglais' => ['Après neuf jours de grève. This content is only available to members.', 'Après neuf jours de grève.'],
        'article payant' => ['Après neuf jours de grève. Cet article est payant. Pour le lire, celui-ci et beaucoup d’autres, il vous faut vous abonner.', 'Après neuf jours de grève.'],
        'article payant, coupé par WordPress' => ['Après neuf jours de grève. Cet article est payant. Pour… Lire la suite → L’article Grève à la papeterie est apparu en premier sur Le Courrier.', 'Après neuf jours de grève.'],
        'article payant, coupé plus tôt' => ['Après neuf jours de grève. Cet article est… Lire la suite → L’article Grève à la papeterie est apparu en premier sur Le Courrier.', 'Après neuf jours de grève.'],
    ]);

    it('garde une phrase sur un accès réservé qui n’est pas le message du site', function (string $summary): void {
        expect($this->normalizer->excerpt(item(['summary' => $summary])))->toBe($summary);
    })->with([
        'domaine réservé' => ['Le sport a longtemps été un domaine réservé aux hommes.'],
        'au milieu du texte' => ['Un article réservé aux abonnés du Monde a fuité. La direction dément toute responsabilité dans cette affaire.'],
        'le mot payant' => ['La candidate propose de rendre payant l’accès aux sentiers. Même ici, on n’aurait pas osé.'],
        'cet article, dans une phrase' => ['Le code du travail a changé. Cet article est désormais abrogé.'],
    ]);

    it('déclare réservé un article dont l’extrait se termine par le message d’accès réservé (ADR 042)', function (): void {
        $reserved = $this->normalizer->normalize(item(['summary' => 'Après neuf jours de grève. Article réservé aux abonnés fakir ! Connectez-vous sur log in']));
        $free = $this->normalizer->normalize(item(['summary' => 'Un article réservé aux abonnés du Monde a fuité. La direction dément toute responsabilité.']));

        expect($reserved->paywalled)->toBe(Paywalled::Yes)
            ->and($free->paywalled)->toBeNull();
    });

    it('déclare réservé un article dont le texte dit « Cet article est payant », même suivi du pied du site', function (): void {
        $footer = ' L’article Grève à la papeterie est apparu en premier sur Le Courrier.';
        $paid = $this->normalizer->normalize(item([
            'summary' => 'Après neuf jours de grève. Cet article… Lire la suite →'.$footer,
            'content' => '<p>Après neuf jours de grève.</p><p>Cet article est payant. Pour le lire, celui-ci et beaucoup d’autres, il vous faut vous <a href="/je-m-abonne/">abonner</a>. Le Courrier est un média indépendant qui ne vit que grâce à ses abonnés.</p><p>Vous êtes abonné : connectez-vous</p><p>Vous n’êtes pas abonné : abonnez-vous</p>'.$footer,
        ]));
        $free = $this->normalizer->normalize(item([
            'summary' => 'La candidate veut rendre payant l’accès aux sentiers.',
            'content' => '<p>La candidate veut rendre payant l’accès aux sentiers.</p><p>Cet article est gratuit, mais vous pouvez vous abonner pour lire les autres.</p>'.$footer,
        ]));

        expect($paid->paywalled)->toBe(Paywalled::Yes)
            ->and($paid->excerpt)->toBe('Après neuf jours de grève.')
            ->and($free->paywalled)->toBeNull();
    });

    it('fait passer le message d’accès réservé avant « libre » (ADR 052)', function (): void {
        $article = $this->normalizer->normalize(item(['summary' => 'Le chapeau. Article réservé aux abonnés.', 'paywalled' => Paywalled::No]));

        expect($article->paywalled)->toBe(Paywalled::Yes);
    });

    it('ne retire pas une mention qui n’est pas à la fin', function (): void {
        $summary = 'Lire la suite des événements est devenu difficile. Les salariés continuent la grève depuis neuf jours.';

        expect($this->normalizer->excerpt(item(['summary' => $summary])))->toBe($summary);
    });

    it('retire les rubriques, mots-clés et modèles SPIP ajoutés après l’extrait', function (): void {
        $spip = '<p>Les associations réclament un toit. (…)</p> - <a href="https://m.example/-Rubrique-" rel="directory">Société</a> / <a href="https://m.example/mot" rel="tag">Logement</a>, <a href="https://m.example/mot2" rel="tag">Enquêtes</a>';
        $template = '<p>Un texte.</p> [(Décolonisation|texte_backend)], [(Afrique|texte_backend)]';

        expect($this->normalizer->excerpt(item(['summary' => $spip])))->toBe('Les associations réclament un toit.')
            ->and($this->normalizer->excerpt(item(['summary' => $template])))->toBe('Un texte.');
    });
});

describe('Liens', function (): void {
    it('retire les paramètres de suivi et garde les autres', function (string $url, string $expected): void {
        expect($this->normalizer->cleanUrl($url))->toBe($expected);
    })->with([
        ['https://m.example/a/?utm_source=rss&utm_medium=rss&utm_campaign=a', 'https://m.example/a/'],
        ['https://m.example/a/?utm_source=rss&#038;utm_medium=rss', 'https://m.example/a/'],
        ['https://m.example/spip.php?article42&utm_source=x', 'https://m.example/spip.php?article42'],
        ['https://m.example/a?id=3&fbclid=abc&page=2', 'https://m.example/a?id=3&page=2'],
        ['https://m.example/a?xtor=RSS-1&at_medium=rss#commentaires', 'https://m.example/a#commentaires'],
        ['https://m.example/a?UTM_Source=X', 'https://m.example/a'],
        ['https://m.example/a?ref=accueil', 'https://m.example/a?ref=accueil'],
        ['https://m.example/a', 'https://m.example/a'],
    ]);
});

describe('Article complet', function (): void {
    it('déduit le format du fichier joint, sinon du flux, sinon article', function (): void {
        $audio = item(['enclosures' => [new Enclosure('https://m.example/e.mp3', 'audio/mpeg')]]);
        $video = item(['enclosures' => [new Enclosure('https://m.example/v.mp4', null, 'video')]]);

        expect($this->normalizer->normalize($audio)->format)->toBe(ContentFormat::Podcast)
            ->and($this->normalizer->normalize($video)->format)->toBe(ContentFormat::Video)
            ->and($this->normalizer->normalize(item(), feedFormat: ContentFormat::Magazine)->format)->toBe(ContentFormat::Magazine)
            ->and($this->normalizer->normalize(item())->format)->toBe(ContentFormat::Article);
    });

    it('ne prend pas pour une vidéo un article de flux d’articles auquel une vidéo est jointe', function (): void {
        // Vert : la vidéo d'appel aux dons jointe en enclosure video/mp4 à un article, extrait court.
        $mp4 = [new Enclosure('https://r2.vert.eco/2026/11/campagne.mp4', 'video/mp4')];
        $article = item(['link' => 'https://vert.eco/vert-vous-parle/vert-se-plie-en-quatre/', 'summary' => '<p>Vert se plie en quatre pour mettre l’écologie à la une, avec vous.</p>', 'enclosures' => $mp4]);

        expect($this->normalizer->normalize($article)->format)->toBe(ContentFormat::Article)
            ->and($this->normalizer->normalize($article, feedFormat: ContentFormat::Article)->format)->toBe(ContentFormat::Article)
            ->and($this->normalizer->normalize($article, feedFormat: ContentFormat::Magazine)->format)->toBe(ContentFormat::Magazine);
    });

    it('garde la vidéo jointe sans texte, vers une plateforme vidéo, ou dans un flux vidéo ou podcast', function (): void {
        $mp4 = [new Enclosure('https://m.example/v.mp4', 'video/mp4')];
        $withText = ['summary' => 'Un vrai texte qui présente la vidéo.', 'enclosures' => $mp4];

        expect($this->normalizer->normalize(item(['enclosures' => $mp4]))->format)->toBe(ContentFormat::Video)
            ->and($this->normalizer->normalize(item($withText), feedFormat: ContentFormat::Video)->format)->toBe(ContentFormat::Video)
            ->and($this->normalizer->normalize(item($withText), feedFormat: ContentFormat::Podcast)->format)->toBe(ContentFormat::Video)
            ->and($this->normalizer->normalize(item(['link' => 'https://www.youtube.com/watch?v=abc', ...$withText]))->format)->toBe(ContentFormat::Video);
    });

    it('garde un son joint comme podcast, même avec du texte et une vidéo jointe', function (): void {
        $item = item([
            'summary' => 'Le nouvel épisode, avec sa présentation.',
            'enclosures' => [new Enclosure('https://m.example/v.mp4', 'video/mp4'), new Enclosure('https://m.example/e.mp3', 'audio/mpeg')],
        ]);

        expect($this->normalizer->normalize($item)->format)->toBe(ContentFormat::Podcast);
    });

    it('prend l’adresse nettoyée comme guid quand le flux n’en donne pas', function (): void {
        $link = 'https://m.example/a?utm_source=rss';

        expect($this->normalizer->normalize(item(['guid' => $link, 'link' => $link]))->guid)->toBe('https://m.example/a')
            ->and($this->normalizer->normalize(item(['guid' => 'tag:m.example,2026:42', 'link' => $link]))->guid)->toBe('tag:m.example,2026:42');
    });

    it('réduit un guid trop long à son empreinte', function (): void {
        $guid = 'https://m.example/'.str_repeat('x', 600);

        expect($this->normalizer->normalize(item(['guid' => $guid]))->guid)->toBe('sha1:'.sha1($guid));
    });

    it('nettoie un article WordPress de bout en bout', function (): void {
        $feed = (new FeedParser)->parse(feedFixture('wordpress.xml'));
        $article = $this->normalizer->normalize($feed->items[0], $feed->title);

        expect($article->url)->toBe('https://courrier-vallees.example/2026/11/21/greve-papeterie/')
            ->and($article->title)->toBe('Grève à la papeterie : la direction recule')
            ->and($article->excerpt)->toBe('Après neuf jours de grève, les salariés obtiennent le maintien des primes. Récit d’une mobilisation…')
            ->and($article->categories)->toBe(['Social', 'Grève', 'Non classé'])
            ->and($article->format)->toBe(ContentFormat::Article);
    });

    it('nettoie un article SPIP de bout en bout', function (): void {
        $feed = (new FeedParser)->parse(feedFixture('spip.xml'));
        $article = $this->normalizer->normalize($feed->items[0], $feed->title);

        expect($article->categories)->toContain('Féminisme', 'À découvrir')
            ->and($article->excerpt)->toStartWith('« Un toit pour toutes et tous », réclament les associations.')
            ->and($article->excerpt)->toEndWith('Que demandez-vous ?')
            ->and($article->excerpt)->not->toContain('Automne 2026');
    });

    it('nettoie un contenu Atom échappé deux fois', function (): void {
        $feed = (new FeedParser)->parse(feedFixture('atom.xml'));

        expect($this->normalizer->normalize($feed->items[1])->excerpt)->toBe('Notre recension d’un carnet de bord illustré.')
            ->and($this->normalizer->text($feed->items[1]->content))->toBe('Des abysses, nous connaissons surtout les mythes.');
    });
});

it('coupe l’extrait sans casser une lettre accentuée en fin de coupe', function (string $end): void {
    // La coupe tombe juste après $end (196 lettres, une espace, $end, une espace, la suite).
    $text = str_repeat('a', 196).' '.$end.' '.str_repeat('suite ', 20);
    $cut = (new ArticleNormalizer)->cut($text);

    expect(mb_check_encoding($cut, 'UTF-8'))->toBeTrue()->and($cut)->toEndWith('…');
})->with(['À', 'É', 'Ô', '«', '’', '—']);

describe('Début de l’extrait (ADR 044)', function (): void {
    it('retire ce qui répète le titre ou signe l’article avant le texte', function (string $title, string $summary, ?string $expected): void {
        expect($this->normalizer->normalize(item(['title' => $title, 'summary' => $summary]))->excerpt)->toBe($expected);
    })->with([
        'titre répété' => ['Gilets jaunes de campagne : huit ans d’un combat', 'Gilets jaunes de campagne : huit ans d’un combat Peu connue pour son militantisme, la commune d’Ancenis…', 'Peu connue pour son militantisme, la commune d’Ancenis…'],
        'chapô et date' => ['Arcom, lycées fliqués et citoyens forestiers', 'L’Arcom en roue libre, les profs jouent aux flics – 26/11/26 Cette semaine, deux bonnes nouvelles côté justice.', 'Cette semaine, deux bonnes nouvelles côté justice.'],
        'titre, auteur et site seuls' => ['Budget 2027 de l’Occitanie', 'Budget 2027 de l’Occitanie par Philippe Becker Sur MADE IN PERPIGNAN - Site information et actualité…', null],
        'signature en capitales' => ['Un titre', 'PAR LAÏLA Quand quitterons-nous enfin cette grande ère aseptisée ?', 'Quand quitterons-nous enfin cette grande ère aseptisée ?'],
        'signature et puce' => ['Un titre', 'David Raccaud • Il existe désormais une catégorie de personnes.', 'Il existe désormais une catégorie de personnes.'],
        'légende de photo' => ['Un titre', 'Jean Dupont, directeur général. | Photographie Xose Bouzas / Hans Lucas via AFP La mise en place du pôle a pris du retard.', 'La mise en place du pôle a pris du retard.'],
        'rubrique en capitales' => ['Un titre', 'KWAFÉ ZORDI ! Alors que les enquêtes d’opinion se multiplient.', 'Alors que les enquêtes d’opinion se multiplient.'],
        'un « Par » qui commence une phrase reste' => ['Un titre', 'Par une ordonnance du 18 novembre, le tribunal a rejeté le référé.', 'Par une ordonnance du 18 novembre, le tribunal a rejeté le référé.'],
        'un sigle en tête reste' => ['Un titre', 'CGT : la grève continue dans les entrepôts.', 'CGT : la grève continue dans les entrepôts.'],
    ]);

    it('retire « Abonnez-vous pour voir ce contenu » et en déduit l’accès réservé', function (): void {
        $article = $this->normalizer->normalize(item(['summary' => 'Le début de l’enquête. Abonnez-vous pour voir ce contenu']));

        expect($article->excerpt)->toBe('Le début de l’enquête.')->and($article->paywalled)->toBe(Paywalled::Yes);
    });
});

describe('Préfixes entre crochets du titre (ADR 044)', function (): void {
    it('retire un marqueur de format et en tire le format', function (string $title, string $expected, ContentFormat $format): void {
        $article = $this->normalizer->normalize(item(['title' => $title, 'summary' => 'Un résumé.']));

        expect($article->title)->toBe($expected)->and($article->format)->toBe($format);
    })->with([
        ['[Podcast] #266 – Cybernétique', '#266 – Cybernétique', ContentFormat::Podcast],
        ['[Émission] Les luttes du jour', 'Les luttes du jour', ContentFormat::Podcast],
        ['[Vidéo] POST-17 : revenir sur la séquence', 'POST-17 : revenir sur la séquence', ContentFormat::Video],
        ['[Journal] Le numéro 12 est sorti', 'Le numéro 12 est sorti', ContentFormat::Magazine],
        ['[Nancy] Rassemblement samedi', '[Nancy] Rassemblement samedi', ContentFormat::Article],
    ]);

    it('lit la langue d’un marqueur « [EN] » et le retire', function (): void {
        $article = $this->normalizer->normalize(item(['title' => '[EN] Solidarity with Rigaer94', 'summary' => 'Text.']), null, null, 'fr');

        expect($article->title)->toBe('Solidarity with Rigaer94')->and($article->language)->toBe('en');
    });

    it('lit la langue dans une catégorie', function (): void {
        $article = $this->normalizer->normalize(item(['categories' => ['Societat', 'En Català'], 'summary' => 'Text.']), null, null, 'fr');

        expect($article->language)->toBe('ca');
    });

    it('retire le balisage typographique de SPIP échappé dans le titre', function (): void {
        expect($this->normalizer->normalize(item(['title' => 'Le XIX&lt;sup class=&quot;typo_exposants&quot;&gt;e&lt;/sup&gt; siècle et la &lt;span class=&quot;caps&quot;&gt;CGT&lt;/span&gt;']))->title)
            ->toBe('Le XIXe siècle et la CGT');
    });
});
