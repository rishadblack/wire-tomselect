<?php

namespace Rishadblack\WireTomselect\Tests;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Livewire\Attributes\Reactive;
use Livewire\Exceptions\MethodNotFoundException;
use Livewire\Livewire;
use Livewire\LivewireServiceProvider;
use Orchestra\Testbench\TestCase;
use Rishadblack\WireTomselect\SearchComponent;
use Rishadblack\WireTomselect\WireTomselectServiceProvider;

class BrowserInputTest extends TestCase
{
    protected function getPackageProviders($app)
    {
        return [LivewireServiceProvider::class, WireTomselectServiceProvider::class];
    }

    protected function defineEnvironment($app)
    {
        $app['config']->set('app.key', 'base64:'.base64_encode(random_bytes(32)));
        $app['config']->set('database.default', 'testing');
    }

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('people', function ($table) {
            $table->id();
            $table->string('name');
            $table->string('secret');
        });

        Person::create(['name' => 'Amy', 'secret' => 'token-1']);
        Person::create(['name' => 'Bob', 'secret' => 'token-2']);
    }

    /**
     * @dataProvider configurationMethods
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('configurationMethods')]
    public function test_configuration_methods_are_refused(string $class, string $method, array $params)
    {
        $this->expectException(MethodNotFoundException::class);

        Livewire::test($class, ['name' => 'person_id'])->call($method, ...$params);
    }

    public static function configurationMethods(): array
    {
        return [
            'label field' => [PersonSelect::class, 'setLabelField', ['secret']],
            'value field' => [PersonSelect::class, 'setValueField', ['secret']],
            'search field' => [PersonSelect::class, 'setSearchField', [['secret']]],
            'searchable' => [PersonSelect::class, 'isSearchable', []],
            'limit' => [PersonSelect::class, 'setMaxOptions', [1000]],
            'builder' => [PersonSelect::class, 'builder', []],
            'overridden in a subclass' => [RedeclaringSelect::class, 'setLabelField', ['secret']],
        ];
    }

    /**
     * @dataProvider configurationProperties
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('configurationProperties')]
    public function test_configuration_properties_are_refused(string $class, string $property, $value)
    {
        $this->expectExceptionMessage('Cannot update locked property: ['.explode('.', $property)[0].']');

        Livewire::test($class, ['name' => 'person_id'])->set($property, $value);
    }

    public static function configurationProperties(): array
    {
        return [
            'label field' => [PersonSelect::class, 'label_field', 'secret'],
            'value field' => [PersonSelect::class, 'value_field', 'secret'],
            'search field' => [PersonSelect::class, 'search_field', ['secret']],
            'nested search field' => [PersonSelect::class, 'search_field.0', 'secret'],
            'limit' => [PersonSelect::class, 'max_options', 1000],
            'redeclared in a subclass' => [RedeclaringSelect::class, 'label_field', 'secret'],
        ];
    }

    public function test_the_published_script_keeps_working()
    {
        $bob = Person::where('name', 'Bob')->value('id');
        $component = Livewire::test(PersonSelect::class, ['name' => 'person_id']);

        $component->call('searchBuilder', 'Bob');
        $this->assertSame([['id' => $bob, 'name' => 'Bob']], $component->get('data'));

        $component->call('baseMap');
        $this->assertCount(2, $component->get('data'));

        $component->call('baseMapWithId', $bob)
            ->set('value', $bob)
            ->set('data', [['id' => $bob, 'name' => 'Bob', '$order' => 1]])
            ->assertSet('value', $bob);
    }

    public function test_members_added_by_a_subclass_stay_available()
    {
        Livewire::test(RedeclaringSelect::class, ['name' => 'person_id'])
            ->set('note', 'hello')
            ->call('shout')
            ->assertSet('note', 'HELLO');
    }

    public function test_redeclared_reactive_properties_are_left_to_livewire()
    {
        $this->assertTrue(ReactiveSelect::isBrowserWritable('placeholder'));
        $this->assertFalse(PersonSelect::isBrowserWritable('placeholder'));
    }
}

class Person extends Model
{
    protected $table = 'people';

    protected $guarded = [];

    public $timestamps = false;
}

class PersonSelect extends SearchComponent
{
    public function builder(): Builder
    {
        return Person::query();
    }

    public function configure(): void
    {
        $this->isSearchable();
    }
}

class RedeclaringSelect extends PersonSelect
{
    public $label_field = 'name';

    public $note;

    public function setLabelField(?string $name = null): self
    {
        return parent::setLabelField($name);
    }

    public function shout()
    {
        $this->note = strtoupper($this->note);
    }
}

class ReactiveSelect extends PersonSelect
{
    #[Reactive]
    public $placeholder;
}
