<?php

use App\Livewire\Admin\Settings\Google;
use App\Models\Integration;
use App\Models\Page;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Setting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

function connectGoogle(): Integration
{
    config(['services.google.client_id' => 'cid.apps.googleusercontent.com', 'services.google.client_secret' => 'gsecret']);
    $account = Integration::for('google');
    $account->fill(['credentials' => ['refresh_token' => 'refresh-1'], 'account_name' => 'owner@gmail.com', 'connected_at' => now()])->save();

    return $account;
}

test('robots.txt and the sitemap list the public store, and close it when private', function () {
    $product = Product::factory()->withVariant()->create(['slug' => 'caftan-brode']);
    Product::factory()->draft()->withVariant()->create(['slug' => 'brouillon']);
    Page::factory()->create(['slug' => 'a-propos']);
    Page::factory()->create(['slug' => 'cachee', 'is_published' => false]);

    $this->get('/robots.txt')->assertOk()->assertSee('Disallow: /admin')->assertSee('Sitemap: '.route('seo.sitemap'));
    $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
        ->assertSee(route('products.show', 'caftan-brode'))->assertSee(route('pages.show', 'a-propos'))
        ->assertDontSee('brouillon')->assertDontSee('cachee');

    Setting::put('storefront', [...Setting::group('storefront'), 'visibility' => 'private']);
    $this->get('/robots.txt')->assertSee("Disallow: /\n", false)->assertDontSee('Sitemap');
    $this->get('/sitemap.xml')->assertNotFound();
});

test('the Google Shopping feed needs its key and lists every variant with price, sale price and stock', function () {
    Setting::put('google', [...Setting::group('google'), 'feed_key' => 'cle-secrete-123']);
    $product = Product::factory()->create(['title' => 'Babouches', 'vendor' => 'Atelier Fès', 'slug' => 'babouches']);
    $small = ProductVariant::factory()->for($product)->create(['option1' => '38', 'price' => 25000, 'compare_at_price' => 30000, 'barcode' => '6111234567890', 'position' => 1]);
    $small->forceFill(['stock' => 4])->save();
    $big = ProductVariant::factory()->for($product)->create(['option1' => '42', 'price' => 25000, 'position' => 2]);
    Product::factory()->draft()->withVariant()->create(['title' => 'Pas en ligne']);

    $this->get('/feeds/google-shopping.xml')->assertNotFound();
    $this->get('/feeds/google-shopping.xml?cle=mauvaise')->assertNotFound();

    $xml = $this->get('/feeds/google-shopping.xml?cle=cle-secrete-123')->assertOk()->getContent();
    $feed = simplexml_load_string($xml);
    $items = $feed->channel->item;
    $g = fn ($item) => $item->children('http://base.google.com/ns/1.0');

    expect(count($items))->toBe(2)
        ->and((string) $g($items[0])->id)->toBe((string) $small->id)
        ->and((string) $g($items[0])->item_group_id)->toBe((string) $product->id)
        ->and((string) $g($items[0])->price)->toBe('300.00 MAD')
        ->and((string) $g($items[0])->sale_price)->toBe('250.00 MAD')
        ->and((string) $g($items[0])->availability)->toBe('in_stock')
        ->and((string) $g($items[0])->gtin)->toBe('6111234567890')
        ->and((string) $g($items[0])->brand)->toBe('Atelier Fès')
        ->and((string) $g($items[0])->link)->toBe(route('products.show', 'babouches').'?variante='.$small->id)
        ->and((string) $g($items[1])->availability)->toBe('out_of_stock')
        ->and((string) $g($items[1])->price)->toBe('250.00 MAD')
        ->and($xml)->not->toContain('Pas en ligne');

    // The link opens the same variant.
    $this->get(route('products.show', 'babouches').'?variante='.$big->id)->assertOk()->assertSee('value="'.$big->id.'"', false);
});

test('the settings save the tags, which the store then shows with its events', function () {
    $user = staff(['settings']);
    Livewire::actingAs(staff(['orders']))->test(Google::class)->assertForbidden();

    Livewire::actingAs($user)->test(Google::class)
        ->assertSee('Se connecter avec Google')->assertSee('search.google.com/search-console')
        ->set('gaId', 'UA-1234')->call('save')->assertHasErrors('gaId')
        ->set('gaId', 'g-ab12cd34ef')
        ->set('gtmId', 'gtm-ab12cd3')
        ->set('verification', '<meta name="google-site-verification" content="Abc_123-verification" />')
        ->call('save')->assertHasNoErrors()
        ->assertSet('verification', 'Abc_123-verification');

    expect(Setting::group('google'))->toMatchArray(['ga_id' => 'G-AB12CD34EF', 'gtm_id' => 'GTM-AB12CD3', 'verification' => 'Abc_123-verification'])
        ->and(Setting::get('google.feed_key'))->toHaveLength(32);

    $product = Product::factory()->withVariant(15000)->create(['slug' => 'tajine']);
    $page = $this->get(route('products.show', 'tajine'))->assertOk()
        ->assertSee('<meta name="google-site-verification" content="Abc_123-verification">', false)
        ->assertSee('https://www.googletagmanager.com/gtag/js?id=G-AB12CD34EF', false)
        ->assertSee('googletagmanager.com/ns.html?id=GTM-AB12CD3', false)
        ->assertSee("gtag('event', 'view_item'", false)
        ->assertSee('\u0022price\u0022:150', false);
    expect($page->headers->get('Content-Security-Policy'))->toContain('https://www.googletagmanager.com');

    $this->get(route('search', ['q' => 'tajine']))->assertSee('\u0022search_term\u0022:\u0022tajine\u0022', false);

    Livewire::actingAs($user)->test(Google::class)->set('trackEcommerce', false)->call('save');
    $this->get(route('products.show', 'tajine'))->assertDontSee('view_item');
});

test('« Se connecter avec Google » signs in through the popup and keeps the token encrypted', function () {
    $this->actingAs(owner());
    $this->get(route('admin.settings.google.connect'))->assertNotFound(); // no OAuth client yet

    config(['services.google.client_id' => 'cid.apps.googleusercontent.com', 'services.google.client_secret' => 'gsecret']);
    Http::fake([
        'oauth2.googleapis.com/token' => Http::response(['access_token' => 'access-1', 'refresh_token' => 'refresh-xyz', 'expires_in' => 3599]),
        'openidconnect.googleapis.com/v1/userinfo' => Http::response(['email' => 'owner@gmail.com']),
    ]);

    Livewire::test(Google::class)->assertSee('data-login-url="'.e(route('admin.settings.google.connect', ['popup' => 1])).'"', false);
    $location = (string) $this->get(route('admin.settings.google.connect', ['popup' => 1]))->headers->get('Location');
    expect($location)->toStartWith('https://accounts.google.com/o/oauth2/v2/auth?')
        ->toContain('access_type=offline')->toContain(urlencode('https://www.googleapis.com/auth/webmasters'));

    $this->get(route('admin.settings.google.callback', ['state' => 'mauvais', 'code' => 'c']))->assertSee('La connexion a expiré');
    expect(Integration::for('google')->isConnected())->toBeFalse();

    $this->get(route('admin.settings.google.connect', ['popup' => 1]));
    $this->get(route('admin.settings.google.callback', ['state' => session('google_connect.state'), 'code' => 'code-1']))
        ->assertOk()->assertSee('Compte Google connecté')->assertSee('integration-connected', false);

    $account = Integration::for('google');
    expect($account->isConnected())->toBeTrue()
        ->and($account->account_name)->toBe('owner@gmail.com')
        ->and($account->credential('refresh_token'))->toBe('refresh-xyz')
        ->and(DB::table('integrations')->value('credentials'))->not->toContain('refresh-xyz');

    Livewire::test(Google::class)->assertSee('owner@gmail.com')->assertSee('Valider le site et envoyer le sitemap')
        ->call('disconnect');
    expect(Integration::for('google')->isConnected())->toBeFalse();
});

test('one click validates the site, adds it to Search Console and sends the sitemap', function () {
    connectGoogle();
    $site = rawurlencode(rtrim(config('app.url'), '/').'/');
    Http::fake([
        'oauth2.googleapis.com/token' => Http::response(['access_token' => 'access-1', 'expires_in' => 3599]),
        'www.googleapis.com/siteVerification/v1/token' => Http::response(['method' => 'META', 'token' => '<meta name="google-site-verification" content="Tok_abcdef12345" />']),
        'www.googleapis.com/siteVerification/v1/webResource*' => Http::response(['id' => 'x']),
        "www.googleapis.com/webmasters/v3/sites/{$site}/sitemaps/*" => Http::response(),
        "www.googleapis.com/webmasters/v3/sites/{$site}" => Http::response(),
    ]);

    Livewire::actingAs(owner())->test(Google::class)->call('verifySite')
        ->assertSet('googleError', null)->assertSet('verification', 'Tok_abcdef12345')->assertSee('Site validé');

    expect(Setting::get('google.verification'))->toBe('Tok_abcdef12345')->and(Setting::get('google.site_verified_at'))->not->toBeNull();
    Http::assertSent(fn ($r) => str_contains($r->url(), '/sitemaps/'.rawurlencode(route('seo.sitemap'))) && $r->method() === 'PUT');
});

test('a site Google cannot reach keeps the tag and says why', function () {
    connectGoogle();
    Http::fake([
        'oauth2.googleapis.com/token' => Http::response(['access_token' => 'access-1', 'expires_in' => 3599]),
        'www.googleapis.com/siteVerification/v1/token' => Http::response(['token' => '<meta name="google-site-verification" content="Tok_abcdef12345" />']),
        'www.googleapis.com/siteVerification/v1/webResource*' => Http::response(['error' => ['code' => 400]], 400),
    ]);

    Livewire::actingAs(owner())->test(Google::class)->call('verifySite')
        ->assertSee('elle doit être en ligne et publique')->assertSet('verification', 'Tok_abcdef12345');
    expect(Setting::get('google.site_verified_at'))->toBeNull();
});

test('the Analytics ID is chosen from the connected account', function () {
    connectGoogle();
    Http::fake([
        'oauth2.googleapis.com/token' => Http::response(['access_token' => 'access-1', 'expires_in' => 3599]),
        'analyticsadmin.googleapis.com/v1beta/accountSummaries*' => Http::response(['accountSummaries' => [
            ['propertySummaries' => [['property' => 'properties/123', 'displayName' => 'Ma Boutique']]],
        ]]),
        'analyticsadmin.googleapis.com/v1beta/properties/123/dataStreams' => Http::response(['dataStreams' => [
            ['displayName' => 'Site web', 'webStreamData' => ['measurementId' => 'G-XYZ98765']],
            ['displayName' => 'App Android'],
        ]]),
    ]);

    Livewire::actingAs(owner())->test(Google::class)->call('loadStreams')
        ->assertSet('gaId', 'G-XYZ98765')->assertSee('Ma Boutique · Site web (G-XYZ98765)')
        ->call('chooseStream', 'G-AUTRE111')->assertSet('gaId', 'G-XYZ98765'); // not in the list
});
