<?php

namespace App\Support;

use App\Enums\SectionType;
use App\Models\Media;
use App\Models\Scopes\SiteScope;
use App\Models\Section;
use App\Models\Site;

/**
 * Photos for the sign-in screens: the published hero background of each live shop.
 * Only live sites and published content are read, so a shop that is not public yet
 * never shows up here.
 */
final class AuthArt
{
    public const MAX = 4;

    /** @return list<array{src: string, position: string}> */
    public static function photos(): array
    {
        $siteIds = Site::query()->live()->get()
            ->sortBy(fn (Site $site): int => (int) ($site->settings['home_position'] ?? 99))
            ->modelKeys();

        $heroes = Section::query()->withoutGlobalScope(SiteScope::class)
            ->whereIn('site_id', $siteIds)
            ->where('type', SectionType::Hero)
            ->where('is_visible', true)
            ->get()
            ->sortBy(fn (Section $hero): int => (int) array_search($hero->site_id, $siteIds, true))
            ->filter(fn (Section $hero): bool => is_numeric($hero->content['background_media_id'] ?? null))
            ->values();

        $media = Media::query()->withoutGlobalScope(SiteScope::class)
            ->whereIn('site_id', $siteIds)
            ->whereIn('id', $heroes->map(fn (Section $hero): int => (int) $hero->content['background_media_id']))
            ->get()
            ->keyBy('id');

        // A hero may only show a photo from its own site.
        return array_values($heroes
            ->map(fn (Section $hero): ?Media => $media->get((int) $hero->content['background_media_id']))
            ->filter(fn (?Media $item, int $i): bool => $item !== null && $item->site_id === $heroes[$i]->site_id)
            ->take(self::MAX)
            ->map(fn (Media $item): array => ['src' => $item->url(), 'position' => $item->objectPosition()])
            ->all());
    }
}
