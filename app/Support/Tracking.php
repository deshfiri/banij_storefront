<?php

namespace App\Support;

use App\Models\Customer;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * The shop's marketing and conversion tracking on this request: Google
 * (GTM, GA4, Ads), Meta Pixel and TikTok Pixel, as Banij configured them.
 *
 * Only public ids ever reach here — Banij keeps every server-side token. The
 * storefront renders the browser tags, pushes a standard e-commerce data layer,
 * relays the events Meta and TikTok deduplicate to Banij, and tells Banij about
 * the visit behind each order (click ids, UTM, cookies, consent) so the order's
 * server-side conversions are attributed to it.
 *
 * Every id is checked against its platform's shape before it is used, because
 * it ends up in a script; anything that does not match is dropped.
 */
final class Tracking
{
    public const ATTRIBUTION_COOKIE = 'sf_attr';

    public const CONSENT_COOKIE = 'sf_consent';

    private const PATTERNS = [
        'google' => [
            'gtm_container_id' => '/^GTM-[A-Z0-9]{4,12}$/',
            'ga4_measurement_id' => '/^G-[A-Z0-9]{4,15}$/',
            'ads_conversion_id' => '/^AW-\d{6,15}$/',
            'ads_conversion_label' => '/^[A-Za-z0-9_\-]{4,40}$/',
            'search_console_verification' => '/^[A-Za-z0-9_\-]{10,100}$/',
        ],
        'meta' => [
            'pixel_id' => '/^\d{8,20}$/',
            'domain_verification' => '/^[a-z0-9]{10,64}$/',
        ],
        'tiktok' => [
            'pixel_id' => '/^[A-Z0-9]{10,30}$/',
        ],
    ];

    /** @var list<array<string, mixed>> */
    private array $events = [];

    private ?string $nonce = null;

    /** @var array<string, mixed> */
    private array $config = [];

    /** The shop's settings as this request sees them. */
    public function load(array $site): void
    {
        $this->config = is_array($site['tracking'] ?? null) ? $site['tracking'] : self::normalise(null);
    }

    /**
     * Only well-formed ids and known switches; the rest is dropped.
     *
     * @return array<string, mixed>
     */
    public static function normalise(mixed $value): array
    {
        $value = is_array($value) ? $value : [];
        $config = [
            'consent_mode' => ($value['consent_mode'] ?? null) === 'ask' ? 'ask' : 'granted',
            'cod_purchase_trigger' => in_array($value['cod_purchase_trigger'] ?? null, ['placed', 'confirmed', 'delivered'], true) ? $value['cod_purchase_trigger'] : 'confirmed',
        ];

        foreach (self::PATTERNS as $platform => $fields) {
            $raw = is_array($value[$platform] ?? null) ? $value[$platform] : null;

            if ($raw === null) {
                continue;
            }

            $kept = [];

            foreach ($fields as $field => $pattern) {
                if (is_string($raw[$field] ?? null) && preg_match($pattern, $raw[$field]) === 1) {
                    $kept[$field] = $raw[$field];
                }
            }

            if ($platform === 'google' && is_string($raw['sgtm_url'] ?? null) && preg_match('#^https://[a-z0-9.\-]+(:\d+)?(/[A-Za-z0-9_\-/]*)?$#i', $raw['sgtm_url']) === 1) {
                $kept['sgtm_url'] = rtrim($raw['sgtm_url'], '/');
            }

            $kept['browser_tags'] = in_array($raw['browser_tags'] ?? null, ['gtm', 'gtag', 'pixel'], true) ? $raw['browser_tags'] : ($platform === 'google' ? 'gtag' : 'pixel');
            $kept['feed'] = (bool) ($raw['feed'] ?? false);
            $kept['server_events'] = (bool) ($raw['server_events'] ?? false);

            if ($platform === 'google') {
                $kept['enhanced_conversions'] = (bool) ($raw['enhanced_conversions'] ?? false);
            }

            $config[$platform] = $kept;
        }

        return $config;
    }

    /** @return array<string, mixed> */
    public function config(): array
    {
        return $this->config;
    }

    /** Whether any browser tag runs on this shop. */
    public function active(): bool
    {
        return $this->google('gtm_container_id') !== null || $this->google('ga4_measurement_id') !== null
            || $this->google('ads_conversion_id') !== null || $this->platformId('meta') !== null || $this->platformId('tiktok') !== null;
    }

    public function google(string $field): ?string
    {
        $value = $this->config['google'][$field] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    public function platformId(string $platform): ?string
    {
        $value = $this->config[$platform]['pixel_id'] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    /** Whether the shop has the product feed for a platform switched on. */
    public function feedEnabled(string $platform): bool
    {
        return (bool) ($this->config[$platform]['feed'] ?? false);
    }

    /** Whether any platform takes browser events relayed server-side (Meta, TikTok). */
    public function relays(): bool
    {
        return (bool) ($this->config['meta']['server_events'] ?? false) || (bool) ($this->config['tiktok']['server_events'] ?? false);
    }

    /** The nonce the page's own scripts carry when tags run. */
    public function nonce(): string
    {
        return $this->nonce ??= base64_encode(random_bytes(16));
    }

    /**
     * The script, connect and frame sources a page with tags needs. The page's
     * own scripts carry the nonce, and `strict-dynamic` lets the tags they load
     * load theirs (GTM, the pixels); browsers without it fall back to the hosts.
     *
     * @return array{script: string, connect: string, frame: string}|null null when no tag runs
     */
    public function csp(): ?array
    {
        if (! $this->active()) {
            return null;
        }

        $sgtm = $this->google('sgtm_url');
        $sgtmOrigin = $sgtm !== null ? (string) preg_replace('#^(https://[^/]+).*$#', '$1', $sgtm) : '';

        return [
            'script' => trim("'self' 'nonce-{$this->nonce()}' 'strict-dynamic' https://www.googletagmanager.com https://www.google-analytics.com https://googleads.g.doubleclick.net https://www.googleadservices.com https://connect.facebook.net https://analytics.tiktok.com {$sgtmOrigin}"),
            'connect' => "'self' https:",
            'frame' => "'self' https:",
        ];
    }

    /** An event to push on the page being drawn. */
    public function push(string $event, array $data = []): void
    {
        if ($this->active()) {
            $this->events[] = self::event($event, $data);
        }
    }

    /** An event for the next page this visitor sees (after a redirect). */
    public static function flash(string $event, array $data = []): void
    {
        if (app(self::class)->active()) {
            session()->push('sf_track', self::event($event, $data));
        }
    }

    /**
     * Every event to push on this page: those flashed by the last request,
     * then this page's own.
     *
     * @return list<array<string, mixed>>
     */
    public function events(): array
    {
        $flashed = session()->pull('sf_track', []);

        return [...(is_array($flashed) ? array_values($flashed) : []), ...$this->events];
    }

    /**
     * One event with its deduplication id.
     *
     * @return array<string, mixed>
     */
    public static function event(string $event, array $data = []): array
    {
        return ['event' => $event, 'event_id' => $data['event_id'] ?? $event.'.'.Str::lower((string) Str::ulid()), ...$data];
    }

    /**
     * Products as the data layer carries them, from a storefront product or
     * an order or cart line.
     *
     * @param  array<string, mixed>  $product
     * @return array{id: string, name: string, brand: ?string, category: ?string, variant: ?string, price: float, quantity: int}
     */
    public static function item(array $product, ?array $variant = null, int $quantity = 1): array
    {
        $variant ??= is_array($product['variants'][0] ?? null) ? $product['variants'][0] : [];
        $attributes = is_array($variant['attributes'] ?? null) ? array_filter($variant['attributes'], 'is_string') : [];

        return [
            'id' => (string) ($variant['sku'] ?? $product['sku'] ?? $product['id'] ?? ''),
            'name' => (string) ($product['name'] ?? ''),
            'brand' => is_string($product['brand']['name'] ?? null) ? $product['brand']['name'] : null,
            'category' => is_string($product['categories'][0]['name'] ?? null) ? $product['categories'][0]['name'] : null,
            'variant' => $attributes !== [] ? implode(' / ', $attributes) : null,
            'price' => (float) ($variant['price']['amount'] ?? 0),
            'quantity' => max(1, $quantity),
        ];
    }

    /**
     * An order line (the ERP's order or quote payload) as a data-layer item.
     *
     * @param  array<string, mixed>  $line
     * @return array{id: string, name: string, variant: ?string, price: float, quantity: int}
     */
    public static function line(array $line): array
    {
        return [
            'id' => (string) ($line['sku'] ?? ''),
            'name' => (string) ($line['name'] ?? $line['product_name'] ?? $line['sku'] ?? ''),
            'variant' => is_string($line['variant'] ?? null) ? $line['variant'] : null,
            'price' => (float) ($line['unit_price']['amount'] ?? 0),
            'quantity' => (int) ($line['quantity'] ?? 1),
        ];
    }

    /**
     * The browser events for an order at one of its moments, keeping Banij's
     * rule of one purchase per order:
     *
     * - `placed`: always `place_order`; and `purchase` when the shop counts a
     *   cash-on-delivery order at placement, or the order was confirmed at once
     *   and the shop counts at confirmation.
     * - `confirmed`: `purchase`, when the shop counts cash-on-delivery orders
     *   at the customer's confirmation.
     * - `paid`: `purchase` for an online order whose payment arrived.
     *
     * The purchase's event id is `purchase.{order}` — the one Banij's
     * server-side copy uses — so each platform keeps one of the two. A shop
     * that counts at delivery gets its purchase from Banij alone.
     *
     * @param  array<string, mixed>  $order  the ERP's order payload
     * @return list<array<string, mixed>>
     */
    public function orderEvents(array $order, string $moment): array
    {
        if (! $this->active()) {
            return [];
        }

        $reference = (string) ($order['storefront_order_reference'] ?? $order['reference'] ?? '');
        $cod = ($order['payment']['method'] ?? null) === 'cod';
        $status = (string) ($order['status'] ?? '');
        $trigger = (string) ($this->config['cod_purchase_trigger'] ?? 'confirmed');
        $items = array_map(static fn ($line) => is_array($line) ? self::line($line) : null, (array) ($order['items'] ?? []));
        $items = array_values(array_filter($items));
        $subtotal = (float) ($order['totals']['subtotal']['amount'] ?? 0) - (float) ($order['totals']['discount']['amount'] ?? 0);
        $common = [
            'transaction_id' => $reference,
            'currency' => (string) ($order['totals']['grand_total']['currency'] ?? 'BDT'),
            'value' => round($subtotal, 2),
            'shipping' => (float) ($order['totals']['shipping']['amount'] ?? 0),
            'tax' => (float) ($order['totals']['tax']['amount'] ?? 0),
            'payment_type' => $cod ? 'cash_on_delivery' : 'online',
            'items' => $items,
        ];

        $purchase = match ($moment) {
            'placed' => $cod && ($trigger === 'placed' || ($trigger === 'confirmed' && $status === 'confirmed')),
            'confirmed' => $cod && $trigger === 'confirmed',
            'paid' => ! $cod && in_array($status, ['paid', 'processing', 'stock_reserved', 'ready_for_fulfillment'], true),
            default => false,
        };

        $events = [];

        if ($moment === 'placed') {
            $events[] = self::event('place_order', ['event_id' => 'place_order.'.$reference, ...$common]);
        }

        if ($purchase && $reference !== '') {
            $events[] = self::event('purchase', ['event_id' => 'purchase.'.$reference, ...$common]);
        }

        return $events;
    }

    /**
     * Basket lines with the quote's prices, as data-layer items.
     *
     * @param  list<array<string, mixed>>  $items  basket lines (sku, quantity, name, variant)
     * @param  array<string, array<string, mixed>>  $prices  quote lines by SKU
     * @return list<array<string, mixed>>
     */
    public static function basketItems(array $items, array $prices): array
    {
        return array_values(array_map(static fn (array $line) => [
            'id' => (string) ($line['sku'] ?? ''),
            'name' => (string) ($line['name'] ?? $line['sku'] ?? ''),
            'variant' => is_string($line['variant'] ?? null) ? $line['variant'] : null,
            'price' => (float) ($prices[(string) ($line['sku'] ?? '')]['unit_price']['amount'] ?? 0),
            'quantity' => (int) ($line['quantity'] ?? 1),
        ], array_filter($items, 'is_array')));
    }

    /**
     * Hashed identifiers for a signed-in customer (advanced matching): SHA-256
     * of the normalised email and phone, the way Banij hashes on its side.
     *
     * @return array<string, string>
     */
    public static function user(?Customer $customer): array
    {
        if ($customer === null) {
            return [];
        }

        $email = mb_strtolower(trim((string) $customer->email));
        $digits = preg_replace('/\D/', '', (string) $customer->mobile) ?? '';
        $phone = preg_match('/^(?:880|0)?(1[3-9]\d{8})$/', $digits, $m) === 1 ? '880'.$m[1] : null;
        [$local, $domain] = str_contains($email, '@') ? explode('@', $email, 2) : [$email, ''];
        $googleEmail = in_array($domain, ['gmail.com', 'googlemail.com'], true) ? str_replace('.', '', $local).'@'.$domain : $email;

        return array_filter([
            'em' => filter_var($email, FILTER_VALIDATE_EMAIL) !== false ? hash('sha256', $email) : null,
            'em_google' => filter_var($email, FILTER_VALIDATE_EMAIL) !== false ? hash('sha256', $googleEmail) : null,
            'ph' => $phone !== null ? hash('sha256', $phone) : null,
            'ph_e164' => $phone !== null ? hash('sha256', '+'.$phone) : null,
            'external_id' => hash('sha256', 'sf-customer-'.$customer->id),
        ]);
    }

    /**
     * A page address with the order link's access token (`t`) taken out: it
     * opens the order, so it never goes to an advertising platform.
     */
    public static function withoutSecrets(?string $url): ?string
    {
        if ($url === null || $url === '' || ! str_contains($url, '?')) {
            return $url;
        }

        [$base, $query] = explode('?', $url, 2);
        $fragment = '';

        if (str_contains($query, '#')) {
            [$query, $fragment] = explode('#', $query, 2);
            $fragment = '#'.$fragment;
        }

        $kept = array_filter(explode('&', $query), fn (string $pair): bool => $pair !== '' && strtolower(rawurldecode(explode('=', $pair, 2)[0])) !== 't');

        return $base.($kept === [] ? '' : '?'.implode('&', $kept)).$fragment;
    }

    /**
     * The visit, as Banij needs it to attribute a server-side conversion:
     * consent, click ids and UTM (first-party cookie), the platforms' own
     * cookies, the GA4 client and session ids, the page, IP and user agent.
     *
     * @return array<string, mixed>
     */
    public static function context(Request $request, ?string $pageUrl = null): array
    {
        $attribution = self::attribution($request);
        $consent = $request->cookie(self::CONSENT_COOKIE);
        $asked = is_string($consent) && in_array($consent, ['granted', 'denied'], true);
        $state = $asked ? $consent : 'granted';

        return array_filter([
            'page_url' => self::withoutSecrets($pageUrl ?? $request->headers->get('referer') ?? $request->fullUrl()),
            'landing_url' => $attribution['landing_url'] ?? null,
            'referrer' => $attribution['referrer'] ?? null,
            'consent' => ['ad_storage' => $state, 'analytics_storage' => $state, 'ad_user_data' => $state, 'ad_personalization' => $state],
            'client' => array_filter([
                'ip' => $request->ip(),
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 512) ?: null,
                'fbp' => self::cookie($request, '_fbp', '/^fb\.\d\.\d+\.\d+$/'),
                'fbc' => self::cookie($request, '_fbc', '/^fb\.\d\.\d+\.[A-Za-z0-9_\-]+$/'),
                'ttp' => self::cookie($request, '_ttp', '/^[A-Za-z0-9_\-.]{8,100}$/'),
                'ga_client_id' => self::gaClientId($request),
                'ga_session_id' => self::gaSessionId($request),
                'gclid' => $attribution['gclid'] ?? null,
                'gbraid' => $attribution['gbraid'] ?? null,
                'wbraid' => $attribution['wbraid'] ?? null,
                'fbclid' => $attribution['fbclid'] ?? null,
                'ttclid' => $attribution['ttclid'] ?? null,
            ]),
            'utm' => array_filter([
                'source' => $attribution['utm_source'] ?? null,
                'medium' => $attribution['utm_medium'] ?? null,
                'campaign' => $attribution['utm_campaign'] ?? null,
                'term' => $attribution['utm_term'] ?? null,
                'content' => $attribution['utm_content'] ?? null,
            ]),
        ], static fn ($value) => $value !== null && $value !== []);
    }

    /**
     * The click ids and UTM parameters this visitor arrived with (last
     * non-direct visit, 90 days), from the first-party cookie.
     *
     * @return array<string, string>
     */
    public static function attribution(Request $request): array
    {
        $raw = $request->cookie(self::ATTRIBUTION_COOKIE);
        $data = is_string($raw) ? json_decode($raw, true) : null;

        return is_array($data) ? array_filter($data, 'is_string') : [];
    }

    /** GA4's client id from the `_ga` cookie (`GA1.1.123.456` → `123.456`). */
    private static function gaClientId(Request $request): ?string
    {
        $ga = (string) (self::rawCookies($request)['_ga'] ?? '');

        return preg_match('/^GA\d\.\d\.(\d+\.\d+)$/', $ga, $match) === 1 ? $match[1] : null;
    }

    /** GA4's session id from its `_ga_<stream>` cookie (GS1 and GS2 formats). */
    private static function gaSessionId(Request $request): ?string
    {
        foreach (self::rawCookies($request) as $name => $value) {
            if (! is_string($value) || ! str_starts_with((string) $name, '_ga_')) {
                continue;
            }

            if (preg_match('/^GS1\.\d\.(\d+)\./', $value, $match) === 1 || preg_match('/^GS2\.\d\.s(\d+)/', $value, $match) === 1) {
                return $match[1];
            }
        }

        return null;
    }

    /**
     * A cookie the platforms' own scripts set, read from the raw header: the
     * framework decrypts cookies and drops any it did not encrypt itself.
     */
    private static function cookie(Request $request, string $name, string $pattern): ?string
    {
        $value = self::rawCookies($request)[$name] ?? null;

        return is_string($value) && preg_match($pattern, $value) === 1 ? $value : null;
    }

    /**
     * @return array<string, string>
     */
    private static function rawCookies(Request $request): array
    {
        $cookies = [];

        foreach (explode(';', (string) $request->headers->get('cookie')) as $pair) {
            $parts = explode('=', trim($pair), 2);

            if (count($parts) === 2 && $parts[0] !== '') {
                $cookies[$parts[0]] = urldecode($parts[1]);
            }
        }

        return $cookies;
    }
}
