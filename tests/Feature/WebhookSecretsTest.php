<?php

use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Support\FakeErp;

/*
 * Since 1.5.0 a shop does not depend on a secret pasted into .env: a delivery
 * it cannot verify makes it ask Banij which secret is in use (at most once a
 * minute), and every refusal says why.
 */

const WEBHOOK_SECRETS_NEW = 'whsec_new_secret_from_banij_0001';

const WEBHOOK_SECRETS_OLD = 'whsec_old_secret_from_banij_0002';

beforeEach(function () {
    config(['storefront.webhook_secret' => 'whsec_pasted_long_ago_000000000']);
    $this->erp = FakeErp::shop();
    $this->erp->on('GET /webhook', fn () => [200, ['webhook' => [
        'url' => 'https://shop.test/webhooks/banij-api', 'secret' => WEBHOOK_SECRETS_NEW, 'previous_secret' => WEBHOOK_SECRETS_OLD,
        'previous_secret_expires_at' => now()->addDay()->toIso8601String(), 'active' => true,
    ]]]);
});

function webhookSecretsDelivery(object $test, string $secret, ?int $timestamp = null): TestResponse
{
    $body = (string) json_encode(['event' => 'website.updated', 'occurred_at' => gmdate('c'), 'data' => ['id' => '01SITE']]);
    $timestamp ??= time();

    return $test->call('POST', '/webhooks/banij-api', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_BANIJ_SIGNATURE' => 'sha256='.hash_hmac('sha256', $timestamp.'.'.$body, $secret),
        'HTTP_X_BANIJ_TIMESTAMP' => (string) $timestamp,
        'HTTP_X_BANIJ_DELIVERY' => (string) Str::ulid(),
        'HTTP_X_BANIJ_EVENT' => 'website.updated',
    ], $body);
}

it('learns the secret from Banij when a delivery does not verify, and keeps it', function () {
    webhookSecretsDelivery($this, WEBHOOK_SECRETS_NEW)->assertOk()->assertJsonPath('status', 'ok');
    // The previous one works while Banij says it does.
    webhookSecretsDelivery($this, WEBHOOK_SECRETS_OLD)->assertOk();

    expect($this->erp->calls('GET', '/webhook'))->toHaveCount(1);

    // What Banij said replaces the pasted value.
    webhookSecretsDelivery($this, 'whsec_pasted_long_ago_000000000')->assertUnauthorized()->assertJsonPath('reason', 'signature_mismatch');
});

it('asks Banij at most once a minute, however many forged deliveries arrive', function () {
    foreach (range(1, 5) as $ignored) {
        webhookSecretsDelivery($this, 'whsec_forged_000000000000000000')->assertUnauthorized()
            ->assertJson(['error' => 'invalid_signature', 'reason' => 'signature_mismatch']);
    }

    expect($this->erp->calls('GET', '/webhook'))->toHaveCount(1);

    $this->travel(61)->seconds();
    webhookSecretsDelivery($this, 'whsec_forged_000000000000000000')->assertUnauthorized();

    expect($this->erp->calls('GET', '/webhook'))->toHaveCount(2);
});

it('says why a delivery is refused', function () {
    webhookSecretsDelivery($this, WEBHOOK_SECRETS_NEW, time() - 900)->assertUnauthorized()->assertJsonPath('reason', 'stale_timestamp');

    // A stale delivery never makes the shop ask Banij.
    expect($this->erp->calls('GET', '/webhook'))->toBe([]);

    config(['storefront.webhook_secret' => null]);
    $this->erp->on('GET /webhook', fn () => [404, ['error' => ['code' => 'webhook_not_configured', 'message' => 'No webhook address is set for this website yet.']]]);

    webhookSecretsDelivery($this, WEBHOOK_SECRETS_NEW)->assertUnauthorized()->assertJsonPath('reason', 'no_secret');

    // Banij said none is set: it is not asked again for an hour.
    $this->travel(5)->minutes();
    webhookSecretsDelivery($this, WEBHOOK_SECRETS_NEW)->assertUnauthorized();

    expect($this->erp->calls('GET', '/webhook'))->toHaveCount(1);
});

it('records a delivery even after Banij stopped waiting for the answer', function () {
    ignore_user_abort(false);

    webhookSecretsDelivery($this, WEBHOOK_SECRETS_NEW)->assertOk();

    expect((bool) ignore_user_abort())->toBeTrue()
        ->and(file_get_contents(public_path('.htaccess')))->toContain('RewriteRule ^webhooks?/ - [E=noabort:1]')
        ->and(file_get_contents(base_path('.htaccess')))->toContain('RewriteRule ^webhooks?/ - [E=noabort:1]')->toContain('RewriteRule ^\.well-known/ - [L]');
});
