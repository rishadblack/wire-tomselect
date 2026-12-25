<?php

namespace Rishadblack\WireTomselect\Support;

use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * Remembers the default option lists loaded during one request, so that a page with
 * thirty identical dropdowns runs one query. Flushed by the service provider when
 * Livewire finishes the request, which also covers Octane workers.
 */
final class QueryMemo
{
    /** @var array<string, Collection<int, Model>> */
    private array $results = [];

    /**
     * @param  Closure(): Collection<int, Model>  $load
     * @return Collection<int, Model>
     */
    public function remember(string $key, Closure $load): Collection
    {
        return $this->results[$key] ??= $load();
    }

    public function flush(): void
    {
        $this->results = [];
    }
}
