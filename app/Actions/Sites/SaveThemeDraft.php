<?php

namespace App\Actions\Sites;

use App\Models\Site;
use App\Support\Theme\CoverPhoto;
use App\Support\Theme\CustomPalette;
use App\Support\Theme\ThemeCatalog;
use App\Support\Theme\ThemeTokens;
use Illuminate\Support\Facades\DB;

/**
 * Writes one "Diseño" choice into the draft theme. Going back to what is published clears the
 * draft, so "Diseño" leaves the list of changes waiting to be published.
 */
final class SaveThemeDraft
{
    /** @param array<string, mixed> $changes validated by EditorThemeRequest */
    public static function handle(Site $site, array $changes): Site
    {
        // The owner's palette is stored as it will be painted: accents already readable.
        if (array_key_exists('custom', $changes)) {
            $custom = CustomPalette::clean($changes['custom']);
            $changes['custom'] = $custom === null ? null : CustomPalette::fit($custom);
        }

        return DB::transaction(function () use ($site, $changes): Site {
            /** @var Site $locked */
            $locked = Site::query()->lockForUpdate()->findOrFail($site->id);
            $published = $locked->theme ?? [];
            $theme = [...($locked->draft_theme ?? $published), ...$changes];

            if (($theme['palette'] ?? null) !== ThemeCatalog::PALETTE_MANUAL) {
                unset($theme['manual']);
            }

            if (($theme['palette'] ?? null) === ThemeCatalog::PALETTE_AUTO) {
                $theme['auto'] = CoverPhoto::colors($locked) ?? $theme['auto'] ?? null;
            } else {
                unset($theme['auto']);
            }

            $locked->forceFill(['draft_theme' => self::same($theme, $published) ? null : $theme])->save();

            return $locked;
        });
    }

    /**
     * After the cover photo changes: with "De tus fotos" chosen, the colours follow the new
     * photo in the draft. Returns the site when the colours changed, null otherwise.
     */
    public static function followCover(Site $site): ?Site
    {
        $theme = $site->draft_theme ?? $site->theme ?? [];

        if (($theme['palette'] ?? null) !== ThemeCatalog::PALETTE_AUTO) {
            return null;
        }

        $before = ThemeTokens::fromTheme($theme);
        $site = self::handle($site, ['palette' => ThemeCatalog::PALETTE_AUTO]);

        return ThemeTokens::fromTheme($site->draft_theme ?? $site->theme ?? []) === $before ? null : $site;
    }

    /**
     * Unset keys mean the default, so they match the default written out.
     *
     * @param  array<string, mixed>  $a
     * @param  array<string, mixed>  $b
     */
    private static function same(array $a, array $b): bool
    {
        $defaults = ['palette' => ThemeCatalog::PALETTE_ORIGINAL, 'font' => 'original', 'gradient' => 'original', 'hero_light' => ThemeCatalog::DEFAULT_HERO_LIGHT];
        $a = [...$defaults, ...$a];
        $b = [...$defaults, ...$b];
        ksort($a);
        ksort($b);

        return $a == $b;
    }
}
