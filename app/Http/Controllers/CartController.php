<?php

namespace App\Http\Controllers;

use App\Erp\ErpException;
use App\Services\Basket;
use App\Services\BasketQuote;
use App\Services\Catalog;
use App\Support\Tracking;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\View\View;

class CartController extends Controller
{
    public function __construct(
        private readonly Catalog $catalog,
        private readonly BasketQuote $quotes,
    ) {}

    public static function basket(Request $request): Basket
    {
        return Basket::forToken($request->cookie(Basket::COOKIE));
    }

    public function show(Request $request): View
    {
        $items = self::basket($request)->items();
        $quote = null;
        $problem = null;

        if ($items !== []) {
            try {
                $quote = $this->quotes->for($items);
            } catch (ErpException $exception) {
                $problem = match (true) {
                    $exception->is('website_not_accepting_orders') => 'cart.not_accepting',
                    $exception->is('product_unavailable') => 'cart.unavailable_line',
                    $exception->isUnavailable() => 'cart.quote_unavailable',
                    default => 'cart.quote_failed',
                };
            }
        }

        $prices = [];
        $problems = [];

        foreach ((array) ($quote['items'] ?? []) as $line) {
            $prices[(string) $line['sku']] = $line;

            if (! ($line['in_stock'] ?? true) || ! ($line['reservable'] ?? true)) {
                $problems[(string) $line['sku']] = 'cart.out_of_stock';
            }
        }

        if ($items !== []) {
            app(Tracking::class)->push('view_cart', ['items' => Tracking::basketItems($items, $prices)]);
        }

        return view('cart.show', [
            'title' => t('cart.title'),
            'items' => $items,
            'quote' => $quote,
            'prices' => $prices,
            'lineProblems' => $problems,
            'problem' => $problem,
        ]);
    }

    /**
     * Put a product line in the basket. A form post is answered with a page
     * (the cart, checkout for "Buy now", or back to the product with why not);
     * the page's own script asks for JSON instead and gets the cart sidebar.
     */
    public function add(Request $request): RedirectResponse|JsonResponse
    {
        ['to' => $to, 'messages' => $messages, 'basket' => $basket] = $this->put($request) + ['basket' => null];
        $track = $this->added !== null && app(Tracking::class)->active() ? [Tracking::event('add_to_cart', ['items' => [$this->added]])] : [];

        if (! $request->expectsJson()) {
            foreach ($track as $event) {
                Tracking::flash($event['event'], $event);
            }

            foreach ($messages as [$type, $message]) {
                if ($type !== 'success') {
                    flash_message($type, $message);
                }
            }

            return redirect($to);
        }

        $failed = in_array('error', array_column($messages, 0), true);

        // The basket just written to (its cookie may only be on its way to the browser).
        return $this->drawerAnswer($request, $messages, $failed ? 422 : 200, $basket, $track);
    }

    /** What the last add put in the basket, for the marketing tags. */
    private ?array $added = null;

    /**
     * The checks and the add itself.
     *
     * @return array{to: string, messages: list<array{0: string, 1: string}>, basket?: Basket}
     */
    private function put(Request $request): array
    {
        $slug = request_string($request, 'product');
        $sku = Basket::sku(request_string($request, 'sku'));
        $quantity = (int) request_string($request, 'quantity', '1');
        $back = route('products.show', ['slug' => $slug]);
        // "Buy now": the same checks as adding to the cart, then straight on to checkout.
        $buyNow = request_string($request, 'buy_now') === '1';
        $checkout = route('checkout.form');
        $messages = [];

        // Read from the ERP, not from the form: a customer's browser says which
        // line they want, and the ERP says what that line is.
        $product = $slug === '' ? null : $this->catalog->product($slug, fresh: true);

        if ($product === null) {
            return ['to' => route('products.index'), 'messages' => [['error', t('cart.not_found')]]];
        }

        $variant = null;

        foreach ((array) ($product['variants'] ?? []) as $candidate) {
            if (is_array($candidate) && Basket::sku((string) ($candidate['sku'] ?? '')) === $sku) {
                $variant = $candidate;
            }
        }

        if ($variant === null) {
            return ['to' => $back, 'messages' => [['error', t('cart.choose_option')]]];
        }

        if (! ($variant['availability']['in_stock'] ?? false)) {
            return ['to' => $back, 'messages' => [['error', t('cart.out_of_stock')]]];
        }

        $basket = self::basket($request);
        $min = max(1, (int) ($product['min_order_quantity'] ?? 1));
        $max = (int) ($product['max_order_quantity'] ?? 0);

        $already = 0;

        foreach ($basket->items() as $line) {
            if ($line['sku'] === $sku) {
                $already = $line['quantity'];
            }
        }

        $quantity = max($min, $quantity);

        if ($max > 0 && $already + $quantity > $max) {
            $quantity = max(0, $max - $already);

            if ($quantity === 0) {
                // Already in the cart as many times as it can be: buying now just goes on.
                return $buyNow
                    ? ['to' => $checkout, 'messages' => []]
                    : ['to' => $back, 'messages' => [['error', t('cart.max_reached', ['max' => (string) $max])]]];
            }

            $messages[] = ['info', t('cart.max_limited', ['max' => (string) $max])];
        }

        $available = (int) ($variant['availability']['quantity'] ?? 0);

        if (! ($variant['availability']['backorderable'] ?? false) && $available > 0 && $already + $quantity > $available) {
            $quantity = max(0, $available - $already);

            if ($quantity === 0) {
                // Already in the cart as many times as it can be: buying now just goes on.
                return $buyNow
                    ? ['to' => $checkout, 'messages' => $messages]
                    : ['to' => $back, 'messages' => [...$messages, ['error', t('cart.no_more', ['n' => (string) $available])]]];
            }

            $messages[] = ['info', t('cart.stock_limited', ['n' => (string) $available])];
        }

        try {
            $basket->add($sku, $quantity, [
                'product_id' => (string) $product['id'],
                'slug' => (string) $product['slug'],
                'name' => (string) $product['name'],
                'variant' => self::variantLabel($variant),
                'image' => Catalog::primaryImage($product),
            ]);
        } catch (DomainException) {
            return ['to' => route('cart.show'), 'messages' => [...$messages, ['error', t('cart.full')]]];
        }

        self::remember($basket, $request);
        $this->added = Tracking::item($product, $variant, $quantity);

        if ($buyNow) {
            return ['to' => $checkout, 'messages' => $messages, 'basket' => $basket];
        }

        $messages[] = ['success', t('cart.added', ['name' => (string) $product['name']])];

        return ['to' => route('cart.show'), 'messages' => $messages, 'basket' => $basket];
    }

    /** The cart sidebar's contents, for the page's script. */
    public function drawer(Request $request): JsonResponse
    {
        return $this->drawerAnswer($request, [], 200);
    }

    /**
     * The cart sidebar as JSON: its HTML (lines priced by the ERP when it can
     * be asked), the item count, and any messages for the visitor.
     *
     * @param  list<array{0: string, 1: string}>  $messages
     */
    private function drawerAnswer(Request $request, array $messages, int $status, ?Basket $basket = null, array $track = []): JsonResponse
    {
        $items = ($basket ?? self::basket($request))->items();
        $quote = null;

        if ($items !== []) {
            try {
                $quote = $this->quotes->for($items);
            } catch (ErpException) {
                $quote = null;
            }
        }

        return $this->drawerPayload($items, $quote, $messages, $status, $track);
    }

    private function drawerPayload(array $items, ?array $quote, array $messages, int $status, array $track = []): JsonResponse
    {
        $prices = array_column($quote['items'] ?? [], null, 'sku');
        $count = array_sum(array_column($items, 'quantity'));

        return response()->json([
            'ok' => $status < 400,
            'count' => $count,
            'messages' => array_map(static fn (array $m): array => ['type' => $m[0], 'message' => $m[1]], $messages),
            'track' => $track,
            'html' => view('partials.cart-drawer', ['items' => $items, 'prices' => $prices, 'quote' => $quote, 'count' => $count])->render(),
        ], $status, ['Cache-Control' => 'no-store, private']);
    }

    public function update(Request $request): RedirectResponse
    {
        self::basket($request)->setQuantity(request_string($request, 'sku'), (int) request_string($request, 'quantity', '1'));

        return redirect()->route('cart.show');
    }

    /**
     * Save a line's quantity and answer with the ERP's fresh figures, rendered
     * as the page renders them -- so the page swaps them in and never works a
     * price out itself.
     *
     * A quantity the ERP will not take is not kept: the line goes back to the
     * last quantity it confirmed, and the answer says so with that state.
     */
    public function quantity(Request $request): JsonResponse
    {
        $sku = Basket::sku(request_string($request, 'sku'));
        $wanted = filter_var(request_string($request, 'quantity'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => Basket::MAX_QUANTITY]]);
        $basket = self::basket($request);
        $drawer = $request->boolean('drawer');
        $before = null;

        foreach ($basket->items() as $line) {
            if ($line['sku'] === $sku) {
                $before = $line['quantity'];
            }
        }

        if ($before === null) {
            return response()->json(['message' => t('cart.not_found')], 404);
        }

        if ($wanted === false) {
            return $this->quantityAnswer($basket, $drawer, $sku, $before, t('cart.quantity_invalid'), 422);
        }

        $basket->setQuantity($sku, $wanted);

        try {
            $quote = $this->quotes->for($basket->items());

            // Not that many to be had: refused like any other quantity the ERP
            // will not take, rather than kept and left to block checkout.
            foreach ((array) $quote['items'] as $line) {
                if ((string) $line['sku'] === $sku && $wanted > $before && (! ($line['in_stock'] ?? true) || ! ($line['reservable'] ?? true))) {
                    $basket->setQuantity($sku, $before);

                    return $this->quantityAnswer($basket, $drawer, $sku, $before, t('cart.quantity_unavailable'), 422);
                }
            }

            return $this->quantityAnswer($basket, $drawer, $sku, $wanted, null, 200, $quote);
        } catch (ErpException $exception) {
            // Not taken: back to what was confirmed, and say why.
            $basket->setQuantity($sku, $before);

            return $this->quantityAnswer($basket, $drawer, $sku, $before, match (true) {
                $exception->is('quantity_not_allowed') => t('cart.quantity_not_allowed'),
                $exception->is('product_unavailable') => t('cart.unavailable_line'),
                $exception->isUnavailable() => t('cart.quote_unavailable'),
                default => t('cart.quantity_invalid'),
            }, 422);
        }
    }

    /**
     * @param  array<string, mixed>|null  $quote
     */
    private function quantityAnswer(Basket $basket, bool $drawer, string $sku, int $quantity, ?string $message, int $status, ?array $quote = null): JsonResponse
    {
        if ($quote === null) {
            try {
                $quote = $this->quotes->for($basket->items());
            } catch (ErpException) {
                $quote = null;
            }
        }

        if ($drawer) {
            return $this->drawerPayload($basket->items(), $quote, $message === null ? [] : [['error', $message]], $status);
        }

        $lines = [];
        $blocked = false;

        foreach ((array) ($quote['items'] ?? []) as $line) {
            $lines[(string) $line['sku']] = [
                'unit' => money($line['unit_price']),
                'total' => money($line['line_total']),
            ];
            $blocked = $blocked || ! ($line['in_stock'] ?? true) || ! ($line['reservable'] ?? true);
        }

        return response()->json([
            'sku' => $sku,
            'quantity' => $quantity,
            'message' => $message,
            'lines' => $lines,
            'totals_html' => $quote === null ? null : view('partials.quote-totals', ['quote' => $quote, 'variant' => 'cart'])->render(),
            'subtotal' => $quote === null || ($quote['subtotal'] ?? null) === null ? null : money($quote['subtotal']),
            'checkout_blocked' => $blocked || $quote === null,
        ], $status, ['Cache-Control' => 'no-store, private']);
    }

    public function remove(Request $request): RedirectResponse|JsonResponse
    {
        $basket = self::basket($request);
        $sku = Basket::sku(request_string($request, 'sku'));
        $line = collect($basket->items())->firstWhere('sku', $sku);
        $basket->remove(request_string($request, 'sku'));

        $track = is_array($line) && app(Tracking::class)->active() ? [Tracking::event('remove_from_cart', ['items' => [[
            'id' => $sku, 'name' => (string) ($line['name'] ?? $sku), 'variant' => $line['variant'] ?? null, 'price' => 0, 'quantity' => (int) ($line['quantity'] ?? 1),
        ]]])] : [];

        if (! $request->expectsJson()) {
            foreach ($track as $event) {
                Tracking::flash($event['event'], $event);
            }

            return redirect()->route('cart.show');
        }

        return $this->drawerAnswer($request, [], 200, null, $track);
    }

    /** Empty the cart ("Remove all"). */
    public function clear(Request $request): RedirectResponse
    {
        self::basket($request)->clear();
        flash_message('info', t('cart.cleared'));

        return redirect()->route('cart.show');
    }

    /**
     * @param  array<string, mixed>  $variant
     */
    public static function variantLabel(array $variant): ?string
    {
        $attributes = is_array($variant['attributes'] ?? null) ? $variant['attributes'] : [];
        $values = array_values(array_filter(array_map(static fn ($v) => is_scalar($v) ? trim((string) $v) : '', $attributes)));

        return $values === [] ? null : implode(' / ', $values);
    }

    /**
     * Put the basket's token in the visitor's cookie for thirty days.
     */
    public static function remember(Basket $basket, Request $request): void
    {
        Cookie::queue(Cookie::make(Basket::COOKIE, $basket->ensureToken(), 60 * 24 * 30, '/', null, $request->isSecure(), true, false, 'lax'));
    }
}
