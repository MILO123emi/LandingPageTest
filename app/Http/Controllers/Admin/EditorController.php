<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Sites\DiscardSiteDraft;
use App\Actions\Sites\PublishSite;
use App\Actions\Sites\SaveSectionField;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SectionFieldRequest;
use App\Models\Site;
use App\Support\Editor\DraftSummary;
use Illuminate\Http\JsonResponse;

/** JSON endpoints of the in-place editor (`/{tienda}?edit=1`). Everything goes to the draft. */
class EditorController extends Controller
{
    public function state(Site $site): JsonResponse
    {
        return response()->json(['state' => DraftSummary::for($site)]);
    }

    public function update(SectionFieldRequest $request, Site $site): JsonResponse
    {
        $saved = SaveSectionField::handle($request->section(), $request->field(), $request->value(), $request->previous());

        if (! $saved) {
            return response()->json(['message' => 'Esto se cambió en otra pestaña. Recargá para ver lo último.'], 409);
        }

        return response()->json(['value' => $request->value(), 'state' => DraftSummary::for($site)]);
    }

    public function publish(Site $site): JsonResponse
    {
        PublishSite::handle($site);

        return response()->json(['state' => DraftSummary::for($site->refresh())]);
    }

    public function discard(Site $site): JsonResponse
    {
        DiscardSiteDraft::handle($site);

        return response()->json(['state' => DraftSummary::for($site->refresh())]);
    }
}
