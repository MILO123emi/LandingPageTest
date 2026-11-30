<?php

namespace App\Http\Requests\Admin;

use App\Models\Media;
use App\Support\Theme\PhotoPalette;

/** The six named colours the browser measured on a photo of the library. */
class EditorPhotoColorsRequest extends EditorRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rules = ['palette' => ['required', 'array:'.implode(',', PhotoPalette::SWATCHES)]];

        foreach (PhotoPalette::SWATCHES as $name) {
            $rules["palette.{$name}"] = ['sometimes', 'array:hex,population'];
            $rules["palette.{$name}.hex"] = ['required_with:palette.'.$name, 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'];
            $rules["palette.{$name}.population"] = ['required_with:palette.'.$name, 'integer', 'min:0', 'max:100000000'];
        }

        return $rules;
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['palette.*' => 'No se pudieron leer los colores de la foto.'];
    }

    /** Looked up after site.manage, so the BelongsToSite scope keeps it inside this site. */
    public function media(): Media
    {
        return Media::query()->findOrFail((int) $this->route('media'));
    }

    /** @return array<string, array{hex: string, population: int}> */
    public function palette(): array
    {
        return PhotoPalette::clean($this->validated('palette')) ?? [];
    }
}
