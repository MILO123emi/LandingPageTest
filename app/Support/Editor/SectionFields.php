<?php

namespace App\Support\Editor;

use App\Enums\SectionType;
use App\Models\Section;

/**
 * The plain-text fields an owner can edit in place, per section type (PLAN §5).
 * List fields use `*` for the item index, for example `steps.*.title`.
 *
 * Photo fields (`kind` media) hold a media id of the same site; icon fields hold a key of
 * App\Support\Icons. Every other field is plain text.
 *
 * @phpstan-type FieldSpec array{label: string, max: int, multiline?: bool, required?: bool, kind?: 'text'|'media'|'icon'|'choice'}
 */
final class SectionFields
{
    /** @var array<string, array<string, FieldSpec>> */
    private const FIELDS = [
        'hero' => [
            'eyebrow' => ['label' => 'Texto pequeño', 'max' => 40],
            'background_media_id' => ['label' => 'Foto de portada', 'max' => 0, 'kind' => 'media', 'required' => true],
            'title' => ['label' => 'Título', 'max' => 60, 'required' => true],
            'subtitle' => ['label' => 'Subtítulo', 'max' => 160],
            'cta_label' => ['label' => 'Botón', 'max' => 30, 'required' => true],
            'variant' => ['label' => 'Diseño', 'max' => 0, 'kind' => 'choice', 'required' => true],
        ],
        'slogan' => [
            'text' => ['label' => 'Lema', 'max' => 80, 'required' => true],
            'note' => ['label' => 'Nota', 'max' => 120],
        ],
        'about' => [
            'title' => ['label' => 'Título', 'max' => 60, 'required' => true],
            'body' => ['label' => 'Texto', 'max' => 600, 'multiline' => true],
            'media_id' => ['label' => 'Foto', 'max' => 0, 'kind' => 'media', 'required' => true],
            'highlights.*.icon' => ['label' => 'Ícono del destacado', 'max' => 0, 'kind' => 'icon', 'required' => true],
            'highlights.*.text' => ['label' => 'Destacado', 'max' => 40, 'required' => true],
        ],
        'how_it_works' => [
            'title' => ['label' => 'Título', 'max' => 60, 'required' => true],
            'steps.*.title' => ['label' => 'Paso', 'max' => 40, 'required' => true],
            'steps.*.body' => ['label' => 'Detalle del paso', 'max' => 140],
            'steps.*.icon' => ['label' => 'Ícono del paso', 'max' => 0, 'kind' => 'icon', 'required' => true],
            'variant' => ['label' => 'Diseño', 'max' => 0, 'kind' => 'choice', 'required' => true],
        ],
        'featured_products' => [
            'title' => ['label' => 'Título', 'max' => 60, 'required' => true],
            'subtitle' => ['label' => 'Subtítulo', 'max' => 160],
        ],
        'categories' => [
            'title' => ['label' => 'Título', 'max' => 60, 'required' => true],
            'subtitle' => ['label' => 'Subtítulo', 'max' => 160],
        ],
        'gallery' => [
            'title' => ['label' => 'Título', 'max' => 60, 'required' => true],
            'items.*.caption' => ['label' => 'Pie de foto', 'max' => 80],
            'items.*.media_id' => ['label' => 'Foto de la galería', 'max' => 0, 'kind' => 'media', 'required' => true],
            'variant' => ['label' => 'Diseño', 'max' => 0, 'kind' => 'choice', 'required' => true],
        ],
        'location' => [
            'title' => ['label' => 'Título', 'max' => 60, 'required' => true],
            'address' => ['label' => 'Dirección', 'max' => 200],
            'hours.*.days' => ['label' => 'Días', 'max' => 40, 'required' => true],
            'hours.*.time' => ['label' => 'Horario', 'max' => 40, 'required' => true],
        ],
        'contact' => [
            'title' => ['label' => 'Título', 'max' => 60, 'required' => true],
            'body' => ['label' => 'Texto', 'max' => 300, 'multiline' => true],
        ],
        'footer' => [
            'tagline' => ['label' => 'Frase del pie de página', 'max' => 160],
        ],
    ];

    /**
     * The spec of a concrete field path (`steps.2.title`), or null when it is not editable.
     *
     * @return FieldSpec|null
     */
    public static function spec(SectionType $type, string $field): ?array
    {
        if (preg_match('/^[a-z_]+(?:\.\d{1,2}\.[a-z_]+)?$/', $field) !== 1) {
            return null;
        }

        $pattern = preg_replace('/\.\d+\./', '.*.', $field);

        return self::FIELDS[$type->value][$pattern] ?? null;
    }

    /**
     * True when a list field points to an item that already exists. Adding items is done
     * with its own action, never by saving a text at a new index.
     *
     * @param  array<string, mixed>  $content
     */
    public static function targetExists(array $content, string $field): bool
    {
        $parts = explode('.', $field);

        if (count($parts) === 1) {
            return true;
        }

        $list = $content[$parts[0]] ?? null;

        return is_array($list) && array_is_list($list) && is_array($list[(int) $parts[1]] ?? null);
    }

    /** @param FieldSpec $spec */
    public static function kind(array $spec): string
    {
        return $spec['kind'] ?? 'text';
    }

    /**
     * Attributes for an editable piece, or null when the page is not in edit mode or the
     * field is not of the expected kind.
     *
     * @return array{key: string, raw: string, label: string, max: int, multiline: bool, required: bool}|null
     */
    public static function markup(?Section $section, ?string $field, string $kind = 'text'): ?array
    {
        if ($section === null || $field === null || ! app(EditMode::class)->active()) {
            return null;
        }

        $spec = self::spec($section->type, $field);

        if ($spec === null || self::kind($spec) !== $kind) {
            return null;
        }

        $raw = data_get($section->content, $field);

        return [
            'key' => $section->id.':'.$field,
            'raw' => is_scalar($raw) ? (string) $raw : '',
            'label' => $spec['label'],
            'max' => $spec['max'],
            'multiline' => $spec['multiline'] ?? false,
            'required' => $spec['required'] ?? false,
        ];
    }
}
