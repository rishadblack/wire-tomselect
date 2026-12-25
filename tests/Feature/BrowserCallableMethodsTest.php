<?php

use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Reactive;
use Livewire\Exceptions\MethodNotFoundException;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportReactiveProps\CannotMutateReactivePropException;
use Livewire\Features\SupportReactiveProps\SupportReactiveProps;
use Livewire\Livewire;
use Rishadblack\WireTomselect\SearchComponent;
use Rishadblack\WireTomselect\Tests\Fixtures\User;
use Rishadblack\WireTomselect\Tests\Fixtures\UserSelect;

class SelectWithOwnAction extends SearchComponent
{
    public bool $refreshed = false;

    public function builder(): Builder
    {
        return User::query();
    }

    public function configure(): void {}

    public function markRefreshed(): void
    {
        $this->refreshed = true;
    }
}

class SelectWithPublicConfiguration extends SelectWithOwnAction
{
    public array $search_field = ['name'];

    public int $max_options = 7;

    public function setSearchField(array $fields = []): self
    {
        return parent::setSearchField($fields);
    }
}

class SelectWithReactivePlaceholder extends SelectWithOwnAction
{
    #[Reactive]
    public ?string $placeholder = null;
}

it('refuses configuration and query methods called from the browser', function (string $method, array $params) {
    Livewire::test(UserSelect::class, ['name' => 'user_id'])->call($method, ...$params);
})->with([
    'setLabelField' => ['setLabelField', ['email']],
    'setValueField' => ['setValueField', ['email']],
    'setSearchField' => ['setSearchField', [['email']]],
    'setMaxOptions' => ['setMaxOptions', [100]],
    'isSearchable' => ['isSearchable', []],
    'showRemoveButton' => ['showRemoveButton', []],
    'getLabelField' => ['getLabelField', []],
    'initialOptions' => ['initialOptions', []],
    'selectedOptions' => ['selectedOptions', []],
    'builder' => ['builder', []],
    'configure' => ['configure', []],
])->throws(MethodNotFoundException::class);

it('refuses a configuration method that a subclass overrides', function () {
    Livewire::test(SelectWithPublicConfiguration::class, ['name' => 'user_id'])->call('setSearchField', ['email']);
})->throws(MethodNotFoundException::class);

it('keeps methods added by a subclass and livewire actions callable', function () {
    Livewire::test(SelectWithOwnAction::class, ['name' => 'user_id'])
        ->call('markRefreshed')
        ->call('$refresh')
        ->assertSet('refreshed', true);
});

it('keeps a configuration property locked when a subclass redeclares it', function (string $property, mixed $value) {
    Livewire::test(SelectWithPublicConfiguration::class, ['name' => 'user_id'])->set($property, $value);
})->with([
    'whole property' => ['search_field', ['country_id']],
    'nested key' => ['search_field.0', 'country_id'],
    'limit' => ['max_options', 100],
])->throws(CannotUpdateLockedPropertyException::class);

it('lets the parent update a redeclared property that is reactive', function () {
    $component = Livewire::test(SelectWithReactivePlaceholder::class, ['name' => 'user_id', 'placeholder' => 'Old']);

    SupportReactiveProps::$pendingChildParams[$component->instance()->getId()] = ['placeholder' => 'New'];

    $component->call('$refresh')->assertSet('placeholder', 'New');
});

it('refuses browser writes to a redeclared property that is reactive', function () {
    Livewire::test(SelectWithReactivePlaceholder::class, ['name' => 'user_id'])->set('placeholder', 'Tampered');
})->throws(CannotMutateReactivePropException::class);
