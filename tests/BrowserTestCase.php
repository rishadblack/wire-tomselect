<?php

namespace Rishadblack\WireTomselect\Tests;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Rishadblack\WireTomselect\Tests\Fixtures\Browser\FlakyUserSelect;
use Rishadblack\WireTomselect\Tests\Fixtures\Browser\FocusUserSelect;
use Rishadblack\WireTomselect\Tests\Fixtures\Browser\MemberSelect;
use Rishadblack\WireTomselect\Tests\Fixtures\Browser\OtherPage;
use Rishadblack\WireTomselect\Tests\Fixtures\Browser\SearchPage;
use Rishadblack\WireTomselect\Tests\Fixtures\User;

abstract class BrowserTestCase extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Livewire::component('browser.search-page', SearchPage::class);
        Livewire::component('browser.other-page', OtherPage::class);
        Livewire::component('browser.flaky-user-select', FlakyUserSelect::class);
        Livewire::component('browser.focus-user-select', FocusUserSelect::class);
        Livewire::component('browser.member-select', MemberSelect::class);

        foreach (['Amy' => 1, 'Bob' => 2, 'Cat' => 1, 'slow Sam' => 1, 'fail Fay' => 1, 'Zz Hidden' => 1] as $name => $country) {
            User::create(['name' => $name, 'email' => str_replace(' ', '', strtolower($name)).'@example.com', 'country_id' => $country]);
        }
    }

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('cache.default', 'array');
        $app['config']->set('app.debug', true);
    }

    protected function defineRoutes($router): void
    {
        Route::get('/wire-tomselect.js', fn () => response(
            (string) file_get_contents(__DIR__.'/Browser/dist/wire-tomselect.js'),
            200,
            ['Content-Type' => 'text/javascript'],
        ));

        Route::middleware('web')->get('/pages/{page}', fn (string $page) => Blade::render(<<<'BLADE'
            <!DOCTYPE html>
            <html>
            <head>
                <title>{{ $page }}</title>
                <script>
                    window.requests = [];
                    const send = window.fetch;
                    window.fetch = (url, options) => {
                        if (options?.body && String(options.body).includes('snapshot')) {
                            window.requests.push(JSON.parse(options.body).components.length);
                            window.requestedAt = performance.now();
                        }
                        const response = send(url, options);
                        // Tests set window.delay to keep a response in flight for a known time.
                        return window.delay ? response.then((r) => new Promise((done) => setTimeout(() => done(r), window.delay))) : response;
                    };
                </script>
                @unless (request('late'))
                    <script type="module" src="/wire-tomselect.js"></script>
                @endunless
            </head>
            <body>
                <a href="/pages/other-page" wire:navigate>Other page</a>
                @livewire('browser.'.$page)
                @if ($page === 'search-page')
                    @livewire('browser.other-page')
                @endif
            </body>
            </html>
            BLADE, ['page' => $page]));
    }
}
