<?php

namespace App\Domain\Matching;

use App\Domain\Accounts\Enums\AccountStatus;
use App\Domain\Accounts\Enums\Role;
use App\Domain\Growth\Channel;
use App\Domain\Matching\Enums\RequirementStatus;
use App\Domain\Notifications\NoticeEvent;
use App\Domain\Notifications\Notifier;
use App\Exceptions\ApiException;
use App\Models\Area;
use App\Models\AuditLog;
use App\Models\Requirement;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final readonly class Requirements
{
    private const int MAX_ACTIVE = 5;

    public function __construct(private Notifier $notifier) {}

    /** @param array<string, mixed> $data Checked by RequirementRequest. */
    public function post(User $guardian, array $data, string $source = 'web'): Requirement
    {
        return DB::transaction(function () use ($guardian, $data, $source): Requirement {
            // Locking the person makes the limit hold for two quick clicks too.
            User::whereKey($guardian->id)->lockForUpdate()->first();
            $active = Requirement::where('guardian_id', $guardian->id)->whereIn('status', RequirementStatus::active())->count();

            if ($active >= self::MAX_ACTIVE) {
                throw new ApiException('too_many_requirements', 409);
            }

            $area = $data['mode'] === 'online' ? null : Area::with('parent')->findOrFail($data['area_id']);
            $requirement = Requirement::create([
                ...collect($data)->except('subject_ids')->all(),
                'guardian_id' => $guardian->id,
                'area_id' => $area?->id,
                'source' => $source,
                'status' => $area === null || $area->isOpen() ? RequirementStatus::Open : RequirementStatus::Waitlisted,
            ]);
            $requirement->subjects()->sync($data['subject_ids']);
            AuditLog::record('requirement.posted', $requirement, ['source' => $source]);
            $this->publish($requirement, $guardian);

            return $requirement;
        });
    }

    /** Staff write down what a guardian asks for on the phone. */
    public function postByPhone(string $phone, string $name, array $data): Requirement
    {
        return DB::transaction(function () use ($phone, $name, $data): Requirement {
            $guardian = User::firstWhere('phone', $phone);

            if ($guardian !== null && $guardian->role() !== Role::Guardian) {
                throw new ApiException('number_not_guardian', 409);
            }

            if ($guardian === null) {
                $guardian = User::create([
                    'name' => $name,
                    'phone' => $phone,
                    // Nobody knows this password: the guardian logs in with a code by SMS.
                    'password' => Str::random(40),
                    'status' => AccountStatus::Active,
                    'approved_at' => now(),
                    'area_id' => $data['area_id'] ?? null,
                    'locale' => 'bn',
                    'channel' => Channel::Phone,
                ]);
                $guardian->assignRole(Role::Guardian);
                AuditLog::record('account.created_by_phone', $guardian);
            }

            $requirement = $this->post($guardian, $data, 'phone');
            $this->notifier->send($guardian, NoticeEvent::RequirementPosted, $this->facts($requirement));

            return $requirement;
        });
    }

    /** A guardian was approved: what they posted while waiting goes to tutors now. */
    public function publishFor(User $guardian): void
    {
        Requirement::where('guardian_id', $guardian->id)->whereNull('published_at')
            ->whereIn('status', RequirementStatus::active())->get()
            ->each(fn (Requirement $requirement) => $this->publish($requirement, $guardian));
    }

    /** An area opened: guardians on its waitlist do not have to post again. */
    public function openArea(Area $area): void
    {
        Requirement::with('guardian')->where('status', RequirementStatus::Waitlisted)
            ->whereIn('area_id', Area::withInside([$area->id]))->get()
            ->each(function (Requirement $requirement): void {
                $requirement->update(['status' => RequirementStatus::Open]);
                $this->notifier->send($requirement->guardian, NoticeEvent::AreaOpened, $this->facts($requirement));
                $this->publish($requirement, $requirement->guardian);
            });
    }

    public function close(Requirement $requirement, string $reason): void
    {
        DB::transaction(function () use ($requirement, $reason): void {
            $changed = Requirement::whereKey($requirement->id)->whereIn('status', RequirementStatus::active())
                ->update(['status' => RequirementStatus::Closed, 'close_reason' => $reason, 'closed_at' => now()]);

            if ($changed === 0) {
                throw new ApiException('requirement_closed', 409);
            }

            AuditLog::record('requirement.closed', $requirement, ['reason' => $reason]);
        });
    }

    /** @return array{requirement: int, reference: string} */
    public function facts(Requirement $requirement): array
    {
        return ['requirement' => $requirement->id, 'reference' => $requirement->reference()];
    }

    private function publish(Requirement $requirement, User $guardian): void
    {
        if ($guardian->status !== AccountStatus::Active || $requirement->status === RequirementStatus::Waitlisted) {
            return;
        }

        $requirement->update(['published_at' => now()]);
        AlertTutors::dispatch($requirement->id)->afterCommit();
    }
}
