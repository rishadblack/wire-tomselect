<?php

namespace Rishadblack\WireTomselect;

use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\MySqlConnection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Livewire\Attributes\Json;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Modelable;
use Livewire\Attributes\Reactive;
use Livewire\Component;
use ReflectionClass;
use ReflectionProperty;
use Rishadblack\WireTomselect\Support\QueryMemo;
use Rishadblack\WireTomselect\Traits\ComponentHelpers;

use function Livewire\store;

/**
 * Base Livewire component for a Tom Select dropdown backed by an Eloquent query.
 *
 * Subclasses describe the query in builder() and the field configuration in
 * configure(). Everything else (initial load, remote search, preloading the
 * selected value, reacting to parent props) is handled here.
 *
 * Options are never kept in Livewire's state. They reach the browser in the first
 * render, as the return value of a search, or as an effect (see ComponentLifecycle).
 */
abstract class SearchComponent extends Component
{
    use ComponentHelpers;

    /** Longest search term forwarded to the query. */
    public const int MAX_SEARCH_LENGTH = 255;

    /**
     * Methods of this class the browser may call. Every other method declared here
     * is refused, including when a subclass overrides it.
     *
     * @var array<int, string>
     */
    public const array BROWSER_METHODS = ['searchBuilder', 'baseMapWithIds'];

    /**
     * Cache of reactive property names per concrete class.
     *
     * @var array<class-string, array<int, string>>
     */
    private static array $reactivePropertyCache = [];

    /** The selected value. Bound to the parent with wire:model. */
    #[Modelable]
    public mixed $value = null;

    /** Unique field name. Defaults to the parent's wire:model property. Builds the DOM id and targets events. */
    #[Locked]
    public ?string $name = null;

    #[Locked]
    public ?string $label = null;

    #[Locked]
    public ?string $label_class = null;

    #[Locked]
    public ?string $class = null;

    #[Locked]
    public ?string $placeholder = null;

    /** Redeclare with #[Reactive] in a subclass to let the parent change it after the first render. */
    #[Locked]
    public bool|string $disabled = false;

    #[Locked]
    public bool|string $multiple = false;

    /** Limit for this instance. Wins over setMaxOptions(). 0 means "not set". */
    #[Locked]
    public int $max_options = 0;

    /** Event dispatched with the typed text when the user creates a new option. */
    #[Locked]
    public ?string $create_event = null;

    /** "action,component" pair dispatched through the loadComponent event. */
    #[Locked]
    public ?string $create_load_component = null;

    /**
     * Whether the browser may call the method. Methods a subclass adds itself are left to Livewire.
     */
    final public static function isBrowserCallable(string $method): bool
    {
        return in_array($method, self::BROWSER_METHODS, true)
            || ! method_exists(self::class, $method)
            || method_exists(Component::class, $method);
    }

    /**
     * Whether the browser may write the property. Properties a subclass adds itself are left to Livewire.
     */
    final public static function isBrowserWritable(string $property): bool
    {
        return $property === 'value' || ! property_exists(self::class, $property);
    }

    /**
     * The base Eloquent query for the dropdown. This is the authorization boundary:
     * whatever it returns can be listed by anyone who can load the page.
     *
     * @return Builder<covariant Model>
     */
    abstract protected function builder(): Builder;

    /**
     * Configure the fields, search behaviour and limits. Runs on every load.
     */
    abstract protected function configure(): void;

    /**
     * Map the loaded models to options. Items must use the keys "id" and "name".
     *
     * @param  Collection<int, covariant Model>  $collection
     * @return array<int, array<string, mixed>>
     */
    protected function map(Collection $collection): array
    {
        $valueField = $this->getValueField(true);
        $labelField = $this->getLabelField(true);

        return $collection->map(fn (Model $item): array => [
            'id' => $item->{$valueField},
            'name' => $item->{$labelField},
        ])->values()->all();
    }

    /**
     * Render a Blade view to use as an option's "html" (or "item_html") key in map().
     *
     * @param  view-string  $view
     * @param  array<string, mixed>  $data
     */
    protected function optionHtml(string $view, array $data = []): string
    {
        return view($view, $data)->render();
    }

    /**
     * Replace the default search. Override for scopes, full-text search or relations.
     * The term arrives already trimmed to MAX_SEARCH_LENGTH characters.
     *
     * @param  Builder<covariant Model>  $query
     * @return Builder<covariant Model>
     */
    protected function search(Builder $query, string $search): Builder
    {
        $connection = $query->getModel()->getConnection();
        $grammar = $connection->getQueryGrammar();
        $driver = $connection->getDriverName();

        // "!" escapes wildcards the same way on every database; "[" is one on SQL Server.
        $term = str_replace(['!', '%', '_', '['], ['!!', '!%', '!_', $driver === 'sqlsrv' ? '![' : '['], $search);
        $pattern = ($this->search_from_start ? '' : '%').$term.'%';

        $jsonFields = $this->jsonSearchFields($query->getModel());

        return $query->where(function (Builder $query) use ($grammar, $driver, $pattern, $jsonFields): void {
            foreach ($this->getSearchField() as $field) {
                $column = $grammar->wrap($field);

                if (in_array($field, $jsonFields, true)) {
                    // JSON_SEARCH looks at the values only, never at the keys or the JSON punctuation.
                    $query->orWhereRaw(
                        "if(json_valid({$column}), json_search(lower({$column}), 'one', lower(?), '!') is not null, {$column} like ? escape '!')",
                        [$pattern, $pattern],
                    );

                    continue;
                }

                $query->orWhereRaw(match (true) {
                    // PostgreSQL's LIKE is case-sensitive; the other databases follow the collation.
                    $driver === 'pgsql' => "{$column}::text ilike ? escape '!'",
                    // A value taken out of a JSON column has a binary collation on MySQL and MariaDB.
                    $this->isMysql($driver) && str_contains($field, '->') => "lower({$column}) like lower(?) escape '!'",
                    default => "{$column} like ? escape '!'",
                }, [$pattern]);
            }
        });
    }

    public function mount(): void
    {
        $this->multiple = $this->toBoolean($this->multiple);
    }

    public function render(): View
    {
        $this->configure();

        $name = $this->resolveName();
        $options = $this->initialOptions();

        return view('wire-tomselect::search', [
            'select_id' => Str::replace('.', '_', $name),
            'is_disabled' => $this->toBoolean($this->disabled),
            'options' => $options,
            'tomselect_config' => [...$this->tomselectConfig($name), 'options' => $options],
        ]);
    }

    /**
     * Return the options matching the term, or the default list for an empty one.
     *
     * Runs in parallel with other requests, so it must not change any state.
     *
     * @return array<int, array<string, mixed>>
     */
    #[Json]
    public function searchBuilder(?string $search = null): array
    {
        $this->configure();

        $search = mb_substr(trim((string) $search), 0, static::MAX_SEARCH_LENGTH);

        if (! $this->searchable || $search === '' || mb_strlen($search) < (int) config('wire-tomselect.min_search_length', 1)) {
            return $this->defaultOptions();
        }

        return $this->map($this->limited($this->search($this->builder(), $search))->get());
    }

    /**
     * Return the options of the given ids, as far as builder() allows them.
     *
     * @param  array<mixed>  $ids
     * @return array<int, array<string, mixed>>
     */
    #[Json]
    public function baseMapWithIds(array $ids): array
    {
        $this->configure();

        $ids = $this->sanitizeIds($ids);

        return $ids === [] ? [] : $this->map($this->findByIds($ids));
    }

    /**
     * The options to start with: the default list plus the selected ones outside of it.
     *
     * @internal Called by the package's lifecycle hooks. Not callable from the browser.
     *
     * @return array<int, array<string, mixed>>
     */
    final public function initialOptions(): array
    {
        $this->configure();

        if ($this->load_on_focus) {
            return $this->selectedOptions();
        }

        $options = $this->defaultOptions();
        $loaded = array_map(fn (array $option): string => (string) $option['id'], $options);
        $missing = array_values(array_filter(
            $this->selectedIds(),
            fn (int|string|float $id): bool => ! in_array((string) $id, $loaded, true),
        ));

        return $missing === [] ? $options : [...$options, ...$this->map($this->findByIds($missing))];
    }

    /**
     * The options of the selected value only.
     *
     * @internal Called by the package's lifecycle hooks. Not callable from the browser.
     *
     * @return array<int, array<string, mixed>>
     */
    final public function selectedOptions(): array
    {
        return $this->baseMapWithIds($this->selectedIds());
    }

    /**
     * Names of the properties marked #[Reactive] on the concrete class.
     *
     * @internal Not callable from the browser.
     *
     * @return array<int, string>
     */
    final public function getReactiveProps(): array
    {
        return self::$reactivePropertyCache[static::class] ??= array_values(array_map(
            fn (ReflectionProperty $property): string => $property->getName(),
            array_filter(
                (new ReflectionClass($this))->getProperties(ReflectionProperty::IS_PUBLIC),
                fn (ReflectionProperty $property): bool => $property->getAttributes(Reactive::class) !== [],
            ),
        ));
    }

    /**
     * Reactive properties the options may depend on. Those declared here only affect the field itself.
     *
     * @internal Not callable from the browser.
     *
     * @return array<int, string>
     */
    final public function getOptionProps(): array
    {
        return array_values(array_filter(
            $this->getReactiveProps(),
            fn (string $property): bool => ! property_exists(self::class, $property),
        ));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function defaultOptions(): array
    {
        $query = $this->limited($this->builder());
        $key = $this->queryKey($query);
        $load = fn (): array => $this->map(app(QueryMemo::class)->remember($key, fn (): Collection => $query->get()));

        return $this->cache_seconds > 0
            ? Cache::remember('wire-tomselect:'.hash('xxh128', $key.'|'.$this->cache_scope.'|'.app()->getLocale()), $this->cache_seconds, $load)
            : $load();
    }

    /**
     * Identifies a list by what is actually asked of the database, plus the subclass's own
     * public properties, since eager loads and map() may depend on those.
     *
     * @param  Builder<covariant Model>  $query
     */
    private function queryKey(Builder $query): string
    {
        $own = array_filter(
            $this->all(),
            fn (string $property): bool => ! property_exists(self::class, $property),
            ARRAY_FILTER_USE_KEY,
        );

        return hash('xxh128', serialize([
            static::class,
            $query->getModel()->getConnection()->getName(),
            $query->toSql(),
            array_map(fn (mixed $binding): string => json_encode($binding) ?: '', $query->getBindings()),
            json_encode($own),
        ]));
    }

    /**
     * Apply the default order and the option limit where builder() sets none.
     *
     * @param  Builder<covariant Model>  $query
     * @return Builder<covariant Model>
     */
    private function limited(Builder $query): Builder
    {
        if (! $query->getQuery()->orders) {
            $query->orderBy($this->getLabelField());
        }

        if (! $query->getQuery()->limit) {
            $query->limit($this->optionLimit());
        }

        return $query;
    }

    private function optionLimit(): int
    {
        $requested = $this->max_options > 0
            ? $this->max_options
            : ($this->configured_max_options ?? max(1, (int) config('wire-tomselect.max_options', 20)));

        return min($requested, $this->optionCeiling());
    }

    private function optionCeiling(): int
    {
        return max(1, (int) config('wire-tomselect.max_options_limit', 100));
    }

    /**
     * @param  array<int, int|string|float>  $ids
     * @return Collection<int, covariant Model>
     */
    private function findByIds(array $ids): Collection
    {
        $query = $this->builder();
        $ids = $this->idsForKeyType($query->getModel(), $ids);

        return $ids === [] ? new Collection : $query->whereIn($this->getValueField(), $ids)->get();
    }

    /**
     * Drop ids the key column cannot hold. PostgreSQL raises an error for them, and
     * MySQL would turn "5abc" into 5.
     *
     * @param  array<int, int|string|float>  $ids
     * @return array<int, int|string|float>
     */
    private function idsForKeyType(Model $model, array $ids): array
    {
        if ($this->getValueField(true) !== $model->getKeyName()) {
            return $ids;
        }

        if ($model->getKeyType() === 'int') {
            return array_values(array_filter(
                array_map(fn (int|string|float $id): int|false => filter_var($id, FILTER_VALIDATE_INT), $ids),
                fn (int|false $id): bool => $id !== false,
            ));
        }

        if (in_array(HasUuids::class, class_uses_recursive($model), true)) {
            return array_values(array_filter($ids, fn (int|string|float $id): bool => Str::isUuid($id)));
        }

        return $ids;
    }

    /**
     * The search fields stored in a JSON column on MySQL or MariaDB. Those columns have a binary
     * collation, so LIKE is case-sensitive on them. Reads the schema, because a cast does not
     * tell: translated names may just as well live in an ordinary text column.
     *
     * @return array<int, string>
     */
    private function jsonSearchFields(Model $model): array
    {
        $connection = $model->getConnection();

        if (! $connection instanceof MySqlConnection) {
            return [];
        }

        $isMaria = $connection->isMaria();
        $jsonColumns = [];

        return array_values(array_filter($this->getSearchField(), function (string $field) use ($connection, $model, $isMaria, &$jsonColumns): bool {
            $table = str_contains($field, '.') ? Str::beforeLast($field, '.') : $model->getTable();

            $jsonColumns[$table] ??= array_column(array_filter(
                $connection->getSchemaBuilder()->getColumns($table),
                // MariaDB's JSON type is an alias of LONGTEXT with a binary collation.
                fn (array $column): bool => $column['type_name'] === 'json'
                    || ($isMaria && $column['type_name'] === 'longtext' && $column['collation'] === 'utf8mb4_bin'),
            ), 'name');

            return in_array(Str::afterLast($field, '.'), $jsonColumns[$table], true);
        }));
    }

    private function isMysql(string $driver): bool
    {
        return in_array($driver, ['mysql', 'mariadb'], true);
    }

    /**
     * Settings handed to the Alpine component in the view.
     *
     * @return array<string, mixed>
     */
    protected function tomselectConfig(string $name): array
    {
        return [
            'name' => $name,
            'searchable' => $this->searchable,
            'loadOnFocus' => $this->load_on_focus,
            'removeButton' => $this->is_remove_button || $this->multiple === true,
            'createEvent' => $this->create_event,
            'createLoad' => $this->create_load_component
                ? array_map(trim(...), explode(',', $this->create_load_component))
                : [],
            'loadThrottle' => (int) config('wire-tomselect.load_throttle', 300),
            'minSearchLength' => (int) config('wire-tomselect.min_search_length', 1),
            'messages' => [
                'empty' => __('No results found'),
                'failed' => __('Could not load the options. Please try again.'),
            ],
        ];
    }

    /**
     * Fall back to the parent's wire:model property when no name attribute was given.
     */
    private function resolveName(): string
    {
        if (blank($this->name)) {
            $this->name = (string) (array_key_first(store($this)->get('bindings', [])) ?? '');
        }

        if (blank($this->name)) {
            throw new InvalidArgumentException(sprintf('[%s] requires a unique "name" attribute or a wire:model binding.', static::class));
        }

        return $this->name;
    }

    /**
     * The currently selected ids as a flat list.
     *
     * @return array<int, int|string|float>
     */
    private function selectedIds(): array
    {
        return $this->sanitizeIds(is_array($this->value) ? $this->value : [$this->value]);
    }

    /**
     * Keep only scalar, non-empty ids, and never more than the option ceiling.
     * Ids come from the browser (the bound value or a baseMapWithIds() call).
     *
     * @param  array<mixed>  $ids
     * @return array<int, int|string|float>
     */
    private function sanitizeIds(array $ids): array
    {
        $ids = array_filter($ids, fn (mixed $id): bool => (is_int($id) || is_float($id) || is_string($id)) && $id !== '');

        return array_slice(array_values(array_unique($ids, SORT_REGULAR)), 0, $this->optionCeiling());
    }

    private function toBoolean(mixed $value): bool
    {
        return is_bool($value) ? $value : filter_var($value, FILTER_VALIDATE_BOOL);
    }
}
