<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Accounts\Enums\Permission;
use App\Domain\Settings\Settings;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\FeeSlab;
use App\Models\Package;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SettingsController extends Controller
{
    /** Finance may change fees; everything else needs the settings permission. */
    private const array PERMISSIONS = [
        'company' => Permission::ManageSettings,
        'fees' => Permission::ChangeFees,
        'payments' => Permission::ChangeFees,
        'classes' => Permission::ChangeFees,
        'academy' => Permission::ChangeFees,
        'consult' => Permission::ChangeFees,
        'referrals' => Permission::ChangeFees,
        'logins' => Permission::ManageClasses,
        'registration' => Permission::ManageSettings,
        'areas' => Permission::ManageSettings,
        'carousel' => Permission::EditPages,
    ];

    public function show(Request $request, string $group, Settings $settings): JsonResponse
    {
        $this->authorizeGroup($request, $group);

        return response()->json(['data' => $settings->group($group)]);
    }

    public function update(Request $request, string $group, Settings $settings): Response
    {
        $this->authorizeGroup($request, $group);
        $values = $request->validate(Settings::rules($group));

        if ($group === 'fees') {
            $values['reminder_days'] = collect($values['reminder_days'])->map(fn ($day): int => (int) $day)->sort()->values()->all();

            if (max($values['reminder_days']) > $values['pause_days']) {
                throw ValidationException::withMessages(['pause_days' => __('validation.pause_after_reminders')]);
            }
        }

        $settings->update($group, $values);

        return response()->noContent();
    }

    public function pricing(): JsonResponse
    {
        return response()->json(['data' => [
            'slabs' => FeeSlab::query()->orderByRaw('up_to_minor is null')->orderBy('up_to_minor')
                ->get(['up_to_minor', 'rate_percent', 'cap_minor']),
            // Academy prices are changed with their plan.
            'packages' => Package::where('group', 'matching')->orderBy('sort')->get(['id', 'group', 'name_en', 'name_bn', 'price_minor', 'currency', 'is_active']),
        ]]);
    }

    /** Replaces the whole table, so it can never be half changed. */
    public function updateSlabs(Request $request): Response
    {
        $slabs = $request->validate([
            'slabs' => ['required', 'array', 'min:1', 'max:10'],
            'slabs.*.up_to_minor' => ['present', 'nullable', 'integer', 'min:1', 'max:10000000000'],
            'slabs.*.rate_percent' => ['required', 'integer', 'between:0,50'],
            'slabs.*.cap_minor' => ['present', 'nullable', 'integer', 'min:1', 'max:10000000000'],
        ])['slabs'];

        $limits = array_column($slabs, 'up_to_minor');
        $last = array_pop($limits);
        $sorted = $limits;
        sort($sorted);

        // Every slab but the last needs an upper limit, and they must grow.
        if ($last !== null || in_array(null, $limits, true) || $limits !== $sorted || count(array_unique($limits)) !== count($limits)) {
            throw ValidationException::withMessages(['slabs' => __('validation.slabs_order')]);
        }

        DB::transaction(function () use ($slabs): void {
            $fields = ['up_to_minor', 'rate_percent', 'cap_minor'];
            $before = FeeSlab::query()->lockForUpdate()->orderBy('id')->get($fields)->toArray();
            FeeSlab::query()->delete();

            foreach ($slabs as $slab) {
                FeeSlab::create($slab);
            }

            AuditLog::record('fee_slabs.updated', null, ['from' => $before, 'to' => $slabs]);
        });

        return response()->noContent();
    }

    public function updatePackages(Request $request): Response
    {
        $packages = $request->validate([
            'packages' => ['required', 'array', 'max:50'],
            'packages.*.id' => ['required', 'integer', 'distinct', Rule::exists('packages', 'id')->where('group', 'matching')],
            'packages.*.price_minor' => ['required', 'integer', 'between:0,1000000000'],
            'packages.*.is_active' => ['required', 'boolean'],
        ])['packages'];

        DB::transaction(function () use ($packages): void {
            foreach ($packages as $data) {
                $package = Package::lockForUpdate()->findOrFail($data['id']);
                $before = $package->only(['price_minor', 'is_active']);
                $package->update(['price_minor' => $data['price_minor'], 'is_active' => $data['is_active']]);

                if ($package->wasChanged()) {
                    AuditLog::record('package.updated', $package, [
                        'from' => $before, 'to' => $package->only(['price_minor', 'is_active']),
                    ]);
                }
            }
        });

        return response()->noContent();
    }

    private function authorizeGroup(Request $request, string $group): void
    {
        abort_unless(isset(self::PERMISSIONS[$group]), 404);
        abort_unless($request->user()->can(self::PERMISSIONS[$group]->value), 403);
    }
}
