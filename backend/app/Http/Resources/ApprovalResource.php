<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin User */
class ApprovalResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'phone' => $this->phone,
            'email' => $this->email,
            'role' => $this->role(),
            'area' => $this->area?->name(),
            'gender' => $this->gender,
            'status' => $this->status,
            'phone_verified' => $this->phone_verified_at !== null,
            'registered_at' => $this->created_at,
        ];
    }
}
