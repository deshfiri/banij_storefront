/*
 * Marketing and conversion tracking (Google, Meta, TikTok), as Banij set it up
 * for this shop. Loaded only when the shop runs a tag; it reads its settings
 * from the page's #sf-tracking-config JSON (public ids only, never a token).
 *
 *  - Consent first: Google consent mode v2 defaults, Meta's consent API and
 *    TikTok's holdConsent, so nothing that stores or sends advertising data
 *    runs before a shop that asks has been answered.
 *  - Tags: GTM (from the server-side container when set), gtag.js for GA4 and
 *    Google Ads (unless the shop runs them through GTM), the Meta and TikTok
 *    pixels (unless through GTM). Never both ways, which counts twice.
 *  - One data layer: every e-commerce event is pushed to window.dataLayer in
 *    GA4's shape with its event_id, then sent to each direct tag under that
 *    platform's own name, with the same id the server-side copy carries.
 *  - Relay: the events Meta and TikTok deduplicate are also sent to /track,
 *    from where Banij sends them server-side (Conversions API, Events API).
 *
 * Events come from <script type="application/json" class="sf-ev"> blocks the
 * server writes, from `sf:track` DOM events the rest of the shop dispatches,
 * and from clicks and choices on the page (select_item, checkout steps).
 */
(function () {
    'use strict';

    var el = document.getElementById('sf-tracking-config');
    if (!el) return;

    // An order link carries its access token (?t=). The server has already
    // granted it to this visit, so it is taken out of the address before any
    // tag can read it: page_location, the pixels' page views, the relay.
    try {
        var here = new URL(window.location.href);
        if (here.searchParams.has('t') && window.history && window.history.replaceState) {
            here.searchParams.delete('t');
            window.history.replaceState(window.history.state, '', here.pathname + here.search + here.hash);
        }
    } catch (e) { /* an old browser: nothing to scrub with */ }

    var C;
    try { C = JSON.parse(el.textContent || '{}'); } catch (e) { return; }

    var nonce = (document.currentScript && document.currentScript.nonce) || '';
    var G = C.google || null, M = C.meta || null, T = C.tiktok || null;
    var currency = C.currency || 'BDT';

    function cookie(name) {
        var m = document.cookie.match(new RegExp('(?:^|; )' + name.replace(/[.$?*|{}()\[\]\\\/+^]/g, '\\$&') + '=([^;]*)'));
        return m ? decodeURIComponent(m[1]) : null;
    }

    var asked = C.consent_mode === 'ask';
    var choice = cookie('sf_consent');
    var granted = !asked || choice === 'granted';

    function load(src) {
        var s = document.createElement('script');
        s.async = true;
        s.src = src;
        if (nonce) s.nonce = nonce;
        document.head.appendChild(s);
    }

    /* ---------------------------------------------------------- Google */

    window.dataLayer = window.dataLayer || [];
    function gtag() { window.dataLayer.push(arguments); }
    window.gtag = window.gtag || gtag;

    var state = granted ? 'granted' : 'denied';
    gtag('consent', 'default', {
        ad_storage: state, analytics_storage: state, ad_user_data: state, ad_personalization: state,
        wait_for_update: asked ? 500 : 0
    });

    var direct = G && G.browser_tags !== 'gtm';
    var tagHost = (G && G.sgtm_url) ? G.sgtm_url : 'https://www.googletagmanager.com';

    if (G && G.gtm_container_id) {
        window.dataLayer.push({ 'gtm.start': Date.now(), event: 'gtm.js', nonce: nonce });
        load(tagHost + '/gtm.js?id=' + encodeURIComponent(G.gtm_container_id));
    }

    if (direct && (G.ga4_measurement_id || G.ads_conversion_id)) {
        load(tagHost + '/gtag/js?id=' + encodeURIComponent(G.ga4_measurement_id || G.ads_conversion_id));
        gtag('js', new Date());
        if (G.ga4_measurement_id) {
            var cfg = {};
            if (G.sgtm_url) cfg.server_container_url = G.sgtm_url;
            if (C.user && C.user.external_id) cfg.user_id = C.user.external_id;
            gtag('config', G.ga4_measurement_id, cfg);
        }
        if (G.ads_conversion_id) {
            gtag('config', G.ads_conversion_id, { allow_enhanced_conversions: !!G.enhanced_conversions });
        }
    }

    /* ---------------------------------------------------------- Meta */

    var metaDirect = M && M.pixel_id && M.browser_tags !== 'gtm';
    if (metaDirect) {
        (function (f) {
            if (f.fbq) return;
            var n = f.fbq = function () { n.callMethod ? n.callMethod.apply(n, arguments) : n.queue.push(arguments); };
            if (!f._fbq) f._fbq = n;
            n.push = n; n.loaded = true; n.version = '2.0'; n.queue = [];
        })(window);
        if (!granted) window.fbq('consent', 'revoke');
        var match = {};
        if (C.user && C.user.em) match.em = C.user.em;
        if (C.user && C.user.ph) match.ph = C.user.ph;
        if (C.user && C.user.external_id) match.external_id = C.user.external_id;
        window.fbq('init', M.pixel_id, match);
        window.fbq('track', 'PageView');
        load('https://connect.facebook.net/en_US/fbevents.js');
    }

    /* ---------------------------------------------------------- TikTok */

    var tiktokDirect = T && T.pixel_id && T.browser_tags !== 'gtm';
    if (tiktokDirect) {
        (function (w, t) {
            w.TiktokAnalyticsObject = t;
            var ttq = w[t] = w[t] || [];
            ttq.methods = ['page', 'track', 'identify', 'instances', 'debug', 'on', 'off', 'once', 'ready', 'alias', 'group', 'enableCookie', 'disableCookie', 'holdConsent', 'revokeConsent', 'grantConsent'];
            ttq.setAndDefer = function (o, m) { o[m] = function () { o.push([m].concat(Array.prototype.slice.call(arguments, 0))); }; };
            for (var i = 0; i < ttq.methods.length; i++) ttq.setAndDefer(ttq, ttq.methods[i]);
            ttq.load = function (id) {
                ttq._i = ttq._i || {}; ttq._i[id] = []; ttq._t = ttq._t || {}; ttq._t[id] = +new Date();
                load('https://analytics.tiktok.com/i18n/pixel/events.js?sdkid=' + encodeURIComponent(id) + '&lib=' + t);
            };
        })(window, 'ttq');
        if (asked && !granted) window.ttq.holdConsent();
        window.ttq.load(T.pixel_id);
        if (C.user && (C.user.em || C.user.ph_e164)) {
            window.ttq.identify({ email: C.user.em, phone_number: C.user.ph_e164, external_id: C.user.external_id });
        }
        window.ttq.page();
    }

    /* ---------------------------------------------------------- consent banner */

    function answer(value) {
        var secure = location.protocol === 'https:' ? '; Secure' : '';
        document.cookie = 'sf_consent=' + value + '; Path=/; Max-Age=' + (60 * 60 * 24 * 180) + '; SameSite=Lax' + secure;
        granted = value === 'granted';
        var s = granted ? 'granted' : 'denied';
        gtag('consent', 'update', { ad_storage: s, analytics_storage: s, ad_user_data: s, ad_personalization: s });
        if (metaDirect) window.fbq('consent', granted ? 'grant' : 'revoke');
        if (tiktokDirect) granted ? window.ttq.grantConsent() : window.ttq.revokeConsent();
        window.dataLayer.push({ event: 'consent_update', consent: s });
    }

    function banner() {
        var box = document.querySelector('[data-consent]');
        if (!box) return;
        box.hidden = false;
        box.addEventListener('click', function (e) {
            var b = e.target.closest('[data-consent-choice]');
            if (!b) return;
            answer(b.getAttribute('data-consent-choice'));
            box.hidden = true;
        });
    }

    /* ---------------------------------------------------------- events */

    var META = {
        view_item: 'ViewContent', search: 'Search', add_to_wishlist: 'AddToWishlist', add_to_cart: 'AddToCart',
        begin_checkout: 'InitiateCheckout', add_payment_info: 'AddPaymentInfo', purchase: 'Purchase',
        sign_up: 'CompleteRegistration', contact: 'Contact', generate_lead: 'Lead'
    };
    // TikTok's current standard names (Purchase and Lead replaced CompletePayment and SubmitForm in 2025).
    var TIKTOK = {
        view_item: 'ViewContent', search: 'Search', add_to_wishlist: 'AddToWishlist', add_to_cart: 'AddToCart',
        begin_checkout: 'InitiateCheckout', add_payment_info: 'AddPaymentInfo', purchase: 'Purchase',
        sign_up: 'CompleteRegistration', contact: 'Contact', generate_lead: 'Lead'
    };
    var RELAY = ['view_item', 'search', 'add_to_wishlist', 'add_to_cart', 'begin_checkout', 'add_payment_info', 'sign_up', 'contact', 'generate_lead'];

    function uid(prefix) {
        var r = (window.crypto && crypto.randomUUID) ? crypto.randomUUID() : (Date.now().toString(36) + Math.random().toString(36).slice(2));
        return prefix + '.' + r.replace(/[^A-Za-z0-9-]/g, '');
    }

    function itemsValue(items) {
        var v = 0;
        (items || []).forEach(function (i) { v += (Number(i.price) || 0) * (Number(i.quantity) || 1); });
        return Math.round(v * 100) / 100;
    }

    // A purchase is counted once per browser too (a reload must not repeat it).
    function seen(id) {
        try {
            var list = JSON.parse(localStorage.getItem('sf_seen_ev') || '[]');
            if (list.indexOf(id) !== -1) return true;
            list.push(id);
            localStorage.setItem('sf_seen_ev', JSON.stringify(list.slice(-50)));
        } catch (e) { /* storage off: the event id still deduplicates on the platforms */ }
        return false;
    }

    var pending = [];
    var flushTimer = null;

    function relay(ev) {
        if (!granted || RELAY.indexOf(ev.event) === -1) return;
        if (!((M && M.server_events) || (T && T.server_events))) return;
        pending.push({ event: ev.event, event_id: ev.event_id, value: ev.value, search_term: ev.search_term, items: ev.items });
        clearTimeout(flushTimer);
        flushTimer = setTimeout(flush, 400);
    }

    function flush() {
        if (!pending.length || !C.relay_url) return;
        var body = JSON.stringify({ events: pending.splice(0, 10), page_url: location.href });
        var token = document.querySelector('meta[name="csrf-token"]');
        try {
            fetch(C.relay_url, {
                method: 'POST', keepalive: true, credentials: 'same-origin', body: body,
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token ? token.content : '' }
            }).catch(function () {});
        } catch (e) { /* tracking never troubles the visitor */ }
    }
    window.addEventListener('pagehide', flush);

    function track(ev) {
        if (!ev || !ev.event) return;
        ev.event_id = ev.event_id || uid(ev.event);
        if (ev.event === 'purchase' && seen(ev.event_id)) return;

        var items = ev.items || [];
        var value = ev.value != null ? Number(ev.value) : (items.length ? itemsValue(items) : undefined);
        var cur = ev.currency || currency;

        var ecommerce = items.length || value !== undefined ? {
            currency: cur, value: value, transaction_id: ev.transaction_id,
            shipping: ev.shipping, tax: ev.tax, payment_type: ev.payment_type, shipping_tier: ev.shipping_tier,
            item_list_name: ev.list,
            items: items.map(function (i, n) {
                return { item_id: i.id, item_name: i.name, item_brand: i.brand || undefined, item_category: i.category || undefined, item_variant: i.variant || undefined, price: Number(i.price) || 0, quantity: Number(i.quantity) || 1, index: n };
            })
        } : undefined;

        // The data layer: GA4's own shape, for GTM and anyone listening.
        window.dataLayer.push({ ecommerce: null });
        window.dataLayer.push({ event: ev.event, event_id: ev.event_id, search_term: ev.search_term, ecommerce: ecommerce });

        if (direct && G.ga4_measurement_id) {
            var p = Object.assign({}, ecommerce || {}, { event_id: ev.event_id });
            if (ev.search_term) p.search_term = ev.search_term;
            if (ev.method) p.method = ev.method;
            gtag('event', ev.event, p);
        }

        if (direct && G.ads_conversion_id && G.ads_conversion_label && ev.event === 'purchase') {
            if (G.enhanced_conversions && C.user && (C.user.em_google || C.user.ph_e164)) {
                gtag('set', 'user_data', { sha256_email_address: C.user.em_google, sha256_phone_number: C.user.ph_e164 });
            }
            gtag('event', 'conversion', { send_to: G.ads_conversion_id + '/' + G.ads_conversion_label, value: value, currency: cur, transaction_id: ev.transaction_id });
        }

        var contents = items.map(function (i) { return { id: i.id, quantity: Number(i.quantity) || 1, item_price: Number(i.price) || 0 }; });

        if (metaDirect && META[ev.event]) {
            var mp = {};
            if (items.length) { mp.content_ids = items.map(function (i) { return i.id; }); mp.content_type = 'product'; mp.contents = contents; }
            if (value !== undefined) { mp.value = value; mp.currency = cur; }
            if (ev.event === 'begin_checkout') mp.num_items = items.reduce(function (n, i) { return n + (Number(i.quantity) || 1); }, 0);
            if (ev.search_term) mp.search_string = ev.search_term;
            if (ev.transaction_id) mp.order_id = ev.transaction_id;
            window.fbq('track', META[ev.event], mp, { eventID: ev.event_id });
        }

        if (tiktokDirect && TIKTOK[ev.event]) {
            var tp = {};
            if (items.length) {
                tp.content_type = 'product';
                tp.contents = items.map(function (i) { return { content_id: i.id, content_name: i.name, quantity: Number(i.quantity) || 1, price: Number(i.price) || 0 }; });
            }
            if (value !== undefined) { tp.value = value; tp.currency = cur; }
            if (ev.search_term) tp.query = ev.search_term;
            if (ev.transaction_id) tp.order_id = ev.transaction_id;
            window.ttq.track(TIKTOK[ev.event], tp, { event_id: ev.event_id });
        }

        relay(ev);
    }

    window.sfTrack = track;

    /* ---------------------------------------------------------- where events come from */

    document.addEventListener('sf:track', function (e) { track(e.detail); });

    function ready() {
        banner();

        document.querySelectorAll('script.sf-ev').forEach(function (s) {
            try { track(JSON.parse(s.textContent || '{}')); } catch (e) { /* a broken block is skipped */ }
        });

        // A product picked from a list.
        document.addEventListener('click', function (e) {
            var a = e.target.closest('a[data-track-item]');
            if (!a) return;
            try { track({ event: 'select_item', items: [JSON.parse(a.getAttribute('data-track-item'))], list: a.getAttribute('data-track-list') || undefined }); } catch (err) { /* skipped */ }
        });

        // Checkout steps: the delivery area chosen, the payment method chosen (once each).
        var checkout = document.querySelector('[data-track-checkout]');
        if (checkout) {
            var cart = [];
            try { cart = JSON.parse(checkout.getAttribute('data-track-checkout') || '[]'); } catch (err) { cart = []; }
            var once = {};
            // The District and Area boxes say so themselves (app.js).
            checkout.addEventListener('areachange', function (e) {
                if (!once.ship && e.target.value) {
                    once.ship = true;
                    track({ event: 'add_shipping_info', items: cart });
                }
            });
            checkout.addEventListener('change', function (e) {
                var t = e.target;
                if (!once.ship && t.matches && t.matches('select[id^="area-"], [name="area_id"]')) {
                    once.ship = true;
                    track({ event: 'add_shipping_info', items: cart });
                }
                if (!once.pay && t.matches && t.matches('[name="payment_method"]')) {
                    once.pay = true;
                    track({ event: 'add_payment_info', items: cart, payment_type: t.value });
                }
            });
        }
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', ready); else ready();
})();
