<?php

use App\Services\Site;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Support\FakeErp;

/*
 * Banij's webhooks reach this storefront at /webhooks/banij-api (stores connected
 * from now on), and still at /webhook/banij-api and /webhooks/feriwala (stores
 * connected before). All
 * take the same signed payload, check it the same way, and do the same thing.
 */

beforeEach(fn () => config(['storefront.webhook_secret' => 'test-webhook-secret-value-123']));

function signedWebhook($test, string $path, array $payload, ?string $secret = null): TestResponse
{
    $body = (string) json_encode($payload);
    $timestamp = (string) time();
    $signature = 'sha256='.hash_hmac('sha256', $timestamp.'.'.$body, $secret ?? 'test-webhook-secret-value-123');

    return $test->call('POST', $path, [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_FERIWALA_SIGNATURE' => $signature,
        'HTTP_X_FERIWALA_TIMESTAMP' => $timestamp,
        'HTTP_X_FERIWALA_DELIVERY' => (string) Str::ulid(),
        'HTTP_X_FERIWALA_EVENT' => $payload['event'],
    ], $body);
}

it('takes a signed delivery at both addresses, and refuses a forged one at both', function (string $path) {
    FakeErp::shop();
    app(Site::class)->get();
    expect(DB::table('api_cache')->where('tag', Site::TAG)->count())->toBeGreaterThan(0);

    signedWebhook($this, $path, ['event' => 'website.updated', 'occurred_at' => gmdate('c'), 'data' => ['id' => '01SITE']])
        ->assertOk()->assertJsonPath('status', 'ok');

    // The site read was dropped: the next page reads it again.
    expect(DB::table('api_cache')->where('tag', Site::TAG)->count())->toBe(0);

    signedWebhook($this, $path, ['event' => 'website.updated', 'data' => []], 'wrong-secret')
        ->assertStatus(401);
})->with(['the address' => '/webhooks/banij-api', 'the previous address' => '/webhook/banij-api', 'the first address' => '/webhooks/feriwala']);
