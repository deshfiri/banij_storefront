<?php

use App\Erp\Client;
use App\Erp\ErpException;
use Illuminate\Support\Facades\Http;

/*
 * A fresh install whose .env does not connect the store yet (ERP_BASE_URL,
 * STORE_ID, STORE_TOKEN empty or still the example's) says so on every page,
 * with a 503 — never a 500 — and asks the ERP nothing.
 */

function notConnectedStore(array $erp): void
{
    config(['erp.base_url' => '', 'erp.store_id' => '', 'erp.store_token' => '', ...$erp]);
    app()->forgetInstance(Client::class);
    cache()->flush();
    Http::fake();
}

it('shows "opening soon" instead of failing when the store is not connected', function (array $erp, array $missing) {
    notConnectedStore($erp);
    config(['app.debug' => true]);

    $response = $this->get('/')->assertStatus(503);

    $response->assertSee(__('closed.not_connected_title'))
        ->assertSee('Set '.implode(', ', $missing).' in .env', false);

    expect(Client::missingSettings())->toBe($missing);
    Http::assertNothingSent();
})->with([
    'nothing set' => [[], ['ERP_BASE_URL', 'STORE_ID', 'STORE_TOKEN']],
    'the example values' => [['erp.base_url' => 'https://erp.example.com', 'erp.store_id' => 'wsk_XXXXXXXXXXXXXXXXXXXXXXXXXX'], ['ERP_BASE_URL', 'STORE_ID', 'STORE_TOKEN']],
    'only the token missing' => [['erp.base_url' => 'https://erp.test', 'erp.store_id' => 'wsk_TEST'], ['STORE_TOKEN']],
]);

it('never shows a customer the setting names', function () {
    notConnectedStore([]);
    config(['app.debug' => false]);

    $this->get('/')
        ->assertStatus(503)
        ->assertSee(__('closed.not_connected_body'))
        ->assertDontSee('STORE_TOKEN')
        ->assertDontSee('data-test="missing-settings"', false);
});

it('answers not_connected from the client itself, so nothing is sent unsigned', function () {
    notConnectedStore([]);

    expect(fn () => app(Client::class)->get('/site'))
        ->toThrow(fn (ErpException $exception) => expect($exception->errorCode)->toBe('not_connected'));

    Http::assertNothingSent();
});

it('answers the shop\'s own lookups with 503 too, not 500', function () {
    notConnectedStore([]);

    expect($this->getJson('/api/districts')->status())->toBe(503);
});
