<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Accounts\Support\AnyPhone;
use App\Domain\Accounts\Support\PhoneNumber;
use App\Domain\Content\Bilingual;
use App\Domain\Settings\Settings;
use App\Http\Controllers\Controller;
use App\Models\Banner;
use App\Models\ContactMessage;
use App\Models\ContentItem;
use App\Models\Page;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** Pages, questions and banners that staff write. */
class ContentController extends Controller
{
    /** For the sitemap and the links in the footer. */
    public function pages(): JsonResponse
    {
        return response()->json(['data' => Page::whereNotNull('live')->orderBy('id')->get()->map(fn (Page $page): array => [
            ...$page->only(['slug', 'kind', 'in_footer', 'published_at']),
            'title' => Bilingual::say($page->live['title']),
        ])]);
    }

    public function page(string $slug): JsonResponse
    {
        $page = Page::where('slug', $slug)->whereNotNull('live')->firstOrFail();

        return response()->json(['data' => $page->read($page->live)]);
    }

    public function items(Request $request, string $kind): JsonResponse
    {
        abort_unless(isset(ContentItem::FIELDS[$kind]), 404);
        $group = $request->validate(['group' => ['nullable', 'string', 'max:20']])['group'] ?? null;
        $items = ContentItem::where('kind', $kind)->where('is_visible', true)
            ->when($group, fn ($query) => $query->where('group', $group))
            ->orderBy('sort')->orderBy('id')->get();

        return response()->json(['data' => $items->map->read()]);
    }

    public function banners(Settings $settings): JsonResponse
    {
        $banners = Banner::query()->shown()->get()->groupBy('placement')->map(fn ($group) => $group->map->read());

        return response()->json(['data' => [
            ...array_fill_keys(Banner::PLACEMENTS, []),
            ...$banners->all(),
            'carousel' => $settings->group('carousel'),
        ]]);
    }

    public function contact(Request $request): Response
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'phone' => ['required', new AnyPhone],
            'role' => ['required', Rule::in(ContactMessage::ROLES)],
            'topic' => ['required', Rule::in(ContactMessage::TOPICS)],
            'message' => ['required', 'string', 'min:10', 'max:3000'],
        ]);
        ContactMessage::create([
            ...$data,
            'phone' => PhoneNumber::normalize($data['phone']),
            'user_id' => $request->user('sanctum')?->id,
            'locale' => app()->getLocale(),
        ]);

        return response()->noContent(201);
    }
}
