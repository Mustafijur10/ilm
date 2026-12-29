<?php

namespace App\Domain\Notifications;

use App\Domain\Accounts\Enums\Role;
use App\Models\User;
use Carbon\CarbonImmutable;

/** Everything ILM tells people about. The texts are in lang/{en,bn}/notices.php. */
enum NoticeEvent: string
{
    case AccountApproved = 'account_approved';
    case AccountInfoRequested = 'account_info_requested';
    case AccountRejected = 'account_rejected';
    case VerificationApproved = 'verification_approved';
    case VerificationReupload = 'verification_reupload';
    case VerificationRejected = 'verification_rejected';
    case RequirementPosted = 'requirement_posted';
    case AreaOpened = 'area_opened';
    case NewJob = 'new_job';
    case ApplicationReceived = 'application_received';
    case ShortlistSent = 'shortlist_sent';
    case Suggested = 'suggested';
    case Shortlisted = 'shortlisted';
    case DemoProposed = 'demo_proposed';
    case DemoAccepted = 'demo_accepted';
    case DemoDeclined = 'demo_declined';
    case PlacementProposed = 'placement_proposed';
    case PlacementDeclined = 'placement_declined';
    case PlacementStarted = 'placement_started';
    case PlacementEnded = 'placement_ended';
    case FeeDue = 'fee_due';
    case FeeReminder = 'fee_reminder';
    case FeePaused = 'fee_paused';
    case FeeReviewed = 'fee_reviewed';
    case ReviewReceived = 'review_received';
    case PaymentReceived = 'payment_received';
    case PaymentNotFound = 'payment_not_found';
    case RefundApproved = 'refund_approved';
    case RefundDeclined = 'refund_declined';
    case ClassJoined = 'class_joined';
    case StudentJoined = 'student_joined';
    case ClassFeeDue = 'class_fee_due';
    case ClassEnded = 'class_ended';
    case ClassroomApproved = 'classroom_approved';
    case ClassroomDeclined = 'classroom_declined';
    case ClassPaused = 'class_paused';
    case ClassResumed = 'class_resumed';
    case ClassClosed = 'class_closed';
    case ClassOpened = 'class_opened';
    case LessonAdded = 'lesson_added';
    case LessonCancelled = 'lesson_cancelled';
    case ClassNews = 'class_news';
    case TeacherMessage = 'teacher_message';
    case HomeworkAdded = 'homework_added';
    case HomeworkChecked = 'homework_checked';
    case TrialScheduled = 'trial_scheduled';
    case TrialAssigned = 'trial_assigned';
    case AcademyReady = 'academy_ready';
    case AcademyAssigned = 'academy_assigned';
    case AcademyFeeDue = 'academy_fee_due';
    case AcademyChanged = 'academy_changed';
    case AcademyClassMoved = 'academy_class_moved';
    case AcademyClassCancelled = 'academy_class_cancelled';
    case AcademyClassReturned = 'academy_class_returned';
    case AcademyReported = 'academy_reported';
    case ConsultConfirmed = 'consult_confirmed';
    case ConsultMoved = 'consult_moved';
    case ConsultCancelled = 'consult_cancelled';
    case ConsultMissed = 'consult_missed';
    case ConsultSoon = 'consult_soon';
    case ConsultPlan = 'consult_plan';
    case ConsultDecided = 'consult_decided';
    case ConsultWarned = 'consult_warned';
    case ConsultantVerified = 'consultant_verified';
    case ConsultantReturned = 'consultant_returned';
    case ConsultantPaused = 'consultant_paused';
    case PayoutSent = 'payout_sent';
    case PayoutAccountChanged = 'payout_account_changed';
    case WaitlistOpened = 'waitlist_opened';
    case Campaign = 'campaign';
    case ReferralReward = 'referral_reward';
    case ReferralCredit = 'referral_credit';
    case ReportOpened = 'report_opened';
    case ReportResolved = 'report_resolved';
    case AccountSuspended = 'account_suspended';
    case AccountReopened = 'account_reopened';

    /**
     * The website page that belongs to this event.
     *
     * @param  array<string, int|string>  $data
     */
    public function path(?User $user, array $data = []): string
    {
        return match ($this) {
            self::ClassJoined, self::ClassFeeDue, self::ClassEnded, self::ClassPaused, self::ClassResumed, self::ClassClosed,
            self::LessonAdded, self::LessonCancelled, self::ClassNews, self::TeacherMessage, self::HomeworkAdded,
            self::HomeworkChecked => "/student/classes/{$data['enrolment']}",
            self::StudentJoined, self::ClassroomApproved, self::ClassroomDeclined => "/teacher/classrooms/{$data['classroom']}",
            self::TrialScheduled, self::AcademyReady, self::AcademyFeeDue, self::AcademyChanged, self::AcademyClassReturned, self::AcademyReported => $user === null ? '/academy' : '/family',
            self::TrialAssigned, self::AcademyAssigned => '/teacher/academy',
            self::AcademyClassMoved, self::AcademyClassCancelled => $user?->role() === Role::Tutor ? '/teacher/academy' : '/family',
            self::ConsultConfirmed, self::ConsultMoved, self::ConsultCancelled, self::ConsultMissed, self::ConsultSoon, self::ConsultPlan, self::ConsultDecided,
            self::ConsultWarned => $user?->role() === Role::Consultant ? '/consultant' : '/consultations',
            self::ConsultantVerified, self::ConsultantReturned, self::ConsultantPaused => '/consultant/profile',
            self::PayoutSent, self::PayoutAccountChanged => $user?->role() === Role::Consultant ? '/consultant/earnings' : '/teacher/earnings',
            self::WaitlistOpened => '/post-requirement',
            self::Campaign => (string) $data['path'],
            self::ReferralReward, self::ReferralCredit => '/refer',
            self::ClassOpened => "/classes/{$data['slug']}",
            // Sends everyone on to their own dashboard once they are approved.
            self::AccountApproved, self::AccountInfoRequested, self::AccountRejected,
            self::AccountSuspended, self::AccountReopened => '/account/pending',
            self::ReportOpened => "/admin/reports/{$data['id']}",
            self::ReportResolved => '/report',
            self::VerificationApproved, self::VerificationReupload, self::VerificationRejected => '/teacher/verification',
            self::PaymentReceived, self::PaymentNotFound, self::RefundApproved, self::RefundDeclined => "/checkout/{$data['order']}/result",
            self::NewJob => "/teacher/jobs/{$data['requirement']}",
            self::FeeDue, self::FeeReminder, self::FeePaused, self::FeeReviewed => '/teacher/dues',
            self::PlacementStarted, self::PlacementEnded => $user?->role() === Role::Tutor ? '/teacher/placements' : '/guardian/placements',
            self::ReviewReceived => '/teacher/placements',
            default => $user?->role() === Role::Tutor
                ? "/teacher/placements#job-{$data['requirement']}"
                : "/guardian/requirements/{$data['requirement']}",
        };
    }

    /**
     * @param  'title'|'body'|'sms'  $part
     * @param  array<string, int|string>  $data
     */
    public function text(string $part, ?User $user, array $data, ?string $locale = null): string
    {
        if (isset($data['level'])) {
            $data['badge'] = __("notices.badges.{$data['level']}", [], $locale);
        }

        if (isset($data['starts_at'])) {
            $data['time'] = CarbonImmutable::parse($data['starts_at'])->setTimezone($data['timezone'] ?? 'Asia/Dhaka')
                ->locale($locale ?? app()->getLocale())->isoFormat('D MMMM, h:mm A');
        }

        if (isset($data['day'])) {
            $data['day'] = CarbonImmutable::parse($data['day'])->locale($locale ?? app()->getLocale())->isoFormat('D MMMM');
        }

        return __("notices.{$this->value}.{$part}", ['name' => $user?->name, ...$data], $locale);
    }
}
