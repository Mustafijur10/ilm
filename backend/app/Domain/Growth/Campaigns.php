<?php

namespace App\Domain\Growth;

use App\Domain\Accounts\Enums\AccountStatus;
use App\Domain\Accounts\Enums\Role;
use App\Domain\Notifications\NoticeEvent;
use App\Domain\Notifications\Notifier;
use App\Models\Area;
use App\Models\AreaWaitlist;
use App\Models\Campaign;
use App\Models\Requirement;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** Messages to many people at once. */
final readonly class Campaigns
{
    public const array ROLES = [Role::Guardian, Role::Tutor, Role::Family, Role::Student];

    public function __construct(private Notifier $notifier) {}

    /**
     * Who gets the SMS: active people who did not say no to offers.
     *
     * @return Builder<User>
     */
    public function audience(Role $role, ?int $areaId, ?int $classLevelId): Builder
    {
        return User::query()->role($role->value)->where('status', AccountStatus::Active)->where('offers_by_sms', true)
            ->when($areaId !== null, fn (Builder $query) => $query->whereIn('area_id', Area::withInside([$areaId])))
            ->when($classLevelId !== null, fn (Builder $query) => $query->whereIn('id', Requirement::where('class_level_id', $classLevelId)->select('guardian_id')));
    }

    /** Runs every few minutes. */
    public function sendDue(): void
    {
        $due = Campaign::where('kind', Campaign::SMS)->where('is_draft', false)->whereNull('sent_at')->where('sends_at', '<=', now())->get();

        foreach ($due as $campaign) {
            // Marked first: after a crash nobody gets the same SMS twice.
            if (Campaign::whereKey($campaign->id)->whereNull('sent_at')->update(['sent_at' => now(), 'recipients' => 0]) === 1) {
                rescue(fn () => $this->send($campaign));
            }
        }
    }

    /** Tells everybody who waited for this area, once. */
    public function openArea(Area $area): int
    {
        $told = 0;
        $waiting = AreaWaitlist::with('area')->whereIn('area_id', Area::withInside([$area->id]))->whereNull('notified_at');

        foreach ($waiting->lazyById(200) as $row) {
            DB::transaction(function () use ($row): void {
                $row->update(['notified_at' => now()]);
                $this->notifier->toPhone($row->phone, $row->locale, NoticeEvent::WaitlistOpened, ['area' => $row->area->getAttribute("name_{$row->locale}")]);
            });
            $told++;
        }

        return $told;
    }

    private function send(Campaign $campaign): void
    {
        $this->audience(Role::from($campaign->role), $campaign->area_id, $campaign->class_level_id)->chunkById(200, function ($people) use ($campaign): void {
            DB::transaction(function () use ($people, $campaign): void {
                foreach ($people as $user) {
                    $this->notifier->send($user, NoticeEvent::Campaign, [
                        'text' => $campaign->getAttribute("text_{$user->locale}"), 'path' => "{$campaign->path}?k={$campaign->code}",
                        'link' => $campaign->link(),
                    ]);
                }

                $campaign->increment('recipients', $people->count());
            });
        });
    }
}
