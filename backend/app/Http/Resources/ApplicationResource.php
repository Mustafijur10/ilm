<?php

namespace App\Http\Resources;

use App\Models\Application;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Application */
class ApplicationResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            ...$this->only(['id', 'status', 'source', 'message', 'match_percent', 'created_at']),
            'demo' => $this->demo === null ? null : [
                ...$this->demo->only(['starts_at', 'status']),
                'mine' => $this->demo->proposed_by === $request->user()->id,
            ],
            'tutor' => $this->whenLoaded('tutorProfile', fn (): array => (new PublicTutorResource($this->tutorProfile))->resolve($request)),
            'requirement' => $this->whenLoaded('requirement', fn (): array => (new RequirementResource($this->requirement))->resolve($request)),
        ];
    }
}
