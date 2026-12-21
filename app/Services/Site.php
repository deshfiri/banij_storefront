<?php

namespace App\Services;

use App\Erp\Client;
use App\Erp\ErpException;
use App\Support\Tracking;
use RuntimeException;

/**
 * How the ERP says this website should be presented (`GET /site`).
 *
 * Read through a short cache and dropped by the `website.*` webhooks. When the
 * ERP cannot be reached the shop still renders from a conservative fallback —
 * and says it cannot take orders, because it cannot know.
 */
final class Site
{
    public const TAG = 'site';

    public function __construct(private readonly Client $erp, private readonly ApiCache $cache) {}

    /**
     * @return array<string, mixed>
     */
    public function get(bool $fresh = false): array
    {
        // Checkout must not be built from a copy that may predate a gateway being
        // switched on or off: `$fresh` drops the cached site first.
        if ($fresh) {
            $this->cache->forgetKey('site');
        }

        try {
            $payload = $this->cache->remember('site', self::TAG, (int) config('storefront.cache_ttl.site'), function (): array {
                $response = $this->erp->get('/site');

                return is_array($response['data'] ?? null) ? $response['data'] : [];
            });
        } catch (ErpException|RuntimeException) {
            $payload = [];
        }

        return self::normalise($payload);
    }

    /**
     * @param  array<string, mixed>  $site
     * @return array<string, mixed>
     */
    public static function normalise(array $site): array
    {
        $branding = is_array($site['branding'] ?? null) ? $site['branding'] : [];
        $contact = is_array($site['contact'] ?? null) ? $site['contact'] : [];
        $locale = is_array($site['locale'] ?? null) ? $site['locale'] : [];
        $checkout = is_array($site['checkout'] ?? null) ? $site['checkout'] : [];
        $cod = is_array($checkout['cod'] ?? null) ? $checkout['cod'] : [];

        return [
            'known' => $site !== [],
            'name' => is_string($site['name'] ?? null) && $site['name'] !== '' ? $site['name'] : (string) config('app.name', 'Store'),
            // open | maintenance | preparing | unavailable — anything else is read as unavailable.
            'status' => is_string($site['status'] ?? null) ? $site['status'] : ($site === [] ? 'unavailable' : 'open'),
            'accepting_orders' => (bool) ($site['accepting_orders'] ?? false),
            'maintenance_message' => is_string($site['maintenance_message'] ?? null) ? $site['maintenance_message'] : null,
            'branding' => [
                'primary_color' => self::colour($branding['primary_color'] ?? null, '#1f2937'),
                'secondary_color' => self::colour($branding['secondary_color'] ?? null, '#c2410c'),
                'logo_url' => is_string($branding['logo_url'] ?? null) ? $branding['logo_url'] : null,
                'banner_url' => is_string($branding['banner_url'] ?? null) ? $branding['banner_url'] : null,
                'banner_link' => self::bannerLink($branding['banner_link_url'] ?? null),
                'tagline' => is_string($branding['tagline'] ?? null) ? $branding['tagline'] : null,
                'about' => is_string($branding['about'] ?? null) ? $branding['about'] : null,
                // The same text with its formatting; an older Banij sends only the words.
                'about_html' => is_string($branding['about_html'] ?? null) ? $branding['about_html'] : null,
                'favicon_url' => is_string($branding['favicon_url'] ?? null) ? $branding['favicon_url'] : null,
                // The home page slider, managed in Banij (in order); empty: the single banner.
                'slides' => self::slides($branding['slides'] ?? null),
            ],
            // The About text, and the policy pages Banij keeps for every website ({en, bn});
            // null shows the storefront's standard text.
            'pages' => self::pages($site['pages'] ?? null, $branding['about'] ?? null),
            // The public side of the shop's marketing tracking (ids, switches), kept in Banij.
            'tracking' => Tracking::normalise($site['tracking'] ?? null),
            // Links to the shop's social media, kept in Banij: network => address.
            'social' => array_filter(is_array($site['social'] ?? null) ? $site['social'] : [], 'is_string'),
            'contact' => [
                'email' => is_string($contact['email'] ?? null) ? $contact['email'] : null,
                'phone' => is_string($contact['phone'] ?? null) ? $contact['phone'] : null,
                'address' => is_string($contact['address'] ?? null) ? $contact['address'] : null,
            ],
            'default_locale' => is_string($locale['default'] ?? null) ? $locale['default'] : 'en',
            'currency' => is_string($site['currency'] ?? null) ? $site['currency'] : 'BDT',
            'payment_methods' => array_values(array_filter(
                is_array($checkout['payment_methods'] ?? null) ? $checkout['payment_methods'] : [],
                'is_string',
            )),
            'gateways' => self::gateways($checkout['gateways'] ?? null),
            'cod' => [
                'enabled' => (bool) ($cod['enabled'] ?? false),
                'maximum' => is_array($cod['maximum'] ?? null) ? $cod['maximum'] : null,
            ],
            // Whether this Banij takes coupon codes at all; an older one never says.
            // The box is shown even while the shop has no coupon running: Banij
            // answers every code, and the customer always finds the box in one place.
            'coupons' => array_key_exists('coupons', $checkout),
            // Whether Banij keeps what a shopper typed and did not send (1.6.0);
            // an older one never says, and then nothing is passed on.
            'unfinished_orders' => ($checkout['unfinished_orders'] ?? false) === true,
            // Whether a cash-on-delivery customer confirms with an SMS code. Only
            // what the ERP said: when it is silent (an older ERP) the code is asked for.
            'sms_verification_required' => (bool) ($checkout['sms_verification_required'] ?? true),
        ];
    }

    /**
     * The home page slides, in the order Banij keeps them: each with its image,
     * an optional link (vetted like the banner's) and its alt text. A slide
     * without a usable image is left out; ten at most.
     *
     * @return list<array{image: string, link: array{url: string, external: bool}|null, alt: string}>
     */
    public static function slides(mixed $value): array
    {
        $slides = [];

        foreach (is_array($value) ? $value : [] as $slide) {
            if (! is_array($slide)) {
                continue;
            }

            $image = self::imageUrl($slide['image_url'] ?? null);

            if ($image === null) {
                continue;
            }

            $slides[] = [
                'image' => $image,
                'link' => self::bannerLink($slide['link_url'] ?? null),
                'alt' => is_string($slide['title'] ?? null) ? mb_substr(trim($slide['title']), 0, 160) : '',
            ];

            if (count($slides) === 10) {
                break;
            }
        }

        return $slides;
    }

    /** An image address safe for an `src`: https, or http on a developer machine. */
    private static function imageUrl(mixed $value): ?string
    {
        if (! is_string($value) || $value === '' || strlen($value) > 2048) {
            return null;
        }

        $scheme = strtolower((string) parse_url($value, PHP_URL_SCHEME));

        return $scheme === 'https' || $scheme === 'http' ? $value : null;
    }

    /**
     * The About text, and the policy pages Banij keeps once for every website:
     * each page as `{en, bn}` rich text (HTML, cleaned again where it is shown),
     * null where the storefront shows its own standard wording.
     *
     * @return array{about: ?string, privacy_policy: array{en: ?string, bn: ?string}, terms_of_service: array{en: ?string, bn: ?string}, delivery_return_policy: array{en: ?string, bn: ?string}}
     */
    public static function pages(mixed $value, mixed $about): array
    {
        $pages = is_array($value) ? $value : [];
        $text = static fn (mixed $page): ?string => is_string($page) && trim($page) !== '' ? $page : null;
        $both = static fn (mixed $page): array => is_array($page)
            ? ['en' => $text($page['en'] ?? null), 'bn' => $text($page['bn'] ?? null)]
            : ['en' => $text($page), 'bn' => null];

        return [
            'about' => $text($pages['about'] ?? $about),
            'privacy_policy' => $both($pages['privacy_policy'] ?? null),
            'terms_of_service' => $both($pages['terms_of_service'] ?? null),
            'delivery_return_policy' => $both($pages['delivery_return_policy'] ?? null),
        ];
    }

    /**
     * A policy page's wording in the visitor's language, else in the other one
     * (Banij's text is the policy), else null for the standard wording.
     *
     * @param  array<string, mixed>  $site
     */
    public static function policy(array $site, string $page, string $locale): ?string
    {
        $texts = is_array($site['pages'][$page] ?? null) ? $site['pages'][$page] : [];

        return $texts[$locale] ?? $texts[$locale === 'bn' ? 'en' : 'bn'] ?? null;
    }

    /**
     * The gateways the ERP has switched on, as `name` and `label`. An older ERP
     * says nothing, and the customer is then not asked to choose.
     *
     * @return list<array{name: string, label: string}>
     */
    public static function gateways(mixed $value): array
    {
        $gateways = [];

        foreach (is_array($value) ? $value : [] as $gateway) {
            if (is_array($gateway) && is_string($gateway['name'] ?? null) && preg_match('/^[a-z0-9_]{1,40}$/', $gateway['name']) === 1) {
                $gateways[] = [
                    'name' => $gateway['name'],
                    'label' => is_string($gateway['label'] ?? null) && $gateway['label'] !== '' ? $gateway['label'] : $gateway['name'],
                ];
            }
        }

        return $gateways;
    }

    /**
     * Where the banner goes when clicked, or null for a plain picture.
     *
     * The ERP only sends an address it has vetted; this checks again because a
     * link ends up in an `href`. A page on this shop (`/products`) or an https
     * address — plain http only on a developer machine. Anything else, including
     * `javascript:`, protocol-relative `//host`, embedded credentials and control
     * characters, is dropped and the banner is just a picture.
     *
     * @return array{url: string, external: bool}|null
     */
    public static function bannerLink(mixed $value): ?array
    {
        if (! is_string($value) || $value === '' || strlen($value) > 2048 || preg_match('/[\x00-\x20\x7f\\\\]/', $value) === 1) {
            return null;
        }

        if (str_starts_with($value, '/')) {
            return str_starts_with($value, '//') ? null : ['url' => $value, 'external' => false];
        }

        $parts = parse_url($value);

        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }

        $scheme = strtolower($parts['scheme']);

        return $scheme === 'https' || ($scheme === 'http' && app()->environment('local'))
            ? ['url' => $value, 'external' => true]
            : null;
    }

    /**
     * A hex colour or the fallback — it is written into a stylesheet, so
     * nothing else is allowed through.
     */
    private static function colour(mixed $value, string $fallback): string
    {
        return is_string($value) && preg_match('/^#[0-9a-fA-F]{6}$/', $value) === 1 ? $value : $fallback;
    }
}
