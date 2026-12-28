<?php

declare(strict_types=1);

use App\Domain\Feeds\FeedParser;
use App\Domain\Feeds\InvalidFeedException;
use App\Domain\Feeds\ParsedFeed;
use App\Domain\Feeds\SubstackAccess;
use App\Enums\ContentFormat;
use App\Enums\Paywalled;

function parseFixture(string $name): ParsedFeed
{
    return (new FeedParser)->parse(feedFixture($name));
}

describe('WordPress', function (): void {
    it('lit le flux et ses articles dans l’ordre', function (): void {
        $feed = parseFixture('wordpress.xml');

        expect($feed->title)->toBe('Le Courrier des Vallées')
            ->and($feed->link)->toBe('https://courrier-vallees.example/')
            ->and($feed->logoUrl)->toBe('https://courrier-vallees.example/wp-content/uploads/logo.png')
            ->and($feed->items)->toHaveCount(3)
            ->and($feed->items[0]->title)->toBe('Grève à la papeterie : la direction recule');
    });

    it('lit guid, lien, date, catégories, extrait et contenu', function (): void {
        $item = parseFixture('wordpress.xml')->items[0];

        expect($item->guid)->toBe('https://courrier-vallees.example/?p=1042')
            ->and($item->link)->toContain('/2026/11/21/greve-papeterie/')
            ->and($item->link)->toContain('utm_source=rss')
            ->and($item->publishedAt?->format(DATE_ATOM))->toBe('2026-11-21T07:54:35+00:00')
            ->and($item->categories)->toBe(['Social', 'Grève', 'Non classé'])
            ->and($item->summary)->toContain('appeared first on')
            ->and($item->content)->toContain('Texte intégral');
    });

    it('prend l’image de l’extrait quand il n’y a pas de fichier joint', function (): void {
        expect(parseFixture('wordpress.xml')->items[0]->imageUrl)
            ->toBe('https://courrier-vallees.example/wp-content/uploads/2026/11/papeterie-150x150.jpg');
    });

    it('reconnaît un podcast à son fichier audio', function (): void {
        $items = parseFixture('wordpress.xml')->items;

        expect($items[2]->enclosures)->toHaveCount(1)
            ->and($items[2]->enclosures[0]->type)->toBe('audio/mpeg')
            ->and($items[2]->formatFromEnclosures())->toBe(ContentFormat::Podcast)
            ->and($items[2]->imageUrl)->toBeNull()
            ->and($items[1]->formatFromEnclosures())->toBeNull();
    });
});

describe('SPIP', function (): void {
    it('lit dc:subject et dc:date, et décode les entités simples', function (): void {
        $item = parseFixture('spip.xml')->items[0];

        expect($item->title)->toBe('Comprendre le logement chère en ville')
            ->and($item->guid)->toBe('https://revue-tribord.example/Comprendre-le-logement-cher')
            ->and($item->publishedAt?->format(DATE_ATOM))->toBe('2026-11-17T15:37:30+00:00')
            ->and($item->categories)->toContain('Logement', 'Justice et droits sociaux', 'À découvrir');
    });

    it('laisse au nettoyage les entités encodées deux fois', function (): void {
        // SimplePie rend du texte HTML : « & » devient « &amp; ». ArticleNormalizer (T06) décode deux fois.
        expect(parseFixture('spip.xml')->items[0]->categories)->toContain('F&amp;#233;minisme');
    });

    it('lit la rubrique SPIP (lien rel="directory" de l’extrait) comme une catégorie, en tête', function (): void {
        $items = parseFixture('spip.xml')->items;

        expect($items[0]->categories[0])->toBe('No 109 - Automne 2026')
            ->and($items[0]->categories)->toContain('Logement')
            ->and($items[1]->categories)->toBe(['Brèves']);
    });

    it('décode la rubrique, ne la répète pas, et ignore les liens de mots-clés', function (): void {
        $xml = <<<'XML'
            <?xml version="1.0" encoding="utf-8"?>
            <rss version="2.0" xmlns:dc="http://purl.org/dc/elements/1.1/"><channel><title>Observatoire</title><link>https://obs.example/</link>
            <item><title>Un triple procès</title><link>https://obs.example/Un-triple-proces</link>
            <dc:subject>Journalisme politique</dc:subject>
            <description>&lt;p&gt;Un triple procès.&lt;/p&gt;
            -
            &lt;a href="https://obs.example/-Election-presidentielle-de-2027-" rel="directory"&gt;&#201;lection pr&#233;sidentielle de 2027&lt;/a&gt;
            / &lt;a href="https://obs.example/+-Le-journalisme-politique-+" rel="tag"&gt;Journalisme politique&lt;/a&gt;
            &lt;a href="https://obs.example/-Election-presidentielle-de-2027-" rel="directory"&gt;&#201;lection pr&#233;sidentielle de 2027&lt;/a&gt;</description>
            </item></channel></rss>
            XML;

        expect((new FeedParser)->parse($xml)->items[0]->categories)->toBe(['Élection présidentielle de 2027', 'Journalisme politique']);
    });

    it('préfère l’image jointe à celle du contenu', function (): void {
        expect(parseFixture('spip.xml')->items[0]->imageUrl)->toBe('https://revue-tribord.example/IMG/jpg/logement-grand.jpg');
    });

    it('garde l’extrait HTML pour le nettoyage', function (): void {
        $item = parseFixture('spip.xml')->items[0];

        expect($item->summary)->toContain('<p>')->toContain('(…)')
            ->and(parseFixture('spip.xml')->items[1]->imageUrl)->toBeNull();
    });
});

describe('Atom', function (): void {
    it('lit id, lien, dates publiée et mise à jour, catégories par leur libellé', function (): void {
        $feed = parseFixture('atom.xml');
        $item = $feed->items[0];

        expect($feed->logoUrl)->toBe('https://dauphin.example/logo.png')
            ->and($item->guid)->toBe('tag:dauphin.example,2026:publication/enquete-42')
            ->and($item->link)->toBe('https://dauphin.example/enquetes/marches-eau')
            ->and($item->publishedAt?->format(DATE_ATOM))->toBe('2026-11-18T17:40:00+00:00')
            ->and($item->updatedAt?->format(DATE_ATOM))->toBe('2026-11-18T17:41:14+00:00')
            ->and($item->categories)->toBe(['Enquête', 'Eau'])
            ->and($item->summary)->toBe('Trois ans de contrats passés au crible.')
            ->and($item->imageUrl)->toBe('https://dauphin.example/images/marches-eau.jpg');
    });

    it('lit l’élément image non standard et convertit le fuseau', function (): void {
        $item = parseFixture('atom.xml')->items[1];

        expect($item->guid)->toBe('2218')
            ->and($item->imageUrl)->toBe('https://dauphin.example/images/article/abysses-750x480.png')
            ->and($item->publishedAt?->getTimestamp())->toBe((new DateTimeImmutable('2026-11-16T15:02:00Z'))->getTimestamp())
            ->and($item->categories)->toBe([]);
    });
});

describe('Flux sans catégories', function (): void {
    it('prend le lien comme guid et l’image de media:content', function (): void {
        $item = parseFixture('sans-categories.xml')->items[0];

        expect($item->guid)->toBe('https://radio-mistral.example/luttes-paysannes')
            ->and($item->categories)->toBe([])
            ->and($item->imageUrl)->toBe('https://radio-mistral.example/img/luttes.jpg');
    });

    it('reconnaît une vidéo et prend sa vignette comme image', function (): void {
        $item = parseFixture('sans-categories.xml')->items[1];

        expect($item->formatFromEnclosures())->toBe(ContentFormat::Video)
            ->and($item->imageUrl)->toBe('https://radio-mistral.example/video/debat.jpg')
            ->and($item->summary)->toBeNull();
    });
});

describe('Dates désordonnées', function (): void {
    it('garde l’ordre du flux, sans trier par date', function (): void {
        $titles = array_map(fn ($i) => $i->title, parseFixture('dates-desordonnees.xml')->items);

        expect($titles)->toBe(['Article ancien remonté', 'Article daté dans le futur', 'Article récent', 'Article sans date', 'Article à la date illisible']);
    });

    it('garde une date dans le futur et laisse vides les dates absentes ou illisibles', function (): void {
        $items = parseFixture('dates-desordonnees.xml')->items;

        expect($items[1]->publishedAt?->format('Y-m-d'))->toBe('2027-01-01')
            ->and($items[3]->publishedAt)->toBeNull()
            ->and($items[4]->publishedAt)->toBeNull();
    });
});

describe('Réparations', function (): void {
    it('lit un flux précédé de lignes vides avant la déclaration XML', function (): void {
        expect((new FeedParser)->parse("\n\n  ".feedFixture('wordpress.xml'))->items)->toHaveCount(3);
    });

    it('lit un flux qui contient des caractères de contrôle', function (): void {
        $broken = str_replace('Grève à la papeterie', "Grève\x0B à la\x02 papeterie", feedFixture('wordpress.xml'));

        expect((new FeedParser)->parse($broken)->items[0]->title)->toBe('Grève à la papeterie : la direction recule');
    });
});

describe('Erreurs', function (): void {
    it('ne télécharge jamais rien lui-même', function (): void {
        // Le corps vient de FeedFetcher ; le parseur ne doit faire aucune requête réseau.
        $feed = (new FeedParser)->parse(feedFixture('wordpress.xml'));

        expect($feed->items)->toHaveCount(3);
    });

    it('refuse une page HTML', function (): void {
        (new FeedParser)->parse(feedFixture('page-html.html'));
    })->throws(InvalidFeedException::class, 'Réponse HTML, pas un flux');

    it('refuse un corps vide', function (): void {
        (new FeedParser)->parse("  \n ");
    })->throws(InvalidFeedException::class, 'Flux vide');

    it('refuse un XML cassé sans laisser passer de notice PHP', function (): void {
        (new FeedParser)->parse('<?xml version="1.0"?><rss version="2.0"><channel><title>Cassé</titre></channel></rss>');
    })->throws(InvalidFeedException::class, 'Flux illisible : XML invalide : Mismatched tag');

    it('lit un flux suivi d’un script ajouté après la fin du document (Cloudflare)', function (): void {
        $body = '<?xml version="1.0"?><rss version="2.0"><channel><title>Vox</title><link>https://vox.example/</link>'
            .'<item><title>Un</title><link>https://vox.example/un</link><guid>un</guid><pubDate>Tue, 24 Nov 2026 11:40:00 +0000</pubDate></item>'
            .'</channel></rss>'."\n".'<script>(function(){window.__CF$cv$params={r:"x"};})();</script>';

        expect((new FeedParser)->parse($body)->items)->toHaveCount(1);
    });

    it('ne coupe pas un flux Atom qui cite « </rss> » dans un article', function (): void {
        $body = '<?xml version="1.0"?><feed xmlns="http://www.w3.org/2005/Atom"><title>A</title><id>a</id><updated>2026-11-24T00:00:00Z</updated>'
            .'<entry><title>Balise</title><id>e1</id><link href="https://a.example/1"/><updated>2026-11-24T00:00:00Z</updated><summary><![CDATA[Fermer avec </rss> ou </feed>]]></summary></entry>'
            .'<entry><title>Deux</title><id>e2</id><link href="https://a.example/2"/><updated>2026-11-23T00:00:00Z</updated></entry>'
            .'</feed>';

        expect((new FeedParser)->parse($body)->items)->toHaveCount(2);
    });

    it('écarte un article dont le lien mène à une machine locale', function (): void {
        $body = '<?xml version="1.0"?><rss version="2.0"><channel><title>Aut</title><link>https://aut.example/</link>'
            .'<item><title>Local</title><link>http://127.0.0.1:8000/20261123/local</link><guid>http://127.0.0.1:8000/20261123/local</guid></item>'
            .'<item><title>Public</title><link>https://aut.example/public</link><guid>p</guid></item>'
            .'</channel></rss>';

        $items = (new FeedParser)->parse($body)->items;
        expect($items)->toHaveCount(1)->and($items[0]->link)->toBe('https://aut.example/public');
    });

    it('refuse un XML qui n’est pas un flux', function (): void {
        (new FeedParser)->parse('<?xml version="1.0"?><note><to>personne</to></note>');
    })->throws(InvalidFeedException::class);
});

describe('Liens dangereux', function (): void {
    $rss = static fn (string $items): string => '<?xml version="1.0"?><rss version="2.0" xmlns:media="http://search.yahoo.com/mrss/"><channel><title>Piège</title><link>https://piege.example/</link>'.$items.'</channel></rss>';

    it('écarte un article dont le lien n’est pas une adresse web', function () use ($rss): void {
        $feed = (new FeedParser)->parse($rss(
            '<item><title>Script</title><link>javascript:alert(1)</link><guid>a</guid></item>'
            .'<item><title>Encodé</title><link>javascript&amp;colon;alert(1)</link><guid>b</guid></item>'
            .'<item><title>Données</title><link>data:text/html;base64,PHNjcmlwdD4=</link><guid>c</guid></item>'
            .'<item><title>Tabulation</title><link>java&#x09;script:alert(1)</link><guid>d</guid></item>'
            .'<item><title>Correct</title><link>https://piege.example/article</link><guid>e</guid></item>'
        ));

        $titles = array_map(fn ($item) => $item->title, $feed->items);

        // Les variantes encodées sont lues par SimplePie comme des adresses relatives au site.
        expect($titles)->not->toContain('Script')->not->toContain('Données')->toContain('Correct');
        foreach ($feed->items as $item) {
            expect($item->link)->toStartWith('https://piege.example/');
        }
    });

    it('ignore une image qui n’est pas une adresse web', function () use ($rss): void {
        $feed = (new FeedParser)->parse($rss(
            '<item><title>Image piégée</title><link>https://piege.example/a</link><guid>a</guid>'
            .'<media:content url="javascript:alert(1)" medium="image" type="image/jpeg"/></item>'
        ));

        expect($feed->items[0]->imageUrl)->toBeNull();
    });
});

describe('YouTube', function (): void {
    it('prend le résumé d’une vidéo dans media:description', function (): void {
        $item = parseFixture('youtube.xml')->items[0];

        expect($item->link)->toBe('https://www.youtube.com/watch?v=abc123')
            ->and($item->summary)->toBe('Les salariés de la papeterie racontent trois semaines de grève et la victoire obtenue face à la direction.');
    });
});

describe('Mots-clés collés dans dc:subject', function (): void {
    $feed = static function (string $items): string {
        return <<<XML
            <?xml version="1.0" encoding="utf-8"?>
            <rss version="2.0" xmlns:dc="http://purl.org/dc/elements/1.1/"><channel><title>Journal</title><link>https://journal.example/</link>
            {$items}
            </channel></rss>
            XML;
    };

    it('découpe la dc:subject d’un flux qui colle tous les mots-clés dans une seule balise (Mediapart)', function () use ($feed): void {
        $xml = $feed(<<<'XML'
            <item><title>Un</title><link>https://journal.example/1</link><category><![CDATA[Politique]]></category>
            <dc:subject><![CDATA[A la Une, Élection présidentielle 2027, Gauche(s), Parti socialiste, A la Une]]></dc:subject></item>
            <item><title>Deux</title><link>https://journal.example/2</link><category><![CDATA[Politique]]></category>
            <dc:subject><![CDATA[Extrême droite]]></dc:subject></item>
            XML);

        $items = (new FeedParser)->parse($xml)->items;

        expect($items[0]->categories)->toBe(['Politique', 'A la Une', 'Élection présidentielle 2027', 'Gauche(s)', 'Parti socialiste'])
            ->and($items[1]->categories)->toBe(['Politique', 'Extrême droite']);
    });

    it('découpe aussi une seule virgule, dans un flux qui colle ses mots-clés', function () use ($feed): void {
        $xml = $feed(<<<'XML'
            <item><title>Un</title><link>https://journal.example/1</link><dc:subject>Genre, immigration</dc:subject></item>
            XML);

        $parsed = (new FeedParser)->parse($xml);

        expect($parsed->items[0]->categories)->toBe(['Genre', 'immigration'])
            ->and($parsed->packedKeywords)->toBeTrue();
    });

    it('ne découpe pas les mots-clés d’un flux qui met un mot-clé par balise (SPIP)', function () use ($feed): void {
        $xml = $feed(<<<'XML'
            <item><title>Un</title><link>https://journal.example/1</link><dc:subject>Orthophonie, orthophoniste</dc:subject></item>
            <item><title>Deux</title><link>https://journal.example/2</link>
            <dc:subject>Psychiatrie, santé mentale, psychiatrie de secteur</dc:subject><dc:subject>Folie, fou</dc:subject></item>
            XML);

        $items = (new FeedParser)->parse($xml)->items;

        expect((new FeedParser)->parse($xml)->packedKeywords)->toBeFalse()
            ->and($items[0]->categories)->toBe(['Orthophonie, orthophoniste'])
            ->and($items[1]->categories)->toBe(['Psychiatrie, santé mentale, psychiatrie de secteur', 'Folie, fou']);
    });

    it('ne découpe jamais une balise category', function () use ($feed): void {
        $xml = $feed(<<<'XML'
            <item><title>Un</title><link>https://journal.example/1</link><category>Polices, violences policières, répression</category>
            <dc:subject>Police, Justice</dc:subject></item>
            XML);

        expect((new FeedParser)->parse($xml)->items[0]->categories)->toBe(['Polices, violences policières, répression', 'Police', 'Justice']);
    });
});

describe('Langue', function (): void {
    it('lit le xml:lang porté par l’article, jamais la langue déclarée par le flux', function (): void {
        $xml = <<<'XML'
            <?xml version="1.0" encoding="utf-8"?>
            <rss version="2.0" xml:lang="en-US"><channel><title>Journal</title><link>https://journal.example/</link><language>en-US</language>
            <item xml:lang="en"><title>One</title><link>https://journal.example/1</link></item>
            <item><title>Deux</title><link>https://journal.example/2</link></item>
            </channel></rss>
            XML;

        $parsed = (new FeedParser)->parse($xml);

        expect($parsed->items[0]->language)->toBe('en')
            ->and($parsed->items[1]->language)->toBeNull()
            ->and($parsed->language)->toBeNull();
    });
});

describe('Auteurs (ADR 040)', function (): void {
    it('lit l’auteur déclaré, sans jamais garder d’adresse email', function (string $tags, ?string $expected): void {
        $xml = <<<XML
            <rss version="2.0" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:itunes="http://www.itunes.com/dtds/podcast-1.0.dtd"><channel><title>M</title><link>https://m.example/</link>
            <item><title>Un article</title><link>https://m.example/un-article</link>{$tags}</item></channel></rss>
            XML;

        expect((new FeedParser)->parse($xml)->items[0]->author)->toBe($expected);
    })->with([
        'dc:creator' => ['<dc:creator><![CDATA[Agence France Presse (AFP)]]></dc:creator>', 'Agence France Presse (AFP)'],
        'deux auteurs' => ['<dc:creator>Camille Martin</dc:creator><dc:creator>Léa Roux</dc:creator>', 'Camille Martin, Léa Roux'],
        'email et nom' => ['<author>redaction@m.example (Camille Martin)</author>', 'Camille Martin'],
        'email seul' => ['<author>redaction@m.example</author>', null],
        'itunes:author' => ['<itunes:author>Radio Libre</itunes:author>', 'Radio Libre'],
        'aucun' => ['', null],
    ]);

    it('lit l’auteur d’une entrée Atom', function (): void {
        $xml = '<feed xmlns="http://www.w3.org/2005/Atom"><title>M</title><link href="https://m.example/"/><entry><title>T</title><link href="https://m.example/t"/><id>t</id><author><name>Reuters</name><email>x@m.example</email></author></entry></feed>';

        expect((new FeedParser)->parse($xml)->items[0]->author)->toBe('Reuters');
    });
});

it('lit le statut payant que déclare l’élément (accessPermission, Politis)', function (): void {
    $xml = '<rss version="2.0"><channel><title>P</title><link>https://p.example/</link>'
        .'<item><title>Un</title><link>https://p.example/1</link><accessPermission>editorSubscribers</accessPermission></item>'
        .'<item><title>Deux</title><link>https://p.example/2</link><accessPermission>free</accessPermission></item>'
        .'<item><title>Trois</title><link>https://p.example/3</link></item></channel></rss>';

    expect(array_map(fn ($i) => $i->paywalled, (new FeedParser)->parse($xml)->items))->toBe([Paywalled::Yes, Paywalled::No, null]);
});

describe('Articles réservés chez Substack (ADR 052)', function (): void {
    $feed = static fn (string $content, string $generator = 'Substack', string $extra = ''): string => '<rss version="2.0" xmlns:content="http://purl.org/rss/1.0/modules/content/"><channel>'
        .'<title>S</title><link>https://s.example/</link><generator>'.$generator.'</generator>'
        .'<item><title>Un</title><link>https://s.example/p/un</link><description>Le chapeau.</description>'.$extra
        .($content === '' ? '' : '<content:encoded><![CDATA['.$content.']]></content:encoded>').'</item></channel></rss>';
    $readMore = static fn (string $url): string => "<p>Le début du texte…</p>\n      <p>\n          <a href=\"{$url}\">\n              Read more\n          </a>\n      </p>\n   ";

    it('lit le statut dans la fin du texte', function (string $content, ?Paywalled $expected) use ($feed): void {
        expect((new FeedParser)->parse($feed($content))->items[0]->paywalled)->toBe($expected);
    })->with([
        'texte coupé, lien vers l’article' => [$readMore('https://s.example/p/un'), Paywalled::Yes],
        'même lien avec un paramètre de suivi' => [$readMore('https://s.example/p/un?utm_source=rss&amp;utm_medium=x'), Paywalled::Yes],
        'texte entier' => ['<p>Tout le texte.</p>', Paywalled::No],
        '« Read more » au milieu d’un texte entier' => ['<p><a href="https://s.example/p/un">Read more</a></p><p>La suite du texte.</p>', Paywalled::No],
        'lien final vers un autre article : on ne sait pas' => [$readMore('https://s.example/p/deux'), null],
        'texte coupé dans un bloc' => ['<div>'.$readMore('https://s.example/p/un').'</div>', Paywalled::Yes],
        'paragraphe vide après le lien' => [$readMore('https://s.example/p/un').'<p></p><!-- fin -->', Paywalled::Yes],
        'libellé dans une autre balise' => ['<p>Début…</p><a href="https://s.example/p/un"><span>Read more</span></a>', Paywalled::Yes],
        'autre libellé vers l’article : on ne sait pas' => ['<p>Début…</p><a href="https://s.example/p/un">Lire la suite</a>', null],
        'texte entier, bouton Partager à la fin' => ['<p>Tout le texte.</p><a href="https://s.example/p/un?utm_source=substack&amp;action=share"><span>Share</span></a>', Paywalled::No],
        'texte entier, lien ordinaire à la fin' => ['<p>Tout le texte, voir <a href="https://a.example/">la source</a></p>', Paywalled::No],
        'texte sans mots (une image seule)' => ['<img src="https://s.example/a.jpg">', null],
        'aucun texte' => ['', null],
    ]);

    it('ne dit pas « libre » quand le texte est mal encodé', function (): void {
        expect((new SubstackAccess)->read("<p>Tout le texte \xB1\x31.</p>", 'https://s.example/p/un'))->toBeNull();
    });

    it('ne conclut rien pour un autre logiciel', function (string $content) use ($feed): void {
        expect((new FeedParser)->parse($feed($content, 'WordPress'))->items[0]->paywalled)->toBeNull();
    })->with(['texte coupé' => [$readMore('https://s.example/p/un')], 'texte entier' => ['<p>Tout le texte.</p>']]);

    it('laisse passer d’abord ce que l’élément déclare', function () use ($feed, $readMore): void {
        $xml = $feed($readMore('https://s.example/p/un'), extra: '<accessPermission>free</accessPermission>');

        expect((new FeedParser)->parse($xml)->items[0]->paywalled)->toBe(Paywalled::No);
    });
});

describe('Lien vide', function (): void {
    $feed = static function (string $items): string {
        return <<<XML
            <?xml version="1.0" encoding="utf-8"?>
            <rss version="2.0"><channel><title>Podcast</title><link>https://podcast.example/</link>
            {$items}
            </channel></rss>
            XML;
    };

    it('ne prend pas l’adresse du site pour le lien d’un élément au <link/> vide', function () use ($feed): void {
        $parsed = (new FeedParser)->parse($feed(<<<'XML'
            <item><title>Épisode 1</title><link/><guid isPermaLink="false">ep-1</guid></item>
            <item><title>Épisode 2</title><link>https://podcast.example/episode-2</link></item>
            XML));

        expect($parsed->items)->toHaveCount(1)
            ->and($parsed->items[0]->title)->toBe('Épisode 2')
            ->and($parsed->itemsWithoutLink)->toBe(1);
    });

    it('se rabat sur un guid qui est une adresse du site', function () use ($feed): void {
        $parsed = (new FeedParser)->parse($feed(<<<'XML'
            <item><title>Épisode 1</title><link></link><guid>https://podcast.example/episode-1</guid></item>
            XML));

        expect($parsed->items[0]->link)->toBe('https://podcast.example/episode-1')
            ->and($parsed->itemsWithoutLink)->toBe(0);
    });
});

it('reconnaît une page anti-robots servie à la place du flux', function (string $page): void {
    expect(fn () => (new FeedParser)->parse($page))->toThrow(InvalidFeedException::class, 'Page anti-robots');
})->with([
    'Anubis' => ['<!doctype html><html><head><title>Making sure you&#39;re not a bot!</title></head><body><script src="/.within.website/x/cmd/anubis/static/js/main.mjs"></script></body></html>'],
    'Cloudflare' => ['<!DOCTYPE html><html><head><title>Just a moment...</title></head><body><div id="challenge-platform"></div></body></html>'],
]);

it('déduit la page d’un épisode Buzzsprout sans <link> de l’adresse de son fichier son', function (): void {
    $xml = '<rss version="2.0" xmlns:itunes="http://www.itunes.com/dtds/podcast-1.0.dtd"><channel><title>P</title><link>https://www.buzzsprout.com/1865505</link>'
        .'<item><title>Un</title><link>https://www.buzzsprout.com/1865505</link><guid isPermaLink="false">Buzzsprout-20275847</guid>'
        .'<enclosure url="https://www.buzzsprout.com/1865505/episodes/20275847-de-vaisselle-3.mp3" length="1" type="audio/mpeg"/>'
        .'<itunes:image href="https://storage.buzzsprout.com/6p31zhj7.jpg"/></item>'
        .'<item><title>Deux</title><guid isPermaLink="false">x</guid><enclosure url="https://cdn.example/deux.mp3" length="1" type="audio/mpeg"/></item>'
        .'</channel></rss>';

    $parsed = (new FeedParser)->parse($xml);

    expect($parsed->items)->toHaveCount(1)
        ->and($parsed->items[0]->link)->toBe('https://www.buzzsprout.com/1865505/episodes/20275847-de-vaisselle-3')
        ->and($parsed->items[0]->imageUrl)->toBe('https://storage.buzzsprout.com/6p31zhj7.jpg')
        ->and($parsed->itemsWithoutLink)->toBe(1);
});

it('ignore les comptes techniques donnés comme auteurs', function (): void {
    $xml = '<rss version="2.0" xmlns:dc="http://purl.org/dc/elements/1.1/"><channel><title>L</title><link>https://l.example/</link>'
        .'<item><title>Un</title><link>https://l.example/1</link><dc:creator>dev</dc:creator></item>'
        .'<item><title>Deux</title><link>https://l.example/2</link><dc:creator>Webmaster</dc:creator><dc:creator>Camille Martin</dc:creator></item>'
        .'</channel></rss>';

    expect(array_map(fn ($i) => $i->author, (new FeedParser)->parse($xml)->items))->toBe([null, 'Camille Martin']);
});

describe('entités XML (T46)', function (): void {
    it('retire les entités externes, paramètres et imbriquées, garde les simples', function (): void {
        $doctype = '<!DOCTYPE rss [<!ENTITY nbsp "&#160;"><!ENTITY ext SYSTEM "file:///etc/passwd"><!ENTITY % p SYSTEM "http://10.0.0.1/x"><!ENTITY a "x"><!ENTITY b "&a;&a;&a;">]>';

        $clean = FeedParser::withoutDangerousEntities($doctype);

        expect($clean)->toContain('<!ENTITY nbsp "&#160;">')->toContain('<!ENTITY a "x">')
            ->not->toContain('SYSTEM')->not->toContain('<!ENTITY %')->not->toContain('<!ENTITY b');
    });

    it('ne lit pas un fichier local et ne déplie pas une bombe d’entités', function (): void {
        $laughs = '<!ENTITY lol "lol">';
        foreach (range(1, 9) as $i) {
            $laughs .= '<!ENTITY lol'.$i.' "'.str_repeat('&lol'.($i > 1 ? $i - 1 : '').';', 10).'">';
        }
        $xml = '<?xml version="1.0"?><!DOCTYPE rss [<!ENTITY nbsp "&#160;"><!ENTITY ext SYSTEM "file:///etc/hostname">'.$laughs.']>'
            .'<rss version="2.0"><channel><title>Test</title><link>https://exemple.org/</link>'
            .'<item><title>Un&nbsp;titre &ext; &lol9;</title><link>https://exemple.org/a</link><guid>a</guid></item></channel></rss>';

        try {
            $title = (new FeedParser)->parse($xml)->items[0]->title ?? '';
        } catch (InvalidFeedException) {
            $title = '';
        }

        expect(strlen($title))->toBeLessThan(200)
            ->and($title)->not->toContain(trim((string) @file_get_contents('/etc/hostname')) ?: 'jamais-vide');
    });
});
