<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Sites\PublishSite;
use App\Data\AdminSiteData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CategoryRequest;
use App\Models\Category;
use App\Models\Product;
use App\Models\Site;
use App\Support\Editor\DraftCatalog;
use App\Support\Ordering;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Categories in the panel. Every change goes to the draft, like the in-place editor. */
class CategoryController extends Controller
{
    public function index(Site $site): Response
    {
        $categories = DraftCatalog::categories();
        $counts = DraftCatalog::products($categories)->countBy('category_id');

        return Inertia::render('admin/categories/Index', [
            'site' => AdminSiteData::fromSite($site),
            'categories' => $categories->map(fn (Category $category): array => [
                'id' => $category->id,
                'name' => $category->name,
                'description' => $category->description,
                'isVisible' => $category->is_visible,
                'productsCount' => (int) $counts->get($category->id, 0),
                'pending' => $category->isPublished() ? ($category->draft !== null ? 'changed' : null) : 'new',
                'publicUrl' => $category->isPublished() ? route('site.catalog.category', [$site->path, $category->slug]) : null,
            ]),
            'hasChanges' => PublishSite::hasChanges($site),
        ]);
    }

    public function store(CategoryRequest $request, Site $site): RedirectResponse
    {
        // New categories stay hidden from customers until Publicar (published_at is null).
        Category::query()->create([
            ...$request->validated(),
            'slug' => Ordering::uniqueSlug(Category::query(), $request->string('name')->value(), 90),
            'position' => DraftCatalog::nextPosition(DraftCatalog::categories()),
        ]);

        $this->toast('Categoría creada. Tus clientes la verán cuando publiques.');

        return back();
    }

    public function update(CategoryRequest $request, Site $site, int $category): RedirectResponse
    {
        $this->find($category)->stage($request->validated());

        $this->toast('Categoría guardada.');

        return back();
    }

    public function move(Request $request, Site $site, int $category): RedirectResponse
    {
        $request->validate(['direction' => ['required', Rule::in(['up', 'down'])]]);
        $this->find($category);

        DraftCatalog::move(DraftCatalog::categories(), $category, $request->string('direction')->value());

        return back();
    }

    public function destroy(Site $site, int $category): RedirectResponse
    {
        $model = $this->find($category);

        // Counts new products and products moved here in the draft, not only published ones.
        if (DraftCatalog::products()->contains('category_id', $model->id) || Product::query()->where('category_id', $model->id)->where('draft_deleted', false)->exists()) {
            return back()->withErrors(['category' => 'Esta categoría todavía tiene productos. Movelos a otra categoría o borralos primero.']);
        }

        $model->stageDelete();

        $this->toast($model->isPublished() ? 'Categoría quitada. Desaparece del sitio cuando publiques.' : 'Categoría borrada.');

        return back();
    }

    private function find(int $id): Category
    {
        $category = Category::query()->where('draft_deleted', false)->findOrFail($id);
        Gate::authorize('manage', $category);

        return $category;
    }
}
