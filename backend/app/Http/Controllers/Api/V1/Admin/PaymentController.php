<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Payments\Checkout;
use App\Domain\Payments\Enums\PaymentMethod;
use App\Domain\Payments\Enums\PaymentStatus;
use App\Domain\Payments\Enums\RefundStatus;
use App\Domain\Payments\Refunds;
use App\Domain\Settings\Settings;
use App\Domain\Tutors\TutorVerification;
use App\Http\Controllers\Controller;
use App\Integrations\Payments\Gateways;
use App\Models\AuditLog;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\Settlement;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PaymentController extends Controller
{
    private const array SHOWN = [PaymentStatus::Paid, PaymentStatus::Checking, PaymentStatus::Failed, PaymentStatus::Started];

    public function index(Request $request): JsonResponse
    {
        $page = $this->filtered($request)->with('order.user.roles')->latest('id')->paginate(25);
        $today = now('Asia/Dhaka')->startOfDay()->utc();
        $paidToday = Payment::where('status', PaymentStatus::Paid)->where('paid_at', '>=', $today)->where('currency', 'BDT');
        $online = Payment::whereIn('method', ['bkash', 'nagad', 'card'])->where('created_at', '>=', now()->subDays(30));
        $done = $online->clone()->whereIn('status', [PaymentStatus::Paid, PaymentStatus::Failed, PaymentStatus::Expired])->count();

        return response()->json([
            'data' => $page->getCollection()->map($this->row(...)),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
            'stats' => [
                'today_minor' => (int) $paidToday->clone()->sum('amount_minor'),
                'today_count' => $paidToday->clone()->count(),
                'success_percent' => $done === 0 ? null
                    : (int) round(100 * $online->clone()->where('status', PaymentStatus::Paid)->count() / $done),
                'checking' => Payment::where('status', PaymentStatus::Checking)->count(),
                'refunds' => Refund::where('status', RefundStatus::Open)->count(),
                'refunds_to_send' => Refund::where('status', RefundStatus::Approved)->count(),
            ],
        ]);
    }

    /** Opens in Excel, with Bangla names intact. */
    public function export(Request $request): StreamedResponse
    {
        AuditLog::record('payments.exported');
        $payments = $this->filtered($request)->with('order.user')->orderBy('id');

        return response()->streamDownload(function () use ($payments): void {
            $file = fopen('php://output', 'w');
            fwrite($file, "\xEF\xBB\xBF");
            fputcsv($file, ['Time', 'Order', 'Payer', 'For', 'Method', 'Amount', 'Currency', 'Gateway fee', 'Status', 'Transaction'], escape: '');

            foreach ($payments->lazyById(500) as $payment) {
                fputcsv($file, array_map($this->cell(...), [
                    ($payment->paid_at ?? $payment->created_at)->setTimezone('Asia/Dhaka')->format('Y-m-d H:i'),
                    $payment->order->reference, $payment->order->user->name, $payment->order->title_en, $payment->method->value,
                    number_format($payment->amount_minor / 100, 2, '.', ''), $payment->currency,
                    number_format($payment->fee_minor / 100, 2, '.', ''), $payment->status->value,
                    $payment->gateway_transaction ?? $payment->bank_reference,
                ]), escape: '');
            }

            fclose($file);
        }, 'ilm-payments-'.now('Asia/Dhaka')->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Bank transfers that wait for a look at the bank statement. */
    public function checking(): JsonResponse
    {
        return response()->json(['data' => Payment::where('status', PaymentStatus::Checking)->with('order.user.roles')
            ->oldest('id')->limit(100)->get()->map($this->row(...))]);
    }

    public function decide(Request $request, Payment $payment, Checkout $checkout): Response
    {
        $received = $request->validate(['received' => ['required', 'boolean']])['received'];
        $received ? $checkout->confirmBank($payment) : $checkout->rejectBank($payment);

        return response()->noContent();
    }

    public function slip(Payment $payment): StreamedResponse
    {
        abort_if($payment->slip_path === null, 404);
        AuditLog::record('payment.slip_viewed', $payment);

        return Storage::disk(TutorVerification::DISK)->response($payment->slip_path, "slip-{$payment->order->reference}", [
            'Content-Type' => $payment->slip_mime, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'",
        ]);
    }

    public function cash(Order $order, Checkout $checkout): Response
    {
        $checkout->takeCash($order);

        return response()->noContent();
    }

    public function refunds(): JsonResponse
    {
        $page = Refund::with(['payment', 'order.user.roles'])
            ->orderByRaw("field(status, 'open', 'approved') = 0")->orderByRaw("field(status, 'open', 'approved')")->latest('id')->paginate(25);

        return response()->json([
            'data' => $page->getCollection()->map(fn (Refund $refund): array => [
                ...$refund->only(['id', 'amount_minor', 'reason', 'note', 'answer', 'status', 'gateway_reference', 'created_at']),
                'reference' => $refund->reference(),
                'currency' => $refund->payment->currency,
                'method' => $refund->payment->method,
                'most_minor' => $refund->order->total_minor - $refund->order->refunded_minor,
                ...$this->about($refund->order),
            ]),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage()],
        ]);
    }

    /** Staff start a refund for a payer who called. It still needs its decision. */
    public function startRefund(Request $request, Order $order, Refunds $refunds): Response
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:500']]);
        $refunds->request($order, 'by_staff', $data['note']);

        return response()->noContent();
    }

    public function decideRefund(Request $request, Refund $refund, Refunds $refunds): Response
    {
        $data = $request->validate([
            'approve' => ['required', 'boolean'],
            'amount_minor' => ['nullable', 'integer', 'min:1'],
            'answer' => ['nullable', 'required_if:approve,false', 'string', 'max:500'],
        ]);
        $data['approve']
            ? $refunds->approve($refund, isset($data['amount_minor']) ? (int) $data['amount_minor'] : null)
            : $refunds->decline($refund, $data['answer']);

        return response()->noContent();
    }

    /** For refunds that staff sent in the gateway's own panel or by bank. */
    public function refundSent(Request $request, Refund $refund, Refunds $refunds): Response
    {
        $refunds->markSent($refund, $request->validate(['reference' => ['required', 'string', 'max:120']])['reference']);
        AuditLog::record('refund.sent_by_hand', $refund);

        return response()->noContent();
    }

    public function gateways(Gateways $gateways, Settings $settings): JsonResponse
    {
        $month = now('Asia/Dhaka')->startOfMonth()->utc();
        $sums = Payment::where('status', PaymentStatus::Paid)->where('paid_at', '>=', $month)->where('currency', 'BDT')
            ->selectRaw('method, sum(amount_minor) as amount, sum(fee_minor) as fees, count(*) as payments')
            ->groupBy('method')->toBase()->get()->keyBy('method');
        $checking = Payment::where('status', PaymentStatus::Checking)->count();

        return response()->json(['data' => array_map(function (PaymentMethod $method) use ($sums, $gateways, $settings, $checking): array {
            $last = $method->isOnline() ? Settlement::where('method', $method)->latest('day')->first() : null;

            return [
                'method' => $method,
                'online' => $method->isOnline(),
                'ready' => $gateways->isReady($method),
                'test' => $method->isOnline() && config('ilm.payments.driver') === 'test',
                'amount_minor' => (int) ($sums[$method->value]->amount ?? 0),
                'fees_minor' => (int) ($sums[$method->value]->fees ?? 0),
                'payments' => (int) ($sums[$method->value]->payments ?? 0),
                'fee_basis_points' => $method->isOnline() ? $settings->get("payments.{$method->value}_fee_basis_points") : null,
                'waiting' => $method === PaymentMethod::Bank ? $checking : 0,
                'last' => $last?->only(['day', 'payments', 'mismatches', 'to_check']),
            ];
        }, PaymentMethod::cases())]);
    }

    public function coupons(): JsonResponse
    {
        return response()->json(['data' => Coupon::latest('id')->limit(100)->get()
            ->map->only(['id', 'code', 'percent', 'amount_minor', 'max_uses', 'used', 'ends_at', 'is_active'])]);
    }

    public function storeCoupon(Request $request): Response
    {
        $request->merge(['code' => mb_strtoupper(trim((string) $request->input('code')))]);
        $coupon = Coupon::create($request->validate([
            'code' => ['required', 'string', 'min:4', 'max:30', 'regex:/^[A-Z0-9-]+$/', 'unique:coupons,code'],
            'percent' => ['nullable', 'required_without:amount_minor', 'prohibits:amount_minor', 'integer', 'between:1,100'],
            'amount_minor' => ['nullable', 'required_without:percent', 'integer', 'between:100,10000000'],
            'max_uses' => ['nullable', 'integer', 'between:1,1000000'],
            'ends_at' => ['nullable', 'date_format:Y-m-d', 'after:today'],
        ]));
        AuditLog::record('coupon.created', $coupon, $coupon->only(['code', 'percent', 'amount_minor']));

        return response()->noContent(201);
    }

    public function updateCoupon(Request $request, Coupon $coupon): Response
    {
        $coupon->update($request->validate(['is_active' => ['required', 'boolean']]));
        AuditLog::record('coupon.updated', $coupon, ['is_active' => $coupon->is_active]);

        return response()->noContent();
    }

    /** @return Builder<Payment> */
    private function filtered(Request $request): Builder
    {
        $data = $request->validate([
            'status' => ['nullable', Rule::in(['paid', 'checking', 'failed', 'started'])],
            'method' => ['nullable', Rule::enum(PaymentMethod::class)],
            'search' => ['nullable', 'string', 'max:60'],
        ]);

        return Payment::query()->whereIn('status', self::SHOWN)
            ->when($data['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
            ->when($data['method'] ?? null, fn (Builder $query, string $method) => $query->where('method', $method))
            ->when($data['search'] ?? null, fn (Builder $query, string $text) => $query->where(fn (Builder $any) => $any
                ->where('gateway_transaction', $text)->orWhere('bank_reference', $text)
                ->orWhereRelation('order', 'reference', $text)
                ->orWhereHas('order.user', fn (Builder $user) => $user->where('name', 'like', '%'.addcslashes($text, '%_\\').'%'))));
    }

    /** @return array<string, mixed> */
    private function row(Payment $payment): array
    {
        return [
            ...$payment->only([
                'key', 'method', 'amount_minor', 'fee_minor', 'currency', 'status', 'failure', 'gateway_transaction', 'bank_reference', 'created_at', 'paid_at',
            ]),
            'has_slip' => $payment->slip_path !== null,
            ...$this->about($payment->order),
        ];
    }

    /** @return array<string, mixed> */
    private function about(Order $order): array
    {
        return [
            'order' => $order->reference,
            'order_status' => $order->status,
            'kind' => $order->kind,
            'title' => $order->title(),
            'details' => $order->details(),
            'payer' => $order->user->name,
            'payer_role' => $order->user->role(),
        ];
    }

    /** Stops spreadsheets from running a name that looks like a formula. */
    private function cell(?string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', (string) $value) ? "'{$value}" : (string) $value;
    }
}
