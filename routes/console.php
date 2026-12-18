<?php

use Illuminate\Support\Facades\Schedule;

// Housekeeping: abandoned baskets and unplaced checkouts, old webhook delivery
// ids, expired cached reads. Run `php artisan schedule:run` from cron every minute,
// or `php artisan storefront:prune` hourly.
Schedule::command('storefront:prune')->hourly();

// Accounts without their own record in Banij yet (made while Banij was down,
// or before 1.4.7) are registered there; safe to run again at any time.
Schedule::command('storefront:sync-customers')->hourly();

// Orders a webhook said had changed without saying how (a payment, say) are
// read again from Banij here, never while Banij waits for the webhook's answer.
Schedule::command('storefront:refresh-orders')->everyMinute()->withoutOverlapping(10);
