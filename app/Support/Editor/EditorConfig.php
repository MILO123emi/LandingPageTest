<?php

namespace App\Support\Editor;

use App\Models\Category;
use App\Models\Site;
use App\Support\Theme\DesignOptions;

/**
 * What the in-place editor script needs, printed as JSON in #vx-config. Shared by the landing
 * and the catalog so both pages talk to the same endpoints. Must run with the site as CurrentSite.
 */
final class EditorConfig
{
    /** @return array<string, mixed> */
    public static function for(Site $site, string $publicUrl): array
    {
        return [
            'site' => $site->name,
            'publicUrl' => $publicUrl,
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
                'history' => route('admin.editor.history', $site),
                'restore' => route('admin.editor.history.restore', [$site, '__ID__']),
                'products' => route('admin.editor.products.store', $site),
                'product' => route('admin.editor.products.update', [$site, '__ID__']),
                'categories' => route('admin.editor.categories.store', $site),
                'category' => route('admin.editor.categories.update', [$site, '__ID__']),
                'categoryMove' => route('admin.editor.categories.move', [$site, '__ID__']),
                'theme' => route('admin.editor.theme', $site),
                'mediaColors' => route('admin.editor.media.colors', [$site, '__ID__']),
                'mediaDestroy' => route('admin.editor.media.destroy', [$site, '__ID__']),
            ],
            'design' => DesignOptions::for($site),
            'catalog' => [
                'categories' => array_values(DraftCatalog::categories()
                    ->map(fn (Category $category): array => ['id' => $category->id, 'name' => $category->name])
                    ->all()),
                'catalogUrl' => route('site.catalog', $site->path).'?edit=1',
                'defaultUnit' => $site->draft_settings['unit'] ?? $site->settings['unit'] ?? null,
            ],
            'state' => DraftSummary::for($site),
        ];
    }
}
