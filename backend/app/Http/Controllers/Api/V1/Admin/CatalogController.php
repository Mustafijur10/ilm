<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Accounts\Enums\Role;
use App\Domain\Catalog\AreaGate;
use App\Domain\Growth\Campaigns;
use App\Domain\Matching\Requirements;
use App\Domain\Settings\Settings;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Models\Area;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CatalogController extends Controller
{
    public function areas(AreaGate $gate, Settings $settings): JsonResponse
    {
        $areas = Area::with('coordinator:id,name')->orderBy('sort')->orderBy('id')->get();
        $stats = $gate->stats($areas);

        return response()->json([
            'data' => $areas->map(fn (Area $area): array => [
                ...$area->only(['id', 'parent_id', 'kind', 'name_en', 'name_bn', 'is_live']),
                'coordinator' => $area->coordinator?->only(['id', 'name']),
                ...$stats[$area->id],
            ]),
            'gate' => $settings->group('areas'),
            'coordinators' => User::query()->role(Role::AreaCoordinator->value)->orderBy('name')->get(['id', 'name'])
                ->map->only(['id', 'name']),
        ]);
    }

    public function storeArea(Request $request): JsonResponse
    {
        $data = $request->validate([...$this->names(), ...$this->areaRules(), 'parent_id' => ['nullable', 'integer', 'exists:areas,id']]);
        $area = $this->create(Area::class, $data);

        return response()->json(['data' => ['id' => $area->id]], 201);
    }

    public function updateArea(Request $request, Area $area, AreaGate $gate, Requirements $requirements, Campaigns $campaigns): Response
    {
        $data = $request->validate([...$this->names('sometimes'), ...$this->areaRules(), 'is_live' => ['sometimes', 'boolean']]);

        if (($data['is_live'] ?? false) && ! $area->is_live && ! $gate->passes($area)) {
            throw new ApiException('area_gate_closed', 409);
        }

        return DB::transaction(function () use ($area, $data, $requirements, $campaigns): Response {
            $opens = ($data['is_live'] ?? false) && ! $area->is_live;
            $response = $this->save($area, $data, 'area.updated');

            if ($opens) {
                $requirements->openArea($area);
                $campaigns->openArea($area);
            }

            return $response;
        });
    }

    public function categories(): JsonResponse
    {
        $tutors = DB::table('tutor_subjects')->selectRaw('category_id, count(*) as total')->groupBy('category_id')->pluck('total', 'category_id');

        return response()->json(['data' => Category::query()->orderBy('sort')->orderBy('id')->get()->map(fn (Category $category): array => [
            ...$category->only([
                'id', 'parent_id', 'kind', 'name_en', 'name_bn', 'credentials_en', 'credentials_bn', 'mode', 'status',
            ]),
            'tutors' => (int) ($tutors[$category->id] ?? 0),
        ])]);
    }

    public function storeCategory(Request $request): JsonResponse
    {
        $data = $request->validate([
            ...$this->names(), ...$this->categoryRules(), 'parent_id' => ['nullable', 'integer', 'exists:categories,id'],
        ]);
        $category = $this->create(Category::class, $data);

        return response()->json(['data' => ['id' => $category->id]], 201);
    }

    public function updateCategory(Request $request, Category $category): Response
    {
        return $this->save($category, $request->validate([...$this->names('sometimes'), ...$this->categoryRules()]), 'category.updated');
    }

    /** @return array<string, list<mixed>> */
    private function names(string $presence = 'required'): array
    {
        $rule = [$presence, 'required', 'string', 'min:2', 'max:80'];

        return ['name_en' => $rule, 'name_bn' => $rule];
    }

    /** @return array<string, list<mixed>> */
    private function areaRules(): array
    {
        return ['coordinator_id' => ['nullable', 'integer', function (string $attribute, mixed $value, \Closure $fail): void {
            if (! User::query()->role(Role::AreaCoordinator->value)->whereKey($value)->exists()) {
                $fail(__('validation.exists', ['attribute' => __('validation.attributes.coordinator_id')]));
            }
        }]];
    }

    /** @return array<string, list<mixed>> */
    private function categoryRules(): array
    {
        return [
            'credentials_en' => ['nullable', 'string', 'max:160'],
            'credentials_bn' => ['nullable', 'string', 'max:160'],
            'mode' => ['sometimes', Rule::in(Category::MODES)],
            'status' => ['sometimes', Rule::in(Category::STATUSES)],
        ];
    }

    /**
     * @template T of Area|Category
     *
     * @param  class-string<T>  $model
     * @param  array<string, mixed>  $data
     * @return T
     */
    private function create(string $model, array $data): Model
    {
        $parent = isset($data['parent_id']) ? $model::findOrFail($data['parent_id']) : null;
        $kind = $model::CHILD_KIND[$parent->kind ?? ''] ?? throw ValidationException::withMessages([
            'parent_id' => __('validation.exists', ['attribute' => 'parent']),
        ]);
        $slug = Str::slug($data['name_en']) ?: $kind;

        if ($model::where('slug', $slug)->exists()) {
            $slug .= '-'.Str::lower(Str::random(4));
        }

        return DB::transaction(function () use ($model, $data, $kind, $slug): Model {
            $item = $model::create([
                ...$data,
                'kind' => $kind,
                'slug' => $slug,
                'sort' => 1 + (int) $model::where('parent_id', $data['parent_id'] ?? null)->max('sort'),
            ]);
            AuditLog::record(Str::lower(class_basename($model)).'.created', $item, ['name' => $item->name_en]);

            return $item;
        });
    }

    /** @param array<string, mixed> $data */
    private function save(Model $item, array $data, string $action): Response
    {
        $before = $item->only(array_keys($data));
        $item->fill($data);
        $changed = array_keys($item->getDirty());

        if ($changed !== []) {
            DB::transaction(function () use ($item, $before, $changed, $action): void {
                $item->save();
                AuditLog::record($action, $item, [
                    'from' => array_intersect_key($before, array_flip($changed)),
                    'to' => $item->only($changed),
                ]);
            });
        }

        return response()->noContent();
    }
}
