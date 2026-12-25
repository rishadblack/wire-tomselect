<?php

namespace Rishadblack\WireTomselect\Tests\Fixtures\Browser;

use Illuminate\Database\Eloquent\Builder;
use Rishadblack\WireTomselect\SearchComponent;
use Rishadblack\WireTomselect\Tests\Fixtures\User;

class FocusUserSelect extends SearchComponent
{
    public function builder(): Builder
    {
        return User::query();
    }

    public function configure(): void
    {
        $this->isSearchable();
        $this->loadOnFocus();
    }
}
