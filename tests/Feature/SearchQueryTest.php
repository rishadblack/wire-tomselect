<?php

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Rishadblack\WireTomselect\SearchComponent;
use Rishadblack\WireTomselect\Tests\Fixtures\User;
use Rishadblack\WireTomselect\Tests\Fixtures\UserSelect;

class PrefixSelect extends SearchComponent
{
    public function builder(): Builder
    {
        return User::query();
    }

    public function configure(): void
    {
        $this->isSearchable();
        $this->searchFromStart();
    }
}

class UuidUser extends User
{
    use HasUuids;

    protected $table = 'users';
}

class UuidSelect extends PrefixSelect
{
    public function builder(): Builder
    {
        return UuidUser::query();
    }
}

function searchNames(string $class, string $term): array
{
    return collect(Livewire::test($class, ['name' => 'user_id'])->call('searchBuilder', $term)->tomSelectOptions())->pluck('name')->all();
}

it('treats wildcard characters as plain text', function (string $term, array $expected) {
    foreach (['100% cotton', 'a_b', 'axb', 'wow!', 'back\\slash', '[x]'] as $name) {
        User::create(['name' => $name, 'email' => 'none']);
    }

    expect(searchNames(UserSelect::class, $term))->toBe($expected);
})->with([
    'percent' => ['%', ['100% cotton']],
    'underscore' => ['a_b', ['a_b']],
    'escape character' => ['!', ['wow!']],
    'backslash' => ['\\', ['back\\slash']],
    'bracket' => ['[x', ['[x]']],
]);

it('ignores the case of the term', function () {
    User::create(['name' => 'Amy Pond', 'email' => 'none']);

    expect(searchNames(UserSelect::class, 'aMY p'))->toBe(['Amy Pond']);
});

it('matches only the start of the value on request', function () {
    User::create(['name' => 'Amy Pond', 'email' => 'none']);
    User::create(['name' => 'Sam Amy', 'email' => 'none']);

    expect(searchNames(PrefixSelect::class, 'Amy'))->toBe(['Amy Pond']);
});

it('returns the default list for a term below the minimum length', function () {
    config()->set('wire-tomselect.min_search_length', 3);
    User::create(['name' => 'Amy', 'email' => 'none']);

    expect(searchNames(UserSelect::class, 'zz'))->toBe(['Amy']);
});

it('drops ids the key column cannot hold before querying', function (string $class) {
    $component = Livewire::test($class, ['name' => 'user_id']);
    DB::enableQueryLog();

    $component->call('baseMapWithIds', ['5abc', '99999999999999999999']);

    expect($component->tomSelectOptions())->toBe([])
        ->and(DB::getQueryLog())->toBe([]);
})->with(['integer key' => [UserSelect::class], 'uuid key' => [UuidSelect::class]]);
