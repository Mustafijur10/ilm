<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Accounts\Support\PhoneNumber;
use App\Domain\Tutors\TutorSearch;
use App\Http\Controllers\Controller;
use App\Models\Area;
use App\Models\AreaWaitlist;
use App\Models\TutorSubject;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** Help for visitors who are about to post a requirement. */
class RequirementHintController extends Controller
{
    /** Fewer prices than this could point at one tutor, and say little. */
    private const int ENOUGH_PRICES = 5;

    public function show(Request $request): JsonResponse
    {
        $data = $request->validate([
            'area_id' => ['nullable', 'integer'],
            'subject_ids' => ['nullable', 'array', 'max:8'],
            'subject_ids.*' => ['integer'],
        ]);
        $area = isset($data['area_id']) ? Area::with('parent')->findOrFail($data['area_id']) : null;
        $places = $area === null ? [] : [...Area::withInside([$area->id]), ...($area->kind === Area::SUB_AREA ? [$area->parent_id] : [])];
        $subjects = $data['subject_ids'] ?? [];
        $tutors = TutorSearch::visible()
            ->when($subjects, fn (Builder $query) => $query->whereHas('subjects', fn (Builder $subject) => $subject->whereIn('category_id', $subjects)))
            ->when($area, fn (Builder $query) => $query->whereIn('teach_mode', ['home', 'both'])
                ->whereHas('areas', fn (Builder $place) => $place->whereIn('areas.id', $places)));
        $prices = TutorSubject::whereIn('tutor_profile_id', $tutors->clone()->select('id'))->whereNotNull('salary_minor')
            ->when($subjects, fn (Builder $query) => $query->whereIn('category_id', $subjects))
            ->orderBy('salary_minor')->pluck('salary_minor');
        $enough = $prices->count() >= self::ENOUGH_PRICES;

        return response()->json(['data' => [
            'tutors' => $tutors->count(),
            'open' => $area?->isOpen() ?? true,
            // The middle half of what tutors ask.
            'salary_from_minor' => $enough ? $prices[intdiv($prices->count(), 4)] : null,
            'salary_to_minor' => $enough ? $prices[intdiv(3 * $prices->count(), 4)] : null,
        ]]);
    }

    /** Always the same answer, so nobody can find out who is on the list. */
    public function joinWaitlist(Request $request): Response
    {
        $data = $request->validate([
            'area_id' => ['required', 'integer', Rule::exists('areas', 'id')->whereNot('kind', Area::CITY)],
            'phone' => ['required', 'string', 'max:30', function (string $attribute, mixed $value, Closure $fail): void {
                $phone = PhoneNumber::normalize($value);

                if ($phone === null || ! PhoneNumber::isBangladeshi($phone)) {
                    $fail(__('validation.phone_bd'));
                }
            }],
        ]);
        AreaWaitlist::firstOrCreate(
            ['area_id' => $data['area_id'], 'phone' => PhoneNumber::normalize($data['phone'])],
            ['locale' => app()->getLocale()],
        );

        return response()->noContent();
    }
}
