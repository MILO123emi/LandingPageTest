<?php

namespace App\Actions\Sites;

use App\Models\Category;
use App\Models\Product;
use App\Models\Section;
use App\Models\Site;
use App\Models\SiteRevision;
use App\Models\User;
use App\Support\Editor\DraftSummary;
use Illuminate\Support\Facades\DB;

/**
 * Copies every draft (settings, theme, sections, catalog) over the published values and keeps
 * the new page as a revision. Must run with the site as CurrentSite.
 */
final class PublishSite
{
    public static function hasChanges(Site $site): bool
    {
        return $site->draft_settings !== null
            || $site->draft_theme !== null
            || Section::query()->drafted()->exists()
            || Product::query()->drafted()->exists()
            || Category::query()->drafted()->exists();
    }

    public static function handle(Site $site, ?User $by = null): void
    {
        DB::transaction(function () use ($site, $by): void {
            $pageChanges = DraftSummary::pageChanges($site);
            $recordRevision = $pageChanges !== [];

            // The first version kept is what customers saw before this feature: "Restaurar" can go back to it.
            // Seeded and imported sites may have no published_at: their live page still counts.
            if ($recordRevision && ! SiteRevision::query()->exists()) {
                SiteHistory::record($site, null, null, $site->published_at ?? $site->created_at);
            }

            $site->forceFill([
                'settings' => $site->draft_settings ?? $site->settings,
                'theme' => $site->draft_theme ?? $site->theme,
                'draft_settings' => null,
                'draft_theme' => null,
                'published_at' => now(),
            ])->save();

            Section::query()->lockForUpdate()->get()->each(function (Section $section): void {
                $section->forceFill([
                    'content' => $section->draft_content ?? $section->content,
                    'position' => $section->draft_position ?? $section->position,
                    'is_visible' => $section->draft_is_visible ?? $section->is_visible,
                    'draft_content' => null,
                    'draft_position' => null,
                    'draft_is_visible' => null,
                ])->save();
            });

            // Products first: they may leave a category that is removed right after.
            Product::query()->drafted()->lockForUpdate()->get()->each(fn (Product $product) => $product->publishDraft());
            Category::query()->drafted()->lockForUpdate()->get()->each(fn (Category $category) => $category->publishDraft());

            // Catalog-only publishes leave the page as it was: no new version to go back to.
            if ($recordRevision) {
                SiteHistory::record($site, $by, implode(', ', $pageChanges));
            }
        });
    }
}
