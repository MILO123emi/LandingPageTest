<?php

namespace App\Http\Controllers;

use App\Support\CurrentSite;
use App\Support\Editor\EditMode;
use App\Support\Editor\EditorConfig;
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
                'editor' => EditorConfig::for($site, route('site.show', $site->path)),
            ])
            ->header('Cache-Control', 'no-store, private');
    }
}
