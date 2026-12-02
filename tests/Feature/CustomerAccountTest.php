<?php

use App\Models\Customer;
use App\Models\Order;
use App\Services\Basket;
use App\Services\Checkouts;
use App\Services\Orders;
use Illuminate\Support\Facades\Password;
use Tests\Support\FakeErp;

beforeEach(function () {
    $this->erp = FakeErp::shop([FakeErp::productBody('cotton-panjabi')]);
});

function storefrontCustomer(array $overrides = []): Customer
{
    return Customer::query()->create($overrides + [
        'name' => 'Nusrat Jahan', 'mobile' => '01712345678', 'email' => 'nusrat@example.com', 'password' => 'secret-pass-1',
    ]);
}

/* ---------------------------------------------------------------- sign up / in */

it('shows the sign in and sign up pages, and a sign in link in the header', function () {
    expect($this->get('/login')->assertOk()->getContent())->toContain('name="login"')->toContain(route('register'));
    expect($this->get('/register')->assertOk()->getContent())->toContain('name="password_confirmation"');
    expect($this->get('/')->getContent())->toContain('href="'.route('login').'"');
});

it('creates an account and signs the customer in', function () {
    storefrontPost($this, '/register', [
        'name' => 'Karim Rahman', 'email' => 'Karim@Example.com', 'phone' => '+880 1812-345678',
        'password' => 'long-enough-1', 'password_confirmation' => 'long-enough-1',
    ])->assertRedirect(route('account.orders'));

    $customer = Customer::query()->sole();

    expect($customer->mobile)->toBe('01812345678')
        ->and($customer->email)->toBe('karim@example.com')
        ->and(auth()->id())->toBe($customer->id);
});

it('refuses a short password, a mismatch and a mobile already in use', function () {
    storefrontCustomer();

    storefrontPost($this, '/register', ['name' => 'A B', 'email' => 'x@example.com', 'phone' => '01712345678', 'password' => 'short', 'password_confirmation' => 'short'])
        ->assertSessionHasErrors(['phone', 'password']);

    storefrontPost($this, '/register', ['name' => 'A B', 'email' => 'y@example.com', 'phone' => '01912345678', 'password' => 'long-enough-1', 'password_confirmation' => 'other-one-22'])
        ->assertSessionHasErrors(['password_confirmation']);

    expect(Customer::query()->count())->toBe(1);
});

it('signs in with the email or the mobile number', function () {
    storefrontCustomer();

    storefrontPost($this, '/login', ['login' => 'NUSRAT@example.com', 'password' => 'secret-pass-1'])->assertRedirect(route('account.orders'));
    $this->assertAuthenticated();

    auth()->logout();

    storefrontPost($this, '/login', ['login' => '+8801712-345678', 'password' => 'secret-pass-1'])->assertRedirect(route('account.orders'));
    $this->assertAuthenticated();
});

it('refuses a wrong password without saying which part was wrong', function () {
    storefrontCustomer();

    storefrontPost($this, '/login', ['login' => 'nusrat@example.com', 'password' => 'nope'])->assertSessionHasErrors(['login']);
    $this->assertGuest();
});

it('signs out', function () {
    $this->actingAs(storefrontCustomer());

    storefrontPost($this, '/logout')->assertRedirect(route('home'));
    $this->assertGuest();
});

it('sends a signed-out visitor to sign in, and a signed-in one past it', function () {
    $this->get('/account/orders')->assertRedirect(route('login'));

    $this->actingAs(storefrontCustomer());
    $this->get('/login')->assertRedirect(route('account.orders'));
});

it('has Banij email a reset link, and lets the customer set a new password', function () {
    $sent = [];
    $this->erp->on('POST /messages', function ($body) use (&$sent) {
        $sent[] = $body;

        return [202, ['status' => 'accepted', 'channel' => 'email']];
    });
    $customer = storefrontCustomer();

    storefrontPost($this, '/forgot-password', ['email' => 'Nusrat@Example.com'])->assertRedirect();

    expect($sent)->toHaveCount(1)
        ->and($sent[0]['type'])->toBe('password_reset')
        ->and($sent[0]['to'])->toBe(['email' => 'nusrat@example.com'])
        ->and($sent[0]['url'])->toStartWith(url('/reset-password/'))->toContain('email=nusrat%40example.com')
        ->and($sent[0]['expires_minutes'])->toBe(60);

    // An unknown address gets the same answer, and nothing is sent.
    storefrontPost($this, '/forgot-password', ['email' => 'nobody@example.com'])->assertRedirect();
    expect(storefrontFlashes())->toContain('If an account uses that email or mobile number, a link to reset the password is on its way.')
        ->and($sent)->toHaveCount(1);

    $token = Password::broker()->createToken($customer);
    $this->get('/reset-password/'.$token.'?email=nusrat@example.com')->assertOk();

    storefrontPost($this, '/reset-password', ['token' => $token, 'email' => 'nusrat@example.com', 'password' => 'brand-new-pass', 'password_confirmation' => 'brand-new-pass'])
        ->assertRedirect(route('login'));

    storefrontPost($this, '/login', ['login' => 'nusrat@example.com', 'password' => 'brand-new-pass'])->assertRedirect(route('account.orders'));
});

it('has Banij text the reset link when the customer gives their mobile number', function () {
    $sent = [];
    $this->erp->on('POST /messages', function ($body) use (&$sent) {
        $sent[] = $body;

        return [202, ['status' => 'accepted', 'channel' => 'sms']];
    });
    $customer = storefrontCustomer();

    storefrontPost($this, '/forgot-password', ['email' => '+880 1712-345678'])->assertRedirect();

    expect($sent)->toHaveCount(1)
        ->and($sent[0]['to'])->toBe(['mobile' => $customer->mobile])
        ->and($sent[0]['url'])->toContain('/reset-password/');

    storefrontPost($this, '/forgot-password', ['email' => 'not an address'])->assertSessionHasErrors('email');
});

it('answers the same when Banij cannot send the link', function () {
    $this->erp->on('POST /messages', fn () => [409, ['error' => ['code' => 'channel_unavailable', 'message' => 'Off']]]);
    storefrontCustomer();

    storefrontPost($this, '/forgot-password', ['email' => 'nusrat@example.com'])->assertRedirect();

    expect(storefrontFlashes())->toContain('If an account uses that email or mobile number, a link to reset the password is on its way.');
});

/* ---------------------------------------------------------------- orders */

it('lists only the account’s own orders, with their status', function () {
    $me = storefrontCustomer();
    storefrontRememberedOrder('01712-345678', '01MINE', 'ORD-MINE')->update(['customer_id' => $me->id]);
    // Same mobile number, never added to the account: not shown.
    storefrontRememberedOrder('01712-345678', '01OTHER', 'ORD-OTHER', 'SF-2026-000002');

    $html = $this->actingAs($me)->get('/account/orders')->assertOk()->getContent();

    expect($html)->toContain('ORD-MINE')->toContain('Confirmed')->not->toContain('ORD-OTHER');
});

it('opens one of the account’s orders on the order page, and no one else’s', function () {
    $me = storefrontCustomer();
    $mine = storefrontRememberedOrder('01712-345678', '01MINE', 'ORD-MINE');
    $mine->update(['customer_id' => $me->id]);
    storefrontRememberedOrder('01912-345678', '01THEIRS', 'ORD-THEIRS', 'SF-2026-000002');

    $this->actingAs($me)->get('/account/orders/01MINE')->assertRedirect(route('orders.show', ['id' => '01MINE']));
    expect(session('orders'))->toHaveKey('01MINE');

    $this->actingAs($me)->get('/account/orders/01THEIRS')->assertNotFound();
});

it('adds an earlier order with its reference and number, and not without them', function () {
    $me = storefrontCustomer();
    storefrontRememberedOrder('01712-345678', '01EARLY', 'ORD-EARLY');
    $this->actingAs($me);

    storefrontPost($this, '/account/orders/add', ['reference' => 'ORD-EARLY', 'mobile' => '01999999999'])->assertSessionHasErrors(['reference']);
    expect(Order::query()->where('public_id', '01EARLY')->value('customer_id'))->toBeNull();

    storefrontPost($this, '/account/orders/add', ['reference' => 'ORD-EARLY', 'mobile' => '01712345678'])->assertRedirect(route('account.orders'));
    expect((int) Order::query()->where('public_id', '01EARLY')->value('customer_id'))->toBe($me->id);
});

it('never adds an order that is already in another account', function () {
    $other = storefrontCustomer(['mobile' => '01912345678', 'email' => 'other@example.com']);
    storefrontRememberedOrder('01712-345678', '01TAKEN', 'ORD-TAKEN')->update(['customer_id' => $other->id]);
    $this->actingAs(storefrontCustomer());

    storefrontPost($this, '/account/orders/add', ['reference' => 'ORD-TAKEN', 'mobile' => '01712345678'])->assertSessionHasErrors(['reference']);
    expect((int) Order::query()->where('public_id', '01TAKEN')->value('customer_id'))->toBe($other->id);
});

it('keeps an order placed earlier in the visit when the customer then signs in', function () {
    $order = storefrontRememberedOrder();
    $customer = storefrontCustomer();

    storefrontPost($this, '/login', ['login' => 'nusrat@example.com', 'password' => 'secret-pass-1'], ['orders' => [$order->public_id => $order->access_token]]);

    expect((int) $order->fresh()->customer_id)->toBe($customer->id);
});

it('places a signed-in customer’s order as theirs, in the ERP too', function () {
    $customer = storefrontCustomer();
    $checkout = storefrontCheckout(['customer_json' => ['name' => 'Nusrat', 'phone' => '01712345678', 'email' => null, 'account' => $customer->id]]);
    $body = (new ReflectionMethod(Checkouts::class, 'orderBody'))->invoke(null, $checkout, ['items' => [], 'currency' => 'BDT'], null);

    expect($body['customer']['is_guest'])->toBeFalse()
        ->and($body['customer']['storefront_customer_reference'])->toBe('sf-customer-'.$customer->id);

    $local = app(Orders::class)->remember(['id' => '01PLACED', 'reference' => 'ORD-P', 'status' => 'confirmed', 'totals' => ['grand_total' => FakeErp::moneyBody('100.00')]], $checkout);
    expect((int) $local->customer_id)->toBe($customer->id);

    // A guest's order stays a guest's.
    $guest = (new ReflectionMethod(Checkouts::class, 'orderBody'))->invoke(null, storefrontCheckout(['reference' => 'SF-2026-000009']), ['items' => [], 'currency' => 'BDT'], null);
    expect($guest['customer'])->toBe(['name' => 'Nusrat', 'phone' => '01712-345678', 'email' => null, 'is_guest' => true]);
});

/* ---------------------------------------------------------------- addresses, settings, checkout */

it('saves, edits, defaults and removes addresses', function () {
    $me = storefrontCustomer();
    $this->actingAs($me);
    $home = ['label' => 'Home', 'name' => 'Nusrat', 'phone' => '01712345678', 'line1' => 'House 1', 'city' => 'Dhaka'];

    storefrontPost($this, '/account/addresses', $home)->assertRedirect(route('account.addresses'));
    storefrontPost($this, '/account/addresses', ['label' => 'Office'] + $home + ['is_default' => '1'])->assertRedirect(route('account.addresses'));

    [$office, $first] = [$me->addresses()->where('label', 'Office')->sole(), $me->addresses()->where('label', 'Home')->sole()];
    expect($office->is_default)->toBeTrue()->and($first->is_default)->toBeFalse();

    storefrontPost($this, '/account/addresses/'.$first->id, ['line1' => 'House 9'] + $home)->assertRedirect(route('account.addresses'));
    expect($first->fresh()->line1)->toBe('House 9');

    storefrontPost($this, '/account/addresses/'.$office->id.'/delete')->assertRedirect(route('account.addresses'));
    expect($first->fresh()->is_default)->toBeTrue();

    storefrontPost($this, '/account/addresses', ['line1' => ''] + $home)->assertSessionHasErrors(['line1']);
    expect($this->get('/account/addresses')->assertOk()->getContent())->toContain('House 9');
});

it('never touches another customer’s address', function () {
    $other = storefrontCustomer(['mobile' => '01912345678', 'email' => 'other@example.com']);
    $theirs = $other->addresses()->create(['name' => 'X', 'phone' => '01912345678', 'line1' => 'Far away', 'city' => 'Sylhet', 'is_default' => true]);
    $this->actingAs(storefrontCustomer());

    $this->get('/account/addresses/'.$theirs->id.'/edit')->assertNotFound();
    storefrontPost($this, '/account/addresses/'.$theirs->id.'/delete')->assertNotFound();
    expect($theirs->fresh())->not->toBeNull();
});

it('asks for the password before the email or mobile changes', function () {
    $me = storefrontCustomer();
    $this->actingAs($me);

    $this->get('/account/settings')->assertOk()->assertSee('Edit profile')
        ->assertSee('data-profile-editor>', false);

    storefrontPost($this->from(route('account.settings')), '/account/settings/profile', ['name' => 'Nusrat J', 'email' => 'new@example.com', 'phone' => '01712345678'])
        ->assertSessionHasErrors(['current_password'], null, 'profile');
    expect($me->fresh()->email)->toBe('nusrat@example.com');

    $this->withCookie(config('session.cookie'), session()->getId())->get('/account/settings')->assertOk()
        ->assertSee('data-profile-editor open', false)
        ->assertSee('id="err-profile_current_password"', false)
        ->assertSee('value="new@example.com" data-saved-value="nusrat@example.com"', false);

    storefrontPost($this, '/account/settings/profile', ['name' => 'Nusrat J', 'email' => 'nusrat@example.com', 'phone' => '01712345678'])->assertRedirect(route('account.settings'));
    expect($me->fresh()->name)->toBe('Nusrat J');

    storefrontPost($this, '/account/settings/profile', ['name' => 'Nusrat J', 'email' => 'new@example.com', 'phone' => '01712345678', 'current_password' => 'secret-pass-1'])->assertRedirect(route('account.settings'));
    expect($me->fresh()->email)->toBe('new@example.com');
});

it('changes the password with the current one', function () {
    $me = storefrontCustomer();
    $this->actingAs($me);

    storefrontPost($this, '/account/settings/password', ['current_password' => 'wrong', 'password' => 'another-pass-9', 'password_confirmation' => 'another-pass-9'])
        ->assertSessionHasErrors(['current_password'], null, 'password');

    storefrontPost($this, '/account/settings/password', ['current_password' => 'secret-pass-1', 'password' => 'another-pass-9', 'password_confirmation' => 'another-pass-9'])
        ->assertRedirect(route('account.settings'));
    expect(Hash::check('another-pass-9', $me->fresh()->password))->toBeTrue();
});

it('fills checkout in from the account and its default address', function () {
    $me = storefrontCustomer();
    $me->addresses()->create(['name' => 'Nusrat', 'phone' => '01712345678', 'line1' => 'House 7, Road 3', 'city' => 'Chattogram', 'is_default' => true]);
    $token = storefrontBasket();

    $html = $this->actingAs($me)->withUnencryptedCookies([Basket::COOKIE => $token])->get('/checkout')->assertOk()->getContent();

    expect($html)->toContain('value="House 7, Road 3"')->toContain('value="Chattogram"')->toContain('value="nusrat@example.com"')
        ->not->toContain(t('checkout.have_account'));
});

it('works in Bangla', function () {
    $this->actingAs(storefrontCustomer());

    expect($this->withUnencryptedCookies(['sf_locale' => 'bn'])->get('/account/orders')->assertOk()->getContent())
        ->toContain('আমার অর্ডার')->toContain('এখনো কোনো অর্ডার নেই');
});
