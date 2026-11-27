<?php

namespace App\Support\Theme;

use App\Enums\SectionType;
use App\Models\Media;
use App\Models\Scopes\SiteScope;
use App\Models\Section;
use App\Models\Site;

/** The photo on the draft's cover, the source of the "De tus fotos" colours. */
final class CoverPhoto
{
    public static function for(Site $site): ?Media
    {
        $hero = Section::query()->withoutGlobalScope(SiteScope::class)
            ->where('site_id', $site->id)
            ->where('type', SectionType::Hero)
            ->orderBy('position')
            ->first();

        $id = $hero === null ? null : data_get($hero->draft_content ?? $hero->content, 'background_media_id');

        if (! is_numeric($id)) {
            return null;
        }

        // Only a photo of the same shop counts.
        return Media::query()->withoutGlobalScope(SiteScope::class)
            ->where('site_id', $site->id)
            ->find((int) $id);
    }

    /** @return array{primary: string, accent_hue: float|null}|null */
    public static function colors(Site $site): ?array
    {
        return PhotoPalette::pick(self::for($site)?->palette);
    }
}
