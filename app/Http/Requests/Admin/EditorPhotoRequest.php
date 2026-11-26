<?php

namespace App\Http\Requests\Admin;

use App\Models\Site;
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
        ];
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
