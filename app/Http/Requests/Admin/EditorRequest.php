<?php

namespace App\Http\Requests\Admin;

use App\Models\Section;
use App\Models\Site;
use Illuminate\Foundation\Http\FormRequest;

/** Base of the in-place editor's section requests: the owner must manage the site. */
abstract class EditorRequest extends FormRequest
{
    private ?Section $section = null;

    public function authorize(): bool
    {
        $site = $this->route('site');

        return $site instanceof Site && ($this->user()?->can('manage', $site) ?? false);
    }

    /** Runs after site.manage, so the BelongsToSite scope keeps the lookup inside this site. */
    public function section(): Section
    {
        return $this->section ??= Section::query()->findOrFail((int) $this->route('section'));
    }
}
