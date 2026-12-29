<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Accounts\Enums\Role;
use App\Domain\Growth\Campaigns;
use App\Domain\Growth\Channel;
use App\Domain\Payments\Account;
use App\Domain\Payments\MonthReport;
use App\Domain\Placements\Enums\PlacementStatus;
use App\Domain\Settings\Settings;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Models\Area;
use App\Models\AreaWaitlist;
use App\Models\AuditLog;
use App\Models\Campaign;
use App\Models\ClassLevel;
use App\Models\Expense;
use App\Models\LedgerEntry;
use App\Models\Referral;
use App\Models\Requirement;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Where people come from and what that costs. */
class MarketingController extends Controller
{
    public function index(Settings $settings): JsonResponse
    {
        $from = MonthReport::start(now('Asia/Dhaka')->format('Y-m'));
        $before = $from->setTimezone('Asia/Dhaka')->subMonthNoOverflow()->utc();
        $started = Requirement::where('requirements.created_at', '>=', $from)->join('users', 'users.id', '=', 'requirements.guardian_id')
            ->selectRaw('users.channel as channel, count(*) as requests, sum(exists(select 1 from placements where placements.requirement_id = requirements.id and placements.status in (?, ?))) as started', [
                PlacementStatus::Active->value, PlacementStatus::Ended->value,
            ])->groupBy('users.channel')->toBase()->get()->keyBy(fn (object $row): string => (string) $row->channel);
        $spend = Expense::where('category', 'marketing')->whereNull('voided_at')->where('day', '>=', $from->setTimezone('Asia/Dhaka')->toDateString())
            ->groupBy('channel')->selectRaw('channel, sum(amount_minor) as amount')->toBase()->pluck('amount', 'channel')->map(fn ($amount): int => (int) $amount);
        $rewards = (int) LedgerEntry::where('account', Account::ReferralCosts)->whereRelation('journal', 'created_at', '>=', $from)->sum('amount_minor');
        $spend['referral'] = ($spend['referral'] ?? 0) + $rewards;
        $channels = array_map(fn (string $channel): array => [
            'channel' => $channel === '' ? null : $channel, 'requests' => (int) ($started[$channel]->requests ?? 0),
            'started' => (int) ($started[$channel]->started ?? 0), 'spend_minor' => $spend[$channel] ?? 0,
        ], [...array_column(Channel::cases(), 'value'), '']);
        $tutors = User::query()->role(Role::Tutor->value)->where('users.created_at', '>=', $from);
        $newTutors = $tutors->count();
        $total = array_sum(array_column($channels, 'started'));

        return response()->json(['data' => [
            'stats' => [
                'requests' => array_sum(array_column($channels, 'requests')),
                'requests_before' => Requirement::where('created_at', '>=', $before)->where('created_at', '<', $from)->count(),
                'tutors' => $newTutors,
                'female_percent' => $newTutors === 0 ? null : (int) round(100 * $tutors->clone()->where('gender', 'female')->count() / $newTutors),
                'spend_minor' => $spend->sum(),
                'cost_per_start_minor' => $total === 0 ? null : intdiv($spend->sum(), $total),
            ],
            'channels' => $channels,
            'waitlist' => $this->waitlist(),
            'campaigns' => Campaign::with(['area', 'classLevel'])->withCount('people')->latest('id')->limit(100)->get()->map($this->campaign(...)),
            'referrals' => [
                'people' => Referral::count(), 'rewarded' => Referral::whereNotNull('rewarded_at')->count(), ...$settings->group('referrals'),
            ],
            'lists' => [
                'areas' => Area::whereIn('kind', [Area::CITY, Area::AREA])->orderBy('sort')->get()->map(fn (Area $area): array => ['id' => $area->id, 'name' => $area->name()]),
                'levels' => ClassLevel::orderBy('sort')->get()->map(fn (ClassLevel $level): array => ['id' => $level->id, 'name' => $level->name()]),
            ],
        ]]);
    }

    /** How many people an SMS would reach. */
    public function audience(Request $request, Campaigns $campaigns): JsonResponse
    {
        $data = $request->validate($this->audienceRules());

        return response()->json(['data' => [
            'people' => $campaigns->audience(Role::from($data['role']), $data['area_id'] ?? null, $data['class_level_id'] ?? null)->count(),
        ]]);
    }

    public function save(Request $request, ?Campaign $campaign = null): Response
    {
        $kind = $campaign?->kind ?? $request->validate(['kind' => ['required', Rule::in([Campaign::LINK, Campaign::SMS])]])['kind'];
        $sms = $kind === Campaign::SMS;
        $data = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:120'],
            'note' => ['nullable', 'string', 'max:200'],
            'path' => ['required', 'string', 'max:120', 'regex:~^/([a-z0-9][a-z0-9/_-]*)?$~'],
            'is_draft' => ['required', 'boolean'],
            ...($sms ? [
                ...$this->audienceRules(),
                'text_en' => ['required', 'string', 'min:10', 'max:300'],
                'text_bn' => ['required', 'string', 'min:10', 'max:300'],
                // Nobody wants adverts at night.
                'sends_at' => ['required', 'date', 'after:-5 minutes', function (string $attribute, mixed $value, \Closure $fail): void {
                    $hour = CarbonImmutable::parse($value)->setTimezone('Asia/Dhaka')->hour;

                    if ($hour < 9 || $hour >= 21) {
                        $fail(__('validation.sms_hours'));
                    }
                }],
            ] : [
                'channel' => ['required', Rule::enum(Channel::class)->except([Channel::Sms, Channel::Phone])],
                'starts_on' => ['required', 'date_format:Y-m-d'],
                'ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            ]),
        ]);

        if ($sms) {
            $sends = CarbonImmutable::parse($data['sends_at'])->utc();
            $data = [...$data, 'channel' => Channel::Sms, 'sends_at' => $sends, 'starts_on' => $sends->setTimezone('Asia/Dhaka')->toDateString()];
        }

        if ($campaign === null) {
            $code = Str::limit(Str::slug($data['name']), 30, '') ?: 'campaign';
            $campaign = Campaign::create([...$data, 'kind' => $kind, 'code' => $code.'-'.Str::lower(Str::random(4)), 'created_by' => $request->user()->id]);
        } elseif (Campaign::whereKey($campaign->id)->whereNull('sent_at')->exists()) {
            $campaign->update($data);
        } else {
            throw new ApiException('campaign_sent', 409);
        }

        AuditLog::record('campaign.saved', $campaign, ['draft' => $campaign->is_draft]);

        return response()->noContent();
    }

    public function destroy(Campaign $campaign): Response
    {
        if ($campaign->sent_at !== null) {
            throw new ApiException('campaign_sent', 409);
        }

        AuditLog::record('campaign.deleted', $campaign, ['name' => $campaign->name]);
        $campaign->delete();

        return response()->noContent();
    }

    /** @return list<array{id: int, name: string, people: int, open: bool}> The most wanted areas first. */
    private function waitlist(): array
    {
        $people = AreaWaitlist::whereNull('notified_at')->groupBy('area_id')->selectRaw('area_id, count(*) as people')->toBase()->pluck('people', 'area_id');
        $rows = Area::with('parent')->whereIn('id', $people->keys())->get()
            // Neighbourhoods count for the area they belong to.
            ->groupBy(fn (Area $area): int => $area->kind === Area::AREA ? $area->id : $area->parent_id)
            ->map(function ($parts, int $id) use ($people): array {
                $area = $parts->firstWhere('id', $id) ?? $parts->first()->parent;

                return ['id' => $id, 'name' => $area->name(), 'people' => (int) $parts->sum(fn (Area $part): int => $people[$part->id]), 'open' => $area->isOpen()];
            });

        return $rows->sortByDesc('people')->values()->take(12)->all();
    }

    /** @return array<string, mixed> */
    private function campaign(Campaign $campaign): array
    {
        return [
            ...$campaign->only(['id', 'kind', 'name', 'channel', 'note', 'path', 'is_draft', 'role', 'area_id', 'class_level_id', 'text_en', 'text_bn', 'sends_at', 'recipients']),
            'starts_on' => $campaign->starts_on->toDateString(), 'ends_on' => $campaign->ends_on?->toDateString(), 'state' => $campaign->state(),
            'area' => $campaign->area?->name(), 'level' => $campaign->classLevel?->name(), 'people' => $campaign->people_count,
            'link' => $campaign->link(),
        ];
    }

    /** @return array<string, list<mixed>> */
    private function audienceRules(): array
    {
        return [
            'role' => ['required', Rule::in(array_column(Campaigns::ROLES, 'value'))],
            'area_id' => ['nullable', 'integer', Rule::exists('areas', 'id')],
            // Only guardians say which class they need a teacher for.
            'class_level_id' => ['nullable', 'integer', 'prohibited_unless:role,guardian', Rule::exists('class_levels', 'id')],
        ];
    }
}
