<?php

namespace App\Support\Editor;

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
        $changes = array_values(array_unique(Section::query()->drafted()->orderBy('position')->orderBy('id')->get()
            ->map(fn (Section $section): string => $section->type->label())
            ->all()));

        if ($site->draft_settings !== null) {
            $changes[] = 'Datos de contacto y ajustes';
        }

        if ($site->draft_theme !== null) {
            $changes[] = 'Diseño';
        }

        return ['count' => count($changes), 'changes' => $changes];
    }
}
