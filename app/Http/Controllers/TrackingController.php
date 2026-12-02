<?php

namespace App\Http\Controllers;

use App\Erp\Client;
use App\Erp\ErpException;
use App\Models\Customer;
use App\Services\ApiCache;
use App\Services\Catalog;
use App\Support\Tracking;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use RuntimeException;

/**
 * Marketing tracking on the storefront's side.
 *
 * - `POST /tracking/events`: browser events relayed to Banij, which sends them to Meta's
 *   Conversions API and TikTok's Events API with the event id the pixel used
 *   (each platform keeps one of the pair). Only the events a browser can
 *   honestly report; a purchase never comes from here. The visitor's identity
 *   is taken from their session, never from what the browser says.
 * - `GET /feeds/{platform}`: the product catalogue for Google Merchant Center
 *   (RSS), Meta (the same RSS, which it reads) and TikTok (its own CSV),
 *   fetched on the platform's schedule; each fetch is reported to Banij.
 */
class TrackingController extends Controller
{
    private const RELAYABLE = ['view_item', 'search', 'add_to_wishlist', 'add_to_cart', 'begin_checkout', 'add_payment_info', 'sign_up', 'contact', 'generate_lead'];

    public function relay(Request $request, Tracking $tracking, Client $erp): Response
    {
        if (! $tracking->relays()) {
            return response()->noContent();
        }

        $events = [];

        foreach (array_slice((array) $request->input('events', []), 0, 10) as $event) {
            if (! is_array($event) || ! in_array($event['event'] ?? null, self::RELAYABLE, true)) {
                continue;
            }

            if (! is_string($event['event_id'] ?? null) || preg_match('/^[A-Za-z0-9._:\-]{6,120}$/', $event['event_id']) !== 1) {
                continue;
            }

            $events[] = array_filter([
                'event' => $event['event'],
                'event_id' => $event['event_id'],
                'event_time' => time(),
                'currency' => 'BDT',
                'value' => is_numeric($event['value'] ?? null) ? max(0, (float) $event['value']) : null,
                'search_term' => is_string($event['search_term'] ?? null) ? mb_substr($event['search_term'], 0, 200) : null,
                'items' => array_values(array_filter(array_map(static fn ($item) => is_array($item) && is_string($item['id'] ?? null) && $item['id'] !== '' ? array_filter([
                    'id' => mb_substr($item['id'], 0, 100),
                    'name' => is_string($item['name'] ?? null) ? mb_substr($item['name'], 0, 255) : null,
                    'price' => is_numeric($item['price'] ?? null) ? max(0, (float) $item['price']) : null,
                    'quantity' => is_numeric($item['quantity'] ?? null) ? max(1, min(10000, (int) $item['quantity'])) : 1,
                ], static fn ($v) => $v !== null) : null, array_slice((array) ($event['items'] ?? []), 0, 50)))),
                // Who it is comes from the session: a browser cannot claim to be someone.
                'user' => Tracking::user($request->user() instanceof Customer ? $request->user() : null) ?: null,
            ], static fn ($v) => $v !== null && $v !== []);
        }

        if ($events !== []) {
            try {
                $erp->post('/tracking/events', [
                    'events' => $events,
                    'context' => Tracking::context($request, is_string($request->input('page_url')) ? $request->input('page_url') : null),
                ]);
            } catch (ErpException|RuntimeException) {
                // Tracking never troubles the visitor; the browser tag already counted it.
            }
        }

        return response()->noContent();
    }

    public function feed(string $platform, Tracking $tracking, Catalog $catalog, ApiCache $cache, Client $erp): Response
    {
        abort_unless(in_array($platform, ['google.xml', 'meta.xml', 'tiktok.csv'], true), 404);

        $name = explode('.', $platform)[0];

        abort_unless($tracking->feedEnabled($name), 404);

        $products = $cache->remember('feed:products', Catalog::TAG, 3600, fn (): array => $this->allProducts($catalog));
        $body = $name === 'tiktok' ? $this->tiktokCsv($products) : $this->rss($products, $name);

        // Once an hour at most: the platform fetched the feed, with this many products.
        if ($cache->remember('feed:reported:'.$name, 'feeds', 3600, fn (): array => ['at' => time()])['at'] >= time() - 1) {
            try {
                $erp->post('/tracking/feeds', ['platform' => $name, 'item_count' => count($this->rows($products))]);
            } catch (ErpException|RuntimeException) {
                // The feed itself is what matters.
            }
        }

        return response($body, 200, [
            'Content-Type' => $name === 'tiktok' ? 'text/csv; charset=UTF-8' : 'application/xml; charset=UTF-8',
            'Cache-Control' => 'public, max-age=900',
        ]);
    }

    /**
     * Every published product, page by page (a few thousand at most).
     *
     * @return list<array<string, mixed>>
     */
    private function allProducts(Catalog $catalog): array
    {
        $all = [];
        $cursor = null;

        for ($page = 0; $page < 100; $page++) {
            try {
                $answer = $catalog->products([], $cursor, 48);
            } catch (ErpException|RuntimeException) {
                break;
            }

            array_push($all, ...array_values(array_filter((array) ($answer['products'] ?? []), 'is_array')));
            $cursor = $answer['next_cursor'] ?? null;

            if (! is_string($cursor) || $cursor === '') {
                break;
            }
        }

        return $all;
    }

    /**
     * One row per variant, as the feeds list them: the variant's SKU is the id
     * every pixel event and order line uses, so a conversion matches its product.
     *
     * @param  list<array<string, mixed>>  $products
     * @return list<array<string, string>>
     */
    private function rows(array $products): array
    {
        $shop = (string) (app('view')->shared('site')['name'] ?? config('app.name'));
        $rows = [];

        foreach ($products as $product) {
            $slug = (string) ($product['slug'] ?? '');
            $image = Catalog::primaryImage($product);

            if ($slug === '' || $image === null) {
                continue;
            }

            $images = array_values(array_filter(array_map(static fn ($m) => is_array($m) && ($m['type'] ?? 'image') === 'image' && is_string($m['url'] ?? null) ? $m['url'] : null, (array) ($product['media'] ?? []))));
            $description = trim(strip_tags((string) ($product['description'] ?? $product['short_description'] ?? '')));

            foreach ((array) ($product['variants'] ?? []) as $variant) {
                if (! is_array($variant) || ! is_string($variant['sku'] ?? null)) {
                    continue;
                }

                $price = (string) ($variant['price']['amount'] ?? '');
                $compare = (string) ($variant['compare_at_price']['amount'] ?? '');
                $onSale = $compare !== '' && is_numeric($compare) && is_numeric($price) && (float) $compare > (float) $price;
                $attributes = is_array($variant['attributes'] ?? null) ? array_filter($variant['attributes'], 'is_string') : [];

                $rows[] = [
                    'id' => mb_substr($variant['sku'], 0, 50),
                    'group' => (string) ($product['id'] ?? $slug),
                    'title' => mb_substr(trim((string) ($product['name'] ?? '').($attributes !== [] ? ' – '.implode(' / ', $attributes) : '')), 0, 150),
                    'description' => mb_substr($description !== '' ? $description : (string) ($product['name'] ?? ''), 0, 5000),
                    'link' => route('products.show', ['slug' => $slug]),
                    'image' => $image,
                    'additional_images' => implode(',', array_slice(array_filter($images, static fn ($u) => $u !== $image), 0, 10)),
                    'in_stock' => ($variant['availability']['in_stock'] ?? false) ? '1' : '0',
                    'price' => number_format((float) ($onSale ? $compare : $price), 2, '.', '').' BDT',
                    'sale_price' => $onSale ? number_format((float) $price, 2, '.', '').' BDT' : '',
                    'brand' => is_string($product['brand']['name'] ?? null) && $product['brand']['name'] !== '' ? $product['brand']['name'] : $shop,
                    'category' => is_string($product['categories'][0]['name'] ?? null) ? $product['categories'][0]['name'] : '',
                ];
            }
        }

        return $rows;
    }

    /**
     * Google Merchant Center's RSS 2.0 feed with the g: namespace; Meta reads
     * the same attribute names. Availability is written the way each expects.
     *
     * @param  list<array<string, mixed>>  $products
     */
    private function rss(array $products, string $platform): string
    {
        $x = static fn (string $value): string => htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $shop = (string) (app('view')->shared('site')['name'] ?? config('app.name'));
        $out = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<rss version="2.0" xmlns:g="http://base.google.com/ns/1.0"><channel>'
            .'<title>'.$x($shop).'</title><link>'.$x(url('/')).'</link><description>'.$x($shop).'</description>'."\n";

        foreach ($this->rows($products) as $row) {
            $available = $row['in_stock'] === '1' ? ($platform === 'google' ? 'in_stock' : 'in stock') : ($platform === 'google' ? 'out_of_stock' : 'out of stock');

            $out .= '<item>'
                .'<g:id>'.$x($row['id']).'</g:id>'
                .'<g:item_group_id>'.$x($row['group']).'</g:item_group_id>'
                .'<g:title>'.$x($row['title']).'</g:title>'
                .'<g:description>'.$x($row['description']).'</g:description>'
                .'<g:link>'.$x($row['link']).'</g:link>'
                .'<g:image_link>'.$x($row['image']).'</g:image_link>'
                .implode('', array_map(static fn ($u) => '<g:additional_image_link>'.$x($u).'</g:additional_image_link>', array_filter(explode(',', $row['additional_images']))))
                .'<g:availability>'.$available.'</g:availability>'
                .'<g:condition>new</g:condition>'
                .'<g:price>'.$x($row['price']).'</g:price>'
                .($row['sale_price'] !== '' ? '<g:sale_price>'.$x($row['sale_price']).'</g:sale_price>' : '')
                .'<g:brand>'.$x($row['brand']).'</g:brand>'
                .'<g:identifier_exists>no</g:identifier_exists>'
                .($row['category'] !== '' ? '<g:product_type>'.$x($row['category']).'</g:product_type>' : '')
                ."</item>\n";
        }

        return $out.'</channel></rss>'."\n";
    }

    /**
     * TikTok's catalogue CSV, with its own column names (`sku_id`…).
     *
     * @param  list<array<string, mixed>>  $products
     */
    private function tiktokCsv(array $products): string
    {
        $handle = fopen('php://temp', 'r+');
        fputcsv($handle, ['sku_id', 'item_group_id', 'title', 'description', 'availability', 'condition', 'price', 'sale_price', 'link', 'image_link', 'additional_image_link', 'brand', 'product_type'], escape: '');

        foreach ($this->rows($products) as $row) {
            fputcsv($handle, [
                $row['id'], $row['group'], $row['title'], $row['description'],
                $row['in_stock'] === '1' ? 'in stock' : 'out of stock', 'new',
                $row['price'], $row['sale_price'], $row['link'], $row['image'], $row['additional_images'], $row['brand'], $row['category'],
            ], escape: '');
        }

        rewind($handle);
        $csv = (string) stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }
}
