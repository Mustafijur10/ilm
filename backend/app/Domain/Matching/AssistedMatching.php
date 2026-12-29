<?php

namespace App\Domain\Matching;

use App\Domain\Matching\Enums\ApplicationStatus;
use App\Domain\Matching\Enums\RequirementStatus;
use App\Domain\Payments\Account;
use App\Domain\Payments\Enums\OrderKind;
use App\Domain\Payments\Enums\OrderStatus;
use App\Domain\Payments\Orders\Orders;
use App\Domain\Payments\Orders\Sale;
use App\Domain\Payments\Orders\Share;
use App\Domain\Payments\Refunds;
use App\Domain\Settings\Settings;
use App\Exceptions\ApiException;
use App\Models\MatchingOrder;
use App\Models\Order;
use App\Models\Package;
use App\Models\Requirement;
use Illuminate\Support\Facades\DB;

/** Staff pick 3 to 5 tutors within 48 hours, or the guardian gets all money back. */
final readonly class AssistedMatching implements Sale
{
    /** Fewer tutors than this do not count as a delivered shortlist. */
    public const int TUTORS = 3;

    public function __construct(private Orders $orders, private Settings $settings, private Refunds $refunds) {}

    public function buy(Requirement $requirement, Package $package): Order
    {
        return DB::transaction(function () use ($requirement, $package): Order {
            $requirement = Requirement::with([...Requirement::RELATIONS, 'guardian'])->lockForUpdate()->findOrFail($requirement->id);

            if (! in_array($requirement->status, RequirementStatus::accepting(), true)) {
                throw new ApiException('requirement_closed', 409);
            }

            if ($this->current($requirement) !== null) {
                throw new ApiException('matching_bought', 409);
            }

            $this->dropUnpaid($requirement);
            $item = MatchingOrder::create([
                'requirement_id' => $requirement->id, 'package_id' => $package->id, 'status' => MatchingOrder::UNPAID,
            ]);

            return $this->orders->open(
                $requirement->guardian, OrderKind::Matching, $item->id,
                ['en' => $package->name_en, 'bn' => $package->name_bn],
                ['en' => $this->describe($requirement, 'en'), 'bn' => $this->describe($requirement, 'bn')],
                $package->price_minor, $package->currency,
            );
        });
    }

    /** The package that is paid for, whether delivered or not. */
    public function current(Requirement $requirement): ?MatchingOrder
    {
        return MatchingOrder::with('package')->where('requirement_id', $requirement->id)
            ->whereIn('status', [MatchingOrder::WORKING, MatchingOrder::DELIVERED])->latest('id')->first();
    }

    /** Call it after staff suggested tutors. */
    public function markDelivered(Requirement $requirement): void
    {
        $suggested = $requirement->applications()->where('source', 'staff')
            ->whereNot('status', ApplicationStatus::Withdrawn)->count();

        if ($suggested >= self::TUTORS) {
            MatchingOrder::where('requirement_id', $requirement->id)->where('status', MatchingOrder::WORKING)
                ->update(['status' => MatchingOrder::DELIVERED, 'delivered_at' => now()]);
        }
    }

    /** The promise was not kept in time: the money goes back without anyone asking. */
    public function refundLate(): void
    {
        MatchingOrder::where('status', MatchingOrder::WORKING)->where('due_at', '<', now())->pluck('id')
            ->each(function (int $id): void {
                $order = Order::where('kind', OrderKind::Matching)->where('item_id', $id)->where('status', OrderStatus::Paid)->first();

                if ($order !== null) {
                    $this->refunds->returnAll($order, 'not_delivered');
                }
            });
    }

    public function canDeliver(Order $order): bool
    {
        $item = MatchingOrder::with('requirement')->findOrFail($order->item_id);

        return $item->status === MatchingOrder::UNPAID
            && in_array($item->requirement->status, RequirementStatus::accepting(), true)
            && $this->current($item->requirement) === null;
    }

    public function paid(Order $order): void
    {
        MatchingOrder::findOrFail($order->item_id)->update([
            'status' => MatchingOrder::WORKING,
            'due_at' => now()->addHours($this->settings->get('payments.matching_hours')),
        ]);
    }

    public function refunded(Order $order, bool $full): void
    {
        if ($full) {
            MatchingOrder::findOrFail($order->item_id)->update(['status' => MatchingOrder::CANCELLED]);
        }
    }

    public function split(Order $order, int $amountMinor): array
    {
        return [new Share(Account::MatchingIncome, $amountMinor)];
    }

    public function path(Order $order): string
    {
        return '/guardian/requirements/'.MatchingOrder::findOrFail($order->item_id)->requirement_id;
    }

    /** Someone who changed their mind about the package has one open order, not two. */
    private function dropUnpaid(Requirement $requirement): void
    {
        $items = MatchingOrder::where('requirement_id', $requirement->id)->where('status', MatchingOrder::UNPAID)->pluck('id');
        $open = Order::where('kind', OrderKind::Matching)->whereIn('item_id', $items)->where('status', OrderStatus::Pending)->get();

        foreach ($open as $order) {
            if ($order->payments()->where('status', 'checking')->exists()) {
                throw new ApiException('already_checking', 409);
            }

            $order->update(['status' => OrderStatus::Expired]);
        }

        MatchingOrder::whereKey($items)->update(['status' => MatchingOrder::CANCELLED]);
    }

    private function describe(Requirement $requirement, string $locale): string
    {
        $area = $locale === 'bn' ? $requirement->area?->name_bn : $requirement->area?->name_en;

        return implode(' · ', array_filter([$requirement->reference(), $requirement->title($locale), $area]));
    }
}
