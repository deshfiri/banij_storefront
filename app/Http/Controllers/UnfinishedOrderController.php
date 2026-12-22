<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Services\Basket;
use App\Services\UnfinishedOrders;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * An order a shopper began and did not place: what they typed is passed on as
 * they type it, and the link the shop sends them opens their goods again.
 */
class UnfinishedOrderController extends Controller
{
    public function __construct(private readonly UnfinishedOrders $unfinished) {}

    /** Always the same empty answer: the page asking shows nothing about it. */
    public function keep(Request $request): Response
    {
        $mobile = Customer::normaliseMobile(request_string($request, 'phone'));
        $basket = CartController::basket($request);

        if ($mobile !== '' && $basket->id() !== null && $this->unfinished->wanted()) {
            $email = request_string($request, 'email');
            $area = request_string($request, 'area_id');
            $typed = [
                'mobile' => $mobile,
                'name' => mb_substr(request_string($request, 'name'), 0, 160),
                // Half an address is not one yet.
                'email' => strlen($email) <= 254 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false ? $email : '',
                'line1' => mb_substr(request_string($request, 'line1'), 0, 255),
                'area_id' => preg_match('/^(area|district|upazila|union):[A-Za-z0-9-]{1,32}:[A-Za-z0-9]{1,32}$/', $area) === 1 ? $area : '',
            ];
            $language = app()->getLocale();

            defer(fn () => $this->unfinished->tell($basket, $typed, $language));
        }

        return response()->noContent();
    }

    /**
     * The goods of a basket left behind, in this visitor's own basket. The link
     * may be opened on another device or passed on, so it brings the goods and
     * nothing about the person.
     */
    public function open(Request $request, string $token): RedirectResponse
    {
        $left = Basket::forResumeToken($token);

        if ($left === null || $left->isEmpty()) {
            flash_message('info', t('checkout.basket_gone'));

            return redirect()->route('home');
        }

        $basket = CartController::basket($request);

        if ($basket->id() !== $left->id()) {
            $basket->take($left);
            CartController::remember($basket, $request);
        }

        return redirect()->route('checkout.form');
    }
}
