<?php

namespace App\Http\Resources;

use App\Domain\Accounts\Enums\AccountStatus;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin User */
class CurrentUserResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $refused = in_array($this->status, [AccountStatus::Rejected, AccountStatus::InfoRequested], true);

        return [
            'id' => $this->id,
            'name' => $this->name,
            'role' => $this->role(),
            'staff' => $this->isStaff(),
            'status' => $this->status,
            'must_change_password' => $this->must_change_password,
            'permissions' => $this->getAllPermissions()->pluck('name')->sort()->values(),
            'offers_by_sms' => $this->offers_by_sms,
            'unread_notifications' => $this->notifications()->whereNull('read_at')->count(),
            'review_reason' => $refused ? $this->reviews()->latest('id')->first()?->reason : null,
        ];
    }
}
