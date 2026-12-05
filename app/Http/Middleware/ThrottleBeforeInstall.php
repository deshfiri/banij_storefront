<?php

namespace App\Http\Middleware;

use Illuminate\Cache\RateLimiter;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Cache;

/**
 * A request limit for the routes that set a store up (/migrate, /cc). A shop that
 * keeps its cache in the database counts these in files instead: on a fresh
 * install the cache table is one of the tables these routes are there to create,
 * so the usual limit would fail before they could run.
 */
class ThrottleBeforeInstall extends ThrottleRequests
{
    public function __construct()
    {
        parent::__construct(new RateLimiter(Cache::store(config('cache.default') === 'database' ? 'file' : null)));
    }
}
