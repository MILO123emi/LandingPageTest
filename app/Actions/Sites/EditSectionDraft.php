<?php

namespace App\Actions\Sites;

use App\Enums\SectionType;
use App\Models\Section;
use App\Support\Editor\SectionLists;
use Illuminate\Support\Facades\DB;

/**
 * Section-level draft changes from the in-place editor: list items, visibility and order.
 * Every method runs with the site as CurrentSite, so lookups stay inside it.
 */
final class EditSectionDraft
{
    /**
     * Appends a new item to a list. Returns false when the list is already full.
     *
     * @param  array<string, mixed>  $extra  Fields the caller already validated (a gallery photo).
     */
    public static function addItem(Section $section, string $list, array $extra = []): bool
    {
        return self::withDraft($section, function (array &$draft) use ($section, $list, $extra): bool {
            $spec = SectionLists::spec($section->type, $list);
            $items = self::items($draft, $list);

            if ($spec === null || count($items) >= $spec['max']) {
                return false;
            }

            $item = [...$spec['item'], ...$extra];

            if ($list === 'steps') {
                $item['icon'] = SectionLists::STEP_ICONS[count($items)] ?? 'star';
            }

            $items[] = $item;
            $draft[$list] = $items;

            return true;
        });
    }

    /**
     * Removes the item at `$index`. `$count` is how many items the editor saw: if another
     * tab changed the list since, nothing is removed.
     */
    public static function removeItem(Section $section, string $list, int $index, int $count): bool
    {
        return self::withDraft($section, function (array &$draft) use ($section, $list, $index, $count): bool {
            $spec = SectionLists::spec($section->type, $list);
            $items = self::items($draft, $list);

            if ($spec === null || count($items) !== $count || ! isset($items[$index]) || count($items) <= $spec['min']) {
                return false;
            }

            array_splice($items, $index, 1);
            $draft[$list] = $items;

            return true;
        });
    }

    public static function setVisible(Section $section, bool $visible): void
    {
        $section->draft_is_visible = $visible === $section->is_visible ? null : $visible;
        $section->save();
    }

    /**
     * New order of the movable sections. The cover stays first and the footer last.
     *
     * @param  list<int>  $ids
     */
    public static function reorder(array $ids): bool
    {
        return DB::transaction(function () use ($ids): bool {
            $sections = Section::query()->lockForUpdate()->get();
            $movable = $sections->reject(fn (Section $section): bool => $section->type->isFixed());

            $given = $ids;
            $known = $movable->pluck('id')->all();
            sort($given);
            sort($known);

            if ($given !== $known) {
                return false;
            }

            $hero = $sections->filter(fn (Section $section): bool => $section->type === SectionType::Hero);
            $footer = $sections->filter(fn (Section $section): bool => $section->type === SectionType::Footer);
            $order = [...$hero->pluck('id')->all(), ...$ids, ...$footer->pluck('id')->all()];

            foreach ($order as $position => $id) {
                /** @var Section $section */
                $section = $sections->firstWhere('id', $id);
                $section->draft_position = $position + 1 === $section->position ? null : $position + 1;
                $section->save();
            }

            return true;
        });
    }

    /**
     * @param  callable(array<string, mixed>&): bool  $change
     */
    private static function withDraft(Section $section, callable $change): bool
    {
        return DB::transaction(function () use ($section, $change): bool {
            $section = Section::query()->lockForUpdate()->findOrFail($section->id);
            $draft = $section->draft_content ?? $section->content;

            if (! $change($draft)) {
                return false;
            }

            $section->draft_content = $draft == $section->content ? null : $draft;
            $section->save();

            return true;
        });
    }

    /**
     * @param  array<string, mixed>  $draft
     * @return list<mixed>
     */
    private static function items(array $draft, string $list): array
    {
        $items = $draft[$list] ?? [];

        return is_array($items) ? array_values($items) : [];
    }
}
