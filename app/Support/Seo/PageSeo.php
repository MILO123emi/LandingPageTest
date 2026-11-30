<?php

namespace App\Support\Seo;

use App\Models\Category;
use App\Models\Product;
use App\Support\PendingText;
use App\Support\SitePage;
use Illuminate\Support\Str;

/** Everything the <head> of a public page says to search engines and link previews. */
final readonly class PageSeo
{
    private const DESCRIPTION_LIMIT = 160;

    /** @param  array<string, mixed>|null  $jsonLd */
    public function __construct(
        public string $title,
        public string $description,
        public string $canonical,
        public ?string $image = null,
        public ?string $icon = null,
        public ?array $jsonLd = null,
        public bool $index = true,
    ) {}

    public static function landing(SitePage $page): self
    {
        $site = $page->site;
        $title = $site->settings['seo_title'] ?? null;
        $image = self::coverUrl($page);

        return new self(
            title: is_string($title) && trim($title) !== '' && ! PendingText::isPending($title) ? $title : $site->name,
            description: self::describe(null, $page),
            canonical: route('site.show', $site->path),
            image: $image,
            icon: self::iconUrl($page),
            jsonLd: StructuredData::for($page, $image),
            index: ! $page->editing,
        );
    }

    public static function catalog(SitePage $page, ?Category $category, string $heading, string $term, int $number): self
    {
        $url = $category === null
            ? route('site.catalog', $page->site->path)
            : route('site.catalog.category', [$page->site->path, $category->slug]);

        return new self(
            title: $heading.' · '.$page->site->name,
            description: self::describe($category?->description, $page),
            canonical: $number > 1 ? $url.'?page='.$number : $url,
            image: self::coverUrl($page),
            icon: self::iconUrl($page),
            // Search results are endless variations of the same list.
            index: ! $page->editing && $term === '',
        );
    }

    public static function product(SitePage $page, Product $product): self
    {
        $path = $page->site->path;
        $photo = SharePhoto::find($page->site, $product->media_id);

        return new self(
            title: $product->name.' · '.$page->site->name,
            description: self::describe($product->description, $page),
            canonical: route('site.product', [$path, $product->slug]),
            image: $photo === null
                ? self::coverUrl($page)
                : route('site.share.product', [$path, $product->slug, 'v' => $photo->id]),
            icon: self::iconUrl($page),
        );
    }

    private static function describe(?string $own, SitePage $page): string
    {
        $text = $own !== null && trim($own) !== '' && ! PendingText::isPending($own) ? $own : $page->description();

        return Str::limit(Str::squish($text), self::DESCRIPTION_LIMIT - 1, '…');
    }

    /** `v` changes with the photo, so social networks fetch the new one. */
    private static function coverUrl(SitePage $page): ?string
    {
        $photo = SharePhoto::cover($page->site);

        return $photo === null ? null : route('site.share', [$page->site->path, 'v' => $photo->id]);
    }

    private static function iconUrl(SitePage $page): ?string
    {
        $logo = SharePhoto::logo($page->site);

        return $logo === null ? null : route('site.icon', [$page->site->path, 'v' => $logo->id]);
    }
}
