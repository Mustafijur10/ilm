<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Academy\Subscriptions;
use App\Domain\Accounts\Enums\AccountStatus;
use App\Domain\Accounts\Enums\Permission;
use App\Domain\Accounts\Enums\Role;
use App\Domain\Catalog\AreaGate;
use App\Domain\Classes\Enums\EnrolmentStatus;
use App\Domain\Matching\Enums\RequirementStatus;
use App\Domain\Payments\Account;
use App\Domain\Payments\Enums\PaymentStatus;
use App\Domain\Payments\MonthReport;
use App\Domain\Placements\Enums\FeeStatus;
use App\Domain\Placements\Enums\PlacementStatus;
use App\Domain\Safety\Enums\Severity;
use App\Domain\Settings\Settings;
use App\Domain\Tutors\Enums\VerificationStatus;
use App\Domain\Tutors\TutorSearch;
use App\Http\Controllers\Controller;
use App\Models\AcademySubscription;
use App\Models\Area;
use App\Models\ContactMessage;
use App\Models\Enrolment;
use App\Models\LedgerEntry;
use App\Models\Payment;
use App\Models\Placement;
use App\Models\Report;
use App\Models\Requirement;
use App\Models\TutorProfile;
use App\Models\User;
use App\Models\Verification;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** How the marketplace is doing. Staff only see the numbers of their own work. */
class DashboardController extends Controller
{
    private const array GOALS = ['conversion' => 40, 'collection' => 80, 'retention' => 75];

    /** A request nobody applied to after this long needs a hand. */
    private const int NO_MATCH_HOURS = 24;

    private const int LATE_FEE_DAY = 35;

    public function __invoke(Request $request, AreaGate $gate, Settings $settings, MonthReport $report): JsonResponse
    {
        $range = $request->validate(['range' => ['nullable', Rule::in(['today', '7d', '30d', 'year'])]])['range'] ?? '30d';
        $today = Placement::today();
        $from = match ($range) {
            'today' => $today,
            '7d' => $today->subDays(6),
            '30d' => $today->subDays(29),
            'year' => $today->startOfYear(),
        };
        $days = (int) $from->diffInDays($today) + 1;
        $staff = $request->user();

        return response()->json(['data' => [
            'range' => $range,
            'kpis' => $this->kpis($staff, $from, $days),
            'goals' => self::GOALS,
            'money' => $staff->can(Permission::ApprovePayouts->value) ? [
                'months' => $report->months(12), 'mix' => $report->of($this->moment($from))['income'],
            ] : null,
            'attention' => $this->attention($staff),
            'areas' => $staff->can(Permission::ManagePlacements->value) ? $this->areas($staff, $from, $gate) : null,
            'gate' => $settings->group('areas'),
        ]]);
    }

    /** @return array<string, array<string, int|null>> */
    private function kpis(User $staff, CarbonImmutable $from, int $days): array
    {
        $before = $from->subDays($days);
        $kpis = [];

        if ($staff->can(Permission::ApprovePayouts->value)) {
            $kpis['revenue'] = ['value' => $this->revenue($from), 'before' => $this->revenue($before, $from)];
        }

        if ($staff->can(Permission::ManagePlacements->value)) {
            $kpis['started'] = ['value' => $this->started($staff, $from)->count(), 'before' => $this->started($staff, $before, $from)->count()];
            $posted = Requirement::query()->manageableBy($staff)->where('published_at', '>=', $this->moment($from));
            $kpis['conversion'] = [
                'value' => $this->percent($posted->clone()->whereExists($this->hasPlacement(...))->count(), $posted->count()),
            ];
            $placements = fn (): Builder => Placement::query()->manageableBy($staff);
            $paid = (int) $placements()->where('fee_status', FeeStatus::Paid)->where('settled_on', '>=', $from)->sum('fee_minor');
            $late = (int) $placements()->where('fee_status', FeeStatus::Due)->where('due_on', '<', Placement::today())->sum('fee_minor');
            $kpis['collection'] = ['value' => $this->percent($paid, $paid + $late)];
        }

        if ($staff->can(Permission::VerifyTutors->value)) {
            $tutors = User::query()->verifiableBy($staff)->where('status', AccountStatus::Active)
                ->whereHas('tutorProfile', fn (Builder $profile) => $profile->where('level', '>=', TutorSearch::MIN_LEVEL));
            $total = $tutors->count();
            $kpis['tutors'] = [
                'value' => $total,
                'female_percent' => $this->percent($tutors->clone()->where('gender', 'female')->count(), $total),
                'new' => Verification::where('level', TutorSearch::MIN_LEVEL)->where('status', VerificationStatus::Approved)
                    ->where('reviewed_at', '>=', $this->moment($from))
                    ->whereIn('tutor_profile_id', TutorProfile::whereIn('user_id', $tutors->clone()->select('users.id'))->select('id'))->count(),
            ];
        }

        if ($staff->can(Permission::ManageClasses->value)) {
            $kpis['students'] = [
                'value' => Enrolment::where('status', EnrolmentStatus::Active)->count() + AcademySubscription::where('status', 'active')->count(),
            ];
            $kpis['retention'] = ['value' => Subscriptions::retentionPercent()];
        }

        return $kpis;
    }

    /** @return array<string, array<string, mixed>> Work that waits, only when there is some. */
    private function attention(User $staff): array
    {
        $can = fn (Permission $permission): bool => $staff->can($permission->value);
        $rows = [];

        if ($can(Permission::HandleReports)) {
            $open = Report::whereNull('resolved_at');
            $rows['reports'] = ['count' => $open->count(), 'high' => $open->clone()->where('severity', Severity::High)->count()];
            $rows['messages'] = ['count' => ContactMessage::whereNull('answered_at')->count()];
        }

        if ($can(Permission::ApproveUsers)) {
            $rows['approvals'] = ['count' => User::query()->reviewableBy($staff)->where('status', AccountStatus::PendingReview)->count()];
        }

        if ($can(Permission::VerifyTutors)) {
            $waiting = Verification::where('status', VerificationStatus::Submitted)
                ->whereIn('tutor_profile_id', TutorProfile::whereIn('user_id', User::query()->verifiableBy($staff)->select('users.id'))->select('id'));
            $rows['verifications'] = ['count' => $waiting->clone()->distinct()->count('tutor_profile_id'), 'oldest' => $waiting->min('submitted_at')];
        }

        if ($can(Permission::ManagePlacements)) {
            $rows['no_match'] = ['count' => Requirement::query()->manageableBy($staff)->where('status', RequirementStatus::Open)
                ->where('published_at', '<', now()->subHours(self::NO_MATCH_HOURS))->whereDoesntHave('applications')->count()];
            $late = Placement::query()->manageableBy($staff)->where('fee_status', FeeStatus::Due)
                ->where('starts_on', '<=', Placement::today()->subDays(self::LATE_FEE_DAY));
            $rows['late_fees'] = ['count' => $late->count(), 'amount_minor' => (int) $late->sum('fee_minor')];
        }

        if ($can(Permission::ApprovePayouts)) {
            $rows['transfers'] = ['count' => Payment::where('status', PaymentStatus::Checking)->count()];
        }

        return array_filter($rows, fn (array $row): bool => $row['count'] > 0);
    }

    /** @return list<array<string, mixed>> */
    private function areas(User $staff, CarbonImmutable $from, AreaGate $gate): array
    {
        $all = Area::all();
        $stats = $gate->stats($all);
        $mine = $staff->role() === Role::AreaCoordinator ? $staff->coordinatedAreas()->pluck('id') : null;
        $waitlist = DB::table('area_waitlist')->whereNull('notified_at')->selectRaw('area_id, count(*) as people')->groupBy('area_id')->pluck('people', 'area_id');
        $rows = [];

        foreach ($all->where('kind', Area::AREA)->sortBy('sort') as $area) {
            $parts = [$area->id, ...$all->where('parent_id', $area->id)->modelKeys()];

            if ($mine !== null && $mine->intersect($parts)->isEmpty()) {
                continue;
            }

            $requests = Requirement::whereIn('area_id', $parts);
            $posted = $requests->clone()->where('published_at', '>=', $this->moment($from));
            $rows[] = [
                'id' => $area->id,
                'name' => $area->name(),
                'is_live' => $area->is_live,
                'tutors' => $stats[$area->id]['tutors'],
                'female_percent' => $stats[$area->id]['female_percent'],
                'passes' => $stats[$area->id]['passes'],
                'open' => $requests->clone()->whereIn('status', RequirementStatus::accepting())->count(),
                'started' => $this->started($staff, $from)->whereIn('requirement_id', $requests->clone()->select('id'))->count(),
                'conversion' => $this->percent($posted->clone()->whereExists($this->hasPlacement(...))->count(), $posted->count()),
                'waitlist' => $waitlist->only($parts)->sum(),
            ];
        }

        return $rows;
    }

    /** @return Builder<Placement> */
    private function started(User $staff, CarbonImmutable $from, ?CarbonImmutable $until = null): Builder
    {
        return Placement::query()->manageableBy($staff)->whereIn('status', [PlacementStatus::Active, PlacementStatus::Ended])
            ->where('starts_on', '>=', $from)->where('starts_on', '<', $until ?? Placement::today()->addDay());
    }

    private function hasPlacement(\Illuminate\Database\Query\Builder $query): void
    {
        $query->from('placements')->whereColumn('placements.requirement_id', 'requirements.id')
            ->whereIn('placements.status', [PlacementStatus::Active->value, PlacementStatus::Ended->value]);
    }

    private function revenue(CarbonImmutable $from, ?CarbonImmutable $until = null): int
    {
        return -(int) LedgerEntry::whereIn('account', Account::income())->where('currency', 'BDT')
            ->whereHas('journal', fn (Builder $journal) => $journal->where('created_at', '>=', $this->moment($from))
                ->when($until, fn (Builder $query, CarbonImmutable $end) => $query->where('created_at', '<', $this->moment($end))))
            ->sum('amount_minor');
    }

    /** When this day began in Bangladesh. */
    private function moment(CarbonImmutable $day): CarbonImmutable
    {
        return $day->shiftTimezone('Asia/Dhaka')->utc();
    }

    private function percent(int $part, int $whole): ?int
    {
        return $whole === 0 ? null : (int) round(100 * $part / $whole);
    }
}
