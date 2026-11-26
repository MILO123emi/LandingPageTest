<?php

namespace App\Support;

use App\Enums\SectionType;
use App\Models\Category;
use App\Models\Media;
use App\Models\Product;
use App\Models\Section;
use App\Models\Site;
use App\Support\Editor\DraftCatalog;
use App\Support\Theme\ThemeTokens;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;

/**
 * Everything a public landing needs, loaded in a fixed number of queries.
 * Must run after ResolveSite, so the BelongsToSite scope limits every query to $site.
 */
final class SitePage
{
    private const FEATURED = 8;

    /**
     * @param  Collection<int, Section>  $sections
     * @param  Collection<int, Media>  $media
     * @param  Collection<int, Product>  $featured
     * @param  Collection<int, Category>  $categories
     * @param  array<string, string>  $tokens
     */
    private function __construct(
        public readonly Site $site,
        public readonly Collection $sections,
        public readonly Collection $media,
        public readonly Collection $featured,
        public readonly Collection $categories,
        public readonly array $tokens,
        public readonly bool $editing = false,
    ) {}

    /** With `$draft`, the page shows the unpublished version (edit mode). */
    public static function load(Site $site, bool $draft = false): self
    {
        if ($draft) {
            $site = clone $site;
            $site->settings = $site->draft_settings ?? $site->settings;
        }

        $sections = $draft ? self::draftSections() : Section::query()->published()->get();
        $types = $sections->map(fn (Section $section): SectionType => $section->type);

        $featured = match (true) {
            ! $types->contains(SectionType::FeaturedProducts) => new Collection,
            // The owner sees featured products as they will be, hidden ones included (dimmed).
            $draft => DraftCatalog::products()->where('is_featured', true)->take(self::FEATURED)->values(),
            default => Product::query()->featured()->limit(self::FEATURED)->get(),
        };

        $categories = $types->contains(SectionType::Categories)
            ? Category::query()->visible()->get()
            : new Collection;

        $mediaIds = $sections->toBase()->flatMap(fn (Section $section): array => $section->mediaIds())
            ->merge($featured->pluck('media_id'))
            ->merge($categories->pluck('media_id'));

        return new self($site, $sections, self::loadMedia($site, $mediaIds), $featured, $categories, ThemeTokens::for($site, $draft), $draft);
    }

    /**
     * All sections with their drafts applied, in draft order; hidden ones stay so the owner
     * can show them again. The models only carry the draft in memory: they are never saved.
     *
     * @return Collection<int, Section>
     */
    private static function draftSections(): Collection
    {
        return Section::query()->get()
            ->each(fn (Section $section) => $section->forceFill([
                'content' => $section->draft_content ?? $section->content,
                'position' => $section->draft_position ?? $section->position,
                'is_visible' => $section->draft_is_visible ?? $section->is_visible,
            ]))
            ->sortBy([['position', 'asc'], ['id', 'asc']])
            ->values();
    }

    /**
     * The frame of an inner page (catalog, product): header, footer and theme, plus the
     * media the page itself asks for. Landing sections are kept only for the footer text.
     *
     * With `$draft` (catalog edit mode) the settings and theme come from the draft.
     *
     * @param  iterable<mixed>  $mediaIds
     */
    public static function shell(Site $site, iterable $mediaIds = [], bool $draft = false): self
    {
        if ($draft) {
            $site = clone $site;
            $site->settings = $site->draft_settings ?? $site->settings;
        }

        $sections = Section::query()->published()->where('type', SectionType::Footer)->get();

        return new self($site, $sections, self::loadMedia($site, collect($mediaIds)), new Collection, new Collection, ThemeTokens::for($site, $draft), $draft);
    }

    /**
     * @param  Collection<int, mixed>  $ids
     * @return Collection<int, Media>
     */
    private static function loadMedia(Site $site, Collection $ids): Collection
    {
        $ids = $ids->push($site->settings['logo_media_id'] ?? null)
            ->filter(fn (mixed $id): bool => is_numeric($id))
            ->map(fn (mixed $id): int => (int) $id)
            ->unique()
            ->values();

        return $ids->isEmpty() ? new Collection : Media::query()->whereIn('id', $ids)->get()->keyBy('id');
    }

    /**
     * Body sections that have something to show, in order. The footer is left out because
     * the layout always prints it last.
     *
     * @return Collection<int, Section>
     */
    public function body(): Collection
    {
        return $this->sections->filter(fn (Section $section): bool => match ($section->type) {
            SectionType::Footer => false,
            default => ($section->is_visible || $this->editing) && $this->hasContent($section),
        })->values();
    }

    private function hasContent(Section $section): bool
    {
        return match ($section->type) {
            // While editing, an empty list still shows so the owner can add the first product.
            SectionType::FeaturedProducts => $this->featured->isNotEmpty() || $this->editing,
            SectionType::Categories => $this->categories->isNotEmpty(),
            SectionType::Gallery => ((array) ($section->content['items'] ?? [])) !== [],
            default => true,
        };
    }

    public function catalogUrl(?Category $category = null): ?string
    {
        if ($category !== null && Route::has('site.catalog.category')) {
            return route('site.catalog.category', [$this->site->path, $category->slug]);
        }

        return Route::has('site.catalog') ? route('site.catalog', $this->site->path) : null;
    }

    public function productUrl(Product $product): ?string
    {
        return Route::has('site.product') ? route('site.product', [$this->site->path, $product->slug]) : null;
    }

    public function mediaFor(mixed $id): ?Media
    {
        return is_numeric($id) ? $this->media->get((int) $id) : null;
    }

    public function logo(): ?Media
    {
        return $this->mediaFor($this->site->settings['logo_media_id'] ?? null);
    }

    public function section(SectionType $type): ?Section
    {
        return $this->sections->first(fn (Section $section): bool => $section->type === $type);
    }

    public function has(SectionType $type): bool
    {
        $section = $this->section($type);

        return $section !== null && $section->is_visible;
    }

    public function description(): string
    {
        $description = $this->site->settings['description'] ?? null;

        if (is_string($description) && ! PendingText::isPending($description)) {
            return $description;
        }

        $subtitle = $this->section(SectionType::Hero)?->content['subtitle'] ?? '';

        return is_string($subtitle) && ! PendingText::isPending($subtitle) ? $subtitle : $this->site->name;
    }
}
