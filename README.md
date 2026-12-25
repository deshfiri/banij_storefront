# Banij storefront

A customer-facing shop for one Banij partner website, built on **Laravel 13** (PHP 8.3+, MySQL).
It speaks to the ERP only through the frozen storefront API
([contract v1](../requirements/05-storefront-api-contract.md)).

It reads the catalogue, quotes carts, submits orders, and shows order status. It never decides a
price: every figure a customer sees was worked out by the ERP, and an order is submitted with exactly
those figures. If the ERP's price differs by `0.01`, the customer sees the new total and must confirm
it again.

## What it does

- Home, catalogue, category and search pages with the ERP's filters and sorts; product pages with
  variants, gallery and availability.
- A cart that remembers SKUs and quantities (never prices) and is priced by `POST /checkout/quote`.
- Guest checkout with cash on delivery or online payment, direct order submission, and
  confirmation on checkout when the total changes.
- Orders left unfinished: while Banij asks for it (`site.checkout.unfinished_orders`), what a shopper
  typed at checkout is passed on so the shop can follow it up, and `/c/{token}` opens the goods again.
  The page says so under the phone box; this storefront keeps none of it.
- Order page: pay, cancel, confirm a cash-on-delivery code, request a return.
- Order lookup by reference **and** mobile number (rate-limited). Knowing a number grants nothing.
- English and Bangla, light and dark, mobile-first.
- Webhook receiver: HMAC-verified, replay-protected, deduplicated.

## Requirements

PHP 8.3+ with `pdo_mysql`, `curl`, `mbstring`; Composer; MySQL 5.7+/8; HTTPS in production (the ERP
refuses plain HTTP, and its payment return URL must be `https://`). No Node build: the CSS and
JavaScript are plain files in `public/assets`.

## Install

1. `composer install --no-dev --optimize-autoloader`
2. Point the web server's document root at **`public/`** — nothing else is served.
3. Create a database and a user for it.
4. **Connect the store in the ERP.** In the admin dashboard open the partner's website and use
   _Connect the store_: give this storefront's address and it shows a **Store ID** and a **token**
   (once). Platform staff authorised to manage integrations can do this on the partner's behalf.
5. `cp .env.example .env`, fill it in (the database, `APP_URL`, and the three connection lines the
   dashboard showed — `ERP_BASE_URL`, `STORE_ID`, `STORE_TOKEN`), then `php artisan key:generate`.
   (`WEBHOOK_SECRET` is optional; the dashboard shows it when it registered a webhook.)
6. `php artisan migrate --force` — creates the tables; safe to run again, and an installation that
   was running the earlier plain-PHP storefront upgrades in place with the same command (its tables
   are kept; only the session table is rebuilt). On cPanel or any host with no shell, open
   `https://your-domain/migrate` instead (add `?token=…` when `MIGRATE_TOKEN` is set in `.env`, which
   is recommended). With `CC_TOKEN` set, `https://your-domain/cc/{CC_TOKEN}` clears the caches, migrates
   and links the storage folder in one go; it is off while `CC_TOKEN` is empty, and it never replaces an
   `APP_KEY` that is already set (that would sign every customer out).
7. `php artisan storefront:doctor` — checks the database, the connection to the ERP, the website's
   status. Exit code 1 if something needs attention.
8. Cron, every minute: `php /path/to/storefront/artisan schedule:run` (or, hourly,
   `php artisan storefront:prune` — expired cache, abandoned baskets, unplaced checkouts, and the
   orders a webhook marked to be read again).
9. In production: `php artisan config:cache route:cache view:cache`.

Behind a load balancer or proxy you control, set `TRUSTED_PROXY=1` so the client address and scheme
are read from `X-Forwarded-For` and `X-Forwarded-Proto`. Leave it `0` otherwise. When the server can
also be reached without the proxy, give the proxy's addresses or ranges instead, comma separated
(`TRUSTED_PROXY=10.0.0.5,173.245.48.0/20`), so a visitor cannot choose their own address.

Local development: `php artisan serve`.

### Differences from the plain-PHP storefront that affect an existing `.env`

- `SESSION_LIFETIME` is in **minutes** (it was seconds). `.env.example` shows the default.
- `DB_NAME`, `DB_USER`, `DB_PASS` and `ERP_KEY_ID` / `ERP_SECRET` are still read.
- `APP_KEY` is new and required (`php artisan key:generate`).
- Customers' open sessions end once at the upgrade; baskets (the `sf_cart` cookie) and orders survive.

## Tests

```bash
vendor/bin/pest
```

The tests use an in-memory SQLite database and fake the ERP with `Http::fake()`, so they need no
database server and never reach a real ERP.

## Layout

```
app/Erp/          signed ERP client, signature, exception
app/Services/     Catalog, Site, Basket, Checkouts, Orders, Webhooks, ApiCache
app/Http/         controllers, middleware (security headers, shop status), checkout form request
app/Models/       Cart, CartItem, Checkout, Order
app/Console/      storefront:doctor, storefront:prune
resources/views/  Blade templates     lang/  en.json, bn.json
routes/           web.php (the shop), system.php (health, migrate, webhook — no session)
public/assets/    CSS, JS, images
```

## Updates from Banij

A Super Admin updates stores from Banij (`app/Updates`). The shop takes a version only with a genuine signature
(`config/updates.php` holds the public key; with none, the updater is off). It checks itself, copies its data to
`storage/app/updates/data`, swaps the code, tests its pages, and goes back by itself if they fail. `.env`, data, uploads
and logs are never touched; a shop whose code was changed is left alone. The hosting needs PHP's `sodium`, `zip` and
`dom` extensions: without one the shop takes no version and tells Banij which is missing. Raise `VERSION` for every
version; database changes must only add, because going back does not undo them.

## Webhooks from Banij

Banij tells the shop what changed at `/webhooks/banij-api`. Since 1.5.0 the answer never waits on Banij: an order's
move is kept when it is newer than what the shop holds, and a payment (or a move without a time) marks the order to
be read again by `storefront:refresh-orders`, which the schedule runs every minute. The signing secret is learned from
Banij itself (`GET /webhook`) when a delivery does not verify, at most once a minute, so a rotation or a reconnect
heals without anyone pasting a secret; `WEBHOOK_SECRET` in `.env` is used only until Banij has been asked once. A
refusal says why (`stale_timestamp`, `signature_mismatch`, `no_secret`), and `storefront:doctor` says where the secret
came from.

## Marketing and conversion tracking

Google (GTM, server-side GTM, GA4, Google Ads conversions with enhanced conversions, Merchant Center feed, Search Console), Meta (Pixel, domain verification, catalogue feed) and TikTok (Pixel, catalogue feed) are switched on per shop in Banij (Websites → Marketing & tracking). The storefront receives **public ids only** in `GET /site` → `tracking`; every server-side token stays in Banij.

- `app/Support/Tracking.php` reads and checks the ids, builds the per-request CSP nonce, the data-layer items and the visit context; `public/assets/js/tracking.js` loads the tags (consent mode v2 first), pushes GA4-shaped events to `window.dataLayer`, maps them to Meta and TikTok names with the same `event_id`, and relays the deduplicated ones to `POST /tracking/events`.
- `CaptureAttribution` keeps UTM and click ids (gclid, gbraid, wbraid, fbclid, ttclid) in the first-party `sf_attr` cookie (90 days); checkout sends them, the GA client id and the pixels' cookies with the order, so Banij's server-side conversions are attributed.
- A purchase is pushed in the browser only at the shop's chosen moment (`cod_purchase_trigger`; online orders when paid), with event id `purchase.{reference}` — the one Banij's server-side copy uses.
- Feeds: `/feeds/google.xml` (Merchant Center RSS), `/feeds/meta.xml`, `/feeds/tiktok.csv` (TikTok's columns), one row per variant SKU; only when the shop switched that feed on.
- With no tag switched on, nothing changes: the page CSP stays `script-src 'self'` and no tracking script loads.

## Fraud protection (Banij)

Checkout sends Banij where the order comes from (`app/Support/Visitor.php`): the customer's IP, browser and a random device code kept in the HttpOnly `sf_device` cookie (one year). Banij keeps none of it readable, and nothing at all while its fraud protection is off. Behind a load balancer set `TRUSTED_PROXY=true`, or no IP is sent. When Banij does not take an order (`order_not_accepted`, `repeated_order`, `too_many_orders`) the customer goes back to the checkout form with what they typed and a plain message. An order Banij holds for a check shows as on hold on its page.

## Online payment (Banij payment hub)

This shop holds no gateway account. For an online order Banij answers with the address to send the
customer to — a Banij `/pay/…` link when Banij's payment hub is on, a gateway address before that —
and the shop redirects there (https only). Banij brings the customer back to `/payment/return`, which
shows the order: while Banij is still confirming the payment the page says so and follows the order
(`GET /order/{id}/status`, bounded polling) until it moves. A browser coming back is never taken as
payment; only Banij's own answer is. `payment.*` webhooks are acknowledged as hints.

## Money and security notes

- Money is a decimal string end to end. Nothing here uses a float for an amount, and nothing sends
  `minor_units`.
- Every state-changing form carries a CSRF token; every ERP value is escaped on output; product HTML
  is reduced to text; the CSP allows scripts from this origin only.
- An order is reached through its own unguessable token or the session that placed it — never by
  its id, and never by a mobile number alone.
