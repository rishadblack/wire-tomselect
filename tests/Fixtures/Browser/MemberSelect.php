<?php

namespace Rishadblack\WireTomselect\Tests\Fixtures\Browser;

use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Reactive;
use Rishadblack\WireTomselect\SearchComponent;
use Rishadblack\WireTomselect\Tests\Fixtures\User;

class MemberSelect extends SearchComponent
{
    #[Reactive]
    public ?int $country_id = null;

    #[Reactive]
    public bool|string $disabled = false;

    public function builder(): Builder
    {
        return User::query()->when($this->country_id, fn (Builder $query, int $id) => $query->where('country_id', $id));
    }

    public function configure(): void
    {
        $this->isSearchable();
    }
}
