<?php

namespace App\Support\Seo;

use App\Enums\SectionType;
use App\Models\Media;
use App\Models\Section;
use App\Models\Site;
use Illuminate\Support\Facades\Storage;

/**
 * The published photos that represent a shop outside its own pages (link previews, browser
 * icon). Drafts are never used. Must run after ResolveSite.
 */
final class SharePhoto
{
    /** The cover photo, or the logo when the shop has no cover. */
    public static function cover(Site $site): ?Media
    {
        $hero = Section::query()->published()->where('type', SectionType::Hero)->where('is_visible', true)->first();

        return self::find($site, $hero?->content['background_media_id'] ?? null) ?? self::logo($site);
    }

    public static function logo(Site $site): ?Media
    {
        return self::find($site, $site->settings['logo_media_id'] ?? null);
    }

    /** The photo with this id, only if it belongs to the shop and its file is there. */
    public static function find(Site $site, mixed $id): ?Media
    {
        if (! is_numeric($id)) {
            return null;
        }

        $media = Media::query()->where('site_id', $site->id)->find((int) $id);

        return $media !== null && Storage::disk($media->disk)->exists($media->path_original) ? $media : null;
    }
}
