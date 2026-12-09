<?php

use App\Models\Product;
use App\Models\Setting;
use Illuminate\Support\Facades\DB;

test('security headers are sent on every page', function () {
    $response = $this->get('/');

    $response->assertHeader('X-Frame-Options', 'SAMEORIGIN')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');

    expect($response->headers->get('Content-Security-Policy'))
        ->toContain("frame-ancestors 'self'")
        ->toContain("object-src 'none'");
});

test('admin pages are never cached', function () {
    $cache = $this->actingAs(owner())->get('/admin')->assertOk()->headers->get('Cache-Control');

    expect($cache)->toContain('no-store')->toContain('private');
});

test('forgot password is rate limited', function () {
    foreach (range(1, 5) as $i) {
        $this->post(route('password.email'), ['email' => 'x@example.com'])->assertStatus(302);
    }

    $this->post(route('password.email'), ['email' => 'x@example.com'])->assertStatus(429);
});

test('login is rate limited', function () {
    foreach (range(1, 5) as $i) {
        $this->post(route('login.store'), ['email' => 'x@example.com', 'password' => 'wrong']);
    }

    $this->post(route('login.store'), ['email' => 'x@example.com', 'password' => 'wrong'])->assertStatus(429);
});

test('settings groups are memoized per key and refreshed after save', function () {
    expect(Setting::group('store')['currency'])->toBe('MAD')
        ->and(Setting::group('taxes'))->toHaveKey('rate');

    Setting::put('taxes', ['rate' => 10, 'prices_include_tax' => false]);

    expect(Setting::get('taxes.rate'))->toBe(10)
        ->and(Setting::get('store.currency'))->toBe('MAD');
});

test('settings are read once per request', function () {
    DB::enableQueryLog();
    $this->actingAs(owner())->get('/admin')->assertOk();

    $settingQueries = collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], '`settings`'));
    expect($settingQueries->count())->toBeLessThanOrEqual(1);
});

test('product list runs a bounded number of queries', function () {
    Product::factory()->count(30)->withVariant()->create();
    $user = staff(['products']);

    DB::enableQueryLog();
    $this->actingAs($user)->get(route('admin.products.index'))->assertOk();

    expect(count(DB::getQueryLog()))->toBeLessThan(20);
});
