<?php

namespace App\Support\Editor;

use App\Models\Site;

/**
 * Request-scoped flag: the landing is being rendered for its owner with `?edit=1`.
 * Only SiteController turns it on, after checking the `manage` policy.
 */
final class EditMode
{
    private ?Site $site = null;

    public function enable(Site $site): void
    {
        $this->site = $site;
    }

    public function active(): bool
    {
        return $this->site !== null;
    }

    public function site(): ?Site
    {
        return $this->site;
    }
}
