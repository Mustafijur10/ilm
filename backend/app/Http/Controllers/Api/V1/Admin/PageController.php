<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Content\Bilingual;
use App\Domain\Content\SafeImage;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\ContentItem;
use App\Models\Page;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PageController extends Controller
{
    /** Addresses that belong to the website itself. */
    private const array RESERVED = [
        'admin', 'academy', 'account', 'api', 'checkout', 'classes', 'consultancy', 'consultant', 'design-system', 'family', 'forgot-password',
        'guardian', 'login', 'notifications', 'post-requirement', 'register', 'report', 'reset-password', 'set-password', 'student', 'teach',
        'teacher', 'tutor', 'tutors', 'verify',
    ];

    public function index(): JsonResponse
    {
        return response()->json(['data' => [
            'pages' => Page::orderBy('id')->get()->map(fn (Page $page): array => [
                ...$page->only(['id', 'slug', 'kind', 'in_footer']),
                'title' => Bilingual::say(($page->draft ?? $page->live)['title']),
                'is_live' => $page->live !== null,
                'has_draft' => $page->draft !== null,
            ]),
            'items' => ContentItem::query()->selectRaw('kind, count(*) as total')->groupBy('kind')->pluck('total', 'kind'),
        ]]);
    }

    public function show(int $page): JsonResponse
    {
        $page = Page::with('editor:id,name')->findOrFail($page);
        $content = $page->draft ?? $page->live;

        return response()->json(['data' => [
            ...$page->only(['id', 'slug', 'kind', 'in_footer', 'published_at', 'updated_at']),
            'editor' => $page->editor?->name,
            'is_live' => $page->live !== null,
            'has_draft' => $page->draft !== null,
            'content' => $content,
            'share_image_url' => SafeImage::url($content['share_image']),
        ]]);
    }

    /** The page as visitors would see it after publishing. */
    public function preview(int $page): JsonResponse
    {
        $page = Page::findOrFail($page);

        return response()->json(['data' => $page->read($page->draft ?? $page->live)]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            ...Bilingual::rules('title', 120, required: true),
            'slug' => ['required', 'string', 'max:80', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/', Rule::notIn(self::RESERVED), 'unique:pages,slug'],
        ]);
        $empty = ['en' => null, 'bn' => null];
        $page = Page::create([
            'slug' => $data['slug'], 'kind' => Page::CUSTOM, 'updated_by' => $request->user()->id,
            'draft' => ['title' => $data['title'], 'intro' => $empty, 'meta_title' => $empty, 'meta_description' => $empty, 'share_image' => null, 'sections' => []],
        ]);
        AuditLog::record('page.created', $page);

        return response()->json(['data' => ['id' => $page->id]], 201);
    }

    /** Saves a draft, and with "publish" shows it to everyone. */
    public function update(Request $request, int $page): Response
    {
        $page = Page::findOrFail($page);
        $data = $request->validate([
            ...Bilingual::rules('content.title', 120, required: true),
            ...Bilingual::rules('content.intro', 600),
            ...Bilingual::rules('content.meta_title', 80),
            ...Bilingual::rules('content.meta_description', 200),
            'content.share_image' => ['present', 'nullable', 'regex:/^[a-z0-9]{40}\.jpg$/'],
            'content.sections' => ['present', 'array', 'max:40'],
            'content.sections.*' => ['array:block,visible,title,text'],
            'content.sections.*.block' => ['present', 'nullable', Rule::in($page->blocks())],
            'content.sections.*.visible' => ['required', 'boolean'],
            ...Bilingual::rules('content.sections.*.title', 160),
            ...Bilingual::rules('content.sections.*.text', 8000),
            'in_footer' => ['required', 'boolean'],
            'publish' => ['required', 'boolean'],
        ]);
        $content = $data['content'];
        $blocks = array_values(array_filter(array_column($content['sections'], 'block')));

        // A designed part may move or be hidden, but not disappear or show twice.
        if (count($blocks) !== count($page->blocks()) || array_diff($page->blocks(), $blocks) !== []) {
            throw ValidationException::withMessages(['content.sections' => __('validation.page_blocks')]);
        }

        foreach ($content['sections'] as $number => $section) {
            $content['sections'][$number]['visible'] = (bool) $section['visible'];
        }

        DB::transaction(function () use ($page, $request, $content, $data): void {
            $publish = (bool) $data['publish'];
            $page->update([
                'updated_by' => $request->user()->id,
                ...($publish
                    ? ['live' => $content, 'draft' => null, 'published_at' => now(), 'in_footer' => $page->kind === Page::BUILT_IN ? false : $data['in_footer']]
                    : ['draft' => $content]),
            ]);

            if ($publish) {
                AuditLog::record('page.published', $page);
            }
        });

        return response()->noContent();
    }

    /** Goes back to what visitors see now. */
    public function discard(int $page): Response
    {
        Page::whereNotNull('live')->findOrFail($page)->update(['draft' => null]);

        return response()->noContent();
    }

    public function destroy(int $page): Response
    {
        $page = Page::findOrFail($page);

        if ($page->kind !== Page::CUSTOM) {
            throw new ApiException('page_needed', 409);
        }

        AuditLog::record('page.deleted', $page, ['slug' => $page->slug]);
        $page->delete();

        return response()->noContent();
    }

    /** Pictures for pages, banners and people, cut to the size they are shown in. */
    public function image(Request $request): JsonResponse
    {
        $data = $request->validate([
            'image' => ['required', ...SafeImage::RULES],
            'use' => ['required', Rule::in(['banner', 'banner_mobile', 'share', 'person'])],
        ]);
        [$width, $height] = match ($data['use']) {
            'banner' => [1920, 640],
            'banner_mobile' => [750, 900],
            'share' => [1200, 630],
            'person' => [480, 480],
        };
        $name = SafeImage::publish($request->file('image'), 'image', $width, $height);

        return response()->json(['data' => ['name' => $name, 'url' => SafeImage::url($name)]], 201);
    }

    public function items(string $kind): JsonResponse
    {
        abort_unless(isset(ContentItem::FIELDS[$kind]), 404);

        return response()->json(['data' => ContentItem::where('kind', $kind)->orderBy('sort')->orderBy('id')->get()->map(fn (ContentItem $item): array => [
            ...$item->only(['id', 'group', 'content', 'image', 'is_visible']), 'image_url' => SafeImage::url($item->image),
        ])]);
    }

    public function storeItem(Request $request, string $kind): JsonResponse
    {
        abort_unless(isset(ContentItem::FIELDS[$kind]), 404);
        $item = ContentItem::create([
            ...$this->itemData($request, $kind), 'kind' => $kind, 'sort' => 1 + (int) ContentItem::where('kind', $kind)->max('sort'),
        ]);
        AuditLog::record("{$kind}.created", $item);

        return response()->json(['data' => ['id' => $item->id]], 201);
    }

    public function updateItem(Request $request, int $item): Response
    {
        $item = ContentItem::findOrFail($item);
        $item->update($this->itemData($request, $item->kind));
        AuditLog::record("{$item->kind}.updated", $item);

        return response()->noContent();
    }

    public function destroyItem(int $item): Response
    {
        $item = ContentItem::findOrFail($item);
        AuditLog::record("{$item->kind}.deleted", $item, ['content' => $item->content]);
        $item->delete();

        return response()->noContent();
    }

    /** Puts every item of a kind in this order. */
    public function sortItems(Request $request, string $kind): Response
    {
        $ids = $request->validate(['ids' => ['required', 'array', 'max:200'], 'ids.*' => ['integer', 'distinct']])['ids'];

        DB::transaction(function () use ($ids, $kind): void {
            foreach ($ids as $sort => $id) {
                ContentItem::where('kind', $kind)->whereKey($id)->update(['sort' => $sort]);
            }
        });

        return response()->noContent();
    }

    /** @return array<string, mixed> */
    private function itemData(Request $request, string $kind): array
    {
        $texts = [];

        foreach (ContentItem::FIELDS[$kind] as $field => $max) {
            $texts += Bilingual::rules("content.{$field}", $max, required: true);
        }

        $groups = ContentItem::GROUPS[$kind];

        return $request->validate([
            ...$texts,
            'group' => $groups === [] ? ['prohibited'] : ['required', Rule::in($groups)],
            'image' => ['nullable', 'regex:/^[a-z0-9]{40}\.jpg$/'],
            'is_visible' => ['required', 'boolean'],
        ]);
    }
}
