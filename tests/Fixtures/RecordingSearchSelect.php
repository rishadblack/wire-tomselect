<?php

namespace Rishadblack\WireTomselect\Tests\Fixtures;

use Illuminate\Database\Eloquent\Builder;
use Rishadblack\WireTomselect\SearchComponent;

/**
 * Records the term its search() override receives.
 */
class RecordingSearchSelect extends SearchComponent
{
    public static ?string $receivedSearch = null;

    public function builder(): Builder
    {
        return User::query();
    }

    public function configure(): void
    {
        $this->isSearchable();
    }

    public function search(Builder $query, string $search): Builder
    {
        static::$receivedSearch = $search;

        return $query->where('email', 'like', "{$search}%");
    }
}
