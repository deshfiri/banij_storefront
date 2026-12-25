<?php

return [

    'locales' => ['en', 'bn'],

    // Behind a load balancer or proxy you control: believe X-Forwarded-For and -Proto.
    // "1" believes any machine in front; the proxy's addresses or ranges, comma
    // separated, believe those alone (App\Support\TrustedProxies).
    'trusted_proxy' => env('TRUSTED_PROXY', false),

    // Both are the signing secrets the ERP shows when it registers a webhook; the
    // second is the one being retired during a rotation.
    'webhook_secret' => env('WEBHOOK_SECRET') ?: null,
    'webhook_secret_previous' => env('WEBHOOK_SECRET_PREVIOUS') ?: null,
    'webhook_tolerance_seconds' => 300,

    // Seconds a read of the ERP is kept before it is asked again.
    'cache_ttl' => [
        'site' => (int) env('CACHE_TTL_SITE', 300),
        'catalog' => (int) env('CACHE_TTL_CATALOG', 60),
        'product' => (int) env('CACHE_TTL_PRODUCT', 120),
        'categories' => (int) env('CACHE_TTL_CATEGORIES', 600),
    ],

    // The shop's social pages, shown as icons in the footer. Leave one empty to hide it.
    // WhatsApp may be a number (01XXXXXXXXX) or a wa.me link.
    'social' => [
        'facebook' => env('SOCIAL_FACEBOOK') ?: null,
        'instagram' => env('SOCIAL_INSTAGRAM') ?: null,
        'youtube' => env('SOCIAL_YOUTUBE') ?: null,
        'tiktok' => env('SOCIAL_TIKTOK') ?: null,
        'x' => env('SOCIAL_X') ?: null,
        'linkedin' => env('SOCIAL_LINKEDIN') ?: null,
        'whatsapp' => env('SOCIAL_WHATSAPP') ?: null,
        'messenger' => env('SOCIAL_MESSENGER') ?: null,
    ],

    // For hosting with no shell: GET /migrate?token=… runs the migrations.
    'migrate_token' => env('MIGRATE_TOKEN') ?: null,

];
