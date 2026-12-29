<?php

namespace App\Domain\Safety;

use App\Domain\Accounts\Enums\AccountStatus;
use App\Domain\Notifications\NoticeEvent;
use App\Domain\Notifications\Notifier;
use App\Exceptions\ApiException;
use App\Models\AuditLog;
use App\Models\Report;
use App\Models\Suspension;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Blocks and reopens accounts. A blocked person is refused on their very next request. */
final readonly class Suspensions
{
    public function __construct(private Notifier $notifier) {}

    public function start(User $user, string $reason, ?Report $report = null): void
    {
        DB::transaction(function () use ($user, $reason, $report): void {
            $this->move($user, AccountStatus::Active, AccountStatus::Suspended);
            Suspension::create([
                'user_id' => $user->id, 'report_id' => $report?->id, 'reason' => $reason, 'started_by' => auth()->id(),
            ]);
            AuditLog::record('account.suspended', $user, ['note' => $reason]);
            $this->notifier->send($user, NoticeEvent::AccountSuspended);
        });
    }

    public function end(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $this->move($user, AccountStatus::Suspended, AccountStatus::Active);
            Suspension::where('user_id', $user->id)->whereNull('ended_at')->update(['ended_at' => now(), 'ended_by' => auth()->id()]);
            AuditLog::record('account.active', $user);
            $this->notifier->send($user, NoticeEvent::AccountReopened);
        });
    }

    private function move(User $user, AccountStatus $from, AccountStatus $to): void
    {
        // Staff accounts are switched off in the team settings, by someone who manages the team.
        if ($user->isStaff()) {
            throw new ApiException('forbidden', 403);
        }

        if (User::whereKey($user->id)->where('status', $from)->update(['status' => $to]) === 0) {
            throw new ApiException('already_decided', 409);
        }

        $user->refresh();
    }
}
