<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Accounts\AccountReviews;
use App\Domain\Accounts\Enums\AccountStatus;
use App\Domain\Accounts\Enums\ReviewDecision;
use App\Domain\Accounts\Enums\ReviewReason;
use App\Domain\Accounts\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Resources\ApprovalResource;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class ApprovalController extends Controller
{
    public function __construct(private readonly AccountReviews $reviews) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $data = $request->validate([
            'role' => ['nullable', Rule::enum(Role::class)->only(Role::SELF_REGISTER)],
        ]);

        // Oldest first: they have waited longest.
        $waiting = User::query()
            ->reviewableBy($request->user())
            ->whereIn('status', AccountStatus::waiting())
            ->when($data['role'] ?? null, fn ($query, string $role) => $query->role($role))
            ->with(['roles', 'area'])
            ->orderBy('created_at')
            ->orderBy('id')
            ->paginate(20);

        return ApprovalResource::collection($waiting)
            ->additional(['stats' => $this->reviews->stats($request->user())]);
    }

    public function show(Request $request, int $user): ApprovalResource
    {
        $found = User::query()->reviewableBy($request->user())->findOrFail($user);

        return (new ApprovalResource($found))
            ->additional(['checks' => $this->reviews->checks($found)]);
    }

    public function decide(Request $request, int $user): ApprovalResource
    {
        $data = $request->validate([
            'decision' => ['required', Rule::enum(ReviewDecision::class)],
            'reason' => ['nullable', 'required_unless:decision,approved', Rule::enum(ReviewReason::class)],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        return new ApprovalResource($this->reviews->decide(
            $request->user(),
            $user,
            ReviewDecision::from($data['decision']),
            isset($data['reason']) ? ReviewReason::from($data['reason']) : null,
            $data['note'] ?? null,
        ));
    }
}
