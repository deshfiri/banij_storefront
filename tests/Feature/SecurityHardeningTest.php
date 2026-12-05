<?php

use App\Models\Customer;
use App\Models\ProductReview;
use App\Services\LogoPalette;
use App\Support\Tracking;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Tests\Support\FakeErp;

/*
| Fixes from the platform audit: each test is the attack, and what now happens.
*/

it('keeps the /cc deploy hook off until a token is set, and refuses a wrong one', function () {
    config(['services.cc_token' => null]);
    $this->get('/cc/anything')->assertNotFound();

    config(['services.cc_token' => 'a-long-deploy-token-0123456789']);
    $this->get('/cc/wrong-token')->assertNotFound();
});

it('runs the deploy hook without ever replacing an APP_KEY that is already set', function () {
    config(['services.cc_token' => 'a-long-deploy-token-0123456789']);
    $ran = [];

    Artisan::shouldReceive('call')->andReturnUsing(function (string $command) use (&$ran): int {
        $ran[] = $command;

        return 0;
    });
    Artisan::shouldReceive('output')->andReturn('Nothing to migrate.');

    $this->get('/cc/a-long-deploy-token-0123456789')->assertOk()->assertSee('Nothing to migrate.');

    expect($ran)->toContain('optimize:clear')->toContain('migrate')->not->toContain('key:generate');
});

it('sets up a fresh install whose cache and sessions are kept in tables that do not exist yet', function () {
    config(['cache.default' => 'database', 'session.driver' => 'database', 'services.cc_token' => 'a-long-deploy-token-0123456789', 'storefront.migrate_token' => null]);
    Schema::dropIfExists('cache');
    Schema::dropIfExists('sessions');
    Cache::store('file')->flush();
    Artisan::shouldReceive('call')->andReturn(0);
    Artisan::shouldReceive('output')->andReturn('Migrated.');

    $this->get('/migrate')->assertOk()->assertSee('Migrated.');
    $this->get('/cc/a-long-deploy-token-0123456789')->assertOk()->assertSee('Migrated.');
});

it('takes the order link token out of every page address sent to an advertising platform', function () {
    expect(Tracking::withoutSecrets('https://shop.test/order/01ORDER?t=secret-token'))->toBe('https://shop.test/order/01ORDER')
        ->and(Tracking::withoutSecrets('https://shop.test/order/01ORDER?utm_source=fb&t=secret&x=1#top'))->toBe('https://shop.test/order/01ORDER?utm_source=fb&x=1#top')
        ->and(Tracking::withoutSecrets('https://shop.test/products?tag=sale'))->toBe('https://shop.test/products?tag=sale')
        ->and(Tracking::withoutSecrets(null))->toBeNull();

    $context = Tracking::context(request(), 'https://shop.test/order/01ORDER?t=secret-token');
    expect($context['page_url'])->toBe('https://shop.test/order/01ORDER');

    // And in the browser, before any tag can read the address.
    expect(file_get_contents(public_path('assets/js/tracking.js')))->toContain("searchParams.delete('t')")->toContain('history.replaceState');
});

it('limits adding an order to an account like tracking one, so references cannot be walked', function () {
    FakeErp::shop([]);
    storefrontRememberedOrder('01712-345678');
    $me = Customer::query()->create(['name' => 'Someone Else', 'mobile' => '01812345678', 'email' => null, 'password' => 'secret-pass-1']);
    $this->actingAs($me);

    foreach (range(1, 5) as $try) {
        storefrontPost($this, '/account/orders/add', ['reference' => 'ORD-260901-ABCD', 'mobile' => '0171111111'.$try])
            ->assertSessionHasErrors(['reference']);
    }

    // The right number, after five wrong ones for that reference: still refused.
    storefrontPost($this, '/account/orders/add', ['reference' => 'ORD-260901-ABCD', 'mobile' => '01712345678'])
        ->assertSessionHasErrors(['reference' => 'Too many attempts. Please wait a few minutes and try again.']);

    expect($me->orders()->count())->toBe(0);

    RateLimiter::clear('track:ref:ord-260901-abcd');
    RateLimiter::clear('track:ip:127.0.0.1');
    storefrontPost($this, '/account/orders/add', ['reference' => 'ORD-260901-ABCD', 'mobile' => '01712345678'])->assertRedirect(route('account.orders'));
    expect($me->orders()->count())->toBe(1);
});

it('keeps one review per product whether its page was reached by slug or by id', function () {
    $product = FakeErp::productBody('cotton-panjabi');
    $erp = FakeErp::shop([$product]);
    $erp->on('GET /products/'.$product['id'], fn () => [200, $product]);

    $customer = Customer::query()->create(['name' => 'Nusrat Jahan', 'mobile' => '01712345678', 'email' => 'n@example.com', 'password' => 'secret-pass-1']);
    storefrontRememberedOrder()->update(['customer_id' => $customer->id, 'status' => 'delivered']);
    $this->actingAs($customer);

    storefrontPost($this, '/product/'.$product['id'].'/reviews', ['rating' => '5', 'body' => 'Soft cotton and a perfect fit.'])
        ->assertRedirect(route('products.show', ['slug' => 'cotton-panjabi']).'#reviews');
    storefrontPost($this, '/product/cotton-panjabi/reviews', ['rating' => '1', 'body' => 'A second review by the other address.']);

    expect(ProductReview::query()->count())->toBe(1)
        ->and(ProductReview::query()->sole()->product_slug)->toBe('cotton-panjabi');

    // The review shows on the page whichever address it is opened by.
    expect($this->get('/product/'.$product['id'])->getContent())->toContain('Soft cotton and a perfect fit.');
});

it('never sends somebody back to another site through a doubled slash in the Referer', function () {
    foreach (['https://shop.test//evil.example/path', 'https://shop.test/\\evil.example/'] as $referer) {
        $location = $this->withHeader('Referer', $referer)->withSession(['_token' => 'tok'])->post('/locale', ['_token' => 'tok', 'locale' => 'en'])->headers->get('Location');

        expect($location)->toBe('https://shop.test');
    }

    $location = $this->withHeader('Referer', 'https://shop.test/products?page=2')->withSession(['_token' => 'tok'])->post('/locale', ['_token' => 'tok', 'locale' => 'en'])->headers->get('Location');
    expect($location)->toBe('https://shop.test/products?page=2');
});

it('signs a customer out of their other sessions when the password changes', function () {
    config(['session.driver' => 'database']);
    $customer = Customer::query()->create(['name' => 'Nusrat Jahan', 'mobile' => '01712345678', 'email' => 'n@example.com', 'password' => 'secret-pass-1']);
    $other = Customer::query()->create(['name' => 'Other', 'mobile' => '01812345678', 'email' => 'o@example.com', 'password' => 'secret-pass-1']);

    foreach (['phone-session' => $customer->id, 'laptop-session' => $customer->id, 'not-theirs' => $other->id, 'this-one' => $customer->id] as $id => $user) {
        DB::table('sessions')->insert(['id' => $id, 'user_id' => $user, 'ip_address' => '127.0.0.1', 'user_agent' => 'x', 'payload' => '', 'last_activity' => time()]);
    }

    $customer->endOtherSessions('this-one');

    expect(DB::table('sessions')->orderBy('id')->pluck('id')->all())->toBe(['not-theirs', 'this-one']);

    // A reset (whoever asked for it) signs them out everywhere.
    $customer->endOtherSessions();
    expect(DB::table('sessions')->pluck('id')->all())->toBe(['not-theirs']);
});

it('rotates the remember token when a signed-in customer changes the password', function () {
    FakeErp::shop([]);
    $customer = Customer::query()->create(['name' => 'Nusrat Jahan', 'mobile' => '01712345678', 'email' => 'n@example.com', 'password' => 'secret-pass-1']);
    $customer->forceFill(['remember_token' => 'old-remember-token'])->save();
    $this->actingAs($customer);

    storefrontPost($this, '/account/settings/password', ['current_password' => 'secret-pass-1', 'password' => 'brand-new-pass', 'password_confirmation' => 'brand-new-pass'])
        ->assertRedirect(route('account.settings'));

    expect($customer->fresh()->remember_token)->not->toBe('old-remember-token')
        ->and(Hash::check('brand-new-pass', $customer->fresh()->password))->toBeTrue();
});

it('never fetches a logo from this machine or the private network', function () {
    Http::fake();

    foreach (['http://127.0.0.1/logo.png', 'http://169.254.169.254/latest/meta-data', 'https://10.1.2.3/logo.png', 'https://localhost/logo.png', 'https://[::1]/logo.png', 'file:///etc/passwd'] as $url) {
        expect(LogoPalette::isPublicAddress($url))->toBeFalse()
            ->and(app(LogoPalette::class)->forUrl($url))->toBeNull();
    }

    Http::assertNothingSent();
    expect(LogoPalette::isPublicAddress('https://cdn.shop.test/logo.png'))->toBeTrue();
});
