<?php

use Illuminate\Support\Facades\DB;
use Illuminate\View\ViewException;
use Livewire\Component;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Rishadblack\WireTomselect\Tests\Fixtures\User;
use Rishadblack\WireTomselect\Tests\Fixtures\UserSelect;

use function Livewire\on;

/**
 * Assign the value the way a parent does: on the server, not as a browser update.
 */
function assignFromServer(Testable $component, mixed $value): void
{
    $stop = on('hydrate', function (Component $target) use ($value): void {
        $target->value = $value;
    });

    $component->call('$refresh');
    $stop();
}

function createUsers(array $names): void
{
    foreach ($names as $name) {
        User::create(['name' => $name, 'email' => strtolower(str_replace(' ', '', $name)).'@example.com']);
    }
}

it('builds the select id from the name', function () {
    Livewire::test(UserSelect::class, ['name' => 'items.0.user_id'])
        ->assertSeeHtml('id="items_0_user_id_select"');
});

it('requires a name when there is no wire:model binding', function () {
    Livewire::test(UserSelect::class);
})->throws(ViewException::class, 'requires a unique "name" attribute or a wire:model binding');

it('sends the option of a value the parent assigns', function () {
    createUsers(array_map(fn (int $index): string => "A User {$index}", range(1, 10)));
    $hidden = User::create(['name' => 'Zz Hidden', 'email' => 'hidden@example.com']);
    $component = Livewire::test(UserSelect::class, ['name' => 'user_id']);

    assignFromServer($component, $hidden->id);

    expect($component->effects['tomselect'])->toBe(['selected' => [['id' => $hidden->id, 'name' => 'Zz Hidden']]]);
});

it('neither queries nor renders when the user selects an option', function () {
    createUsers(['Amy', 'Bob']);
    $component = Livewire::test(UserSelect::class, ['name' => 'user_id']);
    $bob = (string) User::where('name', 'Bob')->value('id');
    DB::enableQueryLog();

    $component->set('value', $bob);

    expect(DB::getQueryLog())->toBe([])
        ->and($component->effects)->not->toHaveKeys(['html', 'tomselect']);
});

it('looks for a selected record that no longer exists only once', function () {
    createUsers(['Amy']);
    $component = Livewire::test(UserSelect::class, ['name' => 'user_id', 'value' => 999]);
    DB::enableQueryLog();

    $component->call('$refresh')->call('$refresh');

    expect(DB::getQueryLog())->toBe([]);
});

it('keeps options and configuration out of the snapshot', function () {
    createUsers(['Amy']);

    $component = Livewire::test(UserSelect::class, ['name' => 'user_id']);

    expect(json_encode($component->snapshot))->not->toContain('Amy')
        ->and($component->snapshot['data'])->not->toHaveKeys(['data', 'search_field', 'label_field', 'value_field']);
});

it('loads options ordered by label and limited to max options', function () {
    createUsers(['Eve', 'Bob', 'Dan', 'Amy', 'Cat', 'Fay']);

    $component = Livewire::test(UserSelect::class, ['name' => 'user_id']);

    expect(collect($component->tomSelectOptions())->pluck('name')->all())
        ->toBe(['Amy', 'Bob', 'Cat', 'Dan', 'Eve']);
});

it('maps options to id and name keys', function () {
    createUsers(['Amy']);

    $component = Livewire::test(UserSelect::class, ['name' => 'user_id']);

    expect($component->tomSelectOptions())->toBe([['id' => User::first()->id, 'name' => 'Amy']]);
});

it('searches across all search fields', function () {
    createUsers(['Jane Doe', 'John Roe']);

    $component = Livewire::test(UserSelect::class, ['name' => 'user_id'])
        ->call('searchBuilder', 'janedoe@');

    expect($component->tomSelectOptions())->toHaveCount(1)
        ->and($component->tomSelectOptions()[0]['name'])->toBe('Jane Doe');
});

it('returns the default list when the search term is blank', function (?string $term) {
    createUsers(['Eve', 'Bob', 'Amy']);

    $component = Livewire::test(UserSelect::class, ['name' => 'user_id'])
        ->call('searchBuilder', $term);

    expect(collect($component->tomSelectOptions())->pluck('name')->all())->toBe(['Amy', 'Bob', 'Eve']);
})->with(['null' => [null], 'empty string' => ['']]);

it('returns an empty list when nothing matches', function () {
    createUsers(['Amy']);

    $component = Livewire::test(UserSelect::class, ['name' => 'user_id'])
        ->call('searchBuilder', 'zzz');

    expect($component->tomSelectOptions())->toBe([]);
});

it('preloads the selected value even when it is outside the option limit', function () {
    createUsers(array_map(fn (int $index): string => "A User {$index}", range(1, 10)));
    $selected = User::create(['name' => 'Zz Last', 'email' => 'last@example.com']);

    $component = Livewire::test(UserSelect::class, ['name' => 'user_id', 'value' => $selected->id]);

    expect(collect($component->tomSelectOptions())->pluck('id'))->toContain($selected->id)
        ->and($component->tomSelectOptions())->toHaveCount(6);
});

it('does not duplicate a selected value that is already within the limit', function () {
    createUsers(['Amy', 'Bob']);

    $component = Livewire::test(UserSelect::class, ['name' => 'user_id', 'value' => User::first()->id]);

    expect($component->tomSelectOptions())->toHaveCount(2);
});

it('preloads every selected value of a multiple select', function () {
    createUsers(array_map(fn (int $index): string => "A User {$index}", range(1, 10)));
    $first = User::create(['name' => 'Zy First', 'email' => 'zy@example.com']);
    $second = User::create(['name' => 'Zz Second', 'email' => 'zz@example.com']);

    $component = Livewire::test(UserSelect::class, ['name' => 'user_ids', 'multiple' => true, 'value' => [$first->id, $second->id]]);

    expect(collect($component->tomSelectOptions())->pluck('id')->all())
        ->toContain($first->id, $second->id);
});

it('loads missing ids on demand', function () {
    createUsers(array_map(fn (int $index): string => "A User {$index}", range(1, 10)));
    $hidden = User::create(['name' => 'Zz Hidden', 'email' => 'hidden@example.com']);

    $component = Livewire::test(UserSelect::class, ['name' => 'user_id'])
        ->call('baseMapWithIds', [$hidden->id]);

    expect(collect($component->tomSelectOptions())->pluck('id'))->toContain($hidden->id);
});

it('ignores non-scalar and empty ids sent from the browser', function () {
    createUsers(['Amy']);

    $component = Livewire::test(UserSelect::class, ['name' => 'user_id'])
        ->call('baseMapWithIds', [['nested' => 1], '', null, User::first()->id]);

    expect($component->tomSelectOptions())->toHaveCount(1);
});

it('never looks up more ids than the option ceiling', function () {
    config()->set('wire-tomselect.max_options_limit', 2);
    createUsers(['Amy', 'Bob', 'Cat', 'Dan']);

    $component = Livewire::test(UserSelect::class, ['name' => 'user_ids', 'multiple' => true])
        ->call('baseMapWithIds', User::pluck('id')->all());

    expect($component->tomSelectOptions())->toHaveCount(2);
});

it('truncates very long search terms instead of failing', function () {
    createUsers(['Amy']);

    $component = Livewire::test(UserSelect::class, ['name' => 'user_id'])
        ->call('searchBuilder', str_repeat('a', 5000));

    expect($component->tomSelectOptions())->toBe([]);
});

it('ignores unknown ids without failing', function () {
    createUsers(['Amy']);

    $component = Livewire::test(UserSelect::class, ['name' => 'user_id'])
        ->call('baseMapWithIds', [999]);

    expect($component->tomSelectOptions())->toBe([]);
});

it('lets a blade attribute override the limit set in configure', function () {
    createUsers(['Eve', 'Bob', 'Amy']);

    $component = Livewire::test(UserSelect::class, ['name' => 'user_id', 'max_options' => '2']);

    expect(collect($component->tomSelectOptions())->pluck('name')->all())->toBe(['Amy', 'Bob']);
});

it('caps the option limit at the configured ceiling', function () {
    config()->set('wire-tomselect.max_options_limit', 3);
    createUsers(['Eve', 'Bob', 'Dan', 'Amy', 'Cat', 'Fay']);

    $component = Livewire::test(UserSelect::class, ['name' => 'user_id']);

    expect($component->tomSelectOptions())->toHaveCount(3);
});

it('rejects client-side changes to the configuration', function (string $property, mixed $value) {
    Livewire::test(UserSelect::class, ['name' => 'user_id'])->set($property, $value);
})->with([
    'max_options' => ['max_options', 1000],
    'name' => ['name', 'other'],
    'multiple' => ['multiple', true],
])->throws(CannotUpdateLockedPropertyException::class);

it('hides the fields set in configure from the browser', function (string $property) {
    Livewire::test(UserSelect::class, ['name' => 'user_id'])->set($property, 'email');
})->with(['search_field', 'label_field', 'value_field', 'searchable', 'cache_scope'])->throws(CannotUpdateLockedPropertyException::class);

it('still accepts the selected value from the client', function () {
    createUsers(['Amy']);

    Livewire::test(UserSelect::class, ['name' => 'user_id'])
        ->set('value', User::first()->id)
        ->assertSet('value', User::first()->id);
});

it('normalises string booleans passed from blade', function () {
    Livewire::test(UserSelect::class, ['name' => 'user_id', 'disabled' => 'true', 'multiple' => 'false'])
        ->assertSet('multiple', false)
        ->assertSeeHtml('disabled')
        ->assertDontSeeHtml('multiple></select>');

    Livewire::test(UserSelect::class, ['name' => 'user_ids', 'multiple' => true])
        ->assertSeeHtml('multiple></select>');
});

it('splits the create load component into action and component', function () {
    Livewire::test(UserSelect::class, ['name' => 'user_id', 'create_load_component' => 'open, customers.create-modal'])
        ->assertViewHas('tomselect_config', fn (array $config): bool => $config['createLoad'] === ['open', 'customers.create-modal']);
});

it('leaves the create load empty when no component is given', function () {
    Livewire::test(UserSelect::class, ['name' => 'user_id'])
        ->assertViewHas('tomselect_config', fn (array $config): bool => $config['createLoad'] === []);
});
