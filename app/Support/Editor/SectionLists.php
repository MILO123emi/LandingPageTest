<?php

namespace App\Support\Editor;

use App\Enums\SectionType;
use App\Models\Section;
use App\Support\HtmlAttributes;
use Illuminate\Support\HtmlString;

/**
 * Lists an owner can grow or shrink in place, with the limits of PLAN §5, and the fixed
 * layout variants a section offers. New items start with neutral text she then types over:
 * nothing here invents prices, hours or addresses.
 *
 * @phpstan-type ListSpec array{label: string, add: string, min: int, max: int, item: array<string, string>, media?: bool}
 */
final class SectionLists
{
    /** @var array<string, array<string, ListSpec>> */
    private const LISTS = [
        'how_it_works' => [
            'steps' => ['label' => 'paso', 'add' => 'Agregar paso', 'min' => 3, 'max' => 4, 'item' => ['title' => 'Nuevo paso', 'body' => '', 'icon' => 'star']],
        ],
        'about' => [
            'highlights' => ['label' => 'destacado', 'add' => 'Agregar destacado', 'min' => 0, 'max' => 3, 'item' => ['icon' => 'star', 'text' => 'Nuevo destacado']],
        ],
        'location' => [
            'hours' => ['label' => 'horario', 'add' => 'Agregar horario', 'min' => 1, 'max' => 7, 'item' => ['days' => 'Días', 'time' => 'Horario']],
        ],
        'gallery' => [
            'items' => ['label' => 'foto', 'add' => 'Agregar foto', 'min' => 3, 'max' => 9, 'item' => ['caption' => ''], 'media' => true],
        ],
    ];

    /**
     * The first option is the default, so a section saved before it had variants keeps its look.
     *
     * @var array<string, array{label: string, options: array<string, string>}>
     */
    private const VARIANTS = [
        'hero' => ['label' => 'Diseño', 'options' => ['full' => 'Completa', 'split' => 'Al lado', 'band' => 'Franja']],
        'how_it_works' => ['label' => 'Diseño', 'options' => ['numbers' => 'Números', 'icons' => 'Íconos']],
        'gallery' => ['label' => 'Diseño', 'options' => ['mosaic' => 'Mosaico', 'grid' => 'Cuadrícula', 'carousel' => 'Carrusel']],
    ];

    /** Icons the steps get when the owner switches to icons and has not picked any yet. */
    public const STEP_ICONS = ['basket', 'chat', 'truck', 'star'];

    /** @return ListSpec|null */
    public static function spec(SectionType $type, string $list): ?array
    {
        return self::LISTS[$type->value][$list] ?? null;
    }

    /** @return array<string, ListSpec> */
    public static function for(SectionType $type): array
    {
        return self::LISTS[$type->value] ?? [];
    }

    /** @return array{label: string, options: array<string, string>}|null */
    public static function variants(SectionType $type): ?array
    {
        return self::VARIANTS[$type->value] ?? null;
    }

    /** @param array<string, mixed> $content */
    public static function variant(SectionType $type, array $content): ?string
    {
        $variants = self::variants($type);

        if ($variants === null) {
            return null;
        }

        $value = $content['variant'] ?? null;

        return is_string($value) && isset($variants['options'][$value]) ? $value : array_key_first($variants['options']);
    }

    /**
     * `data-*` attributes for a list container in edit mode (empty otherwise), escaped.
     */
    public static function listAttributes(?Section $section, string $list): HtmlString
    {
        $spec = $section !== null && app(EditMode::class)->active() ? self::spec($section->type, $list) : null;

        if ($section === null || $spec === null) {
            return new HtmlString('');
        }

        return HtmlAttributes::render([
            'data-edit-list' => $section->id.':'.$list,
            'data-edit-min' => (string) $spec['min'],
            'data-edit-max' => (string) $spec['max'],
            'data-edit-add' => $spec['add'],
            'data-edit-noun' => $spec['label'],
            'data-edit-media-list' => ($spec['media'] ?? false) ? '1' : '0',
        ]);
    }
}
