<?php

namespace App\Http\Resources;

use App\Domain\Placements\Placements;
use App\Models\Placement;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * What both sides may see. The fee is between the tutor and ILM, so guardians do not get it.
 *
 * @mixin Placement
 */
class PlacementResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            ...$this->only(['id', 'status', 'salary_minor', 'end_reason']),
            'reference' => $this->reference(),
            'requirement' => $this->requirement_id,
            'application' => $this->application_id,
            'title' => $this->requirement->title(),
            'area' => $this->requirement->area?->name(),
            'day' => $this->age(),
            'starts_on' => $this->starts_on->toDateString(),
            'first_salary_on' => $this->first_salary_on?->toDateString(),
            'ended_on' => $this->ended_on?->toDateString(),
            'tutor' => ['name' => $this->tutorProfile->user->name, 'slug' => $this->tutorProfile->slug],
            'review' => $this->review?->only(['rating', 'comment']),
        ];
    }

    /** @return array<string, mixed> For the guardian. */
    public function forGuardian(Request $request): array
    {
        return [
            ...$this->resolve($request),
            'can_review' => app(Placements::class)->canReview($this->resource),
            'can_replace' => $this->canBeReplaced(),
        ];
    }

    /** @return array<string, mixed> For the tutor and for staff. */
    public function withFee(Request $request): array
    {
        return [
            ...$this->resolve($request),
            'guardian' => $this->guardian->name,
            'fee' => [
                'state' => $this->feeState(),
                'amount_minor' => $this->fee_minor,
                'agreed_minor' => $this->agreed_fee_minor,
                'rate_percent' => $this->rate_percent,
                'due_on' => $this->due_on?->toDateString(),
                'settled_on' => $this->settled_on?->toDateString(),
                'reviewing' => $this->openReview !== null,
                'answer' => $this->lastReview?->answer,
            ],
        ];
    }
}
