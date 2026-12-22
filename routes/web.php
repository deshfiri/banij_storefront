<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\SystemController;
use App\Http\Controllers\TrackingController;
use App\Http\Controllers\UnfinishedOrderController;
use App\Http\Controllers\VerificationController;
use App\Http\Middleware\CaptureAttribution;
use App\Http\Middleware\LoadStorefront;
use Illuminate\Support\Facades\Route;

// Choosing a language needs nothing from the shop, so it works even while the shop is
// closed, under maintenance or unreachable (those pages carry the switch too).
Route::post('/locale', [SystemController::class, 'locale'])->name('locale.update');

// Everything a customer sees: session, CSRF and the shop's own status come first.
Route::middleware([LoadStorefront::class, CaptureAttribution::class])->group(function (): void {
    // Marketing tracking: browser events relayed to Banij (Meta CAPI, TikTok Events
    // API), and the product feeds Google, Meta and TikTok fetch on a schedule.
    Route::post('/tracking/events', [TrackingController::class, 'relay'])->name('tracking.relay')->middleware('throttle:120,1');
    Route::get('/feeds/{platform}', [TrackingController::class, 'feed'])->name('tracking.feed')->middleware('throttle:30,1');

    Route::get('/', [CatalogController::class, 'home'])->name('home');
    Route::get('/products', [CatalogController::class, 'listing'])->name('products.index');
    Route::get('/category/{slug}', [CatalogController::class, 'listing'])->name('categories.show');
    Route::get('/search', [CatalogController::class, 'listing'])->name('search');
    Route::get('/search/suggest', [CatalogController::class, 'suggest'])->name('search.suggest')->middleware('throttle:90,1');
    Route::get('/product/{slug}', [CatalogController::class, 'show'])->name('products.show');

    Route::get('/cart', [CartController::class, 'show'])->name('cart.show');
    Route::post('/cart/add', [CartController::class, 'add'])->name('cart.add');
    Route::post('/cart/update', [CartController::class, 'update'])->name('cart.update');
    Route::post('/cart/quantity', [CartController::class, 'quantity'])->name('cart.quantity');
    Route::post('/cart/remove', [CartController::class, 'remove'])->name('cart.remove');
    Route::post('/cart/clear', [CartController::class, 'clear'])->name('cart.clear');
    Route::get('/cart/drawer', [CartController::class, 'drawer'])->name('cart.drawer');

    Route::get('/checkout', [CheckoutController::class, 'form'])->name('checkout.form');
    Route::post('/checkout', [CheckoutController::class, 'submit'])->name('checkout.submit');
    Route::post('/checkout/quote', [CheckoutController::class, 'quote'])->name('checkout.quote');
    Route::post('/checkout/unfinished', [UnfinishedOrderController::class, 'keep'])->name('unfinished.keep')->middleware('throttle:20,1');
    Route::get('/c/{token}', [UnfinishedOrderController::class, 'open'])->name('unfinished.open')->middleware('throttle:30,1');
    Route::get('/checkout/{token}', [CheckoutController::class, 'resume'])->name('checkout.resume');
    Route::post('/checkout/{token}/place', [CheckoutController::class, 'place'])->name('checkout.place');

    Route::get('/order/{id}', [OrderController::class, 'show'])->name('orders.show');
    Route::get('/order/{id}/status', [OrderController::class, 'status'])->name('orders.status')->middleware('throttle:40,1');
    Route::post('/order/{id}/pay', [OrderController::class, 'pay'])->name('orders.pay');
    Route::post('/order/{id}/cancel', [OrderController::class, 'cancel'])->name('orders.cancel');
    Route::post('/order/{id}/code', [OrderController::class, 'sendCode'])->name('orders.code');
    Route::post('/order/{id}/confirm', [OrderController::class, 'confirm'])->name('orders.confirm');
    Route::get('/order/{id}/return', [OrderController::class, 'returnForm'])->name('orders.return');
    Route::post('/order/{id}/return', [OrderController::class, 'returnSubmit'])->name('orders.return.submit');
    Route::get('/payment/return', [OrderController::class, 'paymentReturn'])->name('payment.return');
    Route::get('/track', [OrderController::class, 'trackForm'])->name('track.form');
    Route::post('/track', [OrderController::class, 'trackSubmit'])->name('track.submit');

    // Customer accounts: sign in / sign up / a forgotten password, for visitors not signed in.
    Route::middleware('guest')->group(function (): void {
        Route::get('/login', [AuthController::class, 'loginForm'])->name('login');
        Route::post('/login', [AuthController::class, 'login'])->name('login.submit')->middleware('throttle:10,1');
        Route::get('/register', [AuthController::class, 'registerForm'])->name('register');
        Route::post('/register', [AuthController::class, 'register'])->name('register.submit')->middleware('throttle:10,1');
        // Signing up checks the mobile number with a code Banij texts (D53).
        Route::get('/register/verify', [AuthController::class, 'verifyForm'])->name('register.verify');
        Route::post('/register/verify', [AuthController::class, 'verify'])->name('register.verify.submit')->middleware('throttle:10,1');
        Route::post('/register/verify/resend', [AuthController::class, 'resend'])->name('register.verify.resend')->middleware('throttle:5,10');
        // A forgotten password is reset with a code texted to the account's number (D53).
        Route::get('/forgot-password', [AuthController::class, 'forgotForm'])->name('password.request');
        Route::post('/forgot-password', [AuthController::class, 'sendResetCode'])->name('password.email')->middleware('throttle:5,1');
        Route::get('/reset-password', [AuthController::class, 'resetForm'])->name('password.reset');
        Route::post('/reset-password', [AuthController::class, 'reset'])->name('password.update')->middleware('throttle:10,1');
        Route::post('/reset-password/resend', [AuthController::class, 'resendResetCode'])->name('password.resend')->middleware('throttle:5,10');
        // A reset link sent before codes replaced links resets nothing now.
        Route::get('/reset-password/{token}', [AuthController::class, 'oldResetLink'])->name('password.reset.link');
    });

    // A signed-in customer's own pages.
    Route::middleware('auth')->group(function (): void {
        Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

        Route::redirect('/account', '/account/orders')->name('account');
        Route::get('/account/orders', [AccountController::class, 'orders'])->name('account.orders');
        Route::post('/account/orders/add', [AccountController::class, 'claim'])->name('account.orders.claim')->middleware('throttle:10,1');
        Route::get('/account/orders/{id}', [AccountController::class, 'order'])->name('account.orders.show');

        Route::get('/account/addresses', [AccountController::class, 'addresses'])->name('account.addresses');
        Route::get('/account/addresses/new', [AccountController::class, 'addressForm'])->name('account.addresses.create');
        Route::post('/account/addresses', [AccountController::class, 'saveAddress'])->name('account.addresses.store');
        Route::get('/account/addresses/{address}/edit', [AccountController::class, 'addressForm'])->name('account.addresses.edit')->whereNumber('address');
        Route::post('/account/addresses/{address}', [AccountController::class, 'saveAddress'])->name('account.addresses.update')->whereNumber('address');
        Route::post('/account/addresses/{address}/default', [AccountController::class, 'makeDefault'])->name('account.addresses.default')->whereNumber('address');
        Route::post('/account/addresses/{address}/delete', [AccountController::class, 'deleteAddress'])->name('account.addresses.delete')->whereNumber('address');

        Route::post('/product/{slug}/reviews', [ReviewController::class, 'store'])->name('reviews.store')->middleware('throttle:10,1');
        Route::get('/account/settings', [AccountController::class, 'settings'])->name('account.settings');
        Route::post('/account/settings/profile', [AccountController::class, 'updateProfile'])->name('account.profile.update');
        Route::post('/account/settings/password', [AccountController::class, 'updatePassword'])->name('account.password.update');

        // Verifying the account's number or email with a code (D53).
        Route::post('/account/verify/start', [VerificationController::class, 'start'])->name('account.verify.start')->middleware('throttle:5,10');
        Route::get('/account/verify', [VerificationController::class, 'form'])->name('account.verify');
        Route::post('/account/verify', [VerificationController::class, 'submit'])->name('account.verify.submit')->middleware('throttle:10,1');
        Route::post('/account/verify/resend', [VerificationController::class, 'resend'])->name('account.verify.resend')->middleware('throttle:5,10');
        Route::post('/account/verify/dismiss', [VerificationController::class, 'dismiss'])->name('account.verify.dismiss');
    });

    Route::get('/api/districts', [SystemController::class, 'districts'])->name('districts');
    Route::get('/api/district-areas', [SystemController::class, 'districtAreas'])->name('district-areas');
    Route::get('/about', [SystemController::class, 'about'])->name('about');
    Route::get('/contact', [SystemController::class, 'contact'])->name('contact');
    Route::post('/contact', [SystemController::class, 'contactSend'])->name('contact.send')->middleware('throttle:5,10');
    Route::get('/privacy-policy', [SystemController::class, 'policy'])->defaults('policy', 'privacy')->name('policy.privacy');
    Route::get('/terms-of-service', [SystemController::class, 'policy'])->defaults('policy', 'terms')->name('policy.terms');
    Route::get('/delivery-return-policy', [SystemController::class, 'policy'])->defaults('policy', 'delivery')->name('policy.delivery');
    Route::get('/robots.txt', [SystemController::class, 'robots'])->name('robots');

    // An unknown address is a 404 that still wears the shop's layout.
    Route::fallback(fn () => abort(404));
});
