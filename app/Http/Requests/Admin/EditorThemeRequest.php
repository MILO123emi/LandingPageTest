<?php

namespace App\Http\Requests\Admin;

use App\Models\Site;
use App\Support\Theme\ContrastGuard;
use App\Support\Theme\CoverPhoto;
use App\Support\Theme\ThemeCatalog;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** One choice from the "Diseño" panel. Only names from the closed lists, or a readable #RRGGBB. */
class EditorThemeRequest extends EditorRequest
{
    public const KEYS = ['palette', 'manual', 'font', 'gradient', 'hero_light'];

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'palette' => ['sometimes', 'required', 'string', Rule::in([
                ThemeCatalog::PALETTE_ORIGINAL, ThemeCatalog::PALETTE_MANUAL, ThemeCatalog::PALETTE_AUTO, ...array_keys(ThemeCatalog::PALETTES),
            ])],
            'manual' => ['required_if:palette,'.ThemeCatalog::PALETTE_MANUAL, 'prohibited_unless:palette,'.ThemeCatalog::PALETTE_MANUAL, 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'font' => ['sometimes', 'required', 'string', Rule::in(['original', ...ThemeCatalog::SELECTABLE_FONT_PAIRS])],
            'gradient' => ['sometimes', 'required', 'string', Rule::in(array_keys(ThemeCatalog::GRADIENTS))],
            'hero_light' => ['sometimes', 'required', 'string', Rule::in(array_keys(ThemeCatalog::HERO_LIGHTS))],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'manual.regex' => 'Elegí un color de la paleta.',
            'manual.required_if' => 'Elegí un color de la paleta.',
        ];
    }

    /** @return array<int, callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($this->only(self::KEYS) === []) {
                $validator->errors()->add('palette', 'No llegó ningún cambio de diseño.');
            }

            $site = $this->route('site');

            if ($this->input('palette') === ThemeCatalog::PALETTE_AUTO && (! $site instanceof Site || CoverPhoto::colors($site) === null)) {
                $validator->errors()->add('palette', 'Todavía no tenemos los colores de la foto de portada. Probá otra vez en un momento.');
            }

            $manual = $this->input('manual');

            if (is_string($manual) && preg_match('/^#[0-9A-Fa-f]{6}$/', $manual) === 1 && ! ContrastGuard::primaryReadable($manual)) {
                $validator->errors()->add('manual', 'Este color hace que el texto sea difícil de leer. Probá uno más oscuro.');
            }
        }];
    }

    /** @return array<string, string> */
    public function changes(): array
    {
        /** @var array<string, string> */
        return $this->safe()->only(self::KEYS);
    }
}
