<?php

namespace App\Http\Controllers;

use App\Erp\ErpException;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Services\CustomerSync;
use App\Services\Orders;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * A signed-in customer's own pages: their orders, saved addresses and settings.
 *
 * An order is the account's when it was placed while signed in, or when the
 * customer added it with its reference and the number it was placed with (the
 * same proof the order lookup asks for). Holding a mobile number grants nothing
 * here: Banij lists the orders placed with a number or email only once the
 * account has verified it with a code (D53), and the list shown comes from
 * Banij when it can give one.
 */
class AccountController extends Controller
{
    public const MAX_ADDRESSES = 10;

    private const PER_PAGE = 10;

    public function __construct(private readonly Orders $orders, private readonly CustomerSync $sync) {}

    private function customer(Request $request): Customer
    {
        /** @var Customer $customer */
        $customer = $request->user();

        return $customer;
    }

    /**
     * The account's orders: as Banij lists them (with every order a verified
     * number or email brings), each kept here so its owner can open it; or,
     * from an older or unreachable Banij, the orders this shop holds for it.
     */
    public function orders(Request $request): View
    {
        $customer = $this->customer($request);
        $page = max(1, (int) $request->query('page', '1'));
        $remote = $this->sync->orders($customer, $page);

        if ($remote !== null) {
            $orders = collect();

            foreach ($remote['data'] as $payload) {
                // An order kept here for another account is never shown or handed over.
                $kept = $this->orders->adopt($payload, $customer);

                if ($kept !== null) {
                    $orders->push($kept);
                }
            }

            $pages = $remote['last_page'];
        } else {
            $total = $customer->orders()->count();
            $orders = $customer->orders()->orderByDesc('placed_at')->orderByDesc('id')->forPage($page, self::PER_PAGE)->get();
            $pages = max(1, (int) ceil($total / self::PER_PAGE));
        }

        return view('account.orders', [
            'title' => t('account.orders'),
            'tab' => 'orders',
            'orders' => $orders,
            'page' => $page,
            'pages' => $pages,
            'noindex' => true,
        ]);
    }

    /** Open one of the account's orders on the full order page (pay, cancel, return all work there). */
    public function order(Request $request, string $id): RedirectResponse
    {
        $order = $this->customer($request)->orders()->where('public_id', $id)->first();

        abort_if($order === null, 404);

        $grants = (array) $request->session()->get('orders', []);
        $grants[$order->public_id] = $order->access_token;
        $request->session()->put('orders', $grants);

        return redirect()->route('orders.show', ['id' => $order->public_id]);
    }

    /** Add an order placed before signing in: its reference and the number it was placed with. */
    public function claim(Request $request): RedirectResponse
    {
        $reference = mb_substr(request_string($request, 'reference'), 0, 64);
        $mobile = mb_substr(request_string($request, 'mobile'), 0, 32);

        // The same proof as tracking an order, so the same limits, counted
        // together: an account is free to open, so a per-account limit alone
        // would let anyone walk the references for a number they know.
        $allowed = RateLimiter::attempt('track:ip:'.$request->ip(), 10, fn () => true, 600) !== false
            && RateLimiter::attempt('track:ref:'.strtolower($reference), 5, fn () => true, 600) !== false;

        if (! $allowed) {
            return back()->withErrors(['reference' => t('track.too_many')])->withInput($request->only('reference', 'mobile'));
        }

        $order = $this->orders->lookup($reference, $mobile);
        $customer = $this->customer($request);

        if ($order === null || ($order->customer_id !== null && (int) $order->customer_id !== $customer->id)) {
            return back()->withErrors(['reference' => t('track.not_found')])->withInput($request->only('reference', 'mobile'));
        }

        $order->update(['customer_id' => $customer->id]);
        flash_message('success', t('account.order_added', ['ref' => $order->reference]));

        return redirect()->route('account.orders');
    }

    public function addresses(Request $request): View
    {
        return view('account.addresses', [
            'title' => t('account.addresses'),
            'tab' => 'addresses',
            'addresses' => $this->customer($request)->addresses()->orderByDesc('is_default')->orderByDesc('id')->get(),
            'max' => self::MAX_ADDRESSES,
            'noindex' => true,
        ]);
    }

    public function addressForm(Request $request, ?string $address = null): View
    {
        $customer = $this->customer($request);
        $editing = $address === null ? null : $customer->addresses()->whereKey((int) $address)->first();

        abort_if($address !== null && $editing === null, 404);

        return view('account.address-form', [
            'title' => t($editing === null ? 'account.address_add' : 'account.address_edit'),
            'tab' => 'addresses',
            'address' => $editing,
            'customer' => $customer,
            'noindex' => true,
        ]);
    }

    public function saveAddress(Request $request, ?string $address = null): RedirectResponse
    {
        $customer = $this->customer($request);
        $editing = $address === null ? null : $customer->addresses()->whereKey((int) $address)->first();

        abort_if($address !== null && $editing === null, 404);

        if ($editing === null && $customer->addresses()->count() >= self::MAX_ADDRESSES) {
            flash_message('error', t('account.address_limit', ['n' => num((string) self::MAX_ADDRESSES)]));

            return redirect()->route('account.addresses');
        }

        $fields = ['label' => 40, 'name' => 160, 'phone' => 32, 'line1' => 255, 'city' => 120, 'district' => 120, 'area_id' => 80];
        $data = [];

        foreach ($fields as $field => $max) {
            $data[$field] = mb_substr(request_string($request, $field), 0, $max);
        }

        $errors = [];

        if (mb_strlen($data['name']) < 2) {
            $errors['name'] = t('checkout.error.name');
        }

        $data['phone'] = Customer::normaliseMobile($data['phone']);

        if ($data['phone'] === '') {
            $errors['phone'] = t('checkout.error.phone');
        }

        // The area list fills the town in; a district alone stands for it.
        if ($data['city'] === '' && $data['district'] !== '') {
            $data['city'] = $data['district'];
        }

        $path = CustomerAddress::areaPath(request_string($request, 'area_path'));

        if ($data['area_id'] !== '' && ($path === null || end($path) !== $data['area_id'])) {
            $data['area_id'] = '';
            $path = null;
        }

        if ($data['line1'] === '') {
            $errors['line1'] = t('checkout.error.address');
        }

        if ($data['city'] === '') {
            $errors['city'] = t('account.error.area');
        }

        if ($errors !== []) {
            return back()->withErrors($errors)->withInput();
        }

        foreach (['label', 'district', 'area_id'] as $optional) {
            $data[$optional] = $data[$optional] !== '' ? $data[$optional] : null;
        }

        $data['area_path'] = $path;
        $data['line2'] = null;
        // The area's postcode, or the one the customer put in its place (four digits).
        $postcode = request_string($request, 'postcode');
        $data['postcode'] = preg_match('/^\d{4}$/', $postcode) === 1 ? $postcode : null;

        $makeDefault = $request->boolean('is_default') || ! $customer->addresses()->exists();
        $saved = $editing ?? new CustomerAddress;
        $saved->fill($data + ['is_default' => $makeDefault || ($editing?->is_default ?? false)]);
        $saved->customer()->associate($customer);
        $saved->save();

        if ($saved->is_default) {
            $customer->addresses()->whereKeyNot($saved->id)->update(['is_default' => false]);
        }

        flash_message('success', t('account.address_saved'));

        return redirect()->route('account.addresses');
    }

    public function makeDefault(Request $request, string $address): RedirectResponse
    {
        $customer = $this->customer($request);
        $chosen = $customer->addresses()->whereKey((int) $address)->first();

        abort_if($chosen === null, 404);

        $customer->addresses()->update(['is_default' => false]);
        $chosen->update(['is_default' => true]);

        return redirect()->route('account.addresses');
    }

    public function deleteAddress(Request $request, string $address): RedirectResponse
    {
        $customer = $this->customer($request);
        $gone = $customer->addresses()->whereKey((int) $address)->first();

        abort_if($gone === null, 404);

        $gone->delete();

        // Someone is always the default while any address is left.
        if ($gone->is_default) {
            $customer->addresses()->latest('id')->first()?->update(['is_default' => true]);
        }

        flash_message('info', t('account.address_removed'));

        return redirect()->route('account.addresses');
    }

    public function settings(Request $request): View
    {
        return view('account.settings', [
            'title' => t('account.settings'),
            'tab' => 'settings',
            'customer' => $this->customer($request),
            'noindex' => true,
        ]);
    }

    /**
     * Name, email and number. A new number is verified with a code before it
     * takes the old one's place: when no code can be sent to it (an older or
     * unreachable Banij), nothing is saved and the customer is told. A new
     * email starts unverified, and can be verified from here.
     */
    public function updateProfile(Request $request): RedirectResponse
    {
        $customer = $this->customer($request);
        $name = mb_substr(request_string($request, 'name'), 0, 160);
        $mobile = Customer::normaliseMobile(request_string($request, 'phone'));
        $email = Customer::normaliseEmail(mb_substr(request_string($request, 'email'), 0, 254));
        $errors = [];

        if (mb_strlen($name) < 2) {
            $errors['name'] = t('checkout.error.name');
        }

        if ($mobile === '') {
            $errors['phone'] = t('checkout.error.phone');
        } elseif (Customer::query()->where('mobile', $mobile)->whereKeyNot($customer->id)->exists()) {
            $errors['phone'] = t('auth.error.mobile_taken');
        }

        if ($email !== null && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $errors['email'] = t('checkout.error.email');
        } elseif ($email !== null && Customer::query()->where('email', $email)->whereKeyNot($customer->id)->exists()) {
            $errors['email'] = t('auth.error.email_taken');
        }

        // Changing how the account signs in needs the password.
        $mobileChanged = $mobile !== $customer->mobile;
        $emailChanged = $email !== $customer->email;

        if ($errors === [] && ($mobileChanged || $emailChanged) && ! Hash::check((string) $request->input('current_password', ''), $customer->password)) {
            $errors['current_password'] = t('auth.error.current_password');
        }

        if ($errors !== []) {
            return back()->withErrors($errors, 'profile')->withInput($request->only('name', 'phone', 'email'));
        }

        // A new number waits for its code; the rest is saved now.
        $wait = 60;

        if ($mobileChanged) {
            try {
                $wait = $this->sync->sendCode('mobile', $mobile);
            } catch (ErpException $refused) {
                if ($refused->is('code_too_soon')) {
                    $wait = $refused->retryAfter ?? 60;
                } else {
                    if (! $refused->isUnavailable() && ! in_array($refused->status, [404, 422], true)) {
                        CustomerSync::note($refused, 'profile');
                    }

                    return back()
                        ->withErrors(['phone' => t($refused->status === 422 ? 'verify.error.number' : 'verify.send_failed')], 'profile')
                        ->withInput($request->only('name', 'phone', 'email'));
                }
            }
        }

        $changes = ['name' => $name];
        $tell = $name !== $customer->name ? ['name' => $name] : [];

        if ($emailChanged) {
            $changes += ['email' => $email, 'email_verified_at' => null];
            $tell['email'] = $email;
        }

        $customer->forceFill($changes)->save();

        if ($tell !== []) {
            $sync = $this->sync;
            defer(static fn () => $sync->push($customer, $tell));
        }

        if ($mobileChanged) {
            $request->session()->put(VerificationController::PENDING, ['channel' => 'mobile', 'to' => $mobile, 'resend_at' => now()->getTimestamp() + $wait, 'back' => 'account.settings']);
            flash_message('info', t('verify.new_number'));

            return redirect()->route('account.verify');
        }

        flash_message('success', t('account.profile_saved'));

        return redirect()->route('account.settings');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $customer = $this->customer($request);
        $password = (string) $request->input('password', '');
        $errors = [];

        if (! Hash::check((string) $request->input('current_password', ''), $customer->password)) {
            $errors['current_password'] = t('auth.error.current_password');
        } elseif (strlen($password) < AuthController::MIN_PASSWORD) {
            $errors['password'] = t('auth.error.password_short', ['n' => num((string) AuthController::MIN_PASSWORD)]);
        } elseif ($password !== (string) $request->input('password_confirmation', '')) {
            $errors['password_confirmation'] = t('auth.error.password_mismatch');
        }

        if ($errors !== []) {
            return back()->withErrors($errors, 'password');
        }

        $remembered = $request->cookies->has(Auth::guard()->getRecallerName());
        $customer->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
        $request->session()->regenerate();
        $customer->endOtherSessions($request->session()->getId());

        // This browser stays signed in, and remembered if it was.
        if ($remembered) {
            Auth::guard()->login($customer, true);
        }

        flash_message('success', t('account.password_saved'));

        return redirect()->route('account.settings');
    }
}
