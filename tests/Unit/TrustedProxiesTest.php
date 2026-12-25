<?php

use App\Support\TrustedProxies;

/*
| Which machines in front of the shop are believed when they say who the
| visitor is: any of them, the ones listed, or none.
*/

it('reads TRUSTED_PROXY as any proxy, a list of proxies, or none', function (mixed $setting, string|array|null $believed) {
    expect(TrustedProxies::from($setting))->toBe($believed);
})->with([
    'off' => [false, null],
    'zero' => ['0', null],
    'empty' => ['', null],
    'unset' => [null, null],
    'on' => [true, '*'],
    'one' => ['1', '*'],
    'true' => ['true', '*'],
    'one address' => ['10.0.0.5', ['10.0.0.5']],
    'addresses and ranges' => [' 10.0.0.5, 173.245.48.0/20 ,2400:cb00::/32', ['10.0.0.5', '173.245.48.0/20', '2400:cb00::/32']],
    'nonsense dropped' => ['10.0.0.5,proxy.example,10.0.0.0/33', ['10.0.0.5']],
    'only nonsense' => ['proxy.example', null],
]);
