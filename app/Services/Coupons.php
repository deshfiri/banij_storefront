<?php

namespace App\Services;

use App\Erp\ErpException;

/**
 * A coupon code a customer typed. The ERP alone decides whether it may be used
 * and what it takes off; this shop only carries the code and words the answer.
 */
final class Coupons
{
    public const MAX_LENGTH = 64;

    /** The code as it is sent, or '' when this shop offers no coupon. */
    public static function clean(string $code): string
    {
        return app(Site::class)->get()['coupons'] ? mb_strtoupper(mb_substr(trim($code), 0, self::MAX_LENGTH)) : '';
    }

    /** Why the ERP refused the code, in the customer's language. */
    public static function refusal(ErpException $exception): string
    {
        $reason = $exception->details['reason'] ?? null;
        $minimum = $exception->details['minimum'] ?? null;

        return match ($reason) {
            'unknown', 'inactive' => t('coupon.refused.unknown'),
            'not_started' => t('coupon.refused.not_started'),
            'expired' => t('coupon.refused.expired'),
            'used_up' => t('coupon.refused.used_up'),
            'customer_limit' => t('coupon.refused.customer_limit'),
            'no_matching_items' => t('coupon.refused.no_matching_items'),
            'too_large' => t('coupon.refused.too_large'),
            'minimum_order' => is_array($minimum) && isset($minimum['amount'])
                ? t('coupon.refused.minimum_order', ['amount' => money($minimum)])
                : t('error.coupon'),
            default => t('error.coupon'),
        };
    }
}
