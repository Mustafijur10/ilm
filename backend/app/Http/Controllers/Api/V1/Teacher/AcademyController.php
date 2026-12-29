<?php

namespace App\Http\Controllers\Api\V1\Teacher;

use App\Domain\Academy\Subscriptions;
use App\Domain\Accounts\Support\WithoutContact;
use App\Domain\Notifications\NoticeEvent;
use App\Domain\Notifications\Notifier;
use App\Http\Controllers\Controller;
use App\Http\Resources\AcademySubscriptionResource;
use App\Models\AcademyReport;
use App\Models\AcademySession;
use App\Models\AcademySubscription;
use App\Models\AcademyTrial;
use App\Models\TutorProfile;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class AcademyController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $tutor = TutorProfile::for($request->user());
        $sessions = AcademySession::with('subscription.course')->where('tutor_profile_id', $tutor->id);
        $month = CarbonImmutable::now('Asia/Dhaka')->format('Y-m');

        return response()->json(['data' => [
            'month' => $month,
            'to_mark' => $sessions->clone()->where('status', 'planned')->where('starts_at', '<=', now())->orderBy('starts_at')->get()->map($this->session(...)),
            'next' => $sessions->clone()->where('status', 'planned')->where('starts_at', '>', now())->orderBy('starts_at')->limit(30)->get()->map($this->session(...)),
            'trials' => AcademyTrial::with('course')->where('tutor_profile_id', $tutor->id)->where('status', 'scheduled')->orderBy('starts_at')->get()->map(fn (AcademyTrial $trial): array => [
                ...$trial->only(['id', 'starts_at', 'timezone', 'meeting_link', 'student_age', 'country']), 'course' => $trial->course->getAttribute('title_'.app()->getLocale()),
            ]),
            'students' => AcademySubscription::where('tutor_profile_id', $tutor->id)->where('status', 'active')->with(AcademySubscriptionResource::RELATIONS)
                ->withExists(['reports as reported' => fn ($report) => $report->where('month', $month)])->get()
                ->map(fn (AcademySubscription $subscription): array => [...(new AcademySubscriptionResource($subscription))->resolve(), 'reported' => (bool) $subscription->getAttribute('reported')]),
        ]]);
    }

    public function mark(Request $request, AcademySession $session, Subscriptions $subscriptions): Response
    {
        $this->mine($request, $session->tutor_profile_id);
        $data = $request->validate([
            'status' => ['required', Rule::in(['done', 'missed', 'teacher_missed'])],
            'note' => ['nullable', 'string', 'max:500', new WithoutContact],
        ]);
        $subscriptions->mark($session, $data['status'], $data['note'] ?? null);

        return response()->noContent();
    }

    /** One report for a month; writing it again replaces it. */
    public function report(Request $request, AcademySubscription $subscription, Notifier $notifier): Response
    {
        $this->mine($request, $subscription->tutor_profile_id);
        $data = $request->validate([
            'rating' => ['required', 'integer', 'between:1,5'],
            'progress' => ['required', 'string', 'min:20', 'max:2000', new WithoutContact],
            'next_goals' => ['nullable', 'string', 'max:1000', new WithoutContact],
        ]);
        $month = CarbonImmutable::now('Asia/Dhaka')->format('Y-m');
        $report = AcademyReport::updateOrCreate(
            ['academy_subscription_id' => $subscription->id, 'month' => $month], [...$data, 'tutor_profile_id' => $subscription->tutor_profile_id],
        );

        if ($report->wasRecentlyCreated) {
            $notifier->send($subscription->user, NoticeEvent::AcademyReported, ['student' => $subscription->student_name, 'course' => $subscription->course->title_en]);
        }

        return response()->noContent();
    }

    /** @return array<string, mixed> */
    private function session(AcademySession $session): array
    {
        $subscription = $session->subscription;

        return [
            ...$session->only(['id', 'starts_at', 'minutes', 'status']), 'student' => $subscription->student_name, 'subscription' => $subscription->id,
            'course' => $subscription->course->getAttribute('title_'.app()->getLocale()), 'timezone' => $subscription->timezone,
            'country' => $subscription->country, 'meeting_link' => $subscription->meeting_link,
        ];
    }

    private function mine(Request $request, int $tutor): void
    {
        abort_unless(TutorProfile::for($request->user())->id === $tutor, 404);
    }
}
