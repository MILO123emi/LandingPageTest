<?php

namespace App\Support\Editor;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The catalog as the owner sees it before publishing: every row with its draft applied,
 * hidden ones included, pending removals left out. Built in memory (one site has at most a
 * few hundred products), so filters work on the draft values without JSON queries.
 * Must run with the site as CurrentSite. The models are copies: they cannot be saved.
 */
final class DraftCatalog
{
    /** @return Collection<int, Category> */
    public static function categories(): Collection
    {
        return Category::query()
            ->where('draft_deleted', false)
            ->get()
            ->map(fn (Category $category): Category => $category->withDraft())
            ->sortBy([['position', 'asc'], ['id', 'asc']])
            ->values();
    }

    /**
     * Products in catalog order, each with its draft category set as `category`.
     *
     * @param  Collection<int, Category>|null  $categories  Reuse a list already loaded.
     * @return Collection<int, Product>
     */
    public static function products(?Collection $categories = null): Collection
    {
        $categories = ($categories ?? self::categories())->keyBy('id');

        return Product::query()
            ->where('draft_deleted', false)
            ->get()
            ->map(fn (Product $product): Product => $product->withDraft())
            // A product whose category is about to be removed has nowhere to show.
            ->filter(fn (Product $product): bool => $categories->has($product->category_id))
            ->each(fn (Product $product) => $product->setRelation('category', $categories->get($product->category_id)))
            ->sortBy([['position', 'asc'], fn (Product $a, Product $b): int => strcasecmp($a->name, $b->name), ['id', 'asc']])
            ->values();
    }

    /**
     * @param  Collection<int, Product>  $products
     * @return Collection<int, Product>
     */
    public static function filter(Collection $products, ?int $categoryId, string $term): Collection
    {
        $needle = Str::lower(Str::ascii($term));

        return $products
            ->when($categoryId !== null, fn (Collection $items) => $items->where('category_id', $categoryId))
            ->when($needle !== '', fn (Collection $items) => $items->filter(
                fn (Product $product): bool => str_contains(Str::lower(Str::ascii($product->name)), $needle),
            ))
            ->values();
    }

    /**
     * @param  Collection<int, Product>  $products
     * @return LengthAwarePaginator<int, Product>
     */
    public static function paginate(Collection $products, int $perPage, int $page, string $path): LengthAwarePaginator
    {
        $page = max(1, $page);

        return (new LengthAwarePaginator($products->forPage($page, $perPage)->values(), $products->count(), $perPage, $page, ['path' => $path]))
            ->withQueryString();
    }

    /**
     * One more than the highest position in the group, counting drafts.
     *
     * @param  Collection<int, Category>|Collection<int, Product>  $group
     */
    public static function nextPosition(Collection $group): int
    {
        return (int) $group->max('position') + 1;
    }

    /**
     * Moves one row up or down inside its group (draft order) and stages the new positions.
     * Positions become 1..n only where they differ, so later moves touch two rows.
     *
     * @template TModel of Category|Product
     *
     * @param  Collection<int, TModel>  $group  Draft copies in their current order.
     */
    public static function move(Collection $group, int $id, string $direction): void
    {
        /** @var list<int> $ids */
        $ids = $group->pluck('id')->all();
        $index = array_search($id, $ids, true);

        if ($index === false) {
            return;
        }

        $target = $direction === 'up' ? $index - 1 : $index + 1;

        if (! isset($ids[$target])) {
            return;
        }

        [$ids[$index], $ids[$target]] = [$ids[$target], $ids[$index]];
        $byId = $group->keyBy('id');

        foreach ($ids as $i => $rowId) {
            $copy = $byId->get($rowId);

            if ($copy !== null && $copy->position !== $i + 1) {
                $copy->newQuery()->whereKey($rowId)->firstOrFail()->stage(['position' => $i + 1]);
            }
        }
    }
}
