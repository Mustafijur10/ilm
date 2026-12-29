<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Accounts\Enums\OtpPurpose;
use App\Domain\Accounts\OtpChallenge;
use App\Domain\Accounts\Support\AnyPhone;
use App\Domain\Accounts\Support\PhoneNumber;
use App\Domain\Classes\Enrolments;
use App\Domain\Classes\Enums\Audience;
use App\Domain\Settings\Settings;
use App\Http\Controllers\Controller;
use App\Http\Resources\ClassroomResource;
use App\Models\Category;
use App\Models\Classroom;
use App\Models\Enrolment;
use App\Models\Order;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** The public side of online classes. */
class ClassroomController extends Controller
{
    private const int PER_PAGE = 12;

    public function index(Request $request, Settings $settings): JsonResponse
    {
        $data = $request->validate([
            'category' => ['nullable', 'string', 'max:80'],
            'level' => ['nullable', 'integer'],
            'audience' => ['nullable', Rule::enum(Audience::class)],
            'sort' => ['nullable', Rule::in(['popular', 'soon', 'price'])],
        ]);
        $open = Classroom::public()->withTaken()->with(ClassroomResource::RELATIONS);
        $page = $open->clone()
            ->when($data['category'] ?? null, fn (Builder $query, string $slug) => $query->whereHas('subject.parent.parent', fn (Builder $top) => $top->where('slug', $slug)))
            ->when($data['level'] ?? null, fn (Builder $query, int|string $level) => $query->where('class_level_id', $level))
            ->when($data['audience'] ?? null, fn (Builder $query, string $audience) => $query->where('audience', $audience));

        match ($data['sort'] ?? 'popular') {
            'soon' => $page->orderByDesc('starts_on'),
            'price' => $page->orderBy('fee_minor'),
            default => $page->orderByDesc('taken'),
        };
        $page = $page->latest('id')->paginate(self::PER_PAGE);

        return response()->json([
            'data' => ClassroomResource::collection($page->getCollection()),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
            // Only categories that have a classroom, so no choice leads to an empty page.
            'categories' => Category::where('kind', 'category')
                ->whereHas('children.children', fn (Builder $skill) => $skill->whereIn('id', Classroom::public()->select('category_id')))
                ->orderBy('sort')->get()->map(fn (Category $category): array => ['slug' => $category->slug, 'name' => $category->name()]),
            'rules' => $this->rules($settings),
        ]);
    }

    public function show(string $slug, Settings $settings): JsonResponse
    {
        $classroom = Classroom::public()->withTaken()->with(ClassroomResource::RELATIONS)->where('slug', $slug)->firstOrFail();

        return response()->json(['data' => [
            ...(new ClassroomResource($classroom))->resolve(),
            'next_lesson' => $classroom->sessions()->ahead()->first()?->starts_at,
            'rules' => $this->rules($settings),
        ]]);
    }

    /** Visitors confirm their phone first; the rest happens in OtpController. */
    public function join(Request $request, string $slug, OtpChallenge $otp, Enrolments $enrolments): JsonResponse
    {
        $classroom = Classroom::public()->where('slug', $slug)->firstOrFail();
        $user = $request->user('sanctum');
        $data = $request->validate([
            'student_name' => ['required', 'string', 'min:2', 'max:100'],
            'class_level_id' => ['nullable', 'integer', 'exists:class_levels,id'],
            'gender' => [Rule::requiredIf($classroom->audience !== Audience::Mixed), 'nullable', Rule::in(['female', 'male'])],
            'trial' => ['required', 'boolean'],
            'terms' => ['accepted'],
            ...($user !== null ? [] : [
                'phone' => ['required', 'string', new AnyPhone],
                'email' => ['nullable', 'string', 'email', 'max:190'],
                'guardian_phone' => ['nullable', 'string', new AnyPhone],
            ]),
        ]);

        if ($user !== null) {
            [$enrolment, $order] = $enrolments->join($user, $classroom, $data, $request->boolean('trial'));

            return response()->json(['data' => ['next' => 'open', 'path' => self::nextPage($enrolment, $order)]]);
        }

        $phone = (string) PhoneNumber::normalize($data['phone']);
        $otp->start(OtpPurpose::Join, $phone, $phone, [
            ...collect($data)->except(['phone', 'terms'])->all(),
            'email' => isset($data['email']) ? Str::lower($data['email']) : null,
            'guardian_phone' => PhoneNumber::normalize($data['guardian_phone'] ?? null),
            'classroom_id' => $classroom->id,
            'locale' => app()->getLocale(),
        ]);

        return response()->json(['data' => ['next' => 'verify']]);
    }

    public function joinWaitlist(Request $request, string $slug): Response
    {
        $data = $request->validate(['phone' => ['required', 'string', new AnyPhone]]);
        Classroom::public()->where('slug', $slug)->firstOrFail()->waitlist()->firstOrCreate(
            ['phone' => PhoneNumber::normalize($data['phone'])], ['locale' => app()->getLocale()],
        );

        return response()->noContent(201);
    }

    public static function nextPage(Enrolment $enrolment, ?Order $order): string
    {
        return $order === null ? "/student/classes/{$enrolment->id}" : "/checkout/{$order->reference}";
    }

    /** @return array<string, int> */
    private function rules(Settings $settings): array
    {
        return collect($settings->group('classes'))->only(['teacher_percent', 'trial_lessons', 'hold_minutes', 'refund_days', 'refund_lessons', 'listing_fee_minor'])->all();
    }
}
