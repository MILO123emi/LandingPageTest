<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Unpublished changes of a catalog row. The columns always hold what customers see;
 * `draft` holds the pending values of a published row. A row that was never published
 * has nothing public to protect, so its changes go straight to the columns.
 *
 * The using model lists its draftable columns in `draftable()`.
 *
 * @property array<string, mixed>|null $draft
 * @property bool $draft_deleted
 * @property Carbon|null $published_at
 */
trait HasDraft
{
    /** Set on in-memory copies that carry the draft; saving one would publish by accident. */
    private bool $draftApplied = false;

    public static function bootHasDraft(): void
    {
        static::saving(function (self $model): void {
            if ($model->draftApplied) {
                throw new LogicException('A model with its draft applied must not be saved.');
            }
        });
    }

    public function initializeHasDraft(): void
    {
        $this->mergeCasts(['draft' => 'array', 'draft_deleted' => 'boolean', 'published_at' => 'datetime']);
    }

    /** @return list<string> */
    abstract public static function draftable(): array;

    public function isPublished(): bool
    {
        return $this->published_at !== null;
    }

    /** Something here is waiting for Publicar: new, changed or about to be removed. */
    public function hasDraft(): bool
    {
        return ! $this->isPublished() || $this->draft !== null || $this->draft_deleted;
    }

    /** In-memory copy with the pending values applied: what the owner sees in edit mode. */
    public function withDraft(): static
    {
        $copy = clone $this;
        $copy->forceFill($this->draft ?? []);
        $copy->draftApplied = true;

        return $copy;
    }

    /**
     * Saves changes to the draft. Values equal to the published ones drop out of it, so
     * undoing a change by hand leaves nothing to publish.
     *
     * @param  array<string, mixed>  $changes
     */
    public function stage(array $changes): void
    {
        $changes = array_intersect_key($changes, array_flip(static::draftable()));

        if (! $this->isPublished()) {
            $this->fill($changes)->save();

            return;
        }

        $draft = [...($this->draft ?? []), ...$changes];
        $probe = (clone $this)->forceFill($draft);

        foreach (array_keys($draft) as $key) {
            if (! $probe->originalIsEquivalent($key)) {
                $draft[$key] = $probe->getAttributes()[$key];
            } else {
                unset($draft[$key]);
            }
        }

        $this->forceFill(['draft' => $draft === [] ? null : $draft])->save();
    }

    /** A new row is gone right away; a published one stays live until Publicar. */
    public function stageDelete(): void
    {
        if (! $this->isPublished()) {
            $this->delete();

            return;
        }

        $this->forceFill(['draft_deleted' => true])->save();
    }

    /** Copies the draft over the columns. Runs inside PublishSite's transaction. */
    public function publishDraft(): void
    {
        if ($this->draft_deleted) {
            $this->delete();

            return;
        }

        $this->forceFill([...($this->draft ?? []), 'draft' => null, 'published_at' => $this->published_at ?? now()])->save();
    }

    /** Back to what customers see. A row that was never published goes away. */
    public function discardDraft(): void
    {
        if (! $this->isPublished()) {
            $this->delete();

            return;
        }

        $this->forceFill(['draft' => null, 'draft_deleted' => false])->save();
    }

    /** @param Builder<static> $query Rows customers may see (before any other filter). */
    public function scopeLive(Builder $query): void
    {
        $query->whereNotNull($this->qualifyColumn('published_at'));
    }

    /** @param Builder<static> $query Rows with something waiting for Publicar. */
    public function scopeDrafted(Builder $query): void
    {
        $query->where(fn (Builder $query) => $query
            ->whereNull('published_at')
            ->orWhereNotNull('draft')
            ->orWhere('draft_deleted', true));
    }
}
