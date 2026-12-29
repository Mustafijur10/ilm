<?php

namespace App\Domain\Accounts;

use App\Domain\Accounts\Enums\AccountStatus;
use App\Domain\Classes\Enums\ClassroomStatus;
use App\Domain\Classes\Enums\EnrolmentStatus;
use App\Domain\Content\SafeImage;
use App\Domain\Matching\Enums\ApplicationStatus;
use App\Domain\Matching\Enums\RequirementStatus;
use App\Domain\Payments\Enums\OrderStatus;
use App\Domain\Payments\Enums\PaymentStatus;
use App\Domain\Payments\Enums\PayoutStatus;
use App\Domain\Payments\Enums\RefundStatus;
use App\Domain\Placements\Enums\FeeStatus;
use App\Domain\Placements\Enums\PlacementStatus;
use App\Domain\Tutors\TutorVerification;
use App\Exceptions\ApiException;
use App\Models\AcademySubscription;
use App\Models\AcademyTrial;
use App\Models\Application;
use App\Models\AreaWaitlist;
use App\Models\AuditLog;
use App\Models\ClassPost;
use App\Models\Classroom;
use App\Models\ClassroomWaitlist;
use App\Models\Consultant;
use App\Models\ConsultantCredential;
use App\Models\ConsultBooking;
use App\Models\ConsultMessage;
use App\Models\ContactMessage;
use App\Models\Enrolment;
use App\Models\LedgerEntry;
use App\Models\MessageLog;
use App\Models\Note;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Payout;
use App\Models\PayoutAccount;
use App\Models\Placement;
use App\Models\Refund;
use App\Models\Report;
use App\Models\Requirement;
use App\Models\Review;
use App\Models\RoomMessage;
use App\Models\Submission;
use App\Models\TutorProfile;
use App\Models\User;
use App\Models\VerificationDocument;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** The copy of somebody's data, and the end of an account. */
class MyData
{
    public const string NAME = 'Deleted account';

    /**
     * Everything the person gave us or did, without notes of our staff and
     * without details of other people.
     *
     * @return array<string, mixed>
     */
    public function copy(User $user): array
    {
        $tutor = $user->tutorProfile;
        $consultant = Consultant::firstWhere('user_id', $user->id);

        return [
            'made_at' => now()->toIso8601String(),
            'account' => [
                ...$user->only(['name', 'phone', 'email', 'gender', 'locale', 'offers_by_sms']),
                'role' => $user->role()?->value,
                'area' => $user->area?->name_en,
                'joined_at' => $user->created_at,
                'terms_accepted_at' => $user->terms_accepted_at,
            ],
            'student' => $user->studentProfile?->only(['school', 'guardian_name', 'guardian_phone']),
            'tutor' => $tutor === null ? null : [
                ...$tutor->only(['headline', 'about', 'institution', 'qualification', 'experience_years', 'teach_mode', 'level']),
                'references' => $tutor->references->map->only(['name', 'phone', 'relation']),
                'documents' => VerificationDocument::whereRelation('verification', 'tutor_profile_id', $tutor->id)->get()->map->only(['kind', 'original_name', 'created_at']),
            ],
            'consultant' => $consultant === null ? null : [
                ...$consultant->only(['title', 'focus', 'about', 'languages', 'fee_minor', 'minutes']),
                'credentials' => $consultant->credentials->map->only(['kind', 'title', 'number', 'created_at']),
            ],
            'payout_account' => PayoutAccount::firstWhere('user_id', $user->id)?->only(['method', 'name', 'number', 'bank_name', 'branch', 'routing']),
            'requirements' => Requirement::where('guardian_id', $user->id)->get()
                ->map->only(['id', 'status', 'student_gender', 'mode', 'landmark', 'days', 'slot', 'salary_minor', 'relation', 'note', 'created_at']),
            'placements' => $this->placements($user)->get()->map->only(['id', 'status', 'salary_minor', 'fee_minor', 'starts_on', 'ended_on']),
            'reviews' => Review::where('guardian_id', $user->id)->get()->map->only(['rating', 'comment', 'created_at']),
            'orders' => Order::where('user_id', $user->id)->get()->map->only(['reference', 'title_en', 'currency', 'total_minor', 'refunded_minor', 'status', 'paid_at']),
            'payouts' => Payout::where('user_id', $user->id)->get()->map->only(['amount_minor', 'status', 'sent_at']),
            'classes' => Enrolment::with('classroom')->where('user_id', $user->id)->get()
                ->map(fn (Enrolment $seat): array => ['classroom' => $seat->classroom->title, ...$seat->only(['student_name', 'status', 'joined_at', 'paid_until', 'ended_at'])]),
            'academy' => AcademySubscription::where('user_id', $user->id)->get()
                ->map->only(['student_name', 'student_age', 'country', 'timezone', 'currency', 'price_minor', 'status', 'created_at']),
            'consultations' => ConsultBooking::where('user_id', $user->id)->get()
                ->map->only(['starts_at', 'minutes', 'price_minor', 'status', 'topic', 'rating', 'comment']),
            'notes' => Note::where('user_id', $user->id)->get()->map->only(['title', 'body', 'created_at']),
            'notifications' => $user->notifications()->get()->map->only(['event', 'data', 'created_at']),
        ];
    }

    /**
     * Takes out everything personal. Payments, placements and safety reports
     * stay as the law asks, but no longer lead to a name or a number.
     */
    public function erase(User $user): void
    {
        $files = DB::transaction(function () use ($user): array {
            User::whereKey($user->id)->lockForUpdate()->first();

            if ($reason = $this->openMatter($user)) {
                throw new ApiException("close_{$reason}", 409);
            }

            $files = [...$this->eraseTeaching($user), ...$this->eraseLearning($user)];
            $this->eraseMessages($user);

            Requirement::where('guardian_id', $user->id)->update(['landmark' => null, 'note' => null]);
            Requirement::where('guardian_id', $user->id)->whereIn('status', RequirementStatus::active())
                ->update(['status' => RequirementStatus::Closed, 'close_reason' => 'account_closed', 'closed_at' => now()]);
            ConsultBooking::where('user_id', $user->id)->update(['topic' => null, 'plan' => null, 'note' => null]);
            ConsultMessage::whereIn('consult_booking_id', ConsultBooking::where('user_id', $user->id)->select('id'))->delete();
            PayoutAccount::where('user_id', $user->id)->delete();
            $user->reviews()->update(['note' => null]);
            DB::table('sessions')->where('user_id', $user->id)->delete();

            // The number is free again, so the person can come back with a new account.
            $user->forceFill([
                'name' => self::NAME,
                'phone' => "deleted-{$user->id}",
                'phone_verified_at' => null,
                'email' => null,
                'gender' => null,
                'area_id' => null,
                'registration_ip' => null,
                'referral_code' => null,
                'offers_by_sms' => false,
                'password' => Str::random(60),
                'first_password' => null,
                'remember_token' => null,
                'status' => AccountStatus::Closed,
            ])->save();
            AuditLog::record('account.closed', $user, actorId: $user->id);

            return $files;
        });

        SafeImage::unpublish($files['photo'] ?? null);
        unset($files['photo']);
        Storage::disk(TutorVerification::DISK)->delete(array_values(array_filter($files)));
    }

    /** What has to end first: other people or money still depend on the account. */
    private function openMatter(User $user): ?string
    {
        $ownClass = fn (Builder $classroom) => $classroom->whereRelation('tutorProfile', 'user_id', $user->id);
        $ownOrder = fn (Builder $order) => $order->where('user_id', $user->id);

        return match (true) {
            $this->placements($user)->where(fn (Builder $open) => $open
                ->whereIn('status', [PlacementStatus::Proposed, PlacementStatus::Active])
                ->orWhere(fn (Builder $fee) => $fee->whereNot('status', PlacementStatus::Declined)->whereIn('fee_status', FeeStatus::unsettled())
                    ->whereRelation('tutorProfile', 'user_id', $user->id)))->exists() => 'placement',
            Enrolment::where(fn (Builder $either) => $either->where('user_id', $user->id)->orWhereHas('classroom', $ownClass))
                ->whereIn('status', [EnrolmentStatus::Trial, EnrolmentStatus::Active])->exists(),
            Classroom::query()->tap($ownClass)->whereIn('status', [ClassroomStatus::Review, ClassroomStatus::Live, ClassroomStatus::Paused])->exists(),
            AcademySubscription::whereNot('status', 'ended')
                ->where(fn (Builder $either) => $either->where('user_id', $user->id)->orWhereRelation('tutorProfile', 'user_id', $user->id))->exists(),
            ConsultBooking::whereIn('status', ['held', 'confirmed'])
                ->where(fn (Builder $either) => $either->where('user_id', $user->id)->orWhereRelation('consultant', 'user_id', $user->id))->exists() => 'lessons',
            LedgerEntry::where('user_id', $user->id)->groupBy('account', 'currency')->havingRaw('sum(amount_minor) <> 0')->select('account')->exists(),
            Payout::where('user_id', $user->id)->whereNot('status', PayoutStatus::Sent)->exists(),
            Refund::whereIn('status', [RefundStatus::Open, RefundStatus::Approved])->whereHas('order', $ownOrder)->exists(),
            Payment::whereIn('status', [PaymentStatus::Started, PaymentStatus::Checking])
                ->whereHas('order', fn (Builder $order) => $order->tap($ownOrder)->where('status', OrderStatus::Pending))->exists() => 'money',
            Report::whereNull('resolved_at')
                ->where(fn (Builder $either) => $either->where('reporter_id', $user->id)->orWhere('about_user_id', $user->id))->exists() => 'report',
            default => null,
        };
    }

    /** @return Builder<Placement> */
    private function placements(User $user): Builder
    {
        return Placement::where(fn (Builder $either) => $either
            ->where('guardian_id', $user->id)->orWhereRelation('tutorProfile', 'user_id', $user->id));
    }

    /** @return array<int|string, string|null> Files to delete. */
    private function eraseTeaching(User $user): array
    {
        $files = [];

        if ($tutor = TutorProfile::firstWhere('user_id', $user->id)) {
            $files = VerificationDocument::whereRelation('verification', 'tutor_profile_id', $tutor->id)->pluck('path')->all();
            $files['photo'] = $tutor->photo;
            Application::where('tutor_profile_id', $tutor->id)->whereIn('status', [ApplicationStatus::Applied, ApplicationStatus::Shortlisted])
                ->update(['status' => ApplicationStatus::Withdrawn]);
            Application::where('tutor_profile_id', $tutor->id)->update(['message' => null]);
            $tutor->references()->delete();
            $tutor->verifications()->delete();
            $tutor->availability()->delete();
            $tutor->forceFill([
                'slug' => 'deleted-'.Str::lower(Str::random(10)), 'photo' => null, 'headline' => null, 'about' => null,
                'institution' => null, 'qualification' => null, 'level' => 1,
            ])->save();
        }

        if ($consultant = Consultant::firstWhere('user_id', $user->id)) {
            $files = [...$files, ...ConsultantCredential::where('consultant_id', $consultant->id)->pluck('path')->all()];
            $consultant->credentials()->delete();
            $consultant->times()->delete();
            $consultant->forceFill([
                'slug' => 'deleted-'.Str::lower(Str::random(10)), 'title' => null, 'focus' => null, 'about' => null, 'status' => 'draft',
            ])->save();
        }

        return $files;
    }

    /** @return list<string> Files to delete. */
    private function eraseLearning(User $user): array
    {
        $seats = Enrolment::where('user_id', $user->id)->pluck('id');
        $files = Submission::whereIn('enrolment_id', $seats)->whereNotNull('path')->pluck('path')->all();

        Submission::whereIn('enrolment_id', $seats)->update(['text' => null, 'path' => null, 'mime' => null]);
        ClassPost::whereIn('enrolment_id', $seats)->delete();
        RoomMessage::whereIn('enrolment_id', $seats)->delete();
        // A family may have two children in one class, and those names must differ.
        Enrolment::whereIn('id', $seats)->update(['student_name' => DB::raw("concat('".self::NAME." ', id)")]);
        AcademySubscription::where('user_id', $user->id)->update(['student_name' => self::NAME]);
        AcademyTrial::where(fn (Builder $either) => $either->where('user_id', $user->id)->orWhere('phone', $user->phone))
            ->update(['name' => self::NAME, 'phone' => '-', 'email' => null, 'message' => null, 'staff_note' => null]);
        $user->studentProfile()->delete();
        Note::where('user_id', $user->id)->delete();

        return $files;
    }

    private function eraseMessages(User $user): void
    {
        $user->notifications()->delete();
        MessageLog::where('user_id', $user->id)->orWhereIn('recipient', array_filter([$user->phone, $user->email]))->delete();
        ContactMessage::where('user_id', $user->id)->orWhere('phone', $user->phone)->delete();
        AreaWaitlist::where('phone', $user->phone)->delete();
        ClassroomWaitlist::where('phone', $user->phone)->delete();
    }
}
