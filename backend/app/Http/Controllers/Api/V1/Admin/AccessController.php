<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Accounts\Enums\AccountStatus;
use App\Domain\Accounts\Enums\Role;
use App\Domain\Accounts\FirstLogin;
use App\Domain\Accounts\SendLogin;
use App\Domain\Classes\Enums\ClassroomStatus;
use App\Domain\Notifications\MessageStatus;
use App\Domain\Payments\Enums\OrderKind;
use App\Domain\Payments\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\Classroom;
use App\Models\MessageLog;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** Logins of students: they get theirs by SMS after the first payment. */
class AccessController extends Controller
{
    private const string LAST_LOGIN_FAILED = 'exists (select 1 from message_logs m where m.user_id = users.id and m.event = ? and m.status = ?
        and m.id = (select max(l.id) from message_logs l where l.user_id = users.id and l.event = ?))';

    public function index(): JsonResponse
    {
        $students = $this->students();
        $sent = $students->clone()->where('login_sent_at', '>=', now()->subDays(30));
        $set = $sent->clone()->whereNotNull('password_set_at')->count();
        $failed = $this->inState($students->clone(), 'failed');
        $expired = $this->inState($students->clone(), 'expired');
        $transfers = Payment::where('status', PaymentStatus::Checking)->whereRelation('order', 'kind', OrderKind::ClassMonth);
        $review = Classroom::where('status', ClassroomStatus::Review);

        return response()->json(['data' => [
            'stats' => [
                'sent' => $sent->count(),
                'set_percent' => $sent->count() === 0 ? null : (int) round(100 * $set / $sent->count()),
                'failed' => $failed->count(),
                'expired' => $expired->count(),
                'transfers' => $transfers->count(),
                'review' => $review->count(),
            ],
            'failed' => $failed->limit(50)->get()->map($this->row(...)),
            'expired' => $expired->limit(50)->get()->map($this->row(...)),
            'transfers' => $transfers->with('order.user')->oldest('id')->limit(50)->get()->map(fn (Payment $payment): array => [
                ...$payment->only(['key', 'amount_minor', 'bank_reference', 'created_at']),
                'order' => $payment->order->reference, 'title' => $payment->order->title(), 'payer' => $payment->order->user->name,
            ]),
            'review' => $review->with('tutorProfile.user')->oldest('submitted_at')->limit(50)->get()->map(fn (Classroom $classroom): array => [
                ...$classroom->only(['id', 'title', 'submitted_at']), 'teacher' => $classroom->tutorProfile->user->name,
            ]),
            'temporary_hours' => config('ilm.temporary_password_hours'),
        ]]);
    }

    public function accounts(Request $request): JsonResponse
    {
        $data = $request->validate([
            'state' => ['nullable', Rule::in(['set', 'waiting', 'expired', 'failed', 'unpaid'])],
            'search' => ['nullable', 'string', 'max:60'],
        ]);
        $page = $this->inState($this->students(), $data['state'] ?? null)
            ->when($data['search'] ?? null, function (Builder $query, string $text): void {
                $like = '%'.addcslashes($text, '%_\\').'%';
                $query->where(fn (Builder $any) => $any->where('name', 'like', $like)->orWhere('phone', 'like', $like));
            })
            ->with(['enrolments.classroom'])->latest('id')->paginate(25);

        return response()->json([
            'data' => $page->getCollection()->map(fn (User $user): array => [...$this->row($user), 'classes' => $user->enrolments->map(fn ($seat): string => $seat->classroom->title)->unique()->values()]),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    /** The new password goes to the student's own phone. Staff never see it. */
    public function send(User $user, FirstLogin $logins): Response
    {
        abort_unless($user->role() === Role::Student, 404);
        $logins->sendAgain($user, $user->enrolments()->with('classroom')->latest('id')->first()?->classroom->title);

        return response()->noContent();
    }

    /** @return Builder<User> */
    private function students(): Builder
    {
        return User::query()->role(Role::Student, 'web')->whereNot('status', AccountStatus::Closed);
    }

    /**
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    private function inState(Builder $query, ?string $state): Builder
    {
        $waiting = fn (): Builder => $query->where('must_change_password', true);

        return match ($state) {
            'set' => $query->where('must_change_password', false)->whereNotNull('password_set_at'),
            'unpaid' => $query->where('must_change_password', false)->whereNull('password_set_at'),
            'failed' => $waiting()->whereRaw(self::LAST_LOGIN_FAILED, [SendLogin::EVENT, MessageStatus::Failed->value, SendLogin::EVENT]),
            'expired' => $waiting()->where('temporary_password_expires_at', '<', now()),
            'waiting' => $waiting()->where(fn (Builder $any) => $any->whereNull('temporary_password_expires_at')->orWhere('temporary_password_expires_at', '>=', now())),
            default => $query,
        };
    }

    /** @return array<string, mixed> */
    private function row(User $user): array
    {
        $last = MessageLog::where('user_id', $user->id)->where('event', SendLogin::EVENT)->latest('id')->first();

        return [
            ...$user->only(['id', 'name', 'phone', 'login_sent_at', 'created_at']),
            'sms' => $last?->status,
            'state' => match (true) {
                ! $user->must_change_password => $user->password_set_at === null ? 'unpaid' : 'set',
                $last?->status === MessageStatus::Failed => 'failed',
                $user->temporary_password_expires_at?->isPast() ?? false => 'expired',
                default => 'waiting',
            },
        ];
    }
}
