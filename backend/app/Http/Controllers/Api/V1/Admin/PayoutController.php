<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Payments\Enums\PayoutStatus;
use App\Domain\Payments\Payouts;
use App\Domain\Settings\Settings;
use App\Http\Controllers\Controller;
use App\Http\Csv;
use App\Models\AuditLog;
use App\Models\Payout;
use App\Models\PayoutAccount;
use App\Models\PayoutBatch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PayoutController extends Controller
{
    public function __construct(private readonly Payouts $payouts) {}

    public function index(Request $request, Settings $settings): JsonResponse
    {
        $batches = PayoutBatch::withCount('payouts')->withSum('payouts', 'amount_minor')->latest('day')->limit(24)->get();
        $batch = $batches->firstWhere('id', $request->integer('batch')) ?? $batches->first();
        $payouts = $batch?->payouts()->with('user.roles')->orderByDesc('amount_minor')->get() ?? collect();
        $accounts = PayoutAccount::whereIn('user_id', $payouts->pluck('user_id'))->get()->keyBy('user_id');

        return response()->json(['data' => [
            'payout_day' => $settings->get('classes.payout_day'),
            'batch' => $batch?->id,
            'batches' => $batches->map(fn (PayoutBatch $row): array => [
                ...$row->only(['id', 'day', 'approved_at']), 'people' => $row->payouts_count, 'amount_minor' => (int) $row->payouts_sum_amount_minor,
            ]),
            'payouts' => $payouts->map(function (Payout $payout) use ($accounts): array {
                $account = $payout->method === null ? $accounts[$payout->user_id] ?? null : $payout;

                return [
                    ...$payout->only(['id', 'amount_minor', 'status', 'hold_reason', 'sent_at']),
                    'reference' => $payout->reference(), 'name' => $payout->user->name, 'role' => $payout->user->role(),
                    'method' => $account?->method, 'bank_name' => $account?->bank_name, 'number' => PayoutAccount::mask($account?->number),
                    'account_changed_at' => $accounts[$payout->user_id]->updated_at ?? null,
                ];
            }),
        ]]);
    }

    public function approve(PayoutBatch $batch): Response
    {
        $this->payouts->approve($batch);

        return response()->noContent();
    }

    /** The list for the bank and the wallets, with full numbers. */
    public function file(PayoutBatch $batch): StreamedResponse
    {
        AuditLog::record('payouts.file_downloaded', $batch);
        $rows = $batch->payouts()->where('status', PayoutStatus::Approved)->orderBy('id')->get()->map(fn (Payout $payout): array => [
            $payout->reference(), $payout->name, $payout->method->value, $payout->number, $payout->bank_name, $payout->branch, $payout->routing, Csv::money($payout->amount_minor),
        ]);

        return Csv::download("ilm-payouts-{$batch->day->toDateString()}.csv", ['Reference', 'Name', 'Method', 'Number', 'Bank', 'Branch', 'Routing', 'Amount BDT'], $rows);
    }

    public function allSent(PayoutBatch $batch): Response
    {
        $batch->payouts()->where('status', PayoutStatus::Approved)->get()->each($this->payouts->markSent(...));

        return response()->noContent();
    }

    public function sent(Payout $payout): Response
    {
        $this->payouts->markSent($payout);

        return response()->noContent();
    }

    public function hold(Request $request, Payout $payout): Response
    {
        $this->payouts->hold($payout, $request->validate(['reason' => ['required', 'string', 'max:300']])['reason']);

        return response()->noContent();
    }

    public function release(Payout $payout): Response
    {
        $this->payouts->release($payout);

        return response()->noContent();
    }
}
