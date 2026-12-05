<?php

use App\Http\Controllers\SystemController;
use App\Http\Controllers\UpdateController;
use App\Http\Controllers\WebhookController;
use App\Http\Middleware\ThrottleBeforeInstall;
use Illuminate\Support\Facades\Route;

/*
| Routes that must work whatever the shop's status and without a session: they
| belong to the ERP, the monitor and the person installing the store. They are
| loaded without the "web" middleware group.
*/

Route::get('/health', [SystemController::class, 'health'])->name('health');
// Setting the store up from a browser, for hosts with no shell. Neither needs a
// session or the cache: on a fresh install those tables do not exist yet.
Route::get('/migrate', [SystemController::class, 'migrate'])->name('migrate')->middleware(ThrottleBeforeInstall::class.':5,1');
// The deploy hook (clear caches, migrate, link storage). Off unless CC_TOKEN is
// set; it never replaces an APP_KEY that is already there.
Route::get('/cc/{token}', [SystemController::class, 'deploy'])->name('deploy')->middleware(ThrottleBeforeInstall::class.':5,1');
// Where Banij sends its webhooks: /webhooks/banij-api. The two earlier
// addresses keep answering, so a store connected under either never misses one.
Route::post('/webhooks/banij-api', WebhookController::class)->name('webhooks.banij');
Route::post('/webhook/banij-api', WebhookController::class)->name('webhooks.banij-previous');
Route::post('/webhooks/feriwala', WebhookController::class)->name('webhooks.feriwala');
// Banij asking the shop to look for an update (D49).
Route::post('/banij/update', UpdateController::class)->name('banij.update')->middleware('throttle:60,1');
