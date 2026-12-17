<?php

declare(strict_types=1);

namespace App\Activity;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Override;

/**
 * Eloquent query builder for ActivityLog that refuses bulk changes such as
 * ActivityLog::where(...)->update([...]). Model events do not fire for bulk
 * queries, so the model's own guards would not catch them.
 *
 * Raw queries through DB::table('activity_log') bypass this; MySQL triggers
 * refuse their updates and deletes (ADR 0010). Nothing in the database can
 * stop TRUNCATE, so it is refused here and left to database privileges.
 *
 * @template TModel of Model
 *
 * @extends Builder<TModel>
 */
final class AppendOnlyBuilder extends Builder
{
    #[Override]
    public function update(array $values): int
    {
        throw ActivityLogIsAppendOnly::forOperation('update');
    }

    #[Override]
    public function upsert(array $values, $uniqueBy, $update = null): int
    {
        throw ActivityLogIsAppendOnly::forOperation('upsert');
    }

    /**
     * @param  array<int, string>|string|null  $column
     */
    #[Override]
    public function touch($column = null): int|false
    {
        throw ActivityLogIsAppendOnly::forOperation('touch');
    }

    #[Override]
    public function increment($column, $amount = 1, array $extra = []): int
    {
        throw ActivityLogIsAppendOnly::forOperation('increment');
    }

    #[Override]
    public function decrement($column, $amount = 1, array $extra = []): int
    {
        throw ActivityLogIsAppendOnly::forOperation('decrement');
    }

    #[Override]
    public function delete(): mixed
    {
        throw ActivityLogIsAppendOnly::forOperation('delete');
    }

    #[Override]
    public function forceDelete(): mixed
    {
        throw ActivityLogIsAppendOnly::forOperation('delete');
    }

    /** Reached through ActivityLog::truncate(), which would otherwise go straight to the query builder. */
    public function truncate(): never
    {
        throw ActivityLogIsAppendOnly::forOperation('truncate');
    }
}
