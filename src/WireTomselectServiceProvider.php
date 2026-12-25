<?php

namespace Rishadblack\WireTomselect;

use Illuminate\Support\ServiceProvider;
use Livewire\Component;
use Livewire\Exceptions\MethodNotFoundException;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;

use function Livewire\on;

class WireTomselectServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/wire-tomselect.php', 'wire-tomselect');
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'wire-tomselect');
        $this->guardInternalMethods();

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
     * Livewire lets the browser call any public method. The dropdown's configuration
     * and query methods are public for subclasses only, so refuse them here. A listener
     * also covers subclasses that override those methods as public.
     */
    protected function guardInternalMethods(): void
    {
        on('call', function (Component $component, string $method): void {
            if ($component instanceof SearchComponent && ! $component::isBrowserCallable($method)) {
                throw new MethodNotFoundException($method);
            }
        });

        // A subclass that redeclares a property loses its #[Locked] attribute. Reactive
        // properties are updated by the parent, and Livewire refuses browser writes to them.
        on('update', function (Component $component, string $path): void {
            $property = explode('.', $path, 2)[0];

            if ($component instanceof SearchComponent
                && ! $component::isBrowserWritable($property)
                && ! in_array($property, $component->getReactiveProps(), true)) {
                throw new CannotUpdateLockedPropertyException($property);
            }
        });
    }
}
