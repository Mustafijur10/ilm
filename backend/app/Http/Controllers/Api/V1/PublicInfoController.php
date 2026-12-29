<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Settings\FeeCalculator;
use App\Domain\Settings\Settings;
use App\Http\Controllers\Controller;
use App\Models\Area;
use App\Models\Category;
use App\Models\ClassLevel;
use App\Models\Curriculum;
use App\Models\FeeSlab;
use App\Models\Package;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Facts every visitor may read, in the language of the request. */
class PublicInfoController extends Controller
{
    public function site(Settings $settings): JsonResponse
    {
        return response()->json(['data' => [
            'company' => $settings->group('company'),
            'require_email' => $settings->get('registration.require_email'),
        ]]);
    }

    public function areas(): JsonResponse
    {
        $inside = Area::query()->orderBy('sort')->orderBy('id')->get()->groupBy('parent_id');

        return response()->json(['data' => $this->areaTree($inside[''] ?? new Collection, $inside)]);
    }

    /** Skills people can choose, grouped by category, with class levels and curricula. */
    public function subjects(): JsonResponse
    {
        $skills = Category::query()->openSkills()
            ->with('parent.parent')->orderBy('sort')->orderBy('id')->get()
            ->sortBy(fn (Category $skill): array => [$skill->parent->parent->sort, $skill->parent->sort])
            ->groupBy('parent.parent.id');

        return response()->json(['data' => [
            'categories' => $skills->map(fn ($group): array => [
                'id' => $group->first()->parent->parent->id,
                'name' => $group->first()->parent->parent->name(),
                'skills' => $group->map($this->option(...))->values(),
            ])->values(),
            'class_levels' => ClassLevel::orderBy('sort')->get()->map($this->option(...)),
            'curricula' => Curriculum::orderBy('sort')->get()->map($this->option(...)),
        ]]);
    }

    public function pricing(Settings $settings): JsonResponse
    {
        return response()->json(['data' => [
            'slabs' => FeeSlab::query()->orderByRaw('up_to_minor is null')->orderBy('up_to_minor')
                ->get(['up_to_minor', 'rate_percent', 'cap_minor']),
            'rules' => $settings->group('fees'),
            'matching_hours' => $settings->get('payments.matching_hours'),
            'packages' => Package::where('is_active', true)->orderBy('sort')->get()->map(fn (Package $package): array => [
                ...$package->only(['slug', 'group', 'price_minor', 'currency', 'classes_per_month']),
                'name' => $package->name(),
            ]),
        ]]);
    }

    public function quote(Request $request, FeeCalculator $fees): JsonResponse
    {
        $data = $request->validate([
            'salary_minor' => ['required', 'integer', 'between:1,100000000'],
            'trusted' => ['boolean'],
        ]);

        return response()->json(['data' => $fees->quote((int) $data['salary_minor'], $request->boolean('trusted'))]);
    }

    /** @return array{id: int, name: string} */
    private function option(Category|ClassLevel|Curriculum $item): array
    {
        return ['id' => $item->id, 'name' => $item->name()];
    }

    /** @return list<array<string, mixed>> */
    private function areaTree(iterable $areas, \Illuminate\Support\Collection $inside): array
    {
        $tree = [];

        foreach ($areas as $area) {
            $tree[] = [
                ...$area->only(['id', 'slug', 'kind', 'is_live']),
                'name' => $area->name(),
                'children' => $this->areaTree($inside[$area->id] ?? [], $inside),
            ];
        }

        return $tree;
    }
}
