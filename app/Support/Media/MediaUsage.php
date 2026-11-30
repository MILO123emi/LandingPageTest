<?php

namespace App\Support\Media;

use App\Models\Category;
use App\Models\Product;
use App\Models\Scopes\SiteScope;
use App\Models\Section;
use App\Models\Site;
use App\Models\SiteRevision;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Which photos of a site are still referenced anywhere: live content, drafts and the saved
 * versions of the history (a restore must find its photos). Those cannot be deleted.
 */
final class MediaUsage
{
    /** @return list<int> */
    public static function usedIds(Site $site): array
    {
        $ids = [];
        $collect = function (mixed $value) use (&$ids): void {
            self::walk($value, $ids);
        };

        foreach (self::rows(Section::query(), $site, ['content', 'draft_content']) as $row) {
            $collect($row);
        }

        foreach (self::rows(Product::query(), $site, ['media_id', 'draft']) as $row) {
            $collect($row);
        }

        foreach (self::rows(Category::query(), $site, ['media_id', 'draft']) as $row) {
            $collect($row);
        }

        foreach (self::rows(SiteRevision::query(), $site, ['snapshot']) as $row) {
            $collect($row);
        }

        $collect([$site->settings, $site->draft_settings, $site->theme, $site->draft_theme]);

        $ids = array_values(array_unique($ids));
        sort($ids);

        return $ids;
    }

    public static function isUsed(Site $site, int $mediaId): bool
    {
        return in_array($mediaId, self::usedIds($site), true);
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  list<string>  $columns
     * @return iterable<array<string, mixed>>
     */
    private static function rows(Builder $query, Site $site, array $columns): iterable
    {
        return $query->withoutGlobalScope(SiteScope::class)
            ->where('site_id', $site->id)
            ->toBase()
            ->select($columns)
            ->cursor()
            ->map(function (object $row) use ($columns): array {
                $values = [];

                foreach ($columns as $column) {
                    $value = $row->{$column} ?? null;
                    $values[$column] = is_string($value) && $column !== 'media_id' ? json_decode($value, true) : $value;
                }

                return $values;
            });
    }

    /**
     * Adds every integer found under a key ending in `media_id` (media_id, logo_media_id,
     * background_media_id, and the same keys inside lists and snapshots).
     *
     * @param  list<int>  $ids
     */
    private static function walk(mixed $value, array &$ids, ?string $key = null): void
    {
        if (is_array($value)) {
            foreach ($value as $childKey => $child) {
                self::walk($child, $ids, is_string($childKey) ? $childKey : $key);
            }

            return;
        }

        if ($key !== null && str_ends_with($key, 'media_id') && is_numeric($value) && (int) $value > 0) {
            $ids[] = (int) $value;
        }
    }
}
