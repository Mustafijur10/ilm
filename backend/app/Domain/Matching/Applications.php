<?php

namespace App\Domain\Matching;

use App\Domain\Matching\Enums\ApplicationStatus;
use App\Domain\Matching\Enums\DemoStatus;
use App\Domain\Matching\Enums\RequirementStatus;
use App\Domain\Notifications\NoticeEvent;
use App\Domain\Notifications\Notifier;
use App\Domain\Tutors\MatchScore;
use App\Exceptions\ApiException;
use App\Models\Application;
use App\Models\AuditLog;
use App\Models\ContactReveal;
use App\Models\Requirement;
use App\Models\TutorProfile;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** From "I want this job" to an agreed demo class. */
final readonly class Applications
{
    public function __construct(private Matcher $matcher, private Requirements $requirements, private Notifier $notifier, private AssistedMatching $assisted) {}

    public function apply(Requirement $requirement, TutorProfile $tutor, ?string $message): Application
    {
        return DB::transaction(function () use ($requirement, $tutor, $message): Application {
            $requirement = $this->lock($requirement);

            if ($requirement->published_at === null || ! $this->matcher->allows($requirement, $tutor)) {
                throw new ApiException('job_not_for_you', 409);
            }

            $before = $requirement->applications()->where('tutor_profile_id', $tutor->id)->first();

            if ($before !== null && $before->status !== ApplicationStatus::Withdrawn) {
                throw new ApiException('already_applied', 409);
            }

            $application = $this->add($requirement, $tutor, 'tutor', $message);
            // One SMS for the first application; the others only show in the app.
            $this->notifier->send(
                $requirement->guardian,
                NoticeEvent::ApplicationReceived,
                $this->requirements->facts($requirement),
                sms: $requirement->applications()->count() === 1,
            );

            return $application;
        });
    }

    /**
     * Staff picked these tutors for the guardian.
     *
     * @param  list<int>  $tutorIds
     */
    public function suggest(Requirement $requirement, array $tutorIds): void
    {
        DB::transaction(function () use ($requirement, $tutorIds): void {
            $requirement = $this->lock($requirement, [...RequirementStatus::accepting(), RequirementStatus::Waitlisted]);
            $known = $requirement->applications()->pluck('tutor_profile_id');
            $new = TutorProfile::with(Matcher::TUTOR_RELATIONS)->findMany(array_diff($tutorIds, $known->all()))
                ->filter(fn (TutorProfile $tutor): bool => $this->matcher->allows($requirement, $tutor));

            if ($new->isEmpty()) {
                throw new ApiException('nobody_to_suggest', 409);
            }

            foreach ($new as $tutor) {
                $this->add($requirement, $tutor, 'staff', null);
                $this->notifier->send($tutor->user, NoticeEvent::Suggested, $this->requirements->facts($requirement));
            }

            $this->assisted->markDelivered($requirement);
            $requirement->update(['replacement_due_at' => null]);

            if ($requirement->status === RequirementStatus::Waitlisted) {
                $requirement->update(['status' => RequirementStatus::Open]);
            }

            AuditLog::record('requirement.shortlist_sent', $requirement, ['tutors' => $new->modelKeys()]);
            $this->notifier->send($requirement->guardian, NoticeEvent::ShortlistSent, $this->requirements->facts($requirement));
        });
    }

    public function shortlist(Application $application): void
    {
        DB::transaction(function () use ($application): void {
            $requirement = $this->lock($application->requirement);
            $this->move($application, [ApplicationStatus::Applied, ApplicationStatus::Declined], ApplicationStatus::Shortlisted);

            if ($requirement->status === RequirementStatus::Open) {
                $requirement->update(['status' => RequirementStatus::Shortlisted]);
            }

            $this->notifier->send(
                $application->tutorProfile->user, NoticeEvent::Shortlisted, $this->requirements->facts($requirement),
            );
        });
    }

    public function decline(Application $application): void
    {
        $this->move($application, [ApplicationStatus::Applied, ApplicationStatus::Shortlisted], ApplicationStatus::Declined);
    }

    public function withdraw(Application $application): void
    {
        $this->move($application, [ApplicationStatus::Applied, ApplicationStatus::Shortlisted], ApplicationStatus::Withdrawn);
    }

    /** The other person's number. Every single look is written down. */
    public function reveal(Application $application, User $viewer): string
    {
        $this->ensureShared($application);
        $other = $this->otherSide($application, $viewer);

        ContactReveal::create([
            'application_id' => $application->id,
            'viewer_id' => $viewer->id,
            'shown_user_id' => $other->id,
            'ip' => request()->ip(),
        ]);

        return $other->phone;
    }

    /** Either side proposes a time. Proposing another time replaces the last one. */
    public function proposeDemo(Application $application, User $by, CarbonImmutable $startsAt): void
    {
        DB::transaction(function () use ($application, $by, $startsAt): void {
            $requirement = $this->lock($application->requirement);
            $this->ensureShared($application->refresh());
            $application->demos()->whereIn('status', [DemoStatus::Proposed, DemoStatus::Accepted])
                ->update(['status' => DemoStatus::Replaced]);
            $application->demos()->create(['starts_at' => $startsAt, 'status' => DemoStatus::Proposed, 'proposed_by' => $by->id]);
            $this->tellOther($application, $by, NoticeEvent::DemoProposed, $requirement, $startsAt);
        });
    }

    public function answerDemo(Application $application, User $by, bool $accept): void
    {
        DB::transaction(function () use ($application, $by, $accept): void {
            $requirement = $this->lock($application->requirement);
            $demo = $application->demos()->where('status', DemoStatus::Proposed)
                ->whereNot('proposed_by', $by->id)->lockForUpdate()->latest('id')->first();

            if ($demo === null || $demo->starts_at->isPast()) {
                throw new ApiException('demo_gone', 409);
            }

            $demo->update(['status' => $accept ? DemoStatus::Accepted : DemoStatus::Declined]);

            if ($accept) {
                $requirement->update(['status' => RequirementStatus::Demo]);
            }

            $event = $accept ? NoticeEvent::DemoAccepted : NoticeEvent::DemoDeclined;
            $this->tellOther($application, $by, $event, $requirement, $demo->starts_at);
        });
    }

    private function add(Requirement $requirement, TutorProfile $tutor, string $source, ?string $message): Application
    {
        $requirement->loadMissing(Requirement::RELATIONS);
        $tutor->loadMissing(Matcher::TUTOR_RELATIONS);

        return $requirement->applications()->updateOrCreate(['tutor_profile_id' => $tutor->id], [
            'status' => ApplicationStatus::Applied,
            'source' => $source,
            'message' => $message,
            'match_percent' => MatchScore::percent($this->matcher->factors($requirement, $tutor)),
        ]);
    }

    /** @param list<RequirementStatus>|null $allowed */
    private function lock(Requirement $requirement, ?array $allowed = null): Requirement
    {
        $locked = Requirement::with('guardian')->lockForUpdate()->findOrFail($requirement->id);

        if (! in_array($locked->status, $allowed ?? RequirementStatus::accepting(), true)) {
            throw new ApiException('requirement_closed', 409);
        }

        return $locked;
    }

    /** @param list<ApplicationStatus> $from */
    private function move(Application $application, array $from, ApplicationStatus $to): void
    {
        $changed = Application::whereKey($application->id)->whereIn('status', $from)->update([
            'status' => $to,
            ...($to === ApplicationStatus::Shortlisted ? ['shortlisted_at' => now()] : []),
        ]);

        if ($changed === 0) {
            throw new ApiException('application_changed', 409);
        }

        $application->refresh();
    }

    private function ensureShared(Application $application): void
    {
        if (! $application->status->sharesContact()) {
            throw new ApiException('not_shortlisted', 409);
        }

        // A serious report about one of them is open.
        if ($application->requirement->guardian->contact_paused_at !== null || $application->tutorProfile->user->contact_paused_at !== null) {
            throw new ApiException('contact_paused', 409);
        }
    }

    private function otherSide(Application $application, User $viewer): User
    {
        $guardian = $application->requirement->guardian;

        return $viewer->is($guardian) ? $application->tutorProfile->user : $guardian;
    }

    private function tellOther(
        Application $application,
        User $by,
        NoticeEvent $event,
        Requirement $requirement,
        \DateTimeInterface $startsAt,
    ): void {
        $this->notifier->send($this->otherSide($application, $by), $event, [
            ...$this->requirements->facts($requirement), 'starts_at' => $startsAt->format(DATE_ATOM),
        ]);
    }
}
