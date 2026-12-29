<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Accounts\FirstLogin;
use App\Domain\Accounts\Support\AnyPhone;
use App\Domain\Accounts\Support\PhoneNumber;
use App\Domain\Consultancy\Bookings;
use App\Domain\Notifications\NoticeEvent;
use App\Domain\Notifications\Notifier;
use App\Domain\Payments\Account;
use App\Domain\Payments\Enums\OrderKind;
use App\Domain\Payments\Enums\PaymentStatus;
use App\Domain\Payments\Refunds;
use App\Exceptions\ApiException;
use App\Http\Controllers\Api\V1\Consultant\ProfileController;
use App\Http\Controllers\Controller;
use App\Http\Csv;
use App\Models\AuditLog;
use App\Models\Consultant;
use App\Models\ConsultantCredential;
use App\Models\ConsultBooking;
use App\Models\ConsultCategory;
use App\Models\ConsultDispute;
use App\Models\LedgerEntry;
use App\Models\Payment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Staff see who meets whom and when, never what it is about. */
class ConsultancyController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $month = CarbonImmutable::now('Asia/Dhaka')->startOfMonth()->utc();
        $over = ConsultBooking::where('starts_at', '>=', $month)->whereIn('status', ['completed', 'no_show', 'expert_missed']);
        $all = $over->clone()->count();
        $page = $this->filtered($request)->with(['consultant.user', 'user', 'category'])->latest('starts_at')->paginate(25);

        return response()->json([
            'data' => $page->getCollection()->map($this->line(...)),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage()],
            'stats' => [
                'sessions' => $over->clone()->where('status', 'completed')->count(),
                'paid_minor' => (int) Payment::where('status', PaymentStatus::Paid)->where('paid_at', '>=', $month)->whereRelation('order', 'kind', OrderKind::Consultation)->sum('amount_minor'),
                'commission_minor' => -(int) LedgerEntry::where('account', Account::ConsultIncome)->whereRelation('journal', 'created_at', '>=', $month)->sum('amount_minor'),
                'review' => Consultant::where('status', 'review')->count(),
                'no_show_percent' => $all === 0 ? null : round(100 * $over->clone()->where('status', '!=', 'completed')->count() / $all, 1),
            ],
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        AuditLog::record('consult.exported', null);

        return Csv::download('consultations-'.now('Asia/Dhaka')->toDateString().'.csv', ['Booking', 'Client', 'Category', 'Consultant', 'Time (Dhaka)', 'Fee', 'Status'], (function () use ($request) {
            foreach ($this->filtered($request)->with(['consultant.user', 'user', 'category'])->lazyById(500) as $booking) {
                yield [
                    $booking->reference(), $this->client($booking) ?? 'Private client', $booking->category->name_en, $booking->consultant->user->name,
                    $booking->starts_at->setTimezone('Asia/Dhaka')->format('Y-m-d H:i'), Csv::money($booking->price_minor), $booking->status,
                ];
            }
        })());
    }

    public function consultants(Request $request): JsonResponse
    {
        $data = $request->validate(['status' => ['nullable', Rule::in(['draft', 'review', 'returned', 'verified', 'paused'])], 'search' => ['nullable', 'string', 'max:60'], 'page' => ['nullable', 'integer']]);
        $page = Consultant::with(['user', 'category', 'credentials'])->withCount(['bookings as sessions' => fn ($query) => $query->where('status', 'completed')])
            ->when($data['status'] ?? null, fn ($query, string $status) => $query->where('status', $status))
            ->when($data['search'] ?? null, fn ($query, string $search) => $query->whereHas('user', fn ($user) => $user->whereLike('name', "%{$search}%")->orWhereLike('phone', "%{$search}%")))
            ->orderByRaw("status = 'review' desc")->latest('id')->paginate(25);

        return response()->json(['data' => $page->getCollection()->map($this->person(...)), 'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage()]]);
    }

    public function consultant(Consultant $consultant): JsonResponse
    {
        $consultant->loadCount(['bookings as sessions' => fn ($query) => $query->where('status', 'completed')]);

        return response()->json(['data' => [
            ...$this->person($consultant), ...$consultant->only(['focus', 'about', 'languages', 'modes', 'fee_minor', 'minutes', 'staff_note', 'submitted_at', 'verified_at']),
            'phone' => $consultant->user->phone, 'email' => $consultant->user->email, 'gender' => $consultant->user->gender,
            'warnings' => ConsultDispute::where('warned', true)->whereRelation('booking', 'consultant_id', $consultant->id)->count(),
        ]]);
    }

    /** Staff add an expert, who gets a login by SMS and fills in the rest. */
    public function store(Request $request, FirstLogin $logins): JsonResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'min:2', 'max:100'], 'phone' => ['required', 'string', new AnyPhone], 'locale' => ['required', Rule::in(['en', 'bn'])]]);
        $phone = (string) PhoneNumber::normalize($data['phone']);

        if (User::where('phone', $phone)->exists()) {
            throw new ApiException('phone_other_account', 409);
        }

        $consultant = DB::transaction(function () use ($phone, $data, $logins): Consultant {
            $user = $logins->createConsultant($phone, ['name' => $data['name'], 'locale' => $data['locale']]);
            $logins->send($user, null);

            return Consultant::for($user);
        });

        return response()->json(['data' => ['id' => $consultant->id]], 201);
    }

    public function decide(Request $request, Consultant $consultant, Notifier $notifier): Response
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['verified', 'returned', 'paused'])], 'staff_note' => [Rule::requiredIf($request->input('status') === 'returned'), 'nullable', 'string', 'max:500'],
        ]);
        $from = ['verified' => ['review', 'paused'], 'returned' => ['review'], 'paused' => ['verified']][$data['status']];
        DB::transaction(function () use ($consultant, $data, $from, $notifier): void {
            $changed = Consultant::whereKey($consultant->id)->whereIn('status', $from)->update([
                'status' => $data['status'], 'staff_note' => $data['staff_note'] ?? null, ...($data['status'] === 'verified' ? ['verified_at' => now()] : []),
            ]);

            if ($changed === 0) {
                throw new ApiException('verification_closed', 409);
            }

            AuditLog::record("consultant.{$data['status']}", $consultant);
            $notifier->send($consultant->user, match ($data['status']) {
                'verified' => NoticeEvent::ConsultantVerified, 'returned' => NoticeEvent::ConsultantReturned, default => NoticeEvent::ConsultantPaused
            });
        });

        return response()->noContent();
    }

    public function credential(ConsultantCredential $credential): StreamedResponse
    {
        abort_unless(Storage::disk(ProfileController::DISK)->exists($credential->path), 404);
        AuditLog::record('consultant.credential_viewed', $credential);

        return Storage::disk(ProfileController::DISK)->response($credential->path, $credential->kind, [
            'Content-Type' => $credential->mime, 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'".($credential->mime === 'application/pdf' ? '' : '; sandbox'),
        ]);
    }

    public function disputes(Bookings $bookings): JsonResponse
    {
        return response()->json(['data' => ConsultDispute::with(['booking.consultant.user', 'booking.user', 'booking.category'])->orderByRaw("status = 'open' desc")->latest('id')->limit(100)->get()
            ->map(fn (ConsultDispute $dispute): array => [
                ...$dispute->only(['id', 'from_expert', 'reason', 'detail', 'status', 'warned', 'answer', 'created_at']), 'booking' => $this->line($dispute->booking),
                // Did both come? This decides most cases.
                ...$dispute->booking->only(['client_joined_at', 'expert_joined_at']),
                'left_minor' => ($order = $bookings->order($dispute->booking))->total_minor - $order->refunded_minor,
            ])]);
    }

    public function decideDispute(Request $request, ConsultDispute $dispute, Bookings $bookings, Refunds $refunds): Response
    {
        $data = $request->validate(['refund_minor' => ['nullable', 'integer', 'min:100'], 'warn' => ['required', 'boolean'], 'answer' => ['required', 'string', 'max:500']]);
        $bookings->decide($dispute, $data['refund_minor'] ?? null, $data['warn'], $data['answer'], $refunds);

        return response()->noContent();
    }

    public function categories(): JsonResponse
    {
        return response()->json(['data' => ConsultCategory::withCount(['consultants' => fn ($query) => $query->where('status', 'verified')])
            ->withMin('consultants', 'fee_minor')->withMax('consultants', 'fee_minor')->orderBy('sort')->orderBy('id')->get()]);
    }

    public function saveCategory(Request $request, ?ConsultCategory $category = null): Response
    {
        $text = fn (int $max): array => ['string', "max:{$max}"];
        $data = $request->validate([
            'name_en' => ['required', ...$text(80)], 'name_bn' => ['required', ...$text(80)], 'body_en' => ['nullable', ...$text(300)], 'body_bn' => ['nullable', ...$text(300)],
            'proof' => ['required', Rule::in(ConsultCategory::PROOFS)], 'commission_percent' => ['required', 'integer', 'between:0,50'],
            ...array_fill_keys(['is_private', 'is_featured', 'is_active'], ['required', 'boolean']),
        ]);

        if ($category === null) {
            $data['slug'] = (Str::slug($data['name_en']) ?: 'category').'-'.Str::lower(Str::random(4));
            $data['sort'] = (int) ConsultCategory::max('sort') + 1;
        }

        $category ??= new ConsultCategory;
        $category->fill($data)->save();
        // Sessions that are booked keep the commission they were booked with.
        AuditLog::record('consult_category.saved', $category, ['commission' => $data['commission_percent']]);

        return response()->noContent();
    }

    /** @return Builder<ConsultBooking> */
    private function filtered(Request $request): Builder
    {
        $data = $request->validate([
            'status' => ['nullable', Rule::in(['confirmed', 'completed', 'no_show', 'expert_missed', 'cancelled'])], 'search' => ['nullable', 'string', 'max:60'], 'page' => ['nullable', 'integer'],
        ]);

        return ConsultBooking::query()->whereNot('status', 'held')->whereNot(fn ($query) => $query->where('status', 'cancelled')->whereNotNull('held_until'))
            ->when($data['status'] ?? null, fn ($query, string $status) => $query->where('status', $status))
            // Clients of private categories cannot be found by name.
            ->when($data['search'] ?? null, fn ($query, string $search) => $query->where(fn ($either) => $either
                ->where('id', (int) preg_replace('/\D/', '', $search) - 1000)
                ->orWhereHas('consultant.user', fn ($user) => $user->whereLike('name', "%{$search}%"))
                ->orWhere(fn ($client) => $client->whereRelation('category', 'is_private', false)->whereHas('user', fn ($user) => $user->whereLike('name', "%{$search}%")))));
    }

    /** @return array<string, mixed> */
    private function line(ConsultBooking $booking): array
    {
        return [
            ...$booking->only(['id', 'kind', 'mode', 'starts_at', 'minutes', 'price_minor', 'status', 'moved_from', 'cancelled_by']),
            'reference' => $booking->reference(), 'category' => $booking->category->name(), 'client' => $this->client($booking),
            'consultant' => ['id' => $booking->consultant_id, 'name' => $booking->consultant->user->name, 'title' => $booking->consultant->title],
        ];
    }

    /** Null is a private client. */
    private function client(ConsultBooking $booking): ?string
    {
        return $booking->category->is_private ? null : $booking->user->name;
    }

    /** @return array<string, mixed> */
    private function person(Consultant $consultant): array
    {
        return [
            ...$consultant->only(['id', 'slug', 'title', 'status', 'rating', 'review_count']), 'name' => $consultant->user->name, 'sessions' => (int) $consultant->getAttribute('sessions'),
            'category' => $consultant->category?->name(), 'proof' => $consultant->category?->proof,
            'credentials' => $consultant->credentials->map->only(['id', 'kind', 'title', 'number', 'mime']),
        ];
    }
}
