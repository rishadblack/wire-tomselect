<?php

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Rishadblack\WireTomselect\SearchComponent;

class Category extends Model
{
    protected $guarded = [];

    public $timestamps = false;

    protected $casts = ['name' => 'json:unicode', 'label' => 'json:unicode'];
}

class CategorySelect extends SearchComponent
{
    /** @var array<int, string> */
    public static array $fields = ['name'];

    public static bool $fromStart = false;

    public function builder(): Builder
    {
        return Category::query()->orderBy('categories.id');
    }

    public function configure(): void
    {
        $this->isSearchable();
        $this->setSearchField(self::$fields);

        if (self::$fromStart) {
            $this->searchFromStart();
        }
    }
}

/**
 * @param  array<int, string>  $fields
 * @return array<int, string|null>
 */
function searchCategories(string $term, array $fields = ['name'], bool $fromStart = false): array
{
    CategorySelect::$fields = $fields;
    CategorySelect::$fromStart = $fromStart;

    $options = Livewire::test(CategorySelect::class, ['name' => 'category_id'])->call('searchBuilder', $term)->tomSelectOptions();

    return collect($options)->pluck('name.en')->all();
}

function onMysql(): bool
{
    return in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true);
}

beforeEach(function () {
    Category::create(['name' => ['en' => 'Electricity', 'bn' => 'বিদ্যুৎ বিল']]);
    Category::create(['name' => ['en' => 'Shop Rent', 'bn' => 'দোকান ভাড়া']]);
});

it('ignores case in a JSON column', function (string $term, array $expected) {
    expect(searchCategories($term))->toBe($expected);
})->with([
    'lower' => ['elec', ['Electricity']],
    'upper' => ['RENT', ['Shop Rent']],
    'Bangla' => ['বিদ্যুৎ', ['Electricity']],
    'no match' => ['water', []],
]);

it('finds a JSON column by its qualified name', function () {
    expect(searchCategories('elec', ['categories.name']))->toBe(['Electricity']);
});

it('ignores case in a JSON path', function () {
    expect(searchCategories('elec', ['name->en']))->toBe(['Electricity']);
});

it('treats wildcard characters in a JSON column as plain text', function (string $term, array $expected) {
    foreach (['100% cotton', 'a_b', 'axb', 'wow!'] as $name) {
        Category::create(['name' => ['en' => $name]]);
    }

    expect(searchCategories($term))->toBe($expected);
})->with([
    'percent' => ['%', ['100% cotton']],
    'underscore' => ['A_B', ['a_b']],
    'escape character' => ['!', ['wow!']],
]);

it('matches the values of a JSON column, not its keys or punctuation', function (string $term) {
    Category::create(['name' => null]);

    expect(searchCategories($term))->toBe([]);
})->with(['bn', '"', '{', ':'])->skip(fn (): bool => ! onMysql(), 'MySQL and MariaDB only');

it('finds characters that JSON escapes', function (string $term, string $name) {
    Category::create(['name' => ['en' => $name]]);

    expect(searchCategories($term))->toBe([$name]);
})->with([
    'slash' => ['A/B', 'a/b'],
    'quote' => ['"Q', '6 "q"'],
    'backslash' => ['K\\S', 'back\\slash'],
])->skip(fn (): bool => ! onMysql(), 'MySQL and MariaDB only');

it('matches the start of a JSON value on request', function () {
    expect(searchCategories('elec', fromStart: true))->toBe(['Electricity'])
        ->and(searchCategories('rent', fromStart: true))->toBe([]);
})->skip(fn (): bool => ! onMysql(), 'MySQL and MariaDB only');

it('keeps the plain condition for a text column, even one with a JSON cast', function () {
    DB::enableQueryLog();
    searchCategories('elec', ['label'], fromStart: true);

    $sql = collect(DB::getQueryLog())->pluck('query')->last();

    expect($sql)->toContain('like ? escape')->not->toContain('json_')->not->toContain('lower(')->not->toContain('if(');
})->skip(fn (): bool => ! onMysql(), 'MySQL and MariaDB only');

it('still searches a binary text column that holds no JSON', function () {
    DB::statement('alter table categories modify label longtext character set utf8mb4 collate utf8mb4_bin');
    DB::table('categories')->where('id', 1)->update(['label' => 'plain text']);

    expect(searchCategories('plain', ['label']))->toBe(['Electricity']);
})->skip(fn (): bool => ! onMysql(), 'MySQL and MariaDB only');
