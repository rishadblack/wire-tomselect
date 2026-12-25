<?php

namespace Rishadblack\WireTomselect\Traits;

use InvalidArgumentException;

/**
 * The configuration API. Call these methods inside configure(): the values are rebuilt
 * on every request and never leave the server.
 */
trait ComponentHelpers
{
    /** Column used as the option value. May be table-prefixed ("users.id"). */
    protected string $value_field = 'id';

    /** Column used as the option label and the default ORDER BY. May be table-prefixed. */
    protected string $label_field = 'name';

    /** @var array<int, string> Columns matched while searching. */
    protected array $search_field = ['name'];

    protected bool $searchable = false;

    protected bool $search_from_start = false;

    protected bool $is_remove_button = false;

    protected bool $load_on_focus = false;

    protected ?int $configured_max_options = null;

    protected int $cache_seconds = 0;

    protected string $cache_scope = '';

    /**
     * Search on the server while the user types.
     */
    protected function isSearchable(): void
    {
        $this->searchable = true;
    }

    protected function getValueField(bool $onlyName = false): string
    {
        return $onlyName ? $this->returnNameOnly($this->value_field) : $this->value_field;
    }

    protected function setValueField(string $name): self
    {
        $this->value_field = $name;

        return $this;
    }

    protected function getLabelField(bool $onlyName = false): string
    {
        return $onlyName ? $this->returnNameOnly($this->label_field) : $this->label_field;
    }

    protected function setLabelField(string $name): self
    {
        $this->label_field = $name;

        return $this;
    }

    /**
     * @return array<int, string>
     */
    protected function getSearchField(bool $onlyName = false): array
    {
        return $onlyName ? array_map($this->returnNameOnly(...), $this->search_field) : $this->search_field;
    }

    /**
     * @param  array<int, string>  $fields
     */
    protected function setSearchField(array $fields = []): self
    {
        $this->search_field = array_values($fields);

        return $this;
    }

    /**
     * Match only values that start with the term. Lets the database use an ordinary index.
     */
    protected function searchFromStart(): self
    {
        $this->search_from_start = true;

        return $this;
    }

    protected function setMaxOptions(?int $max = null): self
    {
        if ($max !== null && $max > 0) {
            $this->configured_max_options = $max;
        }

        return $this;
    }

    protected function showRemoveButton(): self
    {
        $this->is_remove_button = true;

        return $this;
    }

    /**
     * Render with the selected options only and fetch the list when the dropdown gets focus.
     */
    protected function loadOnFocus(): self
    {
        $this->load_on_focus = true;

        return $this;
    }

    /**
     * Keep the default list in the application cache. Searches are never cached.
     *
     * The scope is mandatory because builder() is the authorization boundary: it must name
     * everything the list depends on, such as "team-{$teamId}". Use "public" only for lists
     * every visitor may see.
     */
    protected function cacheOptions(int $seconds, string $scope): self
    {
        if (blank($scope)) {
            throw new InvalidArgumentException(sprintf('[%s] cacheOptions() needs a scope that names who may see the options.', static::class));
        }

        $this->cache_seconds = max(0, $seconds);
        $this->cache_scope = $scope;

        return $this;
    }

    /**
     * Strip a table prefix: "users.name" becomes "name".
     */
    protected function returnNameOnly(string $value): string
    {
        return str_contains($value, '.') ? substr($value, strrpos($value, '.') + 1) : $value;
    }
}
