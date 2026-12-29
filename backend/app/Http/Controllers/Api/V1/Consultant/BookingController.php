<?php

namespace App\Http\Controllers\Api\V1\Consultant;

use App\Domain\Notifications\NoticeEvent;
use App\Domain\Notifications\Notifier;
use App\Http\Controllers\Api\V1\ConsultBookingController;
use App\Http\Controllers\Controller;
use App\Models\Consultant;
use App\Models\ConsultBooking;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** The expert's own list, with the private notes. */
class BookingController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $consultant = Consultant::for($request->user());
        $bookings = $consultant->bookings()->with(['user', 'category', 'disputes']);
        $all = $consultant->bookings();

        return response()->json(['data' => [
            'status' => $consultant->status,
            'staff_note' => $consultant->staff_note,
            'stats' => [
                'upcoming' => $all->clone()->where('status', 'confirmed')->count(),
                'completed' => $all->clone()->where('status', 'completed')->count(),
                'rating' => $consultant->rating, 'reviews' => $consultant->review_count,
            ],
            'next' => $bookings->clone()->where('status', 'confirmed')->orderBy('starts_at')->limit(40)->get()->map($this->line(...)),
            'past' => $bookings->clone()->whereIn('status', ['completed', 'no_show', 'expert_missed'])->latest('starts_at')->limit(40)->get()->map($this->line(...)),
        ]]);
    }

    public function show(Request $request, ConsultBooking $booking): JsonResponse
    {
        $this->mine($request, $booking);
        $before = $booking->consultant->bookings()->where('user_id', $booking->user_id)->where('status', 'completed')->whereKeyNot($booking->id)
            ->where('starts_at', '<', $booking->starts_at)->latest('starts_at')->limit(10)->get();

        return response()->json(['data' => [
            ...$this->line($booking), ...$booking->only(['topic', 'note', 'plan', 'comment']),
            'before' => $before->map(fn (ConsultBooking $old): array => $old->only(['id', 'starts_at', 'note', 'plan'])),
        ]]);
    }

    /** The note stays with the expert; the plan goes to the client. */
    public function write(Request $request, ConsultBooking $booking, Notifier $notifier): Response
    {
        $this->mine($request, $booking);
        $data = $request->validate(['note' => ['nullable', 'string', 'max:10000'], 'plan' => ['nullable', 'string', 'max:5000']]);
        $new = $booking->plan === null && filled($data['plan'] ?? null);
        $booking->update(['note' => $data['note'] ?? null, 'plan' => $data['plan'] ?? null]);

        if ($new) {
            $notifier->send($booking->user, NoticeEvent::ConsultPlan, ['reference' => $booking->reference()]);
        }

        return response()->noContent();
    }

    /** @return array<string, mixed> */
    private function line(ConsultBooking $booking): array
    {
        return [
            ...ConsultBookingController::facts($booking), 'client' => $booking->user->name, 'has_note' => $booking->note !== null || $booking->plan !== null,
            'disputed' => $booking->disputes->contains('from_expert', true),
        ];
    }

    private function mine(Request $request, ConsultBooking $booking): void
    {
        abort_unless($booking->consultant->user_id === $request->user()->id && ! in_array($booking->status, ['held'], true), 404);
    }
}
