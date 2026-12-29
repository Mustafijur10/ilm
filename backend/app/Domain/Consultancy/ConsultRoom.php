<?php

namespace App\Domain\Consultancy;

use App\Exceptions\ApiException;
use App\Integrations\Video\VideoRooms;
use App\Models\ConsultBooking;
use App\Models\ConsultMessage;

/** The private room of two people. Nothing is recorded, and what they write is encrypted. */
final readonly class ConsultRoom
{
    private const int EARLY_MINUTES = 10;

    private const int GONE_SECONDS = 75;

    public function __construct(private VideoRooms $rooms) {}

    public static function isOpen(ConsultBooking $booking): bool
    {
        return $booking->status === 'confirmed' && now()->between($booking->starts_at->subMinutes(self::EARLY_MINUTES), $booking->endsAt()->addMinutes(Bookings::SETTLE_MINUTES));
    }

    /** @return array{url: string, token: string}|null */
    public function enter(ConsultBooking $booking, bool $expert, string $name): ?array
    {
        $this->mustBeOpen($booking);
        $me = $expert ? 'expert' : 'client';
        $booking->update(["{$me}_joined_at" => $booking->getAttribute("{$me}_joined_at") ?? now(), "{$me}_seen_at" => now()]);

        if ($booking->mode === 'chat') {
            return null;
        }

        return $this->rooms->ticket("consult-{$booking->id}", $me, $name, false, max(1, (int) ceil(now()->diffInMinutes($booking->endsAt()->addMinutes(Bookings::SETTLE_MINUTES)))));
    }

    /** @return array<string, mixed> */
    public function look(ConsultBooking $booking, bool $expert, int $after): array
    {
        $me = $expert ? 'expert' : 'client';
        $other = $expert ? 'client' : 'expert';

        if (self::isOpen($booking) && $booking->getAttribute("{$me}_joined_at") !== null) {
            ConsultBooking::whereKey($booking->id)->update(["{$me}_seen_at" => now()]);
        }

        $seen = $booking->getAttribute("{$other}_seen_at");

        return [
            'state' => match (true) {
                self::isOpen($booking) => 'open',
                $booking->status === 'confirmed' && $booking->starts_at->isFuture() => 'early',
                default => 'over',
            },
            'other_here' => $seen !== null && $seen->gt(now()->subSeconds(self::GONE_SECONDS)),
            'messages' => $booking->messages()->where('id', '>', $after)->latest('id')->limit(100)->get()->reverse()->values()->map($this->message(...)),
        ];
    }

    /** @return array<string, mixed> */
    public function say(ConsultBooking $booking, bool $expert, string $text): array
    {
        $this->mustBeOpen($booking);

        return $this->message($booking->messages()->create(['from_expert' => $expert, 'body' => $text]));
    }

    public function close(ConsultBooking $booking): void
    {
        if ($booking->mode !== 'chat') {
            rescue(fn () => $this->rooms->close("consult-{$booking->id}"));
        }
    }

    private function mustBeOpen(ConsultBooking $booking): void
    {
        if (! self::isOpen($booking)) {
            throw new ApiException('room_closed', 409);
        }
    }

    /** @return array<string, mixed> */
    private function message(ConsultMessage $message): array
    {
        return $message->only(['id', 'from_expert', 'body', 'created_at']);
    }
}
