<?php

namespace App\Http\Resources;

use App\Models\Verification;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Verification */
class VerificationResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'level' => $this->level,
            'status' => $this->status,
            'reason' => $this->reason,
            'submitted_at' => $this->submitted_at,
            'documents' => $this->documents->map->only(['id', 'kind', 'original_name', 'mime', 'size']),
        ];
    }
}
