<?php

use Rishadblack\WireTomselect\Tests\Fixtures\User;

function control(string $name): string
{
    return "#{$name}_select-ts-control";
}

function opener(string $name): string
{
    return "#{$name}_class .ts-control";
}

function item(string $name): string
{
    return "#{$name}_class .ts-control .item";
}

function option(string $name, string $user): string
{
    return "#{$name}_class .ts-dropdown .option[data-value=\"".User::where('name', $user)->value('id').'"]';
}

it('searches on the server and writes the selection to the parent', function () {
    visit('/pages/search-page')
        ->type(control('user_id'), 'zzhidden@')
        ->click(option('user_id', 'Zz Hidden'))
        ->assertSeeIn(item('user_id'), 'Zz Hidden')
        ->assertScript('Number(Livewire.first().user_id)', User::where('name', 'Zz Hidden')->value('id'))
        ->assertNoJavaScriptErrors();
});

it('shows a failure instead of unrelated options and retries the same term', function () {
    $page = visit('/pages/search-page');

    $page->type(control('user_id'), 'fail')
        ->assertSeeIn('#user_id_class .ts-dropdown', 'Could not load')
        ->assertNotPresent(option('user_id', 'Amy'));

    $page->clear(control('user_id'))
        ->type(control('user_id'), 'fail')
        ->assertPresent(option('user_id', 'fail Fay'));
});

it('ignores a search that finishes after the dropdown was closed', function () {
    $page = visit('/pages/search-page');

    $page->script('window.delay = 800');
    $page->type(control('user_id'), 'slow')
        ->assertScript('window.requests.length', 1);
    $page->script("document.querySelector('#user_id_select').tomselect.close()");
    $page->wait(1.2)
        ->assertScript("document.querySelector('#user_id_select').tomselect.isOpen", false)
        ->click(opener('user_id'))
        ->assertPresent(option('user_id', 'Amy'))
        ->assertNotPresent(option('user_id', 'slow Sam'))
        ->assertNoJavaScriptErrors();
});

it('selects a value the parent assigns although it is not loaded', function () {
    visit('/pages/search-page')
        ->click('Pick hidden')
        ->assertSeeIn(item('user_id'), 'Zz Hidden')
        ->click('Clear')
        ->assertNotPresent(item('user_id'))
        ->assertNoJavaScriptErrors();
});

it('does not bring back a cleared value when an older lookup finishes', function () {
    $hidden = User::where('name', 'Zz Hidden')->value('id');
    $page = visit('/pages/search-page');

    $page->script('window.delay = 600');
    $page->script("Livewire.first().user_id = {$hidden}");
    $page->assertScript('window.requests.length', 1);
    $page->script('Livewire.first().user_id = null');
    $page->wait(1)
        ->assertNotPresent(item('user_id'))
        ->assertScript('Livewire.first().user_id', null)
        ->assertNoJavaScriptErrors();
});

it('keeps independent dropdowns out of parent requests', function () {
    visit('/pages/search-page')
        ->click('Increment')
        ->assertSeeIn('#count', '1')
        // The page itself and the dropdown with reactive props.
        ->assertScript('window.requests.at(-1)', 2)
        ->assertNoJavaScriptErrors();
});

it('reloads and selects a dependent dropdown in the parent request', function () {
    visit('/pages/search-page')
        ->click('Pick member')
        ->assertSeeIn(item('member_id'), 'Bob')
        ->assertScript('window.requests.length', 1)
        ->click(opener('member_id'))
        ->assertNotPresent(option('member_id', 'Amy'))
        ->assertNoJavaScriptErrors();
});

it('limits a full reset to the component that asked for it', function () {
    visit('/pages/search-page')
        ->click(opener('user_id'))->click(option('user_id', 'Amy'))
        ->click(opener('other_id'))->click(option('other_id', 'Bob'))
        ->click('Reset own')
        ->assertNotPresent(item('user_id'))
        ->assertSeeIn(item('other_id'), 'Bob')
        ->assertNoJavaScriptErrors();
});

it('forgets values pushed for a dropdown of a page that was left', function () {
    $page = visit('/pages/other-page');

    $page->script("window.dispatchEvent(new CustomEvent('tom_select_set_value', {detail: {fields: {user_id: {value: 77, options: {id: 77, name: 'Stale option'}}}}}))");
    $page->script("Livewire.navigate('/pages/search-page')");
    $page->assertPresent(control('user_id'))
        ->assertNotPresent(item('user_id'))
        ->assertNoJavaScriptErrors();
});

it('follows a reactive disabled state', function () {
    visit('/pages/search-page')
        ->assertNotPresent('#member_id_class .ts-wrapper.disabled')
        ->click('Toggle lock')
        ->assertPresent('#member_id_class .ts-wrapper.disabled')
        ->click('Toggle lock')
        ->assertNotPresent('#member_id_class .ts-wrapper.disabled')
        ->assertNoJavaScriptErrors();
});

it('starts when the script loads after livewire', function () {
    $page = visit('/pages/search-page?late=1');

    $page->script("import('/wire-tomselect.js')");
    $page->type(control('user_id'), 'bob@')
        ->click(option('user_id', 'Bob'))
        ->assertSeeIn(item('user_id'), 'Bob')
        ->assertScript('Number(Livewire.first().user_id)', User::where('name', 'Bob')->value('id'));
});

it('survives navigating away and back', function () {
    $page = visit('/pages/search-page');

    $page->click('Other page')->assertPathIs('/pages/other-page')->assertPresent(control('other_id'));
    $page->script('history.back()');
    $page->assertPathIs('/pages/search-page')
        ->type(control('user_id'), 'bob@')
        ->click(option('user_id', 'Bob'))
        ->assertSeeIn(item('user_id'), 'Bob')
        ->assertNoJavaScriptErrors();
});

it('fetches the list on focus when asked to', function () {
    visit('/pages/other-page')
        ->assertScript('window.requests.length', 0)
        ->click(opener('focus_id'))
        ->click(option('focus_id', 'Bob'))
        ->assertSeeIn(item('focus_id'), 'Bob')
        ->assertScript('window.requests.length', 1)
        ->assertNoJavaScriptErrors();
});

it('keeps every selected option of a multiple select while searching', function () {
    $page = visit('/pages/other-page');

    $page->click(opener('user_ids'))
        ->click(option('user_ids', 'Amy'))
        ->type(control('user_ids'), 'zzhidden@')
        ->click(option('user_ids', 'Zz Hidden'))
        ->assertSeeIn('#user_ids_class .ts-control', 'Amy')
        ->assertSeeIn('#user_ids_class .ts-control', 'Zz Hidden')
        ->assertScript('Livewire.first().user_ids.length', 2)
        ->assertNoJavaScriptErrors();
});

it('waits for the configured pause only once before searching', function () {
    $page = visit('/pages/search-page');

    $page->script("document.querySelector('#user_id_select-ts-control').addEventListener('input', () => { window.typedAt = performance.now() })");
    $page->type(control('user_id'), 'bob@')
        ->assertPresent(option('user_id', 'Bob'))
        ->assertScript('window.requestedAt - window.typedAt >= 290', true)
        ->assertScript('window.requestedAt - window.typedAt < 550', true);
});
