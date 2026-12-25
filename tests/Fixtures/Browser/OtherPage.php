<?php

namespace Rishadblack\WireTomselect\Tests\Fixtures\Browser;

use Livewire\Component;

class OtherPage extends Component
{
    public ?int $other_id = null;

    public ?int $later_id = null;

    public ?int $focus_id = null;

    /** @var array<int, int|string> */
    public array $user_ids = [];

    public function render(): string
    {
        return <<<'BLADE'
        <div>
            <livewire:browser.flaky-user-select wire:model="other_id" label="Other" />
            <livewire:browser.flaky-user-select wire:model="later_id" label="Later" />
            <livewire:browser.focus-user-select wire:model="focus_id" label="Focus" />
            <livewire:browser.flaky-user-select wire:model="user_ids" label="Users" :multiple="true" />
        </div>
        BLADE;
    }
}
