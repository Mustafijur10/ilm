<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Accounts\Enums\OtpPurpose;
use App\Domain\Accounts\OtpChallenge;
use App\Domain\Accounts\Support\AnyPhone;
use App\Domain\Accounts\Support\PhoneNumber;
use App\Domain\Consultancy\Bookings;
use App\Domain\Consultancy\Slots;
use App\Domain\Settings\Settings;
use App\Http\Controllers\Controller;
use App\Models\Consultant;
use App\Models\ConsultBooking;
use App\Models\ConsultCategory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Finding and booking an expert. */
class ConsultancyController extends Controller
{
    public function __construct(private readonly Slots $slots) {}

    public function categories(Settings $settings): JsonResponse
    {
        $locale = app()->getLocale();
        $public = fn ($query) => $query->public();

        return response()->json([
            'data' => ConsultCategory::where('is_active', true)->withCount(['consultants' => $public])->withMin(['consultants' => $public], 'fee_minor')
                ->orderBy('sort')->orderBy('id')->get()->map(fn (ConsultCategory $category): array => [
                    ...$category->only(['id', 'slug', 'is_featured', 'is_private']), 'name' => $category->name(), 'body' => $category->getAttribute("body_{$locale}"),
                    'experts' => (int) $category->getAttribute('consultants_count'), 'from_minor' => $category->getAttribute('consultants_min_fee_minor'),
                ]),
            'rules' => ['cancel_hours' => $settings->get('consult.cancel_hours'), 'hold_minutes' => $settings->get('consult.hold_minutes')],
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'category' => ['nullable', 'string', 'max:60'], 'gender' => ['nullable', Rule::in(['female', 'male'])],
            'language' => ['nullable', Rule::in(Consultant::LANGUAGES)], 'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $page = Consultant::public()->with(['user', 'category', 'times', 'daysOff'])
            ->when($data['category'] ?? null, fn ($query, string $slug) => $query->whereRelation('category', 'slug', $slug))
            ->when($data['gender'] ?? null, fn ($query, string $gender) => $query->whereRelation('user', 'gender', $gender))
            ->when($data['language'] ?? null, fn ($query, string $language) => $query->whereJsonContains('languages', $language))
            ->withCount(['bookings as sessions' => fn ($query) => $query->where('status', 'completed')])
            ->orderByRaw('rating is null')->orderByDesc('rating')->orderBy('id')->paginate(12);

        return response()->json([
            'data' => $page->getCollection()->map($this->card(...)),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage()],
        ]);
    }

    public function show(Request $request, string $slug): JsonResponse
    {
        $consultant = $this->find($slug);

        return response()->json(['data' => [
            ...$this->card($consultant), 'about' => $consultant->about, 'modes' => $consultant->modes, 'is_private' => $consultant->category->is_private,
            'kinds' => array_map(fn (array $kind): array => [...$kind, 'slots' => $this->slots->free($consultant, $kind['minutes'])], $this->slots->kinds($consultant, $request->user('sanctum'))),
        ]]);
    }

    /** Visitors confirm their phone first; the rest happens in OtpController. */
    public function book(Request $request, string $slug, Bookings $bookings, OtpChallenge $otp): JsonResponse
    {
        $consultant = $this->find($slug);
        $user = $request->user('sanctum');
        $data = $request->validate([
            'kind' => ['required', Rule::in(ConsultBooking::KINDS)], 'mode' => ['required', Rule::in(Consultant::MODES)],
            'starts_at' => ['required', 'date'], 'topic' => ['nullable', 'string', 'max:1000'], 'terms' => ['accepted'],
            ...($user !== null ? [] : [
                'name' => ['required', 'string', 'min:2', 'max:100'], 'phone' => ['required', 'string', new AnyPhone], 'email' => ['nullable', 'string', 'email', 'max:190'],
            ]),
        ]);

        if ($user !== null) {
            return response()->json(['data' => ['next' => 'open', 'path' => '/checkout/'.$bookings->book($user, $consultant, $data)->reference]]);
        }

        $phone = (string) PhoneNumber::normalize($data['phone']);
        $otp->start(OtpPurpose::Join, $phone, $phone, [
            ...collect($data)->only(['kind', 'mode', 'starts_at', 'name'])->all(),
            // The code form keeps this in the session until the phone is confirmed.
            'topic' => isset($data['topic']) ? encrypt($data['topic']) : null,
            'email' => isset($data['email']) ? Str::lower($data['email']) : null, 'consultant_id' => $consultant->id, 'locale' => app()->getLocale(),
        ]);

        return response()->json(['data' => ['next' => 'verify']]);
    }

    private function find(string $slug): Consultant
    {
        return Consultant::public()->with(['user', 'category', 'times', 'daysOff'])
            ->withCount(['bookings as sessions' => fn ($query) => $query->where('status', 'completed')])->where('slug', $slug)->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function card(Consultant $consultant): array
    {
        return [
            ...$consultant->only(['id', 'slug', 'title', 'focus', 'languages', 'fee_minor', 'minutes', 'rating', 'review_count']),
            'name' => $consultant->user->name, 'gender' => $consultant->user->gender, 'category' => $consultant->category->name(), 'category_slug' => $consultant->category->slug,
            'proof' => $consultant->category->proof, 'sessions' => (int) $consultant->getAttribute('sessions'),
            'next_free' => $this->slots->free($consultant, $consultant->minutes, 1)[0] ?? null,
        ];
    }
}
