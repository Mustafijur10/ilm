<?php

namespace App\Http\Controllers\Api\V1\Family;

use App\Domain\Academy\Subscriptions;
use App\Domain\Payments\Refunds;
use App\Domain\Settings\Settings;
use App\Http\Controllers\Controller;
use App\Http\Resources\AcademySubscriptionResource;
use App\Models\AcademyReport;
use App\Models\AcademySession;
use App\Models\AcademySubscription;
use App\Models\AcademyTrial;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** What a family abroad sees of its own children. */
class AcademyController extends Controller
{
    public function __construct(private readonly Subscriptions $subscriptions) {}

    public function index(Request $request, Settings $settings): JsonResponse
    {
        $user = $request->user();
        $list = AcademySubscription::where('user_id', $user->id)->with([...AcademySubscriptionResource::RELATIONS, 'reports.tutorProfile.user'])
            ->orderByRaw("status = 'ended'")->latest('id')->get();
        $trials = AcademyTrial::with(['course', 'tutorProfile.user'])
            ->where(fn ($query) => $query->where('user_id', $user->id)->orWhere('phone', $user->phone))->whereIn('status', ['new', 'scheduled'])->latest('id')->get();

        return response()->json(['data' => [
            'notice_hours' => $settings->get('academy.notice_hours'),
            'trials' => $trials->map(fn (AcademyTrial $trial): array => [
                ...$trial->only(['id', 'status', 'starts_at', 'timezone', 'meeting_link']),
                'course' => $trial->course->getAttribute('title_'.app()->getLocale()), 'teacher' => $trial->tutorProfile?->user->name,
            ]),
            'students' => $list->map(function (AcademySubscription $subscription): array {
                $sessions = $subscription->sessions();
                $marked = $sessions->clone()->whereIn('status', ['done', 'missed'])->count();

                return [
                    ...(new AcademySubscriptionResource($subscription))->resolve(),
                    'paid_until' => $this->subscriptions->paidUntil($subscription)?->toDateString(),
                    'order' => $this->subscriptions->openOrder($subscription)?->reference,
                    'may_renew' => $this->subscriptions->mayRenew($subscription),
                    'attendance_percent' => $marked === 0 ? null : (int) round(100 * $sessions->clone()->where('status', 'done')->count() / $marked),
                    'next' => $sessions->clone()->where('status', 'planned')->where('starts_at', '>', now()->subHour())->orderBy('starts_at')->limit(12)->get()->map($this->session(...)),
                    'past' => $sessions->clone()->where('status', '!=', 'planned')->latest('starts_at')->limit(12)->get()->map($this->session(...)),
                    'reports' => $subscription->reports->sortByDesc('month')->values()->map(fn (AcademyReport $report): array => [
                        ...$report->only(['id', 'month', 'rating', 'progress', 'next_goals']), 'teacher' => $report->tutorProfile->user->name,
                    ]),
                ];
            }),
        ]]);
    }

    public function pay(Request $request, AcademySubscription $subscription): JsonResponse
    {
        return response()->json(['data' => ['order' => $this->subscriptions->renew($this->mine($request, $subscription))->reference]]);
    }

    public function stop(Request $request, AcademySubscription $subscription, Refunds $refunds): Response
    {
        $this->subscriptions->stop($this->mine($request, $subscription), $request->validate(['refund' => ['required', 'boolean']])['refund'], $refunds);

        return response()->noContent();
    }

    public function cancel(Request $request, AcademySession $session): Response
    {
        $this->mine($request, $session->subscription);
        $this->subscriptions->cancel($session);

        return response()->noContent();
    }

    /** @return array<string, mixed> */
    private function session(AcademySession $session): array
    {
        return $session->only(['id', 'starts_at', 'minutes', 'status', 'note']);
    }

    private function mine(Request $request, AcademySubscription $subscription): AcademySubscription
    {
        abort_unless($subscription->user_id === $request->user()->id, 404);

        return $subscription;
    }
}
