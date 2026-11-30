<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CatalogMoveRequest;
use App\Http\Requests\Admin\CategoryRequest;
use App\Http\Requests\Admin\EditorProductRequest;
use App\Models\Category;
use App\Models\Product;
use App\Models\Site;
use App\Support\Editor\DraftCatalog;
use App\Support\Editor\DraftSummary;
use App\Support\Ordering;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/**
 * Products and categories changed in place (`?edit=1` on the landing and the catalog).
 * Every change goes to the draft, exactly like the panel: customers see it after Publicar.
 */
class EditorCatalogController extends Controller
{
    public function storeProduct(EditorProductRequest $request, Site $site): JsonResponse
    {
        $data = $request->validated();

        // New products stay hidden from customers until Publicar (published_at is null).
        $product = Product::query()->create([
            ...$data,
            'slug' => Ordering::uniqueSlug(Product::query(), $request->string('name')->value(), 130),
            'position' => self::nextProductPosition((int) $data['category_id']),
        ]);

        return response()->json(['id' => $product->id, 'state' => DraftSummary::for($site)], 201);
    }

    public function updateProduct(EditorProductRequest $request, Site $site, int $product): JsonResponse
    {
        $model = $this->product($product);
        $data = $request->validated();

        if ((int) $data['category_id'] !== $model->withDraft()->category_id) {
            $data['position'] = self::nextProductPosition((int) $data['category_id']);
        }

        $model->stage($data);

        return response()->json(['state' => DraftSummary::for($site)]);
    }

    public function moveProduct(CatalogMoveRequest $request, Site $site, int $product): JsonResponse
    {
        $categoryId = $this->product($product)->withDraft()->category_id;

        DraftCatalog::move(DraftCatalog::products()->where('category_id', $categoryId)->values(), $product, $request->direction());

        return response()->json(['state' => DraftSummary::for($site)]);
    }

    public function destroyProduct(Site $site, int $product): JsonResponse
    {
        $this->product($product)->stageDelete();

        return response()->json(['state' => DraftSummary::for($site)]);
    }

    public function storeCategory(CategoryRequest $request, Site $site): JsonResponse
    {
        // New categories stay hidden from customers until Publicar (published_at is null).
        $category = Category::query()->create([
            ...$request->validated(),
            'slug' => Ordering::uniqueSlug(Category::query(), $request->string('name')->value(), 90),
            'position' => DraftCatalog::nextPosition(DraftCatalog::categories()),
        ]);

        return response()->json([
            'id' => $category->id,
            'url' => route('site.catalog.category', [$site->path, $category->slug]).'?edit=1',
            'state' => DraftSummary::for($site),
        ], 201);
    }

    public function updateCategory(CategoryRequest $request, Site $site, int $category): JsonResponse
    {
        $this->category($category)->stage($request->validated());

        return response()->json(['state' => DraftSummary::for($site)]);
    }

    public function moveCategory(CatalogMoveRequest $request, Site $site, int $category): JsonResponse
    {
        $this->category($category);

        DraftCatalog::move(DraftCatalog::categories(), $category, $request->direction());

        return response()->json(['state' => DraftSummary::for($site)]);
    }

    public function destroyCategory(Site $site, int $category): JsonResponse
    {
        $model = $this->category($category);

        // Counts new products and products moved here in the draft, not only published ones.
        if (DraftCatalog::products()->contains('category_id', $model->id) || Product::query()->where('category_id', $model->id)->where('draft_deleted', false)->exists()) {
            return response()->json(['message' => 'Esta categoría todavía tiene productos. Pasalos a otra categoría o quitalos primero.'], 422);
        }

        $model->stageDelete();

        return response()->json([
            'url' => route('site.catalog', $site->path).'?edit=1',
            'state' => DraftSummary::for($site),
        ]);
    }

    private function product(int $id): Product
    {
        $product = Product::query()->where('draft_deleted', false)->findOrFail($id);
        Gate::authorize('manage', $product);

        return $product;
    }

    private function category(int $id): Category
    {
        $category = Category::query()->where('draft_deleted', false)->findOrFail($id);
        Gate::authorize('manage', $category);

        return $category;
    }

    private static function nextProductPosition(int $categoryId): int
    {
        return DraftCatalog::nextPosition(DraftCatalog::products()->where('category_id', $categoryId));
    }
}
