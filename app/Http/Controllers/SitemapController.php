<?php

namespace App\Http\Controllers;

use App\Models\Site;
use App\Support\Catalog;
use App\Support\CurrentSite;
use Illuminate\Http\Response;

/** sitemap.xml and robots.txt: one of each for the shared domain (PLAN §5). */
class SitemapController extends Controller
{
    public function sitemap(CurrentSite $currentSite): Response
    {
        $urls = [route('home')];

        // One shop at a time, so the usual site scope keeps limiting every catalog query.
        foreach (Site::query()->live()->orderBy('id')->get() as $site) {
            $currentSite->set($site);
            $urls[] = route('site.show', $site->path);
            $categories = Catalog::categories();

            if ($categories->isEmpty()) {
                continue;
            }

            $urls[] = route('site.catalog', $site->path);

            foreach ($categories as $category) {
                $urls[] = route('site.catalog.category', [$site->path, $category->slug]);
            }

            foreach (Catalog::products()->orderBy('id')->pluck('slug') as $slug) {
                $urls[] = route('site.product', [$site->path, $slug]);
            }
        }

        return response()
            ->view('sitemap', ['urls' => $urls])
            ->header('Content-Type', 'application/xml');
    }

    /** Crawlers may always read the pages: they have to see `noindex` while the site is not launched. */
    public function robots(): Response
    {
        $lines = ['User-agent: *', 'Disallow:'];

        if (config('vitrina.indexable')) {
            $lines[] = 'Sitemap: '.route('sitemap');
        }

        return response(implode("\n", $lines)."\n")->header('Content-Type', 'text/plain; charset=UTF-8');
    }
}
