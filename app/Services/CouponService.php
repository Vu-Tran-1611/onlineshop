<?php

namespace App\Services;

use App\Exceptions\CartException;
use App\Models\Coupon;
use App\Models\User;
use Carbon\Carbon;

// Apply a coupon at checkout; the applied coupon is kept in the shopper's session
class CouponService
{
    // Apply a coupon code; return the coupon
    public function apply(User $user, string $code): Coupon
    {
        $coupon = Coupon::where('code', $code)->first();

        if (!$coupon) {
            throw new CartException('coupon_invalid', 'Sorry :(( Your Coupon Is Invalid');
        }
        if (!$coupon->status) {
            throw new CartException('coupon_inactive', 'Sorry :(( Your Coupon Is Not Available');
        }
        if (!Carbon::now()->between($coupon->start_date, $coupon->end_date)) {
            throw new CartException('coupon_expired', 'Sorry :(( Your Coupon Is Expired');
        }
        if ($this->current($user)?->id === $coupon->id) {
            throw new CartException('coupon_applied', 'Sorry :(( Your Coupon was applied');
        }

        session()->put($this->key($user), $coupon->id);

        return $coupon;
    }

    // Return the applied coupon, or null
    public function current(User $user): ?Coupon
    {
        $couponId = session()->get($this->key($user));

        return $couponId ? Coupon::find($couponId) : null;
    }

    // Return the discount label, e.g. "-5%" or "-10"
    public function label(Coupon $coupon): string
    {
        return $coupon->discount_type === 'percentage' ? "-{$coupon->discount}%" : "-{$coupon->discount}";
    }

    // Return the subtotal after the applied coupon, never below 0
    public function total(User $user, float $subtotal): float
    {
        $coupon = $this->current($user);
        if (!$coupon) {
            return $subtotal;
        }

        $discount = $coupon->discount_type === 'percentage'
            ? $subtotal * $coupon->discount / 100
            : (float) $coupon->discount;

        return round(max($subtotal - $discount, 0), 2);
    }

    // Drop the applied coupon
    public function forget(User $user): void
    {
        session()->forget($this->key($user));
    }

    private function key(User $user): string
    {
        return "cart_coupon_{$user->id}";
    }
}
