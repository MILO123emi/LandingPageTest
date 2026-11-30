<?php

namespace App\Http\Requests\Admin;

use App\Models\Media;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A product saved from the in-place editor. Same fields as the panel form, but the photo comes
 * from the store's library (already uploaded by "Cambiar foto") instead of a file.
 */
class EditorProductRequest extends ProductRequest
{
    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        $rules = parent::rules();
        unset($rules['photo'], $rules['remove_photo']);

        return [
            ...$rules,
            'is_visible' => ['required', 'boolean'],
            'is_available' => ['required', 'boolean'],
            'is_featured' => ['required', 'boolean'],
            // Media carries the BelongsToSite scope: a photo from another store does not exist here.
            'media_id' => ['nullable', 'integer', function (string $attribute, mixed $value, Closure $fail): void {
                if ($value !== null && ! Media::query()->whereKey((int) $value)->exists()) {
                    $fail('Esa foto ya no está en la biblioteca.');
                }
            }],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'name.required' => 'Escribí el nombre del producto.',
            'category_id.required' => 'Elegí una categoría.',
            'category_id.exists' => 'Esa categoría ya no existe. Recargá la página.',
            'price.numeric' => 'Escribí el precio solo con números, por ejemplo 45.50.',
            'price.decimal' => 'El precio lleva como máximo 2 decimales.',
        ];
    }
}
