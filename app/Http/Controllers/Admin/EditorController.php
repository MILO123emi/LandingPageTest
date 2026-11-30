<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Sites\DiscardSiteDraft;
use App\Actions\Sites\EditSectionDraft;
use App\Actions\Sites\PublishSite;
use App\Actions\Sites\SaveSectionField;
use App\Actions\Sites\SaveThemeDraft;
use App\Actions\Sites\SiteHistory;
use App\Enums\SectionType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\EditorPhotoColorsRequest;
use App\Http\Requests\Admin\EditorPhotoRequest;
use App\Http\Requests\Admin\EditorThemeRequest;
use App\Http\Requests\Admin\SectionFieldRequest;
use App\Http\Requests\Admin\SectionItemRequest;
use App\Http\Requests\Admin\SectionOrderRequest;
use App\Http\Requests\Admin\SectionVisibilityRequest;
use App\Models\Media;
use App\Models\Site;
use App\Models\SiteRevision;
use App\Support\Editor\DraftSummary;
use App\Support\Media\MediaUsage;
use App\Support\MediaStore;
use App\Support\Theme\DesignOptions;
use App\Support\Theme\ThemeTokens;
use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

/** JSON endpoints of the in-place editor (`/{tienda}?edit=1`). Everything goes to the draft. */
class EditorController extends Controller
{
    public function state(Site $site): JsonResponse
    {
        return response()->json(['state' => DraftSummary::for($site)]);
    }

    public function update(SectionFieldRequest $request, Site $site): JsonResponse
    {
        $saved = SaveSectionField::handle($request->section(), $request->field(), $request->storedValue(), $request->previous());

        if (! $saved) {
            return response()->json(['message' => 'Esto se cambió en otra pestaña. Recargá para ver lo último.'], 409);
        }

        $answer = ['value' => $request->value()];

        // A new cover photo brings its colours along when "De tus fotos" is chosen.
        if ($request->section()->type === SectionType::Hero && $request->field() === 'background_media_id') {
            $answer['design'] = self::cover($site);
        }

        return response()->json($answer + ['state' => DraftSummary::for($site)]);
    }

    /** Stores the colours the browser measured on a photo; the cover's colours may follow. */
    public function colors(EditorPhotoColorsRequest $request, Site $site): JsonResponse
    {
        $media = $request->media();
        $media->forceFill(['palette' => $request->palette()])->save();

        return response()->json(['design' => self::cover($site), 'state' => DraftSummary::for($site)]);
    }

    /**
     * What the "Diseño" panel needs after the cover photo or its colours change.
     *
     * @return array<string, mixed>
     */
    private static function cover(Site $site): array
    {
        $changed = SaveThemeDraft::followCover($site);
        $site = $changed ?? $site;
        $theme = $site->draft_theme ?? $site->theme ?? [];

        return [
            'cover' => DesignOptions::cover($site),
            'auto_swatch' => DesignOptions::autoSwatch($site),
            'tokens' => $changed === null ? null : ThemeTokens::fromTheme($theme),
            'choice' => DesignOptions::choice($theme),
        ];
    }

    /** Saves one "Diseño" choice and returns the CSS tokens so the page can repaint at once. */
    public function theme(EditorThemeRequest $request, Site $site): JsonResponse
    {
        $site = SaveThemeDraft::handle($site, $request->changes());
        $theme = $site->draft_theme ?? $site->theme ?? [];

        return response()->json([
            'tokens' => ThemeTokens::fromTheme($theme),
            'choice' => DesignOptions::choice($theme),
            'state' => DraftSummary::for($site),
        ]);
    }

    public function addItem(SectionItemRequest $request, Site $site): JsonResponse
    {
        $extra = $request->filled('media_id') ? ['media_id' => $request->integer('media_id')] : [];

        if (! EditSectionDraft::addItem($request->section(), $request->list(), $extra)) {
            return response()->json(['message' => 'Ya llegaste al máximo de esta lista.'], 422);
        }

        return response()->json(['state' => DraftSummary::for($site)]);
    }

    public function removeItem(SectionItemRequest $request, Site $site): JsonResponse
    {
        if (! EditSectionDraft::removeItem($request->section(), $request->list(), $request->integer('index'), $request->integer('count'))) {
            return response()->json(['message' => 'Esta lista se cambió en otra pestaña o ya tiene el mínimo. Recargá para ver lo último.'], 409);
        }

        return response()->json(['state' => DraftSummary::for($site)]);
    }

    public function visibility(SectionVisibilityRequest $request, Site $site): JsonResponse
    {
        EditSectionDraft::setVisible($request->section(), $request->boolean('visible'));

        return response()->json(['state' => DraftSummary::for($site)]);
    }

    public function reorder(SectionOrderRequest $request, Site $site): JsonResponse
    {
        if (! EditSectionDraft::reorder($request->ids())) {
            return response()->json(['message' => 'Las secciones cambiaron en otra pestaña. Recargá para ver lo último.'], 409);
        }

        return response()->json(['state' => DraftSummary::for($site)]);
    }

    /** The site's photo library, newest first. */
    public function media(Site $site): JsonResponse
    {
        $media = Media::query()->latest('id')->limit(60)->get();
        $used = MediaUsage::usedIds($site);

        return response()->json(['media' => $media->map(fn (Media $item): array => self::photo($item, in_array($item->id, $used, true)))->all()]);
    }

    /** Deletes a photo of the library, only when nothing (live, draft or history) uses it. */
    public function destroyMedia(Site $site, int $media): JsonResponse
    {
        // Looked up after site.manage, so the BelongsToSite scope keeps it inside this site.
        $photo = Media::query()->findOrFail($media);

        if (MediaUsage::isUsed($site, $photo->id)) {
            return response()->json(['message' => 'Esta foto se usa en la página o en una versión guardada. Cambiala allí antes de borrarla.'], 422);
        }

        MediaStore::delete($photo);

        return response()->json(['deleted' => $photo->id]);
    }

    public function upload(EditorPhotoRequest $request, Site $site): JsonResponse
    {
        try {
            $media = MediaStore::store($site, $request->file('photo'), $request->string('alt')->trim()->toString(), $request->focal());
            $palette = $request->palette();

            if ($palette !== null) {
                $media->forceFill(['palette' => $palette])->save();
            }
        } catch (RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage(), 'errors' => ['photo' => [$exception->getMessage()]]], 422);
        }

        return response()->json(['media' => self::photo($media)], 201);
    }

    /** @return array{id: int, url: string, thumb: string, position: string, alt: string, used: bool} */
    private static function photo(Media $media, bool $used = false): array
    {
        return ['id' => $media->id, 'url' => $media->url(), 'thumb' => $media->thumbUrl(), 'position' => $media->objectPosition(), 'alt' => $media->alt, 'used' => $used];
    }

    public function publish(Request $request, Site $site): JsonResponse
    {
        PublishSite::handle($site, $request->user());

        return response()->json(['state' => DraftSummary::for($site->refresh())]);
    }

    /** The published versions, newest first. The first one is what customers see now. */
    public function history(Site $site): JsonResponse
    {
        $revisions = SiteRevision::query()->with('user:id,name')->orderByDesc('id')->get();

        return response()->json(['revisions' => $revisions->values()->map(fn (SiteRevision $revision, int $index): array => [
            'id' => $revision->id,
            'when' => self::when($revision->created_at),
            'by' => $revision->user?->name,
            'note' => $revision->note ?? 'Versión anterior',
            'live' => $index === 0,
        ])->all()]);
    }

    public function restore(Site $site, int $revision): JsonResponse
    {
        SiteHistory::restore($site, SiteRevision::query()->findOrFail($revision));

        return response()->json(['state' => DraftSummary::for($site->refresh())]);
    }

    /** "Hoy, 3:05 p. m.", "Ayer, 9:40 a. m." or "12 de noviembre, 4:00 p. m." in Honduras time. */
    private static function when(?CarbonInterface $at): string
    {
        if ($at === null) {
            return '';
        }

        $timezone = (string) config('vitrina.display_timezone');
        $local = $at->copy()->setTimezone($timezone)->locale('es');
        $today = now($timezone)->startOfDay();
        $time = $local->format('g:i').($local->format('A') === 'AM' ? ' a. m.' : ' p. m.');

        $day = match (true) {
            $local->greaterThanOrEqualTo($today) => 'Hoy',
            $local->greaterThanOrEqualTo($today->copy()->subDay()) => 'Ayer',
            $local->year === $today->year => $local->isoFormat('D [de] MMMM'),
            default => $local->isoFormat('D [de] MMMM [de] YYYY'),
        };

        return "{$day}, {$time}";
    }

    public function discard(Site $site): JsonResponse
    {
        DiscardSiteDraft::handle($site);

        return response()->json(['state' => DraftSummary::for($site->refresh())]);
    }
}
