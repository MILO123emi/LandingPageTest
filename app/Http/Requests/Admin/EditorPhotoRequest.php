<?php

namespace App\Http\Requests\Admin;

use App\Models\Site;
use App\Support\Theme\PhotoPalette;
use Illuminate\Foundation\Http\FormRequest;

/** A photo uploaded from the in-place editor into the site's library. */
class EditorPhotoRequest extends FormRequest
{
    public function authorize(): bool
    {
        $site = $this->route('site');

        return $site instanceof Site && ($this->user()?->can('manage', $site) ?? false);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'photo' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:8192', 'dimensions:max_width=8000,max_height=8000'],
            'alt' => ['nullable', 'string', 'max:200'],
            // The six colours the browser measured (photo-colors.ts), as JSON. Optional: a photo without them still works.
            'palette' => ['nullable', 'string', 'max:2000', 'json'],
            // The part of the photo that must stay visible in every frame (0 to 1 from the top left).
            'focal_x' => ['nullable', 'numeric', 'between:0,1', 'required_with:focal_y'],
            'focal_y' => ['nullable', 'numeric', 'between:0,1', 'required_with:focal_x'],
        ];
    }

    /** @return array{0: float, 1: float}|null */
    public function focal(): ?array
    {
        $x = $this->validated('focal_x');
        $y = $this->validated('focal_y');

        return is_numeric($x) && is_numeric($y) ? [(float) $x, (float) $y] : null;
    }

    /** @return array<string, array{hex: string, population: int}>|null */
    public function palette(): ?array
    {
        $palette = $this->validated('palette');

        return is_string($palette) ? PhotoPalette::clean(json_decode($palette, true)) : null;
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'photo.required' => 'Elegí una foto.',
            'photo.uploaded' => 'La foto pesa más de 8 MB. Probá con otra o tomala de nuevo.',
            'photo.max' => 'La foto pesa más de 8 MB. Probá con otra o tomala de nuevo.',
            'photo.mimes' => 'Usá una foto JPG, PNG o WebP.',
            'photo.dimensions' => 'La foto es demasiado grande. Probá con otra.',
            'alt.max' => 'Usá 200 letras como máximo.',
        ];
    }
}
