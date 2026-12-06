<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\VerificationController;
use App\Models\Customer;
use App\Models\Order;
use App\Services\Orders;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Support\FakeErp;

/*
| Accounts and Banij (D53): the mobile number is verified with a texted code at
| sign-up (no code, no account), a forgotten password is reset with a texted
| code, an account gets its own Banij record, older accounts are asked to
| verify, and the order history comes from Banij when it can give one.
*/

beforeEach(function () {
    $this->erp = FakeErp::shop([FakeErp::productBody('cotton-panjabi')]);
});

function storefrontAccount(array $overrides = []): Customer
{
    return Customer::query()->create($overrides + [
        'name' => 'Nusrat Jahan', 'mobile' => '01712345678', 'email' => 'nusrat@example.com', 'password' => 'secret-pass-1',
    ]);
}

/** A Banij that sends codes, accepts `123456`, and answers POST /customers with an id. */
function storefrontVerifyingBanij(FakeErp $erp, string $id = '01BANIJCUST'): FakeErp
{
    return $erp
        ->on('POST /customers/verification-codes', fn () => [202, ['sent' => true, 'resend_after' => 60]])
        ->on('POST /customers', function ($body) use ($id) {
            $code = $body['verification']['code'] ?? null;

            if ($code !== null && $code !== '123456') {
                return [422, ['error' => ['code' => 'verification_failed', 'message' => 'The code is wrong.']]];
            }

            return [201, ['id' => $id, 'registered_at' => gmdate('c'), 'mobile_verified' => $code !== null, 'email_verified' => false]];
        });
}

/** A Banij that answers code checks: `123456` is right for the number given, and it keeps a record with it. */
function storefrontCheckingBanij(FakeErp $erp, ?array $record = ['id' => '01BANIJCUST', 'registered_at' => null, 'mobile_verified' => true, 'email_verified' => false]): FakeErp
{
    return $erp->on('POST /customers/verification-codes/check', fn ($body) => ($body['code'] ?? '') === '123456'
        ? [200, ['verified' => true, 'customer' => $record]]
        : [422, ['error' => ['code' => 'verification_failed', 'message' => 'The code is wrong.']]]);
}

function storefrontDown(): array
{
    return [503, ['error' => ['code' => 'unavailable', 'message' => 'Down']]];
}

function storefrontSignUp($test, array $overrides = [])
{
    return storefrontPost($test, '/register', $overrides + [
        'name' => 'Karim Rahman', 'email' => 'Karim@Example.com', 'phone' => '+880 1812-345678',
        'password' => 'long-enough-1', 'password_confirmation' => 'long-enough-1',
    ]);
}

/* ---------------------------------------------------------------- sign up */

it('signs up in two steps: a texted code, then the account, registered and verified in Banij', function () {
    storefrontVerifyingBanij($this->erp);

    storefrontSignUp($this)->assertRedirect(route('register.verify'));

    // Nothing is made before the code; the session holds the password only as a hash.
    expect(Customer::query()->count())->toBe(0)
        ->and($this->erp->calls('POST', '/customers/verification-codes')[0]['body'])->toBe(['channel' => 'mobile', 'to' => '01812345678', 'locale' => 'en']);
    $pending = session(AuthController::PENDING);
    expect($pending['password'])->not->toBe('long-enough-1')->and(Hash::check('long-enough-1', $pending['password']))->toBeTrue();

    $html = $this->get('/register/verify')->assertOk()->getContent();
    expect($html)->toContain('01812345678')->toContain('autocomplete="one-time-code"')->toMatch('/data-wait="(59|60)"/');

    storefrontPost($this, '/register/verify', ['code' => '123 456'])->assertRedirect(route('account.orders'));

    $customer = Customer::query()->sole();
    $sent = collect($this->erp->calls('POST', '/customers'))->first(fn ($call) => str_ends_with($call['path'], '/v1/customers'));

    expect($sent['body'])->toMatchArray([
        'name' => 'Karim Rahman', 'phone' => '01812345678', 'email' => 'karim@example.com',
        'storefront_customer_reference' => 'sf-customer-'.$customer->id, 'is_guest' => false,
        'verification' => ['channel' => 'mobile', 'code' => '123456'],
    ])
        ->and($customer->banij_customer_id)->toBe('01BANIJCUST')
        ->and($customer->mobile_verified_at)->not->toBeNull()
        ->and(Hash::check('long-enough-1', $customer->password))->toBeTrue()
        ->and(auth()->id())->toBe($customer->id)
        ->and(session(AuthController::PENDING))->toBeNull();
});

it('makes no account when the code is wrong, and lets the customer try again', function () {
    storefrontVerifyingBanij($this->erp);
    storefrontSignUp($this)->assertRedirect(route('register.verify'));

    storefrontPost($this->from(route('register.verify')), '/register/verify', ['code' => '999999'])
        ->assertRedirect(route('register.verify'))->assertSessionHasErrors(['code']);

    expect(Customer::query()->count())->toBe(0)->and(session(AuthController::PENDING))->not->toBeNull();
    $this->assertGuest();

    storefrontPost($this, '/register/verify', ['code' => '12'])->assertSessionHasErrors(['code']);
    storefrontPost($this, '/register/verify', ['code' => '123456'])->assertRedirect(route('account.orders'));
    expect(Customer::query()->count())->toBe(1);
});

it('asks for the name first, then the mobile number, then the email, optional', function () {
    $html = $this->get('/register')->assertOk()->getContent();

    $phone = strpos($html, 'name="phone"');
    $email = strpos($html, 'name="email"');
    $name = strpos($html, 'name="name"');
    $password = strpos($html, 'name="password"');

    expect($name)->toBeLessThan($phone)->and($phone)->toBeLessThan($email)->and($email)->toBeLessThan($password)
        ->and($html)->toMatch('/<input id="name"[^>]*required autofocus/')
        ->and($html)->not->toMatch('/<input id="phone"[^>]*autofocus/')
        ->and($html)->not->toMatch('/<input id="email"[^>]*required/')
        ->and($html)->toContain(t('checkout.email').' <span class="co-opt">'.t('checkout.optional').'</span>')
        ->and($html)->not->toContain('We will text a code to this number');
});

it('signs up without an email', function () {
    storefrontVerifyingBanij($this->erp);

    storefrontSignUp($this, ['email' => ''])->assertRedirect(route('register.verify'));
    storefrontPost($this, '/register/verify', ['code' => '123456'])->assertRedirect(route('account.orders'));

    $customer = Customer::query()->sole();
    expect($customer->email)->toBeNull()
        ->and($customer->mobile_verified_at)->not->toBeNull()
        ->and(collect($this->erp->calls('POST', '/customers'))->last()['body'])->toMatchArray(['email' => null, 'phone' => '01812345678']);
});

it('makes no account with an older Banij that sends no codes', function () {
    // The fake answers 404 for verification-codes.
    $this->erp->on('POST /customers', fn () => [201, ['id' => '01OLDBANIJ']]);

    storefrontPost($this->from(route('register')), '/register', [
        'name' => 'Karim Rahman', 'email' => 'karim@example.com', 'phone' => '01812345678',
        'password' => 'long-enough-1', 'password_confirmation' => 'long-enough-1',
    ])->assertRedirect(route('register'))->assertSessionHasErrors(['phone' => t('verify.send_failed')]);

    expect(Customer::query()->count())->toBe(0)
        ->and(session(AuthController::PENDING))->toBeNull()
        ->and($this->erp->calls('POST', '/v1/customers'))->toBe([])
        ->and(session()->getOldInput())->toMatchArray(['name' => 'Karim Rahman', 'phone' => '01812345678', 'email' => 'karim@example.com'])
        ->and(session()->getOldInput())->not->toHaveKey('password');
    $this->assertGuest();
});

it('makes no account when no code can be sent because Banij cannot be reached', function () {
    $this->erp->on('POST /customers/verification-codes', fn () => storefrontDown())
        ->on('POST /customers', fn () => storefrontDown());

    storefrontSignUp($this)->assertSessionHasErrors(['phone' => t('verify.send_failed')]);

    expect(Customer::query()->count())->toBe(0)->and(session(AuthController::PENDING))->toBeNull();
    $this->assertGuest();
});

it('keeps the sign-up waiting, with no account, when Banij cannot check the code just then', function () {
    storefrontVerifyingBanij($this->erp);
    storefrontSignUp($this)->assertRedirect(route('register.verify'));

    $this->erp->on('POST /customers', fn () => storefrontDown());
    storefrontPost($this->from(route('register.verify')), '/register/verify', ['code' => '123456'])
        ->assertRedirect(route('register.verify'))->assertSessionHasErrors(['code' => t('verify.failed')]);

    expect(Customer::query()->count())->toBe(0)->and(session(AuthController::PENDING))->not->toBeNull();
    $this->assertGuest();

    // Banij is back: the same code now makes the account.
    storefrontVerifyingBanij($this->erp);
    storefrontPost($this, '/register/verify', ['code' => '123456'])->assertRedirect(route('account.orders'));
    expect(Customer::query()->sole()->mobile_verified_at)->not->toBeNull();
});

it('waits out the seconds Banij asks for before sending another code', function () {
    storefrontVerifyingBanij($this->erp);
    storefrontSignUp($this)->assertRedirect(route('register.verify'));

    // Too soon by this shop's own clock: Banij is not asked.
    storefrontPost($this, '/register/verify/resend')->assertRedirect(route('register.verify'));
    expect($this->erp->calls('POST', '/customers/verification-codes'))->toHaveCount(1)
        ->and(storefrontFlashes()[0])->toContain('60');

    // The wait is over here, but Banij says it is still too soon.
    $this->travel(61)->seconds();
    $this->erp->on('POST /customers/verification-codes', fn () => [429, ['error' => ['code' => 'code_too_soon', 'message' => 'Wait', 'details' => ['retry_after' => 42]]]]);

    storefrontPost($this, '/register/verify/resend')->assertRedirect(route('register.verify'));
    expect($this->erp->calls('POST', '/customers/verification-codes'))->toHaveCount(2)
        ->and(storefrontFlashes())->toContain(t('verify.too_soon', ['seconds' => '42']))
        ->and(session(AuthController::PENDING)['resend_at'])->toBeGreaterThan(now()->getTimestamp() + 30);
});

it('refuses a number Banij cannot text', function () {
    $this->erp->on('POST /customers/verification-codes', fn () => [422, ['error' => ['code' => 'validation_failed', 'message' => 'Bad number']]]);

    storefrontSignUp($this)->assertSessionHasErrors(['phone']);
    expect(Customer::query()->count())->toBe(0);
});

/* ---------------------------------------------------------------- older accounts */

it('registers an older account in Banij when it signs in, and asks it to verify its number', function () {
    $this->erp->on('POST /customers', fn () => [201, ['id' => '01LEGACY', 'registered_at' => null, 'mobile_verified' => false, 'email_verified' => false]]);
    $customer = storefrontAccount();

    storefrontPost($this, '/login', ['login' => 'nusrat@example.com', 'password' => 'secret-pass-1'])->assertRedirect(route('account.orders'));

    expect($customer->fresh()->banij_customer_id)->toBe('01LEGACY')
        ->and($this->erp->calls('POST', '/customers')[0]['body'])->toMatchArray(['phone' => '01712345678', 'is_guest' => false, 'storefront_customer_reference' => 'sf-customer-'.$customer->id]);

    $this->get('/account/orders')->assertOk()->assertSee(t('verify.banner_title'));

    // Put away for the rest of the visit.
    storefrontPost($this, '/account/verify/dismiss')->assertRedirect();
    $this->get('/account/orders')->assertOk()->assertDontSee(t('verify.banner_title'));
});

it('verifies an older account’s number with a code, through Banij', function () {
    storefrontVerifyingBanij($this->erp);
    $patched = [];
    $this->erp->on('PATCH /customers/01BANIJCUST', function ($body) use (&$patched) {
        $patched[] = $body;

        return ($body['verification']['code'] ?? '') === '123456'
            ? [200, ['id' => '01BANIJCUST', 'registered_at' => gmdate('c'), 'mobile_verified' => true, 'email_verified' => false]]
            : [422, ['error' => ['code' => 'verification_failed', 'message' => 'Wrong']]];
    });
    $customer = storefrontAccount(['banij_customer_id' => null]);
    $customer->forceFill(['banij_customer_id' => '01BANIJCUST'])->save();
    $this->actingAs($customer);

    storefrontPost($this, '/account/verify/start', ['channel' => 'mobile'])->assertRedirect(route('account.verify'));
    expect($this->erp->calls('POST', '/customers/verification-codes')[0]['body'])->toBe(['channel' => 'mobile', 'to' => '01712345678', 'locale' => 'en']);
    $this->get('/account/verify')->assertOk()->assertSee('01712345678')->assertDontSee(t('verify.banner_title'));

    storefrontPost($this->from(route('account.verify')), '/account/verify', ['code' => '000000'])->assertSessionHasErrors(['code']);
    expect($customer->fresh()->mobile_verified_at)->toBeNull();

    storefrontPost($this, '/account/verify', ['code' => '123456'])->assertRedirect(route('account.orders'));

    expect(end($patched))->toBe(['phone' => '01712345678', 'verification' => ['channel' => 'mobile', 'code' => '123456']])
        ->and($customer->fresh()->mobile_verified_at)->not->toBeNull();
    $this->get('/account/orders')->assertOk()->assertDontSee(t('verify.banner_title'));
});

it('verifies an email from settings, and a changed email starts unverified', function () {
    storefrontVerifyingBanij($this->erp);
    $patched = [];
    $this->erp->on('PATCH /customers/01BANIJCUST', function ($body) use (&$patched) {
        $patched[] = $body;

        return [200, ['id' => '01BANIJCUST', 'mobile_verified' => true, 'email_verified' => isset($body['verification'])]];
    });
    $customer = storefrontAccount();
    $customer->forceFill(['banij_customer_id' => '01BANIJCUST', 'mobile_verified_at' => now()])->save();
    $this->actingAs($customer);

    $this->get('/account/settings')->assertOk()->assertSee(t('verify.verify_email'));

    storefrontPost($this, '/account/verify/start', ['channel' => 'email'])->assertRedirect(route('account.verify'));
    expect(collect($this->erp->calls('POST', '/customers/verification-codes'))->last()['body'])->toBe(['channel' => 'email', 'to' => 'nusrat@example.com', 'locale' => 'en']);

    storefrontPost($this, '/account/verify', ['code' => '123456'])->assertRedirect(route('account.settings'));
    expect(end($patched))->toBe(['email' => 'nusrat@example.com', 'verification' => ['channel' => 'email', 'code' => '123456']])
        ->and($customer->fresh()->email_verified_at)->not->toBeNull();

    // A new email, saved without a code, is no longer verified (here or in Banij).
    storefrontPost($this, '/account/settings/profile', ['name' => 'Nusrat Jahan', 'email' => ' New@Example.com ', 'phone' => '01712345678', 'current_password' => 'secret-pass-1'])
        ->assertRedirect(route('account.settings'));

    expect($customer->fresh()->email)->toBe('new@example.com')
        ->and($customer->fresh()->email_verified_at)->toBeNull()
        ->and(end($patched))->toBe(['email' => 'new@example.com']);
});

it('changes the number only once the new one is verified', function () {
    storefrontVerifyingBanij($this->erp);
    $this->erp->on('PATCH /customers/01BANIJCUST', fn ($body) => [200, ['id' => '01BANIJCUST', 'mobile_verified' => isset($body['verification']), 'email_verified' => false]]);
    $customer = storefrontAccount();
    $customer->forceFill(['banij_customer_id' => '01BANIJCUST', 'mobile_verified_at' => now()])->save();
    $this->actingAs($customer);

    storefrontPost($this, '/account/settings/profile', ['name' => 'Nusrat Jahan', 'email' => 'nusrat@example.com', 'phone' => '01912345678', 'current_password' => 'secret-pass-1'])
        ->assertRedirect(route('account.verify'));

    expect($customer->fresh()->mobile)->toBe('01712345678')
        ->and(collect($this->erp->calls('POST', '/customers/verification-codes'))->last()['body'])->toBe(['channel' => 'mobile', 'to' => '01912345678', 'locale' => 'en']);

    storefrontPost($this, '/account/verify', ['code' => '123456'])->assertRedirect(route('account.settings'));

    expect($customer->fresh()->mobile)->toBe('01912345678')
        ->and($customer->fresh()->mobile_verified_at)->not->toBeNull()
        ->and(collect($this->erp->calls('PATCH', '/customers/01BANIJCUST'))->last()['body'])->toBe(['phone' => '01912345678', 'verification' => ['channel' => 'mobile', 'code' => '123456']]);
});

it('does not change the number without a code, when Banij is older or cannot be reached', function (int $status) {
    $this->erp->on('POST /customers/verification-codes', fn () => [$status, ['error' => ['code' => $status === 404 ? 'not_found' : 'unavailable', 'message' => 'No']]]);
    $customer = storefrontAccount();
    $customer->forceFill(['banij_customer_id' => '01BANIJCUST', 'mobile_verified_at' => now()])->save();
    $this->actingAs($customer);

    storefrontPost($this->from(route('account.settings')), '/account/settings/profile', ['name' => 'Nusrat J', 'email' => 'nusrat@example.com', 'phone' => '01912345678', 'current_password' => 'secret-pass-1'])
        ->assertRedirect(route('account.settings'))->assertSessionHasErrors(['phone' => t('verify.send_failed')], null, 'profile');

    $fresh = $customer->fresh();
    expect($fresh->mobile)->toBe('01712345678')
        ->and($fresh->mobile_verified_at)->not->toBeNull()
        ->and($fresh->name)->toBe('Nusrat Jahan')
        ->and(session(VerificationController::PENDING))->toBeNull()
        ->and($this->erp->calls('PATCH', '/customers/01BANIJCUST'))->toBe([]);
})->with([404, 503]);

it('keeps the old number when Banij cannot check the new number’s code just then', function () {
    storefrontVerifyingBanij($this->erp);
    $this->erp->on('PATCH /customers/01BANIJCUST', fn () => storefrontDown());
    $customer = storefrontAccount();
    $customer->forceFill(['banij_customer_id' => '01BANIJCUST', 'mobile_verified_at' => now()])->save();
    $this->actingAs($customer);

    storefrontPost($this, '/account/settings/profile', ['name' => 'Nusrat Jahan', 'email' => 'nusrat@example.com', 'phone' => '01912345678', 'current_password' => 'secret-pass-1'])
        ->assertRedirect(route('account.verify'));
    storefrontPost($this->from(route('account.verify')), '/account/verify', ['code' => '123456'])
        ->assertSessionHasErrors(['code' => t('verify.failed')]);

    expect($customer->fresh()->mobile)->toBe('01712345678');
});

/* ---------------------------------------------------------------- forgotten password */

it('texts a reset code only to a number an account uses, and answers the same either way', function () {
    storefrontVerifyingBanij($this->erp);
    storefrontAccount(['email' => null]);

    storefrontPost($this, '/forgot-password', ['login' => '+880 1712-345678'])->assertRedirect(route('password.reset'));
    expect($this->erp->calls('POST', '/customers/verification-codes'))->toHaveCount(1)
        ->and($this->erp->calls('POST', '/customers/verification-codes')[0]['body'])->toBe(['channel' => 'mobile', 'to' => '01712345678', 'locale' => 'en'])
        ->and(storefrontFlashes())->toBe([]);
    $known = $this->get('/reset-password')->assertOk()->getContent();

    $this->flushSession();

    // No account uses this number: nothing is sent (a text costs the shop), and the answer is the same.
    storefrontPost($this, '/forgot-password', ['login' => '01912345678'])->assertRedirect(route('password.reset'));
    expect($this->erp->calls('POST', '/customers/verification-codes'))->toHaveCount(1)
        ->and(storefrontFlashes())->toBe([]);
    $unknown = $this->get('/reset-password')->assertOk()->getContent();

    $strip = fn (string $html) => preg_replace(['/01[79]12345678/', '/[০-৯0-9]{6,}/u', '/name="_token" value="[^"]*"/', '/<meta name="csrf-token"[^>]*>/'], '', $html);
    expect($unknown)->toContain('01912345678')->toContain(t('auth.reset_code_sent_sms'))->toContain('name="password_confirmation"')
        ->and($known)->toContain('autocomplete="one-time-code"')->toMatch('/data-wait="(59|60)"/')
        ->and($strip($unknown))->toBe($strip($known));

    // The forgot page asks for the mobile number or the email.
    storefrontPost($this, '/forgot-password', ['login' => 'not a number'])->assertSessionHasErrors(['login' => t('auth.error.mobile_or_email')]);
    storefrontPost($this, '/forgot-password', ['login' => 'nobody@'])->assertSessionHasErrors(['login']);
    expect($this->get('/forgot-password')->assertOk()->getContent())->toContain('name="login"')->toContain('>'.t('auth.mobile_or_email').'<');
});

it('waits out the seconds before another reset code, and sends none to a number without an account', function () {
    storefrontVerifyingBanij($this->erp);
    storefrontAccount();

    storefrontPost($this, '/forgot-password', ['login' => '01712345678'])->assertRedirect(route('password.reset'));
    storefrontPost($this, '/reset-password/resend')->assertRedirect(route('password.reset'));
    expect($this->erp->calls('POST', '/customers/verification-codes'))->toHaveCount(1)
        ->and(storefrontFlashes()[0])->toContain('60');

    $this->travel(61)->seconds();
    storefrontPost($this, '/reset-password/resend')->assertRedirect(route('password.reset'));
    expect($this->erp->calls('POST', '/customers/verification-codes'))->toHaveCount(2)
        ->and(storefrontFlashes())->toContain(t('verify.sent_again'));

    $this->travel(61)->seconds();
    $this->erp->on('POST /customers/verification-codes', fn () => [429, ['error' => ['code' => 'code_too_soon', 'message' => 'Wait', 'details' => ['retry_after' => 42]]]]);
    storefrontPost($this, '/reset-password/resend')->assertRedirect(route('password.reset'));
    expect(storefrontFlashes())->toContain(t('verify.too_soon', ['seconds' => '42']));

    // A number without an account: the same answer, and still nothing sent.
    $this->flushSession();
    storefrontPost($this, '/forgot-password', ['login' => '01912345678']);
    $this->travel(61)->seconds();
    storefrontPost($this, '/reset-password/resend')->assertRedirect(route('password.reset'));
    expect(storefrontFlashes())->toContain(t('verify.sent_again'))
        ->and(collect($this->erp->calls('POST', '/customers/verification-codes'))->pluck('body.to')->unique()->all())->toBe(['01712345678']);
});

it('says so, and opens no code page, when no reset code can be sent', function () {
    $this->erp->on('POST /customers/verification-codes', fn () => storefrontDown());
    storefrontAccount();

    storefrontPost($this->from(route('password.request')), '/forgot-password', ['login' => '01712345678'])
        ->assertRedirect(route('password.request'))->assertSessionHasErrors(['login' => t('verify.send_failed')]);
    expect(session(AuthController::RESET_PENDING))->toBeNull();
});

it('resets the password with the right code, signs the account out everywhere and follows Banij', function () {
    config(['session.driver' => 'database']);
    Event::fake([PasswordReset::class]);
    storefrontVerifyingBanij($this->erp);
    storefrontCheckingBanij($this->erp);
    $customer = storefrontAccount(['email' => null]);
    $customer->forceFill(['remember_token' => 'old-remember-token'])->save();
    DB::table('sessions')->insert(['id' => 'phone-session', 'user_id' => $customer->id, 'ip_address' => '127.0.0.1', 'user_agent' => 'x', 'payload' => '', 'last_activity' => time()]);

    storefrontPost($this, '/forgot-password', ['login' => '01712345678'])->assertRedirect(route('password.reset'));

    // A wrong code changes nothing.
    storefrontPost($this->from(route('password.reset')), '/reset-password', ['code' => '000000', 'password' => 'brand-new-pass', 'password_confirmation' => 'brand-new-pass'])
        ->assertRedirect(route('password.reset'))->assertSessionHasErrors(['code' => t('verify.error.wrong_code')]);
    expect(Hash::check('secret-pass-1', $customer->fresh()->password))->toBeTrue()
        ->and(session(AuthController::RESET_PENDING))->not->toBeNull();

    // The new password is checked before Banij is asked.
    storefrontPost($this->from(route('password.reset')), '/reset-password', ['code' => '123456', 'password' => 'short', 'password_confirmation' => 'short'])
        ->assertSessionHasErrors(['password']);
    storefrontPost($this->from(route('password.reset')), '/reset-password', ['code' => '123456', 'password' => 'brand-new-pass', 'password_confirmation' => 'other-pass-22'])
        ->assertSessionHasErrors(['password_confirmation']);
    expect($this->erp->calls('POST', '/customers/verification-codes/check'))->toHaveCount(1);

    storefrontPost($this, '/reset-password', ['code' => '123 456', 'password' => 'brand-new-pass', 'password_confirmation' => 'brand-new-pass'])
        ->assertRedirect(route('login'));

    $fresh = $customer->fresh();
    expect(collect($this->erp->calls('POST', '/customers/verification-codes/check'))->last()['body'])->toBe(['channel' => 'mobile', 'to' => '01712345678', 'code' => '123456'])
        ->and(Hash::check('brand-new-pass', $fresh->password))->toBeTrue()
        ->and($fresh->remember_token)->not->toBe('old-remember-token')
        ->and(DB::table('sessions')->where('id', 'phone-session')->exists())->toBeFalse()
        ->and($fresh->banij_customer_id)->toBe('01BANIJCUST')
        ->and($fresh->mobile_verified_at)->not->toBeNull()
        ->and(session(AuthController::RESET_PENDING))->toBeNull()
        ->and(storefrontFlashes())->toContain(t('auth.reset_done'));
    Event::assertDispatched(PasswordReset::class, fn ($event) => $event->user->is($customer));
    $this->assertGuest();

    storefrontPost($this, '/login', ['login' => '01712345678', 'password' => 'brand-new-pass'])->assertRedirect(route('account.orders'));
});

it('never links an account to another Banij record a reset code check answers with', function () {
    storefrontVerifyingBanij($this->erp);
    storefrontCheckingBanij($this->erp, ['id' => '01SOMEONEELSE', 'mobile_verified' => true, 'email_verified' => false]);
    $customer = storefrontAccount();
    $customer->forceFill(['banij_customer_id' => '01MINE'])->save();

    storefrontPost($this, '/forgot-password', ['login' => '01712345678']);
    storefrontPost($this, '/reset-password', ['code' => '123456', 'password' => 'brand-new-pass', 'password_confirmation' => 'brand-new-pass'])->assertRedirect(route('login'));

    expect($customer->fresh()->banij_customer_id)->toBe('01MINE')
        ->and(Hash::check('brand-new-pass', $customer->fresh()->password))->toBeTrue();
});

it('changes no password for a number without an account, nor when Banij cannot check the code', function () {
    storefrontVerifyingBanij($this->erp);
    storefrontCheckingBanij($this->erp);
    $customer = storefrontAccount();

    // No account uses the number: Banij is not asked, and the answer is a wrong code.
    storefrontPost($this, '/forgot-password', ['login' => '01912345678']);
    storefrontPost($this->from(route('password.reset')), '/reset-password', ['code' => '123456', 'password' => 'brand-new-pass', 'password_confirmation' => 'brand-new-pass'])
        ->assertSessionHasErrors(['code' => t('verify.error.wrong_code')]);
    expect($this->erp->calls('POST', '/customers/verification-codes/check'))->toBe([]);

    // Banij is down, or older (404): the code cannot be checked, and the reset waits.
    $this->flushSession();
    storefrontPost($this, '/forgot-password', ['login' => '01712345678']);

    foreach ([storefrontDown(), [404, ['error' => ['code' => 'not_found', 'message' => 'No route']]]] as $answer) {
        $this->erp->on('POST /customers/verification-codes/check', fn () => $answer);
        storefrontPost($this->from(route('password.reset')), '/reset-password', ['code' => '123456', 'password' => 'brand-new-pass', 'password_confirmation' => 'brand-new-pass'])
            ->assertSessionHasErrors(['code' => t('verify.failed')]);
    }

    expect(Hash::check('secret-pass-1', $customer->fresh()->password))->toBeTrue()
        ->and(session(AuthController::RESET_PENDING))->not->toBeNull();
});

it('sends an expired reset back to the number, with a word', function () {
    storefrontVerifyingBanij($this->erp);
    storefrontCheckingBanij($this->erp);
    $customer = storefrontAccount();

    storefrontPost($this, '/forgot-password', ['login' => '01712345678']);
    $this->travel(11)->minutes();

    storefrontPost($this, '/reset-password', ['code' => '123456', 'password' => 'brand-new-pass', 'password_confirmation' => 'brand-new-pass'])
        ->assertRedirect(route('password.request'));
    expect(storefrontFlashes())->toContain(t('auth.reset_expired'))
        ->and(Hash::check('secret-pass-1', $customer->fresh()->password))->toBeTrue()
        ->and($this->erp->calls('POST', '/customers/verification-codes/check'))->toBe([]);

    // Without a reset under way, the code page just goes back to the number.
    $this->flushSession();
    $this->get('/reset-password')->assertRedirect(route('password.request'));
});

it('emails a reset code only to an email an account uses, and answers the same either way', function () {
    storefrontVerifyingBanij($this->erp);
    storefrontAccount();

    storefrontPost($this, '/forgot-password', ['login' => ' Nusrat@Example.com '])->assertRedirect(route('password.reset'));
    expect($this->erp->calls('POST', '/customers/verification-codes'))->toHaveCount(1)
        ->and($this->erp->calls('POST', '/customers/verification-codes')[0]['body'])->toBe(['channel' => 'email', 'to' => 'nusrat@example.com', 'locale' => 'en'])
        ->and(session(AuthController::RESET_PENDING))->toMatchArray(['channel' => 'email', 'to' => 'nusrat@example.com'])
        ->and(storefrontFlashes())->toBe([]);
    $known = $this->get('/reset-password')->assertOk()->getContent();
    expect($known)->toContain(t('auth.reset_code_sent_email'))->toContain('nusrat@example.com')->toContain(t('verify.wrong_email'))
        ->not->toContain(t('auth.reset_code_sent_sms'));

    // "Change it" goes back with the email filled in.
    expect($this->get('/forgot-password')->getContent())->toContain('value="nusrat@example.com"');

    $this->flushSession();
    storefrontPost($this, '/forgot-password', ['login' => 'nobody@example.com'])->assertRedirect(route('password.reset'));
    expect($this->erp->calls('POST', '/customers/verification-codes'))->toHaveCount(1)
        ->and(storefrontFlashes())->toBe([]);
    $unknown = $this->get('/reset-password')->assertOk()->getContent();

    $strip = fn (string $html) => preg_replace(['/(nusrat|nobody)@example\.com/', '/name="_token" value="[^"]*"/', '/<meta name="csrf-token"[^>]*>/'], '', $html);
    expect($strip($unknown))->toBe($strip($known));
});

it('resends the reset code by email, and resets the password with the emailed code', function () {
    config(['session.driver' => 'database']);
    Event::fake([PasswordReset::class]);
    storefrontVerifyingBanij($this->erp);
    // For an email Banij marks nothing and keeps no record with it.
    storefrontCheckingBanij($this->erp, null);
    $customer = storefrontAccount(['email' => 'nusrat@example.com']);
    $customer->forceFill(['remember_token' => 'old-remember-token'])->save();
    DB::table('sessions')->insert(['id' => 'phone-session', 'user_id' => $customer->id, 'ip_address' => '127.0.0.1', 'user_agent' => 'x', 'payload' => '', 'last_activity' => time()]);

    storefrontPost($this, '/forgot-password', ['login' => 'nusrat@example.com'])->assertRedirect(route('password.reset'));
    $this->travel(61)->seconds();
    storefrontPost($this, '/reset-password/resend')->assertRedirect(route('password.reset'));
    expect(collect($this->erp->calls('POST', '/customers/verification-codes'))->pluck('body.channel')->all())->toBe(['email', 'email'])
        ->and(collect($this->erp->calls('POST', '/customers/verification-codes'))->pluck('body.to')->unique()->all())->toBe(['nusrat@example.com']);

    storefrontPost($this->from(route('password.reset')), '/reset-password', ['code' => '000000', 'password' => 'brand-new-pass', 'password_confirmation' => 'brand-new-pass'])
        ->assertSessionHasErrors(['code' => t('verify.error.wrong_code')]);
    expect(Hash::check('secret-pass-1', $customer->fresh()->password))->toBeTrue();

    storefrontPost($this, '/reset-password', ['code' => '123456', 'password' => 'brand-new-pass', 'password_confirmation' => 'brand-new-pass'])
        ->assertRedirect(route('login'));

    $fresh = $customer->fresh();
    expect(collect($this->erp->calls('POST', '/customers/verification-codes/check'))->last()['body'])->toBe(['channel' => 'email', 'to' => 'nusrat@example.com', 'code' => '123456'])
        ->and(Hash::check('brand-new-pass', $fresh->password))->toBeTrue()
        ->and($fresh->remember_token)->not->toBe('old-remember-token')
        ->and(DB::table('sessions')->where('id', 'phone-session')->exists())->toBeFalse()
        ->and($fresh->mobile_verified_at)->toBeNull()
        ->and($fresh->banij_customer_id)->toBeNull()
        ->and(session(AuthController::RESET_PENDING))->toBeNull();
    Event::assertDispatched(PasswordReset::class);

    storefrontPost($this, '/login', ['login' => 'nusrat@example.com', 'password' => 'brand-new-pass'])->assertRedirect(route('account.orders'));
});

it('texts the code when an account with both is asked for by its number', function () {
    storefrontVerifyingBanij($this->erp);
    storefrontAccount(['email' => 'nusrat@example.com']);

    storefrontPost($this, '/forgot-password', ['login' => '01712345678'])->assertRedirect(route('password.reset'));
    expect($this->erp->calls('POST', '/customers/verification-codes')[0]['body']['channel'])->toBe('mobile');
});

it('resets nothing from a reset link sent before codes', function () {
    $customer = storefrontAccount();

    $this->get('/reset-password/some-old-token?email=nusrat@example.com')->assertRedirect(route('password.request'));
    expect(storefrontFlashes())->toContain(t('auth.reset_link_old'));

    // The old form's post is now the code step, and without a code under way it changes nothing.
    storefrontPost($this, '/reset-password', ['token' => 'some-old-token', 'email' => 'nusrat@example.com', 'password' => 'brand-new-pass', 'password_confirmation' => 'brand-new-pass'])
        ->assertRedirect(route('password.request'));
    expect(Hash::check('secret-pass-1', $customer->fresh()->password))->toBeTrue()
        ->and($this->erp->calls('POST', '/messages'))->toBe([]);
});

it('labels the sign-in box mobile first', function () {
    expect($this->get('/login')->assertOk()->getContent())->toContain('>'.t('auth.mobile_or_email').'<')->toContain('Mobile number or email');
});

/* ---------------------------------------------------------------- order history */

it('lists the account’s orders from Banij, keeps each here, and opens it for its owner', function () {
    $customer = storefrontAccount();
    $customer->forceFill(['banij_customer_id' => '01BANIJCUST', 'mobile_verified_at' => now()])->save();
    // Placed as a guest with the same number, already known here, not in any account.
    storefrontRememberedOrder('01712-345678', '01GUEST', 'ORD-GUEST');
    $asked = [];
    $this->erp->on('GET /customers/01BANIJCUST/orders', function ($body, $query) use (&$asked) {
        $asked[] = $query;

        return [200, [
            'data' => [
                FakeErp::orderBody(['id' => '01NEW', 'reference' => 'ORD-NEW', 'status' => 'shipped', 'customer' => ['name' => 'Nusrat', 'phone' => '+8801712345678', 'email' => 'Nusrat@Example.com'], 'payment' => ['method' => 'cod']]),
                FakeErp::orderBody(['id' => '01GUEST', 'reference' => 'ORD-GUEST', 'status' => 'delivered']),
            ],
            'meta' => ['page' => 1, 'per_page' => 20, 'total' => 41, 'last_page' => 3, 'has_more' => true, 'verified' => ['mobile' => true, 'email' => false]],
        ]];
    })->on('GET /orders/01NEW', fn () => [200, FakeErp::orderBody(['id' => '01NEW', 'reference' => 'ORD-NEW', 'status' => 'shipped'])]);

    $html = $this->actingAs($customer)->get('/account/orders')->assertOk()->getContent();

    expect($asked[0])->toBe('page=1&limit=20')
        ->and($html)->toContain('ORD-NEW')->toContain('ORD-GUEST')->toContain('class="pager-wrap"')->toContain('?page=3');

    $new = Order::query()->where('public_id', '01NEW')->sole();
    expect((int) $new->customer_id)->toBe($customer->id)
        ->and($new->customer_mobile)->toBe('01712345678')
        ->and($new->customer_email)->toBe('nusrat@example.com')
        ->and(strlen($new->access_token))->toBe(40)
        ->and((int) Order::query()->where('public_id', '01GUEST')->value('customer_id'))->toBe($customer->id)
        ->and(Order::query()->where('public_id', '01GUEST')->value('status'))->toBe('delivered');

    // The owner opens it straight away; another visitor does not.
    $this->get('/order/01NEW')->assertOk()->assertSee('ORD-NEW');
    $this->get('/account/orders/01NEW')->assertRedirect(route('orders.show', ['id' => '01NEW']));

    auth()->logout();
    $this->flushSession();
    $this->get('/order/01NEW')->assertNotFound();
});

it('never shows or takes over an order that is in another account', function () {
    $other = storefrontAccount(['mobile' => '01912345678', 'email' => 'other@example.com']);
    storefrontRememberedOrder('01712-345678', '01THEIRS', 'ORD-THEIRS')->update(['customer_id' => $other->id]);
    $customer = storefrontAccount();
    $customer->forceFill(['banij_customer_id' => '01BANIJCUST'])->save();
    $this->erp->on('GET /customers/01BANIJCUST/orders', fn () => [200, [
        'data' => [FakeErp::orderBody(['id' => '01THEIRS', 'reference' => 'ORD-THEIRS'])],
        'meta' => ['page' => 1, 'per_page' => 20, 'total' => 1, 'last_page' => 1, 'has_more' => false, 'verified' => ['mobile' => true, 'email' => false]],
    ]]);

    $html = $this->actingAs($customer)->get('/account/orders')->assertOk()->getContent();

    expect($html)->not->toContain('ORD-THEIRS')
        ->and((int) Order::query()->where('public_id', '01THEIRS')->value('customer_id'))->toBe($other->id);
    $this->get('/order/01THEIRS')->assertNotFound();
});

it('falls back to the orders kept here when Banij has no such list or cannot be reached', function () {
    $customer = storefrontAccount();
    $customer->forceFill(['banij_customer_id' => '01BANIJCUST'])->save();
    storefrontRememberedOrder('01712-345678', '01MINE', 'ORD-MINE')->update(['customer_id' => $customer->id]);

    // An older Banij: 404 for the route.
    $this->actingAs($customer)->get('/account/orders')->assertOk()->assertSee('ORD-MINE');

    $this->erp->on('GET /customers/01BANIJCUST/orders', fn () => [503, ['error' => ['code' => 'unavailable', 'message' => 'Down']]]);
    $html = $this->get('/account/orders')->assertOk()->getContent();
    expect($html)->toContain('ORD-MINE')->not->toContain(t('error.unavailable_title'));
});

it('still adds an earlier order with its reference and number', function () {
    $customer = storefrontAccount();
    storefrontRememberedOrder('8801712345678', '01EARLY', 'ORD-EARLY');
    $this->actingAs($customer);

    storefrontPost($this, '/account/orders/add', ['reference' => 'ORD-EARLY', 'mobile' => '01712345678'])->assertRedirect(route('account.orders'));
    expect((int) Order::query()->where('public_id', '01EARLY')->value('customer_id'))->toBe($customer->id);
});

/* ---------------------------------------------------------------- data */

it('keeps an order’s number and email in one spelling', function () {
    $checkout = storefrontCheckout(['customer_json' => ['name' => 'N', 'phone' => '+880 1712-345678', 'email' => ' Nusrat@Example.COM ']]);
    $order = app(Orders::class)->remember(['id' => '01X', 'reference' => 'ORD-X', 'status' => 'confirmed', 'totals' => ['grand_total' => FakeErp::moneyBody('10.00')]], $checkout);

    expect($order->customer_mobile)->toBe('01712345678')->and($order->customer_email)->toBe('nusrat@example.com')
        ->and(app(Orders::class)->lookup('ORD-X', '+8801712345678')?->id)->toBe($order->id);
});

it('tidies the numbers and emails kept before, and the lookup still finds them', function () {
    $row = fn (string $id, string $mobile, ?string $email) => DB::table('orders')->insert([
        'public_id' => $id, 'reference' => 'ORD-'.$id, 'storefront_order_reference' => 'SF-'.$id, 'access_token' => str_repeat('a', 40),
        'customer_name' => 'N', 'customer_mobile' => $mobile, 'customer_email' => $email, 'status' => 'confirmed',
        'payment_method' => 'cod', 'grand_total' => '1', 'currency' => 'BDT', 'placed_at' => now(), 'updated_at' => now(),
    ]);
    $row('A', '8801712345678', ' Nusrat@Example.com ');
    $row('B', '+8801812345678', null);
    $row('C', '1912345678', '');
    $row('D', '12345', 'x@y.z');
    DB::table('customers')->insert(['name' => 'N', 'mobile' => '01712345678', 'email' => ' Mixed@Case.COM', 'password' => 'x', 'created_at' => now(), 'updated_at' => now()]);

    (require database_path('migrations/2026_12_06_000002_normalise_customer_contacts.php'))->up();

    expect(DB::table('orders')->orderBy('public_id')->pluck('customer_mobile')->all())->toBe(['01712345678', '01812345678', '01912345678', '12345'])
        ->and(DB::table('orders')->orderBy('public_id')->pluck('customer_email')->all())->toBe(['nusrat@example.com', null, null, 'x@y.z'])
        ->and(DB::table('customers')->value('email'))->toBe('mixed@case.com')
        ->and(app(Orders::class)->lookup('ORD-A', '+880 1712-345678'))->not->toBeNull();
});

it('registers every account that has no Banij record yet, and can run again', function () {
    $made = 0;
    $this->erp->on('POST /customers', function ($body) use (&$made) {
        $made++;

        return [201, ['id' => '01B'.substr($body['storefront_customer_reference'], 12)]];
    });
    $first = storefrontAccount();
    $second = storefrontAccount(['mobile' => '01912345678', 'email' => null]);
    $linked = storefrontAccount(['mobile' => '01812345678', 'email' => 'linked@example.com']);
    $linked->forceFill(['banij_customer_id' => '01ALREADY'])->save();

    $this->artisan('storefront:sync-customers')->assertSuccessful();

    expect($made)->toBe(2)
        ->and($first->fresh()->banij_customer_id)->toBe('01B'.$first->id)
        ->and($second->fresh()->banij_customer_id)->toBe('01B'.$second->id)
        ->and($linked->fresh()->banij_customer_id)->toBe('01ALREADY');

    $this->artisan('storefront:sync-customers')->assertSuccessful();
    expect($made)->toBe(2);
});

it('stops early, and says so, when Banij keeps refusing', function () {
    $this->erp->on('POST /customers', fn () => [503, ['error' => ['code' => 'unavailable', 'message' => 'Down']]]);
    foreach (['01712345678', '01812345678', '01912345678', '01612345678'] as $n => $mobile) {
        storefrontAccount(['mobile' => $mobile, 'email' => 'c'.$n.'@example.com']);
    }

    $this->artisan('storefront:sync-customers')->assertFailed();

    // Three attempts (each retried by the client), not four.
    expect(collect($this->erp->calls('POST', '/customers'))->pluck('body.storefront_customer_reference')->unique())->toHaveCount(3)
        ->and(Customer::query()->whereNull('banij_customer_id')->count())->toBe(4);
});

it('works in Bangla', function () {
    storefrontVerifyingBanij($this->erp);
    storefrontPost($this, '/register', ['name' => 'Karim Rahman', 'email' => '', 'phone' => '01812345678', 'password' => 'long-enough-1', 'password_confirmation' => 'long-enough-1'], [], ['sf_locale' => 'bn']);

    expect($this->withUnencryptedCookies(['sf_locale' => 'bn'])->get('/register/verify')->assertOk()->getContent())
        ->toContain('এসএমএসে পাঠানো কোডটি লিখুন')->toContain('যাচাই করুন');

    $customer = storefrontAccount();
    expect($this->actingAs($customer)->withUnencryptedCookies(['sf_locale' => 'bn'])->get('/account/orders')->getContent())
        ->toContain('আগের সব অর্ডার দেখতে মোবাইল নম্বর যাচাই করুন');
});
