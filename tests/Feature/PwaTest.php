<?php

use App\Models\User;
use App\Services\Pluggy\FakePluggyClient;
use App\Services\Pluggy\PluggyClient;

test('the manifest is valid and every icon exists', function () {
    $manifest = json_decode((string) file_get_contents(public_path('manifest.webmanifest')), true, flags: JSON_THROW_ON_ERROR);

    expect($manifest)->toMatchArray([
        'name' => 'BuggCoin',
        'start_url' => '/dashboard',
        'display' => 'standalone',
        'lang' => 'pt-BR',
    ]);

    foreach ($manifest['icons'] as $icon) {
        expect(public_path(ltrim($icon['src'], '/')))->toBeFile();
    }

    expect(collect($manifest['icons'])->pluck('purpose'))->toContain('maskable');
});

test('the service worker and offline page are served from public', function () {
    expect(public_path('sw.js'))->toBeFile()
        ->and(public_path('offline.html'))->toBeFile()
        // Financial pages are never cached: navigations go to the network.
        ->and((string) file_get_contents(public_path('sw.js')))->toContain("request.mode === 'navigate'");
});

test('every page links the manifest', function () {
    $this->get('/login')->assertOk()
        ->assertSee('<link rel="manifest" href="/manifest.webmanifest">', false)
        ->assertSee('<meta name="theme-color" content="#111612">', false);
});

test('demo data is flagged and kept out of search engines', function () {
    config()->set('services.pluggy.fake', true);
    $this->actingAs(User::factory()->create());

    $this->get('/dashboard')
        ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
        ->assertInertia(fn ($page) => $page->where('demo', true));
});

test('the simulated Pluggy may run in the demo environment, never in production', function () {
    config()->set('services.pluggy.fake', true);

    app()->detectEnvironment(fn () => 'demo');
    expect(app(PluggyClient::class))->toBeInstanceOf(FakePluggyClient::class);

    app()->detectEnvironment(fn () => 'production');
    expect(fn () => app(PluggyClient::class))->toThrow(RuntimeException::class);
});
