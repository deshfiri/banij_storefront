<?php

use App\Models\Customer;
use App\Services\Basket;
use App\Support\Tracking;
use Tests\Support\FakeErp;

/*
 * Marketing and conversion tracking on the storefront: Banij's public ids only,
 * a nonce'd CSP that admits the tags, the e-commerce events each page pushes,
 * the visit sent with each order, browser events relayed for Meta and TikTok,
 * the first-party attribution cookie, consent, and the product feeds.
 */

function trackingSite(array $overrides = []): array
{
    return ['tracking' => array_replace_recursive([
        'consent_mode' => 'granted',
        'cod_purchase_trigger' => 'confirmed',
        'google' => ['gtm_container_id' => 'GTM-ABC1234', 'ga4_measurement_id' => 'G-ABC123XYZ', 'ads_conversion_id' => 'AW-123456789', 'ads_conversion_label' => 'AbC-123_x', 'search_console_verification' => 'abcdefghijklmnop', 'browser_tags' => 'gtag', 'enhanced_conversions' => true, 'feed' => true, 'server_events' => true],
        'meta' => ['pixel_id' => '1234567890123', 'domain_verification' => 'abcdefghij12345', 'browser_tags' => 'pixel', 'feed' => true, 'server_events' => true],
        'tiktok' => ['pixel_id' => 'C9TESTPIXEL1234', 'browser_tags' => 'pixel', 'feed' => true, 'server_events' => true],
    ], $overrides)];
}

/** @return list<array<string, mixed>> the events a page pushes */
function trackedEvents(string $html): array
{
    preg_match_all('#<script type="application/json" class="sf-ev">(.*?)</script>#s', $html, $matches);

    return array_map(static fn (string $json) => json_decode($json, true), $matches[1]);
}

describe('tags', function () {
    it('runs the tags with Banij\'s public ids, a nonce and the verification codes', function () {
        FakeErp::shop([], trackingSite());

        $response = $this->get('/')->assertOk();
        $csp = (string) $response->headers->get('Content-Security-Policy');
        preg_match("/'nonce-([^']+)'/", $csp, $nonce);
        $html = $response->getContent();

        expect($csp)->toContain("'strict-dynamic'")->toContain('https://connect.facebook.net')->toContain('connect-src')
            ->and($nonce[1] ?? null)->not->toBeNull()
            ->and($html)->toContain('nonce="'.$nonce[1].'"')
            ->toContain('/js/tracking.js')
            ->toContain('<meta name="google-site-verification" content="abcdefghijklmnop">')
            ->toContain('<meta name="facebook-domain-verification" content="abcdefghij12345">')
            ->toContain('"pixel_id":"1234567890123"')
            ->toContain('"gtm_container_id":"GTM-ABC1234"');
    });

    it('keeps the strict page policy and no tag when the shop runs none', function () {
        FakeErp::shop();

        $response = $this->get('/')->assertOk();

        expect((string) $response->headers->get('Content-Security-Policy'))->toContain("script-src 'self';")->not->toContain('nonce-')
            ->and($response->getContent())->not->toContain('tracking.js')->not->toContain('sf-tracking-config');
    });

    it('drops an id that is not in its platform\'s shape', function () {
        FakeErp::shop([], ['tracking' => ['meta' => ['pixel_id' => '"><script>alert(1)</script>'], 'google' => ['ga4_measurement_id' => 'javascript:x']]]);

        $html = $this->get('/')->assertOk()->getContent();

        expect($html)->not->toContain('alert(1)')->not->toContain('javascript:x')->not->toContain('tracking.js');
    });

    it('asks for consent first when the shop says so', function () {
        FakeErp::shop([], trackingSite(['consent_mode' => 'ask']));

        expect($this->get('/')->getContent())->toContain('data-consent')->toContain('data-consent-choice="granted"');
        expect($this->withUnencryptedCookies([Tracking::CONSENT_COOKIE => 'denied'])->get('/')->getContent())->not->toContain('data-consent-choice');
    });
});

describe('events', function () {
    it('pushes the product viewed, with the variant SKU the feeds and orders use', function () {
        FakeErp::shop([FakeErp::productBody('cotton-panjabi')], trackingSite());

        $events = trackedEvents($this->get('/product/cotton-panjabi')->assertOk()->getContent());
        $view = collect($events)->firstWhere('event', 'view_item');

        expect($view['items'][0])->toMatchArray(['id' => 'FW-1-M', 'name' => 'Cotton Panjabi', 'brand' => 'Aarong', 'category' => 'Panjabi', 'price' => 2490])
            ->and($view['event_id'])->toStartWith('view_item.');
    });

    it('pushes a search and the list it found', function () {
        FakeErp::shop([FakeErp::productBody('cotton-panjabi')], trackingSite());

        $events = collect(trackedEvents($this->get('/search?q=panjabi')->getContent()));

        expect($events->firstWhere('event', 'search')['search_term'])->toBe('panjabi')
            ->and($events->firstWhere('event', 'view_item_list')['items'][0]['id'])->toBe('FW-1-M');
    });

    it('answers an add to cart with its event, and carries it to the next page without script', function () {
        FakeErp::shop([FakeErp::productBody('cotton-panjabi')], trackingSite())
            ->on('POST /checkout/quote', fn () => [200, ['data' => FakeErp::quoteData(1)]]);

        $json = $this->withSession(['_token' => 'tok'])
            ->withHeaders(['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'])
            ->post('/cart/add', ['_token' => 'tok', 'product' => 'cotton-panjabi', 'sku' => 'FW-1-M', 'quantity' => '1']);

        expect($json->json('track.0.event'))->toBe('add_to_cart')->and($json->json('track.0.items.0.id'))->toBe('FW-1-M');

        $this->flushHeaders();
        storefrontPost($this, '/cart/add', ['product' => 'cotton-panjabi', 'sku' => 'FW-1-M', 'quantity' => '1'])->assertRedirect();
        expect(session('sf_track.0.event'))->toBe('add_to_cart');
    });

    it('pushes no event at all when the shop runs no tag', function () {
        FakeErp::shop([FakeErp::productBody('cotton-panjabi')]);

        expect(trackedEvents($this->get('/product/cotton-panjabi')->getContent()))->toBe([]);
    });

    it('counts a purchase in the browser only at the shop\'s chosen moment, with the order\'s shared event id', function () {
        $tracking = app(Tracking::class);
        $order = FakeErp::orderBody(['storefront_order_reference' => 'SF-2026-000777', 'status' => 'customer_verification_pending', 'payment' => ['method' => 'cod']]);

        $tracking->load(['tracking' => Tracking::normalise(trackingSite()['tracking'])]);
        expect(array_column($tracking->orderEvents($order, 'placed'), 'event'))->toBe(['place_order'])
            ->and(array_column($tracking->orderEvents($order, 'confirmed'), 'event_id'))->toBe(['purchase.SF-2026-000777']);

        $tracking->load(['tracking' => Tracking::normalise(trackingSite(['cod_purchase_trigger' => 'placed'])['tracking'])]);
        expect(array_column($tracking->orderEvents($order, 'placed'), 'event'))->toBe(['place_order', 'purchase']);

        $tracking->load(['tracking' => Tracking::normalise(trackingSite(['cod_purchase_trigger' => 'delivered'])['tracking'])]);
        expect(array_column($tracking->orderEvents($order, 'confirmed'), 'event'))->toBe([]);

        $online = FakeErp::orderBody(['storefront_order_reference' => 'SF-9', 'status' => 'paid', 'payment' => ['method' => 'online']]);
        expect(array_column($tracking->orderEvents($online, 'paid'), 'event'))->toBe(['purchase']);
    });
});

describe('server side', function () {
    it('sends the visit with the order: click ids, cookies, GA client and consent', function () {
        $erp = FakeErp::shop([], trackingSite())
            ->on('POST /checkout/quote', fn () => [200, ['data' => FakeErp::quoteData(2)]])
            ->on('POST /orders', fn () => [201, ['data' => FakeErp::orderBody(['payment' => ['method' => 'cod']])]]);
        $basket = storefrontBasket();
        $details = storefrontDetails();
        $live = $this->withSession(['_token' => 'tok'])->withCredentials()->withUnencryptedCookies([Basket::COOKIE => $basket])
            ->postJson('/checkout/quote', ['area_id' => $details['area_id'], 'payment_method' => 'cod'], ['X-CSRF-TOKEN' => 'tok']);
        $details += ['checkout_intent' => str_repeat('a', 40), 'checkout_offer' => $live->json('offer')];

        $this->withHeaders(['Cookie' => '_ga=GA1.1.111.222; _fbp=fb.1.1700000000000.99; _ttp=ttpcookievalue', 'User-Agent' => 'Mozilla/5.0 Test'])
            ->withSession(['_token' => 'tok'])
            ->withCookies([Tracking::ATTRIBUTION_COOKIE => json_encode(['gclid' => 'Cj0KCQgclid', 'utm_source' => 'google', 'utm_campaign' => 'eid'])])
            ->withUnencryptedCookies([Basket::COOKIE => $basket])
            ->post('/checkout', ['_token' => 'tok'] + $details)
            ->assertRedirect();

        $tracking = $erp->calls('POST', '/orders')[0]['body']['tracking'];

        expect($tracking['client'])->toMatchArray(['ga_client_id' => '111.222', 'fbp' => 'fb.1.1700000000000.99', 'ttp' => 'ttpcookievalue', 'gclid' => 'Cj0KCQgclid', 'user_agent' => 'Mozilla/5.0 Test'])
            ->and($tracking['utm'])->toMatchArray(['source' => 'google', 'campaign' => 'eid'])
            ->and($tracking['consent']['ad_user_data'])->toBe('granted')
            ->and(collect(session('sf_track'))->pluck('event')->all())->toContain('place_order');
    });

    it('relays the events Meta and TikTok deduplicate, with the signed-in customer hashed, and never a purchase', function () {
        $erp = FakeErp::shop([], trackingSite())->on('POST /tracking/events', fn () => [202, ['status' => 'accepted']]);
        $customer = Customer::query()->create(['name' => 'Nusrat', 'mobile' => '01712345678', 'email' => 'Nusrat@Example.com', 'password' => 'secret-pass-1']);

        $this->actingAs($customer)->withSession(['_token' => 'tok'])
            ->postJson('/tracking/events', ['events' => [
                ['event' => 'add_to_cart', 'event_id' => 'add_to_cart.abc123', 'value' => 2490, 'items' => [['id' => 'FW-1-M', 'name' => 'Cotton Panjabi', 'price' => 2490, 'quantity' => 1]]],
                ['event' => 'purchase', 'event_id' => 'purchase.SF-1', 'value' => 999999],
            ], 'page_url' => 'https://shop.test/product/cotton-panjabi'], ['X-CSRF-TOKEN' => 'tok'])
            ->assertNoContent();

        $body = $erp->calls('POST', '/tracking/events')[0]['body'];

        expect($body['events'])->toHaveCount(1)
            ->and($body['events'][0]['event'])->toBe('add_to_cart')
            ->and($body['events'][0]['user']['em'])->toBe(hash('sha256', 'nusrat@example.com'))
            ->and($body['events'][0]['user']['ph'])->toBe(hash('sha256', '8801712345678'))
            ->and($body['context']['page_url'])->toBe('https://shop.test/product/cotton-panjabi');
    });

    it('relays nothing for a shop without server-side events', function () {
        $erp = FakeErp::shop([], trackingSite(['meta' => ['server_events' => false], 'tiktok' => ['server_events' => false]]));

        $this->withSession(['_token' => 'tok'])->postJson('/tracking/events', ['events' => [['event' => 'view_item', 'event_id' => 'view_item.x123456']]], ['X-CSRF-TOKEN' => 'tok'])->assertNoContent();

        expect($erp->calls('POST', '/tracking/events'))->toBe([]);
    });

    it('remembers where a visitor came from in a first-party cookie', function () {
        FakeErp::shop([], trackingSite());

        $response = $this->get('/?utm_source=facebook&utm_campaign=eid&fbclid=IwAR123&other=ignored');
        $value = json_decode((string) $response->getCookie(Tracking::ATTRIBUTION_COOKIE)?->getValue(), true);

        expect($value)->toMatchArray(['utm_source' => 'facebook', 'utm_campaign' => 'eid', 'fbclid' => 'IwAR123'])
            ->and($value)->not->toHaveKey('other');
    });
});

describe('product feeds', function () {
    it('serves Google\'s RSS, Meta\'s RSS and TikTok\'s CSV, one row per variant, and tells Banij', function () {
        $erp = FakeErp::shop([
            FakeErp::productBody('cotton-panjabi'),
            FakeErp::productBody('sold-out', 'SO-1', false),
        ], trackingSite())->on('POST /tracking/feeds', fn () => [200, ['status' => 'recorded']]);

        $google = $this->get('/feeds/google.xml')->assertOk();
        expect($google->headers->get('Content-Type'))->toContain('xml')
            ->and($google->getContent())
            ->toContain('xmlns:g="http://base.google.com/ns/1.0"')
            ->toContain('<g:id>FW-1-M</g:id>')
            ->toContain('<g:price>2490.00 BDT</g:price>')
            ->toContain('<g:availability>in_stock</g:availability>')
            ->toContain('<g:availability>out_of_stock</g:availability>')
            ->toContain('<g:brand>Aarong</g:brand>')
            ->toContain(route('products.show', ['slug' => 'cotton-panjabi']));

        expect($this->get('/feeds/meta.xml')->getContent())->toContain('<g:availability>in stock</g:availability>');

        $csv = $this->get('/feeds/tiktok.csv')->assertOk()->getContent();
        expect(strtok($csv, "\n"))->toBe('sku_id,item_group_id,title,description,availability,condition,price,sale_price,link,image_link,additional_image_link,brand,product_type')
            ->and($csv)->toContain('FW-1-M,')->toContain('"in stock",new,"2490.00 BDT"');

        expect(collect($erp->calls('POST', '/tracking/feeds'))->pluck('body.platform')->all())->toContain('google');
    });

    it('serves no feed the shop has not switched on', function () {
        FakeErp::shop([FakeErp::productBody('cotton-panjabi')], trackingSite(['meta' => ['feed' => false]]));

        $this->get('/feeds/meta.xml')->assertNotFound();
        $this->get('/feeds/other.xml')->assertNotFound();
    });
});
