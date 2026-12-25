<?php

namespace Rishadblack\WireTomselect\Tests\Fixtures\Browser;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Rishadblack\WireTomselect\SearchComponent;
use Rishadblack\WireTomselect\Tests\Fixtures\User;
use RuntimeException;

/**
 * Searching "fail" breaks the first time and works after that.
 */
class FlakyUserSelect extends SearchComponent
{
    public function builder(): Builder
    {
        return User::query();
    }

    public function configure(): void
    {
        $this->isSearchable();
        $this->setSearchField(['name', 'email']);
        $this->setMaxOptions(3);
    }

    public function search(Builder $query, string $search): Builder
    {
        if ($search === 'fail' && Cache::add('failed-once', true)) {
            throw new RuntimeException('Search is down.');
        }

        return parent::search($query, $search);
    }
}
