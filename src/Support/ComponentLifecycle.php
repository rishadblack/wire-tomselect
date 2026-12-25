<?php

namespace Rishadblack\WireTomselect\Support;

use Closure;
use Livewire\Component;
use Livewire\Exceptions\MethodNotFoundException;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Mechanisms\HandleComponents\ComponentContext;
use Rishadblack\WireTomselect\SearchComponent;

use function Livewire\after;
use function Livewire\before;
use function Livewire\on;
use function Livewire\store;

/**
 * What a dropdown needs from Livewire's request cycle: a boundary for browser input,
 * no re-render after the first one, and options sent down only when the browser lacks them.
 */
final class ComponentLifecycle
{
    /** Name of both the snapshot memo and the effect read by the Alpine component. */
    private const string KEY = 'tomselect';

    public static function register(): void
    {
        on('call', self::guardCall(...));
        before('update', self::guardUpdate(...));
        on('hydrate', self::hydrate(...));
        after('dehydrate', self::dehydrate(...));
        on('flush-state', fn () => app(QueryMemo::class)->flush());
    }

    /**
     * Livewire lets the browser call any public method, and a subclass may declare the
     * configuration methods as public.
     */
    private static function guardCall(Component $component, string $method): void
    {
        if ($component instanceof SearchComponent && ! $component::isBrowserCallable($method)) {
            throw new MethodNotFoundException($method);
        }
    }

    /**
     * A subclass that redeclares a property loses its #[Locked] attribute. Reactive
     * properties are updated by the parent, and Livewire refuses browser writes to them.
     */
    private static function guardUpdate(Component $component, string $path): ?Closure
    {
        if (! $component instanceof SearchComponent) {
            return null;
        }

        $property = explode('.', $path, 2)[0];

        if ($property === 'value') {
            // Runs before Livewire replaces the value with the parent's, if it does.
            return function () use ($component): void {
                store($component)->set('tomselect.browser-value', self::fingerprint($component->value));
            };
        }

        if (! $component::isBrowserWritable($property) && ! in_array($property, $component->getReactiveProps(), true)) {
            throw new CannotUpdateLockedPropertyException($property);
        }

        return null;
    }

    /**
     * Everything the browser needs after the first render travels as an effect, and
     * the markup sits under wire:ignore, so rendering again would only cost time.
     *
     * @param  array<string, mixed>  $memo
     */
    private static function hydrate(Component $component, array $memo): void
    {
        if (! $component instanceof SearchComponent || ! isset($memo[self::KEY])) {
            return;
        }

        store($component)->set('tomselect.known', $memo[self::KEY]);
        $component->skipRender();
    }

    private static function dehydrate(Component $component, ComponentContext $context): void
    {
        // A lazy placeholder has no options yet; it mounts in a later request.
        if (! $component instanceof SearchComponent || store($component)->get('isLazyLoadMounting') === true) {
            return;
        }

        $props = [];

        foreach ($component->getOptionProps() as $prop) {
            $props[$prop] = $component->{$prop};
        }

        $current = ['value' => self::fingerprint($component->value), 'props' => self::fingerprint($props)];
        $known = store($component)->get('tomselect.known');

        if ($known !== null && $current !== $known) {
            if ($current['props'] !== $known['props']) {
                $context->addEffect(self::KEY, ['options' => $component->initialOptions()]);
            } elseif ($current['value'] !== $known['value'] && $current['value'] !== store($component)->get('tomselect.browser-value')) {
                $context->addEffect(self::KEY, ['selected' => $component->selectedOptions()]);
            }
        }

        $context->addMemo(self::KEY, $current);

        // Livewire adds every child with this memo to each parent request. The binding itself
        // lives in the browser, so only dropdowns with reactive props need to come along.
        if ($component->getReactiveProps() === []) {
            unset($context->memo['bindings'], $context->memo['bindingsDirectives']);
        }
    }

    private static function fingerprint(mixed $value): string
    {
        // The browser sends ids as strings and "" for nothing; the parent usually holds integers and null.
        $normalize = fn (mixed $item): mixed => is_int($item) || is_float($item) ? (string) $item : ($item === '' ? null : $item);

        return hash('xxh32', json_encode(is_array($value) ? array_map($normalize, $value) : $normalize($value)) ?: '');
    }
}
