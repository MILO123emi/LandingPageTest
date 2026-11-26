<?php

namespace App\Actions\Sites;

use App\Models\Section;
use Illuminate\Support\Facades\DB;

/**
 * Writes one field (text, photo id or icon key) into a section's draft. `$previous` is the value the editor last
 * saw: when the draft holds something else (another tab changed it), nothing is saved.
 */
final class SaveSectionField
{
    public static function handle(Section $section, string $field, string|int $value, string $previous): bool
    {
        return DB::transaction(function () use ($section, $field, $value, $previous): bool {
            $section = Section::query()->lockForUpdate()->findOrFail($section->id);
            $draft = $section->draft_content ?? $section->content;
            $current = data_get($draft, $field);
            $current = is_scalar($current) ? (string) $current : '';

            // An empty value loses nothing when overwritten (a default the page showed, such
            // as the "numbers" layout), so only a different non-empty value is a conflict.
            if ($current !== '' && $current !== $previous && $current !== (string) $value) {
                return false;
            }

            data_set($draft, $field, $value);

            // Typing the published text back leaves nothing to publish.
            $section->draft_content = $draft == $section->content ? null : $draft;
            $section->save();

            return true;
        });
    }
}
