<?php

namespace App\Actions\Sites;

use App\Models\Section;
use App\Models\Site;
use App\Models\SiteRevision;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Published versions of the page (settings, theme, sections). "Restaurar" loads a version as
 * the draft; it never publishes by itself. Must run with the site as CurrentSite.
 */
final class SiteHistory
{
    /** Copies what customers see now into a new revision and keeps only the last ones. */
    public static function record(Site $site, ?User $by, ?string $note, ?CarbonInterface $at = null): SiteRevision
    {
        $revision = new SiteRevision([
            'site_id' => $site->id,
            'user_id' => $by?->id,
            'snapshot' => self::snapshot($site),
            'note' => $note === null ? null : mb_substr($note, 0, 255),
        ]);
        $revision->created_at = $at === null ? CarbonImmutable::now() : CarbonImmutable::instance($at);
        $revision->save();

        $keep = SiteRevision::query()->orderByDesc('id')->limit(SiteRevision::KEEP)->pluck('id');
        SiteRevision::query()->whereNotIn('id', $keep)->delete();

        return $revision;
    }

    /**
     * Replaces the page draft with the revision. Only what differs from the published page
     * becomes a draft, so restoring the live version leaves nothing to publish. The catalog
     * drafts stay as they are.
     */
    public static function restore(Site $site, SiteRevision $revision): void
    {
        $snapshot = $revision->snapshot;
        $sections = collect($snapshot['sections'])->keyBy('id');

        DB::transaction(function () use ($site, $snapshot, $sections): void {
            $site->forceFill([
                'draft_settings' => self::differs($snapshot['settings'], $site->settings) ? $snapshot['settings'] : null,
                'draft_theme' => self::differs($snapshot['theme'], $site->theme) ? $snapshot['theme'] : null,
            ])->save();

            Section::query()->lockForUpdate()->get()->each(function (Section $section) use ($sections): void {
                $saved = $sections->get($section->id);

                // A section the revision does not know (or that changed type) keeps its published state.
                if (! is_array($saved) || $saved['type'] !== $section->type->value) {
                    $saved = ['content' => $section->content, 'position' => $section->position, 'is_visible' => $section->is_visible];
                }

                $section->forceFill([
                    'draft_content' => self::differs($saved['content'], $section->content) ? $saved['content'] : null,
                    'draft_position' => $saved['position'] !== $section->position ? $saved['position'] : null,
                    'draft_is_visible' => $saved['is_visible'] !== $section->is_visible ? $saved['is_visible'] : null,
                ])->save();
            });
        });
    }

    /** @return array{settings: array<string, mixed>|null, theme: array<string, mixed>|null, sections: list<array{id: int, type: string, position: int, is_visible: bool, content: array<string, mixed>}>} */
    private static function snapshot(Site $site): array
    {
        return [
            'settings' => $site->settings,
            'theme' => $site->theme,
            'sections' => array_values(Section::query()->orderBy('position')->orderBy('id')->get()
                ->map(fn (Section $section): array => [
                    'id' => $section->id,
                    'type' => $section->type->value,
                    'position' => $section->position,
                    'is_visible' => $section->is_visible,
                    'content' => $section->content,
                ])->all()),
        ];
    }

    /** Loose array compare: the same keys and values in any order are the same. */
    private static function differs(mixed $saved, mixed $published): bool
    {
        return $saved != $published;
    }
}
