<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use App\Models\Site;
use App\Support\Catalog;
use App\Support\CurrentSite;
use App\Support\Editor\DraftCatalog;
use App\Support\Editor\EditMode;
use App\Support\Editor\EditorConfig;
use App\Support\SitePage;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Public catalog. Categories and products are looked up by slug here, after ResolveSite,
 * instead of with route model binding: binding runs before the site is known.
 * With `?edit=1` and the manage permission, it shows the draft catalog and loads the editor.
 */
class CatalogController extends Controller
{
    public function index(Request $request, CurrentSite $currentSite, EditMode $editMode): Response
    {
        return $this->render($request, $currentSite->require(), $editMode, null);
    }

    public function category(Request $request, CurrentSite $currentSite, EditMode $editMode, string $sitePath, string $categorySlug): Response
    {
        return $this->render($request, $currentSite->require(), $editMode, $categorySlug);
    }

    private function render(Request $request, Site $site, EditMode $editMode, ?string $categorySlug): Response
    {
        // `?edit=1` without the manage permission is ignored: the visitor sees the published catalog.
        $editing = $request->boolean('edit') && ($request->user()?->can('manage', $site) ?? false);
        $term = Catalog::term($request->query('q'));

        if (! $editing) {
            $category = $categorySlug !== null ? (Catalog::findCategory($categorySlug) ?? abort(404)) : null;
            $products = Catalog::page($category, $term);

            return response()->view('site.catalog', [
                'page' => SitePage::shell($site, collect($products->items())->map(fn (Product $product) => $product->media_id)),
                'category' => $category,
                'categories' => Catalog::categories(),
                'products' => $products,
                'term' => $term,
                'editing' => false,
            ]);
        }

        $editMode->enable($site);
        $categories = DraftCatalog::categories();
        $all = DraftCatalog::products($categories);
        $category = $categorySlug !== null ? ($categories->firstWhere('slug', $categorySlug) ?? abort(404)) : null;

        // Every draft category shows as a chip, empty and hidden ones too, so the owner can fill them.
        $counts = $all->countBy('category_id');
        $categories->each(fn (Category $item) => $item->setAttribute('products_count', $counts->get($item->id, 0)));

        $products = DraftCatalog::paginate(
            DraftCatalog::filter($all, $category?->id, $term),
            Catalog::PER_PAGE,
            $request->integer('page', 1),
            $request->url(),
        );

        return response()
            ->view('site.catalog', [
                'page' => SitePage::shell($site, $products->getCollection()->pluck('media_id'), draft: true),
                'category' => $category,
                'categories' => $categories,
                'products' => $products,
                'term' => $term,
                'editing' => true,
                'editor' => EditorConfig::for($site, $category !== null
                    ? route('site.catalog.category', [$site->path, $category->slug])
                    : route('site.catalog', $site->path)),
            ])
            ->header('Cache-Control', 'no-store, private');
    }
}
