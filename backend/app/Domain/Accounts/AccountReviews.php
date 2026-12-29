<?php

namespace App\Domain\Accounts;

use App\Domain\Accounts\Enums\AccountStatus;
use App\Domain\Accounts\Enums\ReviewDecision;
use App\Domain\Accounts\Enums\ReviewReason;
use App\Domain\Accounts\Enums\Role;
use App\Domain\Matching\Requirements;
use App\Domain\Notifications\NoticeEvent;
use App\Domain\Notifications\Notifier;
use App\Domain\Settings\Settings;
use App\Domain\Tutors\Enums\VerificationStatus;
use App\Exceptions\ApiException;
use App\Models\AccountReview;
use App\Models\AuditLog;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

final readonly class AccountReviews
{
    public function __construct(private Settings $settings, private Notifier $notifier, private Requirements $requirements) {}

    private const string TIMEZONE = 'Asia/Dhaka';

    public function decide(User $staff, int $userId, ReviewDecision $decision, ?ReviewReason $reason, ?string $note): User
    {
        return DB::transaction(function () use ($staff, $userId, $decision, $reason, $note): User {
            $user = User::query()->reviewableBy($staff)->lockForUpdate()->findOrFail($userId);

            if (! in_array($user->status, AccountStatus::waiting(), true)) {
                throw new ApiException('already_decided', 409);
            }

            $approved = $decision === ReviewDecision::Approved;

            if ($approved && $this->missesIdentity($user)) {
                throw new ApiException('identity_documents_missing', 409);
            }

            $user->reviews()->create([
                'reviewer_id' => $staff->id,
                'decision' => $decision,
                'reason' => $approved ? null : $reason,
                'note' => $note,
            ]);
            $user->update([
                'status' => $decision->status(),
                'approved_at' => $approved ? now() : null,
            ]);

            AuditLog::record("account.{$decision->value}", $user, array_filter(['reason' => $approved ? null : $reason?->value]));
            $this->notifier->send($user, NoticeEvent::from("account_{$decision->value}"));

            if ($approved) {
                $this->requirements->publishFor($user);
            }

            return $user;
        });
    }

    /** @return array<string, int|null> */
    public function stats(User $staff): array
    {
        $today = now(self::TIMEZONE)->startOfDay()->utc();
        $week = now(self::TIMEZONE)->startOfWeek(CarbonInterface::SUNDAY)->utc();

        $visible = fn () => User::query()->reviewableBy($staff)->select('id');
        $reviews = fn (ReviewDecision ...$decisions) => AccountReview::query()
            ->whereIn('decision', $decisions)
            ->whereIn('user_id', $visible());

        $average = $reviews(ReviewDecision::Approved, ReviewDecision::Rejected)
            ->join('users', 'users.id', '=', 'account_reviews.user_id')
            ->where('account_reviews.created_at', '>=', now()->subDays(30))
            ->avg(DB::raw('timestampdiff(minute, users.created_at, account_reviews.created_at)'));

        return [
            'waiting' => $visible()->whereIn('status', AccountStatus::waiting())->count(),
            'approved_today' => $reviews(ReviewDecision::Approved)->where('created_at', '>=', $today)->count(),
            'average_minutes' => $average === null ? null : (int) round((float) $average),
            'rejected_this_week' => $reviews(ReviewDecision::Rejected)->where('created_at', '>=', $week)->count(),
        ];
    }

    /**
     * Hints for the reviewer. Homes and mobile networks share addresses, so
     * these are reasons to look closer, not proof.
     *
     * @return array<string, bool|int>
     */
    public function checks(User $user): array
    {
        $sameConnection = User::query()
            ->whereKeyNot($user->id)
            ->whereNotNull('registration_ip')
            ->where('registration_ip', $user->registration_ip);

        return [
            'phone_verified' => $user->phone_verified_at !== null,
            'identity_missing' => $this->missesIdentity($user),
            'area_live' => $user->area?->is_live,
            'same_name' => User::whereKeyNot($user->id)->where('name', $user->name)->count(),
            'same_connection' => $sameConnection->clone()->count(),
            'blocked_connection' => $sameConnection
                ->whereIn('status', [AccountStatus::Suspended, AccountStatus::Rejected])
                ->exists(),
        ];
    }

    /** Tutors enter homes, so by default they upload their NID before approval. */
    private function missesIdentity(User $user): bool
    {
        return $user->role() === Role::Tutor
            && $this->settings->get('registration.nid_before_approval')
            && ! $user->tutorProfile?->verifications()
                ->where('level', 2)
                ->whereIn('status', [VerificationStatus::Submitted, VerificationStatus::Approved])
                ->exists();
    }
}
