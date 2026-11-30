<?php

namespace App\Http\Controllers;

use App\Models\Media;
use App\Support\Catalog;
use App\Support\CurrentSite;
use App\Support\Media\ShareImage;
use App\Support\Seo\SharePhoto;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Link preview and icon images. The URL never carries a photo id: each one is resolved from
 * what the shop has published.
 */
class SiteImageController extends Controller
{
    public function share(CurrentSite $currentSite): StreamedResponse
    {
        return $this->preview(SharePhoto::cover($currentSite->require()));
    }

    public function product(CurrentSite $currentSite, string $sitePath, string $productSlug): StreamedResponse
    {
        $product = Catalog::findProduct($productSlug) ?? abort(404);

        return $this->preview(SharePhoto::find($currentSite->require(), $product->media_id));
    }

    public function icon(CurrentSite $currentSite): StreamedResponse
    {
        $logo = SharePhoto::logo($currentSite->require()) ?? abort(404);

        return $this->send($logo, ShareImage::icon($logo), 'image/png');
    }

    private function preview(?Media $photo): StreamedResponse
    {
        $photo ??= abort(404);

        return $this->send($photo, ShareImage::preview($photo), 'image/jpeg');
    }

    private function send(Media $photo, string $path, string $type): StreamedResponse
    {
        return Storage::disk($photo->disk)->response($path, basename($path), [
            'Content-Type' => $type,
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }
}
