<?php

namespace App\Domain\Placements;

use App\Domain\Matching\Enums\ApplicationStatus;
use App\Domain\Matching\Enums\RequirementStatus;
use App\Domain\Notifications\NoticeEvent;
use App\Domain\Notifications\Notifier;
use App\Domain\Placements\Enums\EndReason;
use App\Domain\Placements\Enums\FeeStatus;
use App\Domain\Placements\Enums\PlacementStatus;
use App\Domain\Placements\Enums\ReviewReason;
use App\Domain\Settings\FeeCalculator;
use App\Domain\Settings\Settings;
use App\Exceptions\ApiException;
use App\Models\Application;
use App\Models\AuditLog;
use App\Models\Placement;
use App\Models\Requirement;
use App\Models\Review;
use App\Models\TutorProfile;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** From "we take this tutor" to the last class. */
final readonly class Placements
{
    /** A tuition that ends this early can have a lower fee, or none. */
    public const int EARLY_DAYS = 14;

    /** Guardians know a tutor a little after this many days. */
    public const int REVIEW_AFTER_DAYS = 7;

    private const int REPLACEMENT_HOURS = 48;

    public function __construct(
        private FeeCalculator $fees,
        private Settings $settings,
        private PlacementFees $placementFees,
        private Standing $standing,
        private Notifier $notifier,
    ) {}

    /**
     * The guardian chooses a tutor from the shortlist. The tutor owes the fee, so the
     * tutor has to agree first, unless our team already heard it from both.
     */
    public function start(Application $application, CarbonImmutable $startsOn, int $salaryMinor, bool $agreed = false): Placement
    {
        return DB::transaction(function () use ($application, $startsOn, $salaryMinor, $agreed): Placement {
            $requirement = Requirement::with(Requirement::RELATIONS)->lockForUpdate()->findOrFail($application->requirement_id);
            $application = Application::with('tutorProfile.user')->lockForUpdate()->findOrFail($application->id);

            if (! in_array($requirement->status, RequirementStatus::accepting(), true)) {
                throw new ApiException('requirement_closed', 409);
            }

            if ($application->status !== ApplicationStatus::Shortlisted) {
                throw new ApiException('not_shortlisted', 409);
            }

            if ($requirement->guardian->contact_paused_at !== null || $application->tutorProfile->user->contact_paused_at !== null) {
                throw new ApiException('contact_paused', 409);
            }

            // One offer at a time: a new choice replaces an offer nobody answered.
            Placement::where('requirement_id', $requirement->id)->where('status', PlacementStatus::Proposed)
                ->update(['status' => PlacementStatus::Declined]);
            $tutor = $application->tutorProfile;
            $quote = $this->fees->quote($salaryMinor, $tutor->level === TutorProfile::TRUSTED);
            $rules = $this->settings->group('fees');
            $placement = Placement::create([
                'requirement_id' => $requirement->id,
                'application_id' => $application->id,
                'guardian_id' => $requirement->guardian_id,
                'tutor_profile_id' => $tutor->id,
                'status' => PlacementStatus::Proposed,
                'salary_minor' => $salaryMinor,
                'starts_on' => $startsOn,
                'rate_percent' => $quote['rate_percent'],
                'agreed_fee_minor' => $quote['fee_minor'],
                'fee_minor' => $quote['fee_minor'],
                'fee_status' => FeeStatus::Waiting,
                'rules' => array_intersect_key($rules, array_flip(['due_days', 'reminder_days', 'pause_days', 'replacement_days'])),
            ]);
            AuditLog::record('placement.proposed', $placement);

            if ($agreed) {
                $this->activate($placement, $requirement);
            } else {
                $this->notifier->send($tutor->user, NoticeEvent::PlacementProposed, $this->facts($placement));
            }

            return $placement;
        });
    }

    public function answer(Placement $placement, bool $accept): void
    {
        DB::transaction(function () use ($placement, $accept): void {
            $requirement = Requirement::lockForUpdate()->findOrFail($placement->requirement_id);
            $placement = $this->lock($placement, PlacementStatus::Proposed);

            if ($accept) {
                $this->activate($placement, $requirement);
            } else {
                $placement->update(['status' => PlacementStatus::Declined]);
                $this->notifier->send($placement->guardian, NoticeEvent::PlacementDeclined, $this->facts($placement));
            }
        });
    }

    public function end(Placement $placement, User $by, EndReason $reason, bool $replace = false): void
    {
        DB::transaction(function () use ($placement, $by, $reason, $replace): void {
            $requirement = Requirement::lockForUpdate()->findOrFail($placement->requirement_id);
            $placement = $this->lock($placement, PlacementStatus::Active);

            if ($replace && ! $placement->canBeReplaced()) {
                throw new ApiException('replacement_over', 409);
            }

            $placement->update([
                'status' => PlacementStatus::Ended, 'ended_on' => Placement::today(), 'end_reason' => $reason, 'ended_by' => $by->id,
                'replacement_requested_at' => $replace ? now() : null,
            ]);
            AuditLog::record('placement.ended', $placement, ['reason' => $reason->value, 'replace' => $replace]);
            $byTutor = $by->is($placement->tutorProfile->user);

            // Nobody has to remember to ask: our team looks at every early end.
            if ($placement->age() <= self::EARLY_DAYS && $placement->fee_status === FeeStatus::Waiting && ! $byTutor) {
                $this->placementFees->askReview($placement, ReviewReason::EndedEarly, null);
            }

            if ($replace) {
                $this->searchAgain($requirement, $placement);
            } else {
                $requirement->update(['status' => RequirementStatus::Closed, 'close_reason' => 'finished', 'closed_at' => now()]);
            }

            foreach ([$placement->guardian, $placement->tutorProfile->user] as $person) {
                if (! $person->is($by)) {
                    $this->notifier->send($person, NoticeEvent::PlacementEnded, $this->facts($placement));
                }
            }
        });
    }

    public function review(Placement $placement, int $rating, ?string $comment): void
    {
        DB::transaction(function () use ($placement, $rating, $comment): void {
            $placement = Placement::with('tutorProfile.user')->lockForUpdate()->findOrFail($placement->id);

            if (! $this->canReview($placement)) {
                throw new ApiException('review_not_open', 409);
            }

            $placement->review()->create([
                'tutor_profile_id' => $placement->tutor_profile_id, 'guardian_id' => $placement->guardian_id,
                'rating' => $rating, 'comment' => $comment,
            ]);
            $this->standing->refresh($placement->tutorProfile);
            $this->notifier->send($placement->tutorProfile->user, NoticeEvent::ReviewReceived, $this->facts($placement), sms: false);
        });
    }

    public function canReview(Placement $placement): bool
    {
        return in_array($placement->status, [PlacementStatus::Active, PlacementStatus::Ended], true)
            && $placement->age() >= self::REVIEW_AFTER_DAYS && ! $placement->review()->exists();
    }

    public function hideReview(Review $review, bool $hide): void
    {
        DB::transaction(function () use ($review, $hide): void {
            $review->update(['hidden_at' => $hide ? now() : null]);
            AuditLog::record($hide ? 'review.hidden' : 'review.shown', $review);
            $this->standing->refresh($review->tutorProfile);
        });
    }

    /** @return array{requirement: int, reference: string, placement: string} */
    public function facts(Placement $placement): array
    {
        return [
            'requirement' => $placement->requirement_id, 'reference' => $placement->requirement->reference(),
            'placement' => $placement->reference(),
        ];
    }

    private function activate(Placement $placement, Requirement $requirement): void
    {
        $placement->update(['status' => PlacementStatus::Active]);
        $placement->application->update(['status' => ApplicationStatus::Chosen]);
        $requirement->update(['status' => RequirementStatus::Started, 'replacement_due_at' => null]);
        $requirement->applications()->whereIn('status', [ApplicationStatus::Applied, ApplicationStatus::Shortlisted])
            ->update(['status' => ApplicationStatus::Declined]);
        $placement->tutorProfile->update(['priority_until' => null]);
        AuditLog::record('placement.started', $placement);

        foreach ([$placement->guardian, $placement->tutorProfile->user] as $person) {
            $this->notifier->send($person, NoticeEvent::PlacementStarted, $this->facts($placement));
        }
    }

    /** The same requirement goes back to tutors, and our team looks at it first. */
    private function searchAgain(Requirement $requirement, Placement $placement): void
    {
        $placement->application->update(['status' => ApplicationStatus::Declined]);
        $requirement->update([
            'status' => RequirementStatus::Open,
            'published_at' => now(),
            'replacement_due_at' => now()->addHours(self::REPLACEMENT_HOURS),
        ]);
    }

    private function lock(Placement $placement, PlacementStatus $expected): Placement
    {
        $locked = Placement::with(['guardian', 'tutorProfile.user', 'application'])->lockForUpdate()->findOrFail($placement->id);

        if ($locked->status !== $expected) {
            throw new ApiException('placement_changed', 409);
        }

        return $locked;
    }
}
