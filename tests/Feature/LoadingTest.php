<?php

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Livewire\Livewire;
use Rishadblack\WireTomselect\SearchComponent;
use Rishadblack\WireTomselect\Tests\Fixtures\FilteredUserSelect;
use Rishadblack\WireTomselect\Tests\Fixtures\User;
use Rishadblack\WireTomselect\Tests\Fixtures\UserSelect;

class FocusSelect extends SearchComponent
{
    public function builder(): Builder
    {
        return User::query();
    }

    public function configure(): void
    {
        $this->loadOnFocus();
    }
}

class CachedSelect extends SearchComponent
{
    public string $team = 'a';

    public function builder(): Builder
    {
        return User::query();
    }

    public function configure(): void
    {
        $this->cacheOptions(60, $this->team);
    }
}

class UnscopedCacheSelect extends CachedSelect
{
    public function configure(): void
    {
        $this->cacheOptions(60, '');
    }
}

beforeEach(function () {
    User::create(['name' => 'Amy', 'email' => 'amy@example.com', 'country_id' => 1]);
    User::create(['name' => 'Bob', 'email' => 'bob@example.com', 'country_id' => 2]);
});

it('runs one query for identical dropdowns on a page', function () {
    Livewire::component('user-select', UserSelect::class);
    DB::enableQueryLog();

    $html = Blade::render("@foreach (range(1, 5) as \$i) @livewire('user-select', ['name' => 'user_'.\$i], key(\$i)) @endforeach");

    expect(DB::getQueryLog())->toHaveCount(1)
        ->and(substr_count($html, 'Amy'))->toBe(5);
});

it('does not share a list between dropdowns that ask for different rows', function () {
    $html = Blade::render("@livewire('filtered-user-select', ['name' => 'a', 'country_id' => 1]) @livewire('filtered-user-select', ['name' => 'b', 'country_id' => 2])");

    expect(substr_count($html, 'Amy'))->toBe(1)
        ->and(substr_count($html, 'Bob'))->toBe(1);
});

it('sees records created after an earlier request', function () {
    Livewire::test(UserSelect::class, ['name' => 'user_id']);
    User::create(['name' => 'Cat', 'email' => 'cat@example.com']);

    expect(Livewire::test(UserSelect::class, ['name' => 'user_id'])->tomSelectOptions())->toHaveCount(3);
});

it('renders only the selected option until the dropdown gets focus', function () {
    $bob = User::where('name', 'Bob')->value('id');

    $component = Livewire::test(FocusSelect::class, ['name' => 'user_id', 'value' => $bob]);

    expect($component->tomSelectOptions())->toBe([['id' => $bob, 'name' => 'Bob']])
        ->and($component->call('searchBuilder', '')->tomSelectOptions())->toHaveCount(2);
});

it('caches the default list within its scope only', function () {
    Livewire::test(CachedSelect::class, ['name' => 'user_id']);
    User::create(['name' => 'Cat', 'email' => 'cat@example.com']);

    expect(Livewire::test(CachedSelect::class, ['name' => 'user_id'])->tomSelectOptions())->toHaveCount(2)
        ->and(Livewire::test(CachedSelect::class, ['name' => 'user_id', 'team' => 'b'])->tomSelectOptions())->toHaveCount(3);
});

it('refuses to cache options without a scope', function () {
    Livewire::test(UnscopedCacheSelect::class, ['name' => 'user_id']);
})->throws(Exception::class, 'needs a scope');

it('leaves the parent to carry only dropdowns with reactive props', function (string $class, array $params, bool $bound) {
    Livewire::component('subject-select', $class);
    Livewire::component('binding-page', new class extends Component
    {
        public ?int $user_id = null;

        public function render(): string
        {
            return '<div><livewire:subject-select wire:model="user_id" /></div>';
        }
    });

    $html = Livewire::test('binding-page')->html();

    expect(str_contains(html_entity_decode($html), '"bindings"'))->toBe($bound)
        ->and($html)->toContain('wire:model="$parent.user_id"');
})->with([
    'independent' => [UserSelect::class, [], false],
    'dependent' => [FilteredUserSelect::class, [], true],
]);

it('still mounts as a lazy component', function () {
    Livewire::component('user-select', UserSelect::class);

    expect(Blade::render("@livewire('user-select', ['name' => 'user_id', 'lazy' => true])"))->not->toContain('Amy');
});
