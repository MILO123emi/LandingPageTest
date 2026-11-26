<?php

namespace App\Http\Controllers;

use App\Support\CurrentSite;
use App\Support\Editor\DraftSummary;
use App\Support\Editor\EditMode;
use App\Support\SitePage;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class SiteController extends Controller
{
    public function __invoke(Request $request, CurrentSite $currentSite, EditMode $editMode): Response
    {
        $site = $currentSite->require();

        // `?edit=1` without the manage permission is ignored: the visitor sees the published page.
        $editing = $request->boolean('edit') && ($request->user()?->can('manage', $site) ?? false);

        if (! $editing) {
            return response()->view('site.show', ['page' => SitePage::load($site), 'editing' => false]);
        }

        $editMode->enable($site);

        return response()
            ->view('site.show', [
                'page' => SitePage::load($site, draft: true),
                'editing' => true,
                'editor' => [
                    'site' => $site->name,
                    'publicUrl' => route('site.show', $site->path),
                    'storageKey' => 'vx-pending:'.$site->slug,
                    'csrf' => csrf_token(),
                    'urls' => [
                        'field' => route('admin.editor.sections.update', [$site, '__ID__']),
                        'state' => route('admin.editor.state', $site),
                        'publish' => route('admin.editor.publish', $site),
                        'media' => route('admin.editor.media', $site),
                        'order' => route('admin.editor.sections.order', $site),
                        'visibility' => route('admin.editor.sections.visibility', [$site, '__ID__']),
                        'items' => route('admin.editor.sections.items.store', [$site, '__ID__']),
                        'discard' => route('admin.editor.discard', $site),
                    ],
                    'state' => DraftSummary::for($site),
                ],
            ])
            ->header('Cache-Control', 'no-store, private');
    }
}
