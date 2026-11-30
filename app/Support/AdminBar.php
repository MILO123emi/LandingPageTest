<?php

namespace App\Support;

use App\Models\Media;
use App\Models\Scopes\SiteScope;
use App\Models\Site;
use App\Models\User;

/**
 * Data for the floating bar a signed-in owner sees on public pages (PLAN §6): only the
 * sites she manages, plus edit and panel links for the current one.
 */
final class AdminBar
{
    /**
     * @return array{
     *     sites: list<array{name: string, url: string, logo: ?string, current: bool}>,
     *     current: ?array{name: string, logo: ?string},
     *     editUrl: ?string,
     *     panelUrl: string,
     *     onPortal: bool
     * }
     */
    public static function for(User $user, ?Site $current, bool $onLanding): array
    {
        $sites = $user->sites()->orderBy('name')->get();
        $mine = $current !== null ? $sites->firstWhere('id', $current->id) : null;

        // Logos live in each site's own media, so the current-site scope is lifted here.
        // Only ids taken from this user's sites are read, and each must belong to its site.
        $logoIds = $sites->map(fn (Site $site): mixed => $site->settings['logo_media_id'] ?? null)
            ->filter(fn (mixed $id): bool => is_numeric($id))
            ->map(fn (mixed $id): int => (int) $id);
        $logos = $logoIds->isEmpty() ? collect() : Media::query()->withoutGlobalScope(SiteScope::class)
            ->whereIn('id', $logoIds)->get()->keyBy('id');

        $logoFor = function (Site $site) use ($logos): ?string {
            $media = $logos->get((int) ($site->settings['logo_media_id'] ?? 0));

            return $media instanceof Media && $media->site_id === $site->id ? $media->thumbUrl() : null;
        };

        return [
            'sites' => array_values($sites->map(fn (Site $site): array => [
                'name' => $site->name,
                'url' => route('site.show', $site->path),
                'logo' => $logoFor($site),
                'current' => $onLanding && $mine?->id === $site->id,
            ])->all()),
            'current' => $mine !== null ? ['name' => $mine->name, 'logo' => $logoFor($mine)] : null,
            // On the catalog, "Editar" edits that same page (category and search kept).
            'editUrl' => match (true) {
                $mine === null => null,
                request()->routeIs('site.catalog', 'site.catalog.category') => request()->fullUrlWithQuery(['edit' => 1]),
                default => route('site.show', $mine->path).'?edit=1',
            },
            'panelUrl' => $mine !== null ? route('admin.sites.show', $mine) : route('dashboard'),
            'onPortal' => $current === null && request()->routeIs('home'),
        ];
    }
}
