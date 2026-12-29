<?php

namespace App\Domain\Payments\Orders;

use App\Models\Order;

/** The rules of one kind of order. Every method runs inside the payment's transaction. */
interface Sale
{
    /** False when it can no longer be delivered; money that still arrives goes back. */
    public function canDeliver(Order $order): bool;

    public function paid(Order $order): void;

    /** @param bool $full The whole amount went back. */
    public function refunded(Order $order, bool $full): void;

    /**
     * Who earns this amount. The parts must add up to it.
     *
     * @return list<Share>
     */
    public function split(Order $order, int $amountMinor): array;

    /** The page to open after paying. */
    public function path(Order $order): string;
}
