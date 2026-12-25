<?php

namespace Rishadblack\WireTomselect\Tests\Fixtures\Browser;

use Livewire\Component;
use Rishadblack\WireTomselect\Tests\Fixtures\User;
use Rishadblack\WireTomselect\Traits\WithTomselect;

class SearchPage extends Component
{
    use WithTomselect;

    public ?int $user_id = null;

    public ?int $country_id = null;

    public ?int $member_id = null;

    public bool $locked = false;

    public int $count = 0;

    public function increment(): void
    {
        $this->count++;
    }

    public function pickHidden(): void
    {
        $this->user_id = User::where('name', 'Zz Hidden')->value('id');
    }

    public function clear(): void
    {
        $this->user_id = null;
    }

    public function pickCountryAndMember(): void
    {
        $this->country_id = 2;
        $this->member_id = User::where('country_id', 2)->value('id');
    }

    public function resetOwn(): void
    {
        $this->tomSelectReset();
    }

    public function pushPending(): void
    {
        $this->tomSelectUpdate(['later_id' => ['value' => 77, 'options' => ['id' => 77, 'name' => 'Stale option']]]);
    }

    public function render(): string
    {
        return <<<'BLADE'
        <div>
            <button wire:click="increment">Increment</button> <span id="count">{{ $count }}</span>
            <button wire:click="pickHidden">Pick hidden</button>
            <button wire:click="clear">Clear</button>
            <button wire:click="$set('country_id', 2)">Second country</button>
            <button wire:click="pickCountryAndMember">Pick member</button>
            <button wire:click="resetOwn">Reset own</button>
            <button wire:click="pushPending">Push pending</button>
            <button wire:click="$toggle('locked')">Toggle lock</button>
            <livewire:browser.flaky-user-select wire:model="user_id" label="User" />
            <livewire:browser.member-select wire:model="member_id" label="Member" :country_id="$country_id" :disabled="$locked" />
        </div>
        BLADE;
    }
}
