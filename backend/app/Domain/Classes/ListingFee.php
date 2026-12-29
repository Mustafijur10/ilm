<?php

namespace App\Domain\Classes;

use App\Domain\Classes\Enums\ClassroomStatus;
use App\Domain\Payments\Account;
use App\Domain\Payments\Orders\Sale;
use App\Domain\Payments\Orders\Share;
use App\Models\Classroom;
use App\Models\Order;

/** The one-time fee to open a classroom, when ILM asks for one. */
final readonly class ListingFee implements Sale
{
    public function canDeliver(Order $order): bool
    {
        $classroom = Classroom::lockForUpdate()->findOrFail($order->item_id);

        return $classroom->status === ClassroomStatus::Draft && $classroom->listing_paid_at === null;
    }

    public function paid(Order $order): void
    {
        Classroom::findOrFail($order->item_id)
            ->update(['listing_paid_at' => now(), 'status' => ClassroomStatus::Review, 'submitted_at' => now()]);
    }

    public function refunded(Order $order, bool $full): void
    {
        if ($full) {
            Classroom::findOrFail($order->item_id)->update(['listing_paid_at' => null]);
        }
    }

    public function split(Order $order, int $amountMinor): array
    {
        return [new Share(Account::ClassIncome, $amountMinor)];
    }

    public function path(Order $order): string
    {
        return "/teacher/classrooms/{$order->item_id}";
    }
}
