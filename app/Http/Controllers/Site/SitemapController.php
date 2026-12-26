<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Domain\Media\MediaDirectory;
use App\Enums\FollowStatus;
use App\Http\Controllers\Controller;
use Illuminate\Http\Response;

/**
 * Plan du site et robots.txt (T44), construits depuis l'adresse de l'instance : seules les pages
 * publiques indexables y figurent, jamais une adresse personnelle (préférences, désinscription).
 */
final class SitemapController extends Controller
{
    public function sitemap(MediaDirectory $directory): Response
    {
        $base = rtrim((string) config('app.url'), '/');
        $urls = [$base.'/', $base.'/medias', $base.'/la-regle', $base.'/la-regle/mots', $base.'/confidentialite'];
        foreach ($directory->all() as $media) {
            if ($media->follow_status !== FollowStatus::Included) {
                continue; // écarté : pas de fiche (ADR 041) ; pas encore repris : fiche non indexée (ADR 051)
            }
            $urls[] = $base.'/medias/'.rawurlencode((string) $media->slug);
        }

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
        foreach ($urls as $url) {
            $xml .= '  <url><loc>'.htmlspecialchars($url, ENT_XML1 | ENT_QUOTES, 'UTF-8').'</loc></url>'."\n";
        }
        $xml .= '</urlset>'."\n";

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8', 'Cache-Control' => 'public, max-age=3600']);
    }

    public function robots(): Response
    {
        $base = rtrim((string) config('app.url'), '/');
        $body = "User-agent: *\nDisallow: /admin\nDisallow: /mcp\n\nSitemap: {$base}/sitemap.xml\n";

        return response($body, 200, ['Content-Type' => 'text/plain; charset=UTF-8', 'Cache-Control' => 'public, max-age=3600']);
    }
}
