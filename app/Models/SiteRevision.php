<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSite;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A published version of the page. The snapshot holds the published settings, theme and
 * sections; the catalog is not part of it (old prices must not come back).
 *
 * @property int $id
 * @property int $site_id
 * @property int|null $user_id
 * @property array{settings: array<string, mixed>|null, theme: array<string, mixed>|null, sections: list<array{id: int, type: string, position: int, is_visible: bool, content: array<string, mixed>}>} $snapshot
 * @property string|null $note
 * @property CarbonImmutable|null $created_at
 */
#[Fillable(['site_id', 'user_id', 'snapshot', 'note'])]
class SiteRevision extends Model
{
    use BelongsToSite;

    public const KEEP = 20;

    public const UPDATED_AT = null;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['snapshot' => 'array'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
