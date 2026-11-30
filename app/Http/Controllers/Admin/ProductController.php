<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Sites\PublishSite;
use App\Data\AdminSiteData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ProductRequest;
use App\Models\Category;
use App\Models\Media;
use App\Models\Product;
use App\Models\Site;
use App\Support\Catalog;
use App\Support\Editor\DraftCatalog;
use App\Support\MediaStore;
use App\Support\Ordering;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Catalog list of the panel. Every change goes to the draft, like the in-place editor. */
class ProductController extends Controller
{
    private const PER_PAGE = 25;

    private const FLAGS = ['is_visible', 'is_available', 'is_featured'];

    public function index(Request $request, Site $site): Response
    {
        $term = Catalog::term($request->query('q'));
        $categoryId = $request->integer('categoria') ?: null;
        $categories = DraftCatalog::categories();

        $products = DraftCatalog::paginate(
            DraftCatalog::filter(DraftCatalog::products($categories), $categoryId, $term)
                ->sortBy([['category.position', 'asc'], ['category_id', 'asc'], ['position', 'asc'], fn (Product $a, Product $b): int => strcasecmp($a->name, $b->name), ['id', 'asc']])
                ->values(),
            self::PER_PAGE,
            $request->integer('page', 1),
            $request->url(),
        );

        $photos = Media::query()->whereIn('id', $products->getCollection()->pluck('media_id')->filter())->get()->keyBy('id');

        return Inertia::render('admin/products/Index', [
            'site' => AdminSiteData::fromSite($site),
            'products' => $products->through(fn (Product $product): array => [
                'id' => $product->id,
                'name' => $product->name,
                'category' => $product->category->name,
                'price' => $product->price,
                'unit' => $product->unit,
                'photo' => $photos->get($product->media_id ?? 0)?->thumbUrl(),
                'isVisible' => $product->is_visible,
                'isAvailable' => $product->is_available,
                'isFeatured' => $product->is_featured,
                'pending' => $product->isPublished() ? ($product->draft !== null ? 'changed' : null) : 'new',
                'editUrl' => route('admin.products.edit', [$site, $product->id]),
            ]),
            'categories' => self::categoryOptions($categories),
            'filters' => ['q' => $term, 'categoria' => $categoryId],
            'canReorder' => $categoryId !== null && $term === '',
            'hasChanges' => PublishSite::hasChanges($site),
        ]);
    }

    public function create(Site $site): Response
    {
        return Inertia::render('admin/products/Form', [
            'site' => AdminSiteData::fromSite($site),
            'product' => null,
            'categories' => self::categoryOptions(DraftCatalog::categories()),
            'defaultUnit' => $site->draft_settings['unit'] ?? $site->settings['unit'] ?? null,
        ]);
    }

    public function store(ProductRequest $request, Site $site): RedirectResponse
    {
        $data = $request->safe()->except(['photo', 'remove_photo']);

        // New products stay hidden from customers until Publicar (published_at is null).
        $product = new Product([
            ...$data,
            'slug' => Ordering::uniqueSlug(Product::query(), $request->string('name')->value(), 130),
            'position' => self::nextPosition((int) $data['category_id']),
        ]);

        if ($request->hasFile('photo')) {
            $product->media_id = MediaStore::store($site, $request->file('photo'), $product->name)->id;
        }

        $product->save();
        $this->toast('Producto creado. Tus clientes lo verán cuando publiques.');

        return to_route('admin.products.index', $site);
    }

    public function edit(Site $site, int $product): Response
    {
        $model = $this->find($product)->withDraft();
        $photo = $model->media_id !== null ? Media::query()->find($model->media_id) : null;

        return Inertia::render('admin/products/Form', [
            'site' => AdminSiteData::fromSite($site),
            'product' => [
                'id' => $model->id,
                'name' => $model->name,
                'categoryId' => $model->category_id,
                'description' => $model->description,
                'price' => $model->price,
                'unit' => $model->unit,
                'photo' => $photo?->thumbUrl(),
                'isVisible' => $model->is_visible,
                'isAvailable' => $model->is_available,
                'isFeatured' => $model->is_featured,
                'publicUrl' => $model->isPublished() ? route('site.product', [$site->path, $model->slug]) : null,
            ],
            'categories' => self::categoryOptions(DraftCatalog::categories()),
            'defaultUnit' => null,
        ]);
    }

    public function update(ProductRequest $request, Site $site, int $product): RedirectResponse
    {
        $model = $this->find($product);
        $current = $model->withDraft();
        $data = $request->safe()->except(['photo', 'remove_photo']);

        if ((int) $data['category_id'] !== $current->category_id) {
            $data['position'] = self::nextPosition((int) $data['category_id']);
        }

        if ($request->hasFile('photo')) {
            $data['media_id'] = MediaStore::store($site, $request->file('photo'), $current->name)->id;
        } elseif ($request->boolean('remove_photo')) {
            $data['media_id'] = null;
        }

        $model->stage($data);
        $this->toast($model->isPublished() ? 'Producto guardado. Tus clientes lo verán cuando publiques.' : 'Producto guardado.');

        return to_route('admin.products.index', $site);
    }

    public function toggle(Request $request, Site $site, int $product): RedirectResponse
    {
        $validated = $request->validate([
            'field' => ['required', Rule::in(self::FLAGS)],
            'value' => ['required', 'boolean'],
        ]);

        $this->find($product)->stage([$validated['field'] => $request->boolean('value')]);

        return back();
    }

    public function move(Request $request, Site $site, int $product): RedirectResponse
    {
        $request->validate(['direction' => ['required', Rule::in(['up', 'down'])]]);
        $categoryId = $this->find($product)->withDraft()->category_id;

        DraftCatalog::move(DraftCatalog::products()->where('category_id', $categoryId)->values(), $product, $request->string('direction')->value());

        return back();
    }

    public function destroy(Site $site, int $product): RedirectResponse
    {
        $model = $this->find($product);
        $model->stageDelete();
        $this->toast($model->isPublished() ? 'Producto quitado. Desaparece del sitio cuando publiques.' : 'Producto borrado.');

        return to_route('admin.products.index', $site);
    }

    private function find(int $id): Product
    {
        $product = Product::query()->where('draft_deleted', false)->findOrFail($id);
        Gate::authorize('manage', $product);

        return $product;
    }

    private static function nextPosition(int $categoryId): int
    {
        return DraftCatalog::nextPosition(DraftCatalog::products()->where('category_id', $categoryId));
    }

    /**
     * @param  Collection<int, Category>  $categories
     * @return list<array{id: int, name: string}>
     */
    private static function categoryOptions(Collection $categories): array
    {
        return array_values($categories
            ->map(fn (Category $category): array => ['id' => $category->id, 'name' => $category->name])
            ->all());
    }
}
