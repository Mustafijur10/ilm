<?php

namespace App\Domain\Payments\Orders;

use App\Domain\Payments\Enums\OrderKind;
use App\Domain\Payments\Enums\OrderStatus;
use App\Exceptions\ApiException;
use App\Models\Coupon;
use App\Models\Credit;
use App\Models\Order;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/** Prices are always worked out here, never taken from the browser. */
final class Orders
{
    /**
     * Call it inside the transaction that creates the item.
     *
     * @param  array{en: string, bn: string}  $title
     * @param  array{en: string, bn: string}|null  $details
     * @param  CarbonInterface|null  $until  The last moment to pay, when it is not the usual one.
     */
    public function open(User $payer, OrderKind $kind, int $itemId, array $title, ?array $details, int $priceMinor, string $currency = 'BDT', ?CarbonInterface $until = null): Order
    {
        $order = Order::create([
            'user_id' => $payer->id,
            'kind' => $kind,
            'item_id' => $itemId,
            'title_en' => $title['en'],
            'title_bn' => $title['bn'],
            'details_en' => $details === null ? null : mb_substr($details['en'], 0, 200),
            'details_bn' => $details === null ? null : mb_substr($details['bn'], 0, 200),
            'currency' => $currency,
            'price_minor' => $priceMinor,
            'total_minor' => $priceMinor,
            'status' => OrderStatus::Pending,
            'expires_at' => $until ?? now()->addHours(config('ilm.payments.order_hours')),
        ]);
        $this->price($order);

        return $order;
    }

    public function applyCoupon(Order $order, string $code): void
    {
        DB::transaction(function () use ($order, $code): void {
            $order = $this->lockPending($order);
            $coupon = Coupon::firstWhere('code', mb_strtoupper(trim($code)));

            if ($coupon === null || ! $coupon->isUsable() || ! $order->kind->allowsDiscounts()) {
                throw new ApiException('coupon_invalid', 409);
            }

            // Once per person, whatever was bought.
            if (Order::where('user_id', $order->user_id)->where('coupon_id', $coupon->id)
                ->whereIn('status', [OrderStatus::Paid, OrderStatus::Refunded])->exists()) {
                throw new ApiException('coupon_used', 409);
            }

            $order->setRelation('coupon', $coupon)->coupon_id = $coupon->id;
            $this->price($order);
        });
    }

    public function removeCoupon(Order $order): void
    {
        DB::transaction(function () use ($order): void {
            $order = $this->lockPending($order);
            $order->setRelation('coupon', null)->coupon_id = null;
            $this->price($order);
        });
    }

    /**
     * Discounts first, then the payer's credit, and the rest is paid. Runs again
     * right before paying, because a coupon or credit may be gone by then.
     */
    public function price(Order $order): void
    {
        if ($order->coupon !== null && ! $order->coupon->isUsable()) {
            $order->setRelation('coupon', null)->coupon_id = null;
        }

        $order->discount_minor = $order->coupon?->discountOn($order->price_minor) ?? 0;
        $left = $order->price_minor - $order->discount_minor;
        $credit = $order->kind->allowsDiscounts() && $order->currency === 'BDT' ? Credit::balanceOf($order->user) : 0;
        $order->credit_minor = max(0, min($left, $credit));
        $order->total_minor = $left - $order->credit_minor;
        $order->save();
    }

    public function lockPending(Order $order): Order
    {
        $locked = Order::with(['coupon', 'user'])->lockForUpdate()->findOrFail($order->id);

        if ($locked->status !== OrderStatus::Pending || $locked->expires_at?->isPast()) {
            throw new ApiException('order_closed', 409);
        }

        return $locked;
    }
}
