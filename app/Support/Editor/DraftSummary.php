<?php

namespace App\Support\Editor;

use App\Models\Category;
use App\Models\Product;
use App\Models\Section;
use App\Models\Site;

/**
 * What is waiting to be published, in words the owner knows ("Portada", "Horarios"...).
 * Must run with the site as CurrentSite, so the section query stays inside it.
 */
final class DraftSummary
{
    /** @return array{count: int, changes: list<string>} */
    public static function for(Site $site): array
    {
        $changes = self::pageChanges($site);
        $products = Product::query()->drafted()->count();

        if ($products > 0) {
            $changes[] = $products === 1 ? '1 producto' : "{$products} productos";
        }

        $categories = Category::query()->drafted()->count();

        if ($categories > 0) {
            $changes[] = $categories === 1 ? '1 categoría' : "{$categories} categorías";
        }

        return ['count' => count($changes), 'changes' => $changes];
    }

    /**
     * Pending changes of the page itself (sections, settings, theme): what a revision keeps.
     *
     * @return list<string>
     */
    public static function pageChanges(Site $site): array
    {
        $drafted = Section::query()->drafted()->orderBy('position')->orderBy('id')->get();

        // Moving one section shifts the others: that reads as one change, "the order".
        $changes = array_values(array_unique($drafted
            ->filter(fn (Section $section): bool => $section->draft_content !== null || $section->draft_is_visible !== null)
            ->map(fn (Section $section): string => $section->type->label())
            ->all()));

        if ($drafted->contains(fn (Section $section): bool => $section->draft_position !== null)) {
            $changes[] = 'Orden de las secciones';
        }

        if ($site->draft_settings !== null) {
            $changes[] = 'Datos de contacto y ajustes';
        }

        if ($site->draft_theme !== null) {
            $changes[] = 'Diseño';
        }

        return $changes;
    }
}
