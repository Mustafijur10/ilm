<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Accounts\Support\WithoutContact;
use App\Domain\Consultancy\Bookings;
use App\Domain\Consultancy\ConsultRoom;
use App\Domain\Consultancy\Slots;
use App\Domain\Payments\Refunds;
use App\Domain\Settings\Settings;
use App\Http\Controllers\Controller;
use App\Integrations\Video\LiveKitRooms;
use App\Integrations\Video\VideoRooms;
use App\Models\ConsultBooking;
use App\Models\ConsultDispute;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** One booked session, for its client and its expert only. Staff have no way in here. */
class ConsultBookingController extends Controller
{
    public function __construct(private readonly Bookings $bookings, private readonly ConsultRoom $room) {}

    /** What the client booked. */
    public function index(Request $request, Settings $settings): JsonResponse
    {
        $list = ConsultBooking::with(['consultant.user', 'category', 'disputes'])->where('user_id', $request->user()->id)
            ->where(fn ($query) => $query->whereNot('status', 'held')->orWhere('held_until', '>', now()))
            ->whereNot(fn ($query) => $query->where('status', 'cancelled')->whereNotNull('held_until'))
            ->latest('starts_at')->limit(60)->get();

        return response()->json([
            'data' => $list->map(fn (ConsultBooking $booking): array => [
                ...self::facts($booking), 'topic' => $booking->topic, 'plan' => $booking->plan,
                'expert' => ['name' => $booking->consultant->user->name, 'title' => $booking->consultant->title, 'slug' => $booking->consultant->slug],
                'order' => $this->bookings->order($booking)->reference,
                'may_change' => $booking->status === 'confirmed' && $this->bookings->isEarly($booking),
                'dispute' => $booking->disputes->firstWhere('from_expert', false)?->only(['reason', 'status', 'answer']),
            ]),
            'rules' => ['cancel_hours' => $settings->get('consult.cancel_hours')],
        ]);
    }

    /** Free times to move this booking to. */
    public function slots(Request $request, ConsultBooking $booking, Slots $slots): JsonResponse
    {
        $this->expert($request, $booking, false);

        return response()->json(['data' => $slots->free($booking->consultant->load(['times', 'daysOff']), $booking->minutes, null, $booking)]);
    }

    public function move(Request $request, ConsultBooking $booking): Response
    {
        $this->expert($request, $booking, false);
        $this->bookings->move($booking, $request->validate(['starts_at' => ['required', 'date']])['starts_at']);

        return response()->noContent();
    }

    public function cancel(Request $request, ConsultBooking $booking, Refunds $refunds): Response
    {
        $this->bookings->cancel($booking, $this->expert($request, $booking), $refunds);

        return response()->noContent();
    }

    public function rate(Request $request, ConsultBooking $booking): Response
    {
        $this->expert($request, $booking, false);
        $data = $request->validate(['rating' => ['required', 'integer', 'between:1,5'], 'comment' => ['nullable', 'string', 'max:500', new WithoutContact]]);
        $this->bookings->rate($booking, $data['rating'], $data['comment'] ?? null);

        return response()->noContent();
    }

    public function complain(Request $request, ConsultBooking $booking): Response
    {
        $expert = $this->expert($request, $booking);
        $data = $request->validate(['reason' => ['required', Rule::in(ConsultDispute::REASONS)], 'detail' => ['nullable', 'string', 'max:1000']]);
        $this->bookings->complain($booking, $expert, $data['reason'], $data['detail'] ?? null);

        return response()->noContent(201);
    }

    public function show(Request $request, ConsultBooking $booking): JsonResponse
    {
        $expert = $this->expert($request, $booking);
        abort_if($booking->status === 'held', 404);

        return response()->json(['data' => [
            ...self::facts($booking), 'is_expert' => $expert, 'my_name' => $request->user()->name,
            'other_name' => $expert ? $booking->user->name : $booking->consultant->user->name, 'topic' => $booking->topic,
            'video' => app(VideoRooms::class) instanceof LiveKitRooms, ...$this->room->look($booking, $expert, 0),
        ]]);
    }

    public function enter(Request $request, ConsultBooking $booking): JsonResponse
    {
        return response()->json(['data' => ['ticket' => $this->room->enter($booking, $this->expert($request, $booking), $request->user()->name)]]);
    }

    public function look(Request $request, ConsultBooking $booking): JsonResponse
    {
        $after = $request->validate(['after' => ['required', 'integer', 'min:0']])['after'];

        return response()->json(['data' => $this->room->look($booking, $this->expert($request, $booking), (int) $after)]);
    }

    public function say(Request $request, ConsultBooking $booking): JsonResponse
    {
        $text = $request->validate(['body' => ['required', 'string', 'max:2000']])['body'];

        return response()->json(['data' => $this->room->say($booking, $this->expert($request, $booking), $text)], 201);
    }

    /** The expert ends the session. When the client never came, only after a fair wait. */
    public function end(Request $request, ConsultBooking $booking, Refunds $refunds): Response
    {
        abort_unless($this->expert($request, $booking), 403);
        $from = $booking->client_joined_at === null ? $booking->starts_at->addMinutes(Bookings::SETTLE_MINUTES) : $booking->starts_at;
        abort_if($booking->expert_joined_at === null || $from->isFuture(), response()->json(['code' => 'end_too_early'], 409));
        $this->bookings->finish($booking, $refunds);
        $this->room->close($booking);

        return response()->noContent();
    }

    /** @return array<string, mixed> */
    public static function facts(ConsultBooking $booking): array
    {
        return [
            ...$booking->only(['id', 'kind', 'mode', 'starts_at', 'minutes', 'price_minor', 'status', 'moved_from', 'moves', 'cancelled_by', 'rating']),
            'reference' => $booking->reference(), 'category' => $booking->category->name(), 'open' => ConsultRoom::isOpen($booking),
        ];
    }

    /**
     * True for the expert, false for the client; a 404 for everybody else.
     *
     * @param  bool|null  $only  Let only this one of the two in.
     */
    private function expert(Request $request, ConsultBooking $booking, ?bool $only = null): bool
    {
        $id = $request->user()->id;
        $expert = $booking->consultant->user_id === $id;
        abort_unless(($expert || $booking->user_id === $id) && ($only === null || $only === $expert), 404);

        return $expert;
    }
}
