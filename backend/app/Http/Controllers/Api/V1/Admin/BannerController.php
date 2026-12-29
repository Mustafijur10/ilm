<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Content\Bilingual;
use App\Domain\Content\Links;
use App\Domain\Content\SafeImage;
use App\Domain\Settings\Settings;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Banner;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class BannerController extends Controller
{
    public function index(Settings $settings): JsonResponse
    {
        return response()->json([
            'data' => Banner::orderBy('sort')->orderBy('id')->get()->map(fn (Banner $banner): array => [
                ...$banner->only([
                    'id', 'placement', 'audience', 'is_live', 'content', 'primary_link', 'secondary_link', 'primary_style', 'form', 'overlay', 'image', 'image_mobile',
                ]),
                'starts_on' => $banner->starts_on?->toDateString(),
                'ends_on' => $banner->ends_on?->toDateString(),
                'state' => $banner->state(),
                'image_url' => SafeImage::url($banner->image),
                'image_mobile_url' => SafeImage::url($banner->image_mobile),
            ]),
            'carousel' => $settings->group('carousel'),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->data($request);
        $banner = Banner::create([...$data, 'sort' => 1 + (int) Banner::where('placement', $data['placement'])->max('sort')]);
        AuditLog::record('banner.created', $banner);

        return response()->json(['data' => ['id' => $banner->id]], 201);
    }

    public function update(Request $request, int $banner): Response
    {
        $banner = Banner::findOrFail($banner);
        $banner->update($this->data($request));
        AuditLog::record('banner.updated', $banner, ['live' => $banner->is_live]);

        return response()->noContent();
    }

    public function destroy(int $banner): Response
    {
        $banner = Banner::findOrFail($banner);
        AuditLog::record('banner.deleted', $banner, ['content' => $banner->content]);
        $banner->delete();
        SafeImage::unpublish($banner->image);
        SafeImage::unpublish($banner->image_mobile);

        return response()->noContent();
    }

    public function sort(Request $request): Response
    {
        $ids = $request->validate(['ids' => ['required', 'array', 'max:100'], 'ids.*' => ['integer', 'distinct']])['ids'];

        DB::transaction(function () use ($ids): void {
            foreach ($ids as $sort => $id) {
                Banner::whereKey($id)->update(['sort' => $sort]);
            }
        });

        return response()->noContent();
    }

    /** @return array<string, mixed> */
    private function data(Request $request): array
    {
        $texts = [];

        foreach (Banner::FIELDS as $field => $max) {
            $texts += Bilingual::rules("content.{$field}", $max, required: $field === 'title');
        }

        return $request->validate([
            ...$texts,
            'placement' => ['required', Rule::in(Banner::PLACEMENTS)],
            'audience' => ['required', Rule::in(Banner::AUDIENCES)],
            'is_live' => ['required', 'boolean'],
            'primary_link' => ['nullable', 'string', 'max:200', Links::RULE],
            'secondary_link' => ['nullable', 'string', 'max:200', Links::RULE],
            'primary_style' => ['required', Rule::in(['primary', 'accent', 'dark'])],
            'form' => ['nullable', Rule::in(Banner::FORMS)],
            'overlay' => ['required', 'regex:/^#[0-9a-f]{6}$/'],
            'image' => ['nullable', 'regex:/^[a-z0-9]{40}\.jpg$/'],
            'image_mobile' => ['nullable', 'regex:/^[a-z0-9]{40}\.jpg$/'],
            'starts_on' => ['nullable', 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
        ]);
    }
}
