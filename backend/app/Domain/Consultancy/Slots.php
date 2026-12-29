<?php

namespace App\Domain\Consultancy;

use App\Domain\Settings\Settings;
use App\Models\Consultant;
use App\Models\ConsultBooking;
use App\Models\User;
use Carbon\CarbonImmutable;

/** Free times of an expert, and what each kind of session costs. */
final readonly class Slots
{
    private const int STEP_MINUTES = 30;

    private const int FOLLOW_UP_MINUTES = 20;

    private const int SHORT_MINUTES = 30;

    public function __construct(private Settings $settings) {}

    /**
     * Free starts, from the soon to the later ones.
     *
     * @return list<CarbonImmutable>
     */
    public function free(Consultant $consultant, int $minutes, ?int $limit = null, ?ConsultBooking $except = null): array
    {
        $zone = 'Asia/Dhaka';
        $soonest = CarbonImmutable::now()->addHours($this->settings->get('consult.early_hours'));
        $today = CarbonImmutable::today($zone);
        $busy = $consultant->bookings()->busy()->where('starts_at', '>=', $today->utc())
            ->when($except, fn ($query) => $query->whereKeyNot($except->id))->get(['id', 'starts_at', 'minutes']);
        $off = $consultant->daysOff->map(fn ($row): string => substr((string) $row->day, 0, 10))->all();
        $free = [];

        for ($ahead = 0; $ahead <= $this->settings->get('consult.days_ahead'); $ahead++) {
            $day = $today->addDays($ahead);

            if (in_array($day->toDateString(), $off, true)) {
                continue;
            }

            foreach ($consultant->times->where('weekday', $day->dayOfWeek)->sortBy('starts_at') as $time) {
                $end = $day->setTimeFromTimeString($time->ends_at);

                for ($start = $day->setTimeFromTimeString($time->starts_at); $start->addMinutes($minutes)->lte($end); $start = $start->addMinutes(self::STEP_MINUTES)) {
                    $until = $start->addMinutes($minutes);

                    if ($start->lt($soonest) || $busy->contains(fn (ConsultBooking $booking): bool => $booking->starts_at->lt($until) && $booking->endsAt()->gt($start))) {
                        continue;
                    }

                    $free[$start->timestamp] = $start->utc();

                    if ($limit !== null && count($free) >= $limit) {
                        return array_values($free);
                    }
                }
            }
        }

        ksort($free);

        return array_values($free);
    }

    /**
     * What can be booked. A follow-up is for clients who talked with this expert before.
     *
     * @return list<array{kind: string, minutes: int, price_minor: int}>
     */
    public function kinds(Consultant $consultant, ?User $client): array
    {
        $price = fn (int $percent): int => max(5000, (int) round($consultant->fee_minor * $percent / 100 / 5000) * 5000);
        $kinds = [['kind' => 'full', 'minutes' => $consultant->minutes, 'price_minor' => $consultant->fee_minor]];

        if ($consultant->minutes > self::SHORT_MINUTES) {
            array_unshift($kinds, ['kind' => 'short', 'minutes' => self::SHORT_MINUTES, 'price_minor' => $price($this->settings->get('consult.short_percent'))]);
        }

        if ($client !== null && $consultant->bookings()->where('user_id', $client->id)->where('status', 'completed')
            ->where('starts_at', '>', now()->subDays($this->settings->get('consult.follow_up_days')))->exists()) {
            $kinds[] = ['kind' => 'follow_up', 'minutes' => self::FOLLOW_UP_MINUTES, 'price_minor' => $price($this->settings->get('consult.follow_up_percent'))];
        }

        return $kinds;
    }
}
