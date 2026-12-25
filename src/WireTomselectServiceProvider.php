<?php

namespace Rishadblack\WireTomselect;

use Illuminate\Support\ServiceProvider;
use Livewire\Features\SupportTesting\Testable;
use Rishadblack\WireTomselect\Support\ComponentLifecycle;
use Rishadblack\WireTomselect\Support\QueryMemo;

class WireTomselectServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/wire-tomselect.php', 'wire-tomselect');

        $this->app->scoped(QueryMemo::class);
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'wire-tomselect');

        ComponentLifecycle::register();

        if ($this->app->runningUnitTests()) {
            $this->registerTestingHelper();
        }

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/wire-tomselect.php' => config_path('wire-tomselect.php'),
            ], 'wire-tomselect-config');

            $this->publishes([
                __DIR__.'/../resources/views' => resource_path('views/vendor/wire-tomselect'),
            ], 'wire-tomselect-views');
        }
    }

    /**
     * Livewire::test(CitySelect::class, [...])->tomSelectOptions() returns the options the last
     * request sent to the browser: a search result, an update, or the first render.
     */
    private function registerTestingHelper(): void
    {
        Testable::macro('tomSelectOptions', function (): array {
            /** @var Testable<SearchComponent> $this */
            $effects = $this->effects;

            return $effects['returns'][0]
                ?? $effects['tomselect']['options']
                ?? $effects['tomselect']['selected']
                ?? $this->viewData('options');
        });
    }
}
