<?php

namespace App\Actions\Sites;

use App\Models\Section;
use App\Models\Site;
use Illuminate\Support\Facades\DB;

/**
 * Drops every unpublished change (sections, settings, theme): the site goes back to what
 * customers see. Must run with the site as CurrentSite.
 */
final class DiscardSiteDraft
{
    public static function handle(Site $site): void
    {
        DB::transaction(function () use ($site): void {
            $site->forceFill(['draft_settings' => null, 'draft_theme' => null])->save();

            Section::query()->drafted()->update([
                'draft_content' => null,
                'draft_position' => null,
                'draft_is_visible' => null,
            ]);
        });
    }
}
