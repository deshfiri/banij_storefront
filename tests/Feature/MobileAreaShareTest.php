<?php

use App\Models\Customer;
use App\Services\Basket;
use Tests\Support\FakeErp;

it('accepts only real Bangladeshi mobile numbers', function (string $typed, string $expected) {
    expect(Customer::normaliseMobile($typed))->toBe($expected);
})->with([
    ['01712345678', '01712345678'],
    ['017-1234-5678', '01712345678'],
    ['+880 1712-345678', '01712345678'],
    ['8801712345678', '01712345678'],
    ['1912345678', '01912345678'],
    ['01312345678', '01312345678'],
    ['01212345678', ''],      // no such operator
    ['0171234567', ''],       // one digit short
    ['017123456789', ''],     // one digit long
    ['02712345678', ''],      // a landline
    ['+44 7700 900123', ''],  // not Bangladeshi
]);

it('refuses a number that is not a Bangladeshi mobile at checkout and sign up', function () {
    FakeErp::shop([FakeErp::productBody('cotton-panjabi')]);

    storefrontPost($this, '/checkout', storefrontDetails(['phone' => '01212345678']), [], [Basket::COOKIE => storefrontBasket()])
        ->assertSessionHasErrors('phone');

    storefrontPost($this, '/register', ['name' => 'Karim', 'email' => 'k@example.com', 'phone' => '0171234567', 'password' => 'long-enough-1', 'password_confirmation' => 'long-enough-1'])
        ->assertSessionHasErrors('phone');
});

it('saves an address with its delivery area, as checkout asks for it', function () {
    FakeErp::shop();
    $me = Customer::query()->create(['name' => 'Nusrat', 'mobile' => '01712345678', 'email' => 'n@example.com', 'password' => 'secret-pass-1']);
    $this->actingAs($me);

    storefrontPost($this, '/account/addresses', [
        'name' => 'Nusrat', 'phone' => '+880 1712-345678', 'line1' => 'House 7, Road 3',
        'city' => 'Dhanmondi', 'district' => 'Dhaka', 'area_id' => 'upazila:26:01',
        'area_path' => json_encode(['division:-:30', 'district:30:26', 'upazila:26:01']),
    ])->assertRedirect(route('account.addresses'));

    $saved = $me->addresses()->sole();

    expect($saved->phone)->toBe('01712345678')
        ->and($saved->area_id)->toBe('upazila:26:01')
        ->and($saved->area_path)->toBe(['division:-:30', 'district:30:26', 'upazila:26:01']);

    // The form shows the same District → Area picker as checkout, opening on the saved area.
    expect($this->get('/account/addresses/'.$saved->id.'/edit')->assertOk()->getContent())
        ->toContain('id="place-district"')->toContain('id="place-area"')->not->toContain('id="area-upazila"')
        ->toContain('data-area-path="[&quot;division:-:30&quot;,&quot;district:30:26&quot;,&quot;upazila:26:01&quot;]"');
});

it('saves an address with a District and Area of the new list', function () {
    FakeErp::shop();
    $me = Customer::query()->create(['name' => 'Nusrat', 'mobile' => '01712345678', 'email' => 'n@example.com', 'password' => 'secret-pass-1']);
    $this->actingAs($me);

    storefrontPost($this, '/account/addresses', [
        'name' => 'Nusrat', 'phone' => '01712345678', 'line1' => 'House 7', 'city' => 'Savar', 'district' => 'Dhaka',
        'area_id' => 'area:26:9', 'area_path' => json_encode(['district:30:26', 'area:26:9']),
    ])->assertRedirect(route('account.addresses'));

    $saved = $me->addresses()->sole();

    expect($saved->area_id)->toBe('area:26:9')
        ->and($saved->area_path)->toBe(['district:30:26', 'area:26:9'])
        ->and($this->get('/account/addresses/'.$saved->id.'/edit')->assertOk()->getContent())->toContain('id="place-area"');
});

it('drops an area path that does not end in the chosen area', function () {
    FakeErp::shop();
    $me = Customer::query()->create(['name' => 'Nusrat', 'mobile' => '01712345678', 'email' => 'n@example.com', 'password' => 'secret-pass-1']);
    $this->actingAs($me);

    storefrontPost($this, '/account/addresses', [
        'name' => 'Nusrat', 'phone' => '01712345678', 'line1' => 'House 7', 'city' => 'Dhaka',
        'area_id' => 'upazila:26:01', 'area_path' => json_encode(['<script>']),
    ])->assertRedirect(route('account.addresses'));

    expect($me->addresses()->sole()->area_path)->toBeNull();
});

it('shows a share button and more from the same category on a product', function () {
    FakeErp::shop([
        FakeErp::productBody('cotton-panjabi'),
        FakeErp::productBody('silk-panjabi', 'FW-2-M', true, ['name' => 'Silk Panjabi']),
        FakeErp::productBody('linen-panjabi', 'FW-3-M', true, ['name' => 'Linen Panjabi']),
    ]);

    $html = $this->get('/product/cotton-panjabi')->assertOk()->getContent();

    expect($html)->toContain('data-share')->toContain('You may also like')->toContain('Silk Panjabi');
});
