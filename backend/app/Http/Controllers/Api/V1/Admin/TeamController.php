<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Accounts\Enums\AccountStatus;
use App\Domain\Accounts\Enums\Role;
use App\Domain\Accounts\Support\PhoneNumber;
use App\Domain\Accounts\TemporaryPassword;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Temporary passwords are shown once to the super admin and not sent by SMS:
 * staff also need an SMS code, so the phone alone must not be enough.
 */
class TeamController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => $this->staff()->with(['roles', 'coordinatedAreas'])->orderBy('name')->get()->map(fn (User $user): array => [
                ...$user->only(['id', 'name', 'phone', 'must_change_password']),
                'role' => $user->role(),
                'active' => $user->status === AccountStatus::Active,
                'areas' => $user->coordinatedAreas->map->name(),
            ]),
            'roles' => array_map(fn (Role $role): array => [
                'id' => $role->value,
                'permissions' => array_column($role->permissions(), 'value'),
            ], Role::STAFF),
        ]);
    }

    public function store(Request $request, TemporaryPassword $temporary): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'phone' => ['required', 'string', 'max:30'],
            'role' => $this->roleRule(),
        ]);
        $phone = PhoneNumber::normalize($data['phone'])
            ?? throw ValidationException::withMessages(['phone' => __('validation.phone')]);

        if (User::where('phone', $phone)->exists()) {
            throw ValidationException::withMessages(['phone' => __('validation.phone_used')]);
        }

        [$user, $password] = DB::transaction(function () use ($data, $phone, $temporary): array {
            $user = User::create([
                'name' => $data['name'],
                'phone' => $phone,
                'password' => Str::random(40),
                'status' => AccountStatus::Active,
                'approved_at' => now(),
                'locale' => app()->getLocale(),
            ]);
            $user->assignRole($data['role']);
            AuditLog::record('staff.created', $user, ['role' => $data['role']]);

            return [$user, $temporary->issue($user)];
        });

        return response()->json(['data' => ['id' => $user->id, 'temporary_password' => $password]], 201);
    }

    public function update(Request $request, int $user): Response
    {
        $data = $request->validate(['role' => ['sometimes', ...$this->roleRule()], 'active' => ['sometimes', 'boolean']]);
        $member = $this->other($request, $user);

        DB::transaction(function () use ($member, $data): void {
            $before = ['role' => $member->role()?->value, 'active' => $member->status === AccountStatus::Active];

            if (isset($data['role'])) {
                $member->syncRoles([$data['role']]);

                if ($data['role'] !== Role::AreaCoordinator->value) {
                    $member->coordinatedAreas()->update(['coordinator_id' => null]);
                }
            }

            if (isset($data['active'])) {
                $member->update(['status' => $data['active'] ? AccountStatus::Active : AccountStatus::Suspended]);
            }

            AuditLog::record('staff.updated', $member, ['from' => $before, 'to' => $data]);
        });

        return response()->noContent();
    }

    public function password(Request $request, int $user, TemporaryPassword $temporary): JsonResponse
    {
        $member = $this->other($request, $user);
        $password = $temporary->issue($member);
        AuditLog::record('staff.temporary_password', $member);

        return response()->json(['data' => ['temporary_password' => $password]]);
    }

    /** Nobody changes their own role, so there is always a super admin left. */
    private function other(Request $request, int $id): User
    {
        if ($request->user()->id === $id) {
            throw new ApiException('not_yourself', 409);
        }

        return $this->staff()->findOrFail($id);
    }

    private function staff(): Builder
    {
        return User::query()->role(array_column(Role::STAFF, 'value'));
    }

    /** @return list<mixed> */
    private function roleRule(): array
    {
        return ['required', Rule::in(array_column(Role::STAFF, 'value'))];
    }
}
