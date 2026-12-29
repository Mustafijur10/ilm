<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Tutors\TutorSearch;
use App\Http\Controllers\Controller;
use App\Http\Resources\PublicTutorResource;
use App\Models\Area;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Open to every visitor. Phone numbers and email addresses never leave through here. */
class TutorSearchController extends Controller
{
    public function index(Request $request, TutorSearch $search, ?string $area = null): JsonResponse
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:60'],
            'parts' => ['nullable', 'array', 'max:60'],
            'parts.*' => ['string', 'max:80'],
            'class_id' => ['nullable', 'integer'],
            'curriculum_ids' => ['nullable', 'array', 'max:20'],
            'curriculum_ids.*' => ['integer'],
            'gender' => ['nullable', Rule::in(['female', 'male'])],
            'salary_min_minor' => ['nullable', 'integer', 'between:0,100000000'],
            'salary_max_minor' => ['nullable', 'integer', 'between:0,100000000'],
            'mode' => ['nullable', Rule::in(['home', 'online'])],
            'level' => ['nullable', 'integer', 'between:2,5'],
            'days' => ['nullable', 'array', 'max:7'],
            'days.*' => ['integer', 'between:0,6', 'distinct'],
            'sort' => ['nullable', Rule::in(TutorSearch::SORTS)],
            'page' => ['nullable', 'integer', 'between:1,1000'],
        ]);

        foreach (['class_id', 'level', 'salary_min_minor', 'salary_max_minor'] as $number) {
            $filters[$number] = isset($filters[$number]) ? (int) $filters[$number] : null;
        }

        $place = $area === null ? null : Area::with(['parent', 'children'])->where('slug', $area)->firstOrFail();
        $parts = $place?->kind === Area::AREA ? $place->children : new Collection;
        $chosen = $parts->whereIn('slug', $filters['parts'] ?? []);
        $page = $search->find(
            $filters,
            $chosen->isNotEmpty() ? $chosen : collect($place === null ? [] : [$place]),
            (int) ($filters['page'] ?? 1),
        );
        $counts = $search->countIn($filters, $parts);

        return response()->json([
            'data' => $page->getCollection()->map(fn (array $row): array => (new PublicTutorResource($row['tutor']))
                ->found($row['match'], $row['subject_ids'], $row['area_ids'])->resolve($request)),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
            'area' => $place === null ? null : [
                ...$place->only(['slug', 'kind', 'is_live']),
                'name' => $place->name(),
                'parent' => $place->parent?->name(),
            ],
            'parts' => $parts->map(fn (Area $part): array => [
                'slug' => $part->slug, 'name' => $part->name(), 'tutors' => $counts[$part->id],
            ])->values(),
        ]);
    }

    public function show(string $slug): JsonResponse
    {
        $tutor = TutorSearch::visible()->where('slug', $slug)->with([
            'user:id,name,gender', 'areas.parent.parent.parent', 'subjects.category', 'subjects.classLevels', 'subjects.curricula', 'availability',
        ])->firstOrFail();

        return response()->json(['data' => (new PublicTutorResource($tutor))->details()]);
    }
}
