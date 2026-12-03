<?php

use App\Erp\Client;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Tests\Support\FakeErp;

/*
| The connection to Banij speaks Banij's names first — the Banij-HMAC-SHA256
| signature and X-Banij-* headers — and still works with a Banij server that
| knows only the earlier Feriwala names, so updating either side never stops
| a live shop.
*/

it('signs with the Banij scheme and sends the X-Banij-* headers, with the earlier copies alongside', function () {
    $erp = FakeErp::shop();

    app(Client::class)->get('/site');

    $call = $erp->calls('GET', '/site')[0];
    $headers = array_change_key_case($call['headers']);

    expect($headers['authorization'])->toStartWith('Banij-HMAC-SHA256 Credential=')
        ->and($headers)->toHaveKeys(['x-banij-timestamp', 'x-banij-nonce', 'x-feriwala-timestamp', 'x-feriwala-nonce'])
        ->and($headers['x-banij-nonce'])->toBe($headers['x-feriwala-nonce']);
});

it('falls back to the earlier signature name when Banij has not been updated yet, and remembers it', function () {
    $erp = FakeErp::shop();
    $erp->on('GET /orders/01OLD', function ($body, $query, array $headers) {
        $auth = $headers['authorization'] ?? '';

        return str_starts_with($auth, 'Feriwala-HMAC-SHA256')
            ? [200, FakeErp::orderBody(['id' => '01OLD'])]
            : [401, ['error' => ['code' => 'unauthenticated', 'message' => 'Unknown scheme']]];
    });

    $order = app(Client::class)->get('/orders/01OLD');
    expect($order['id'] ?? ($order['data']['id'] ?? null))->toBe('01OLD')
        ->and(Cache::get(Client::LEGACY_SIGNATURE_KEY))->toBeTrue();

    // Remembered: the next request goes straight to the earlier name.
    app(Client::class)->get('/orders/01OLD');
    expect($erp->calls('GET', '/orders/01OLD'))->toHaveCount(3);
});

it('takes Banij webhooks under the X-Banij-* headers as well as the earlier ones', function () {
    $body = json_encode(['event' => 'website.updated', 'occurred_at' => gmdate('c'), 'website_id' => 'wsk_TEST', 'data' => []]);
    $timestamp = (string) time();
    $signature = 'sha256='.hash_hmac('sha256', $timestamp.'.'.$body, (string) config('storefront.webhook_secret'));

    $this->call('POST', '/webhooks/banij-api', [], [], [], [
        'HTTP_X_BANIJ_SIGNATURE' => $signature,
        'HTTP_X_BANIJ_TIMESTAMP' => $timestamp,
        'HTTP_X_BANIJ_DELIVERY' => (string) Str::ulid(),
        'HTTP_X_BANIJ_EVENT' => 'website.updated',
        'CONTENT_TYPE' => 'application/json',
    ], $body)->assertOk()->assertJsonPath('status', 'ok');

    // A forged one is still refused.
    $this->call('POST', '/webhooks/banij-api', [], [], [], [
        'HTTP_X_BANIJ_SIGNATURE' => 'sha256='.str_repeat('0', 64),
        'HTTP_X_BANIJ_TIMESTAMP' => $timestamp,
        'HTTP_X_BANIJ_DELIVERY' => (string) Str::ulid(),
        'CONTENT_TYPE' => 'application/json',
    ], $body)->assertUnauthorized();
});
