<?php

namespace App\Http\Requests\Admin;

use App\Models\Site;
use App\Support\Theme\ContrastGuard;
use App\Support\Theme\CoverPhoto;
use App\Support\Theme\CustomPalette;
use App\Support\Theme\ThemeCatalog;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** One choice from the "Diseño" panel. Only names from the closed lists, or a readable #RRGGBB. */
class EditorThemeRequest extends EditorRequest
{
    public const KEYS = ['palette', 'manual', 'custom', 'font', 'gradient', 'hero_light'];

    private const HEX = 'regex:/^#[0-9A-Fa-f]{6}$/';

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'palette' => ['sometimes', 'required', 'string', Rule::in([
                ThemeCatalog::PALETTE_ORIGINAL, ThemeCatalog::PALETTE_MANUAL, ThemeCatalog::PALETTE_AUTO, ThemeCatalog::PALETTE_CUSTOM, ...array_keys(ThemeCatalog::PALETTES),
            ])],
            'manual' => ['required_if:palette,'.ThemeCatalog::PALETTE_MANUAL, 'prohibited_unless:palette,'.ThemeCatalog::PALETTE_MANUAL, 'string', self::HEX],
            'custom' => ['sometimes', 'array:name,primary,accent,accent_2'],
            'custom.name' => ['required_with:custom', 'string', 'max:'.CustomPalette::MAX_NAME],
            'custom.primary' => ['required_with:custom', 'string', self::HEX],
            'custom.accent' => ['required_with:custom', 'string', self::HEX],
            'custom.accent_2' => ['required_with:custom', 'string', self::HEX],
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
            'custom.name.required_with' => 'Ponele un nombre a tu paleta.',
            'custom.name.max' => 'El nombre de la paleta puede tener hasta '.CustomPalette::MAX_NAME.' letras.',
            'custom.*.regex' => 'Elegí los colores con el selector.',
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

            $primary = $this->input('custom.primary');

            if (is_string($primary) && preg_match('/^#[0-9A-Fa-f]{6}$/', $primary) === 1 && ! ContrastGuard::primaryReadable($primary)) {
                $validator->errors()->add('custom.primary', 'El color principal hace que el texto sea difícil de leer. Probá uno más oscuro.');
            }

            if ($this->input('palette') === ThemeCatalog::PALETTE_CUSTOM && ! $this->has('custom') && $site instanceof Site
                && CustomPalette::clean(($site->draft_theme ?? $site->theme ?? [])['custom'] ?? null) === null) {
                $validator->errors()->add('palette', 'Todavía no creaste tu paleta. Tocá «Crear tu paleta».');
            }
        }];
    }

    /** @return array<string, mixed> */
    public function changes(): array
    {
        return $this->safe()->only(self::KEYS);
    }
}
