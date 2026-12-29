<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Payments\Account;
use App\Domain\Payments\Enums\PaymentMethod;
use App\Domain\Payments\Ledger;
use App\Domain\Payments\Payouts;
use App\Domain\Settings\Settings;
use App\Http\Controllers\Controller;
use App\Models\Payout;
use App\Models\PayoutAccount;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** What a teacher or a consultant earned, and where the money goes. */
class EarningsController extends Controller
{
    private const array METHODS = [PaymentMethod::Bkash, PaymentMethod::Nagad, PaymentMethod::Bank];

    public function show(Request $request, Settings $settings, Ledger $ledger): JsonResponse
    {
        $user = $request->user();
        $account = PayoutAccount::firstWhere('user_id', $user->id);
        $income = array_column(Account::income(), 'value');
        $months = DB::table('ledger_entries as mine')->join('ledger_journals as journal', 'journal.id', '=', 'mine.journal_id')
            ->where('mine.account', Account::TeacherShare)->where('mine.user_id', $user->id)->where('mine.currency', 'BDT')->where('journal.kind', '!=', 'payout')
            ->selectRaw("date_format(date_add(journal.created_at, interval 6 hour), '%Y-%m') as month, -sum(mine.amount_minor) as net_minor")
            ->groupBy('month')->orderByDesc('month')->limit(12)->get();
        $fees = DB::table('ledger_entries as cut')->join('ledger_journals as journal', 'journal.id', '=', 'cut.journal_id')
            ->whereIn('cut.account', $income)->whereExists(fn ($query) => $query->selectRaw('1')->from('ledger_entries as mine')
            ->whereColumn('mine.journal_id', 'journal.id')->where('mine.account', Account::TeacherShare)->where('mine.user_id', $user->id))
            ->selectRaw("date_format(date_add(journal.created_at, interval 6 hour), '%Y-%m') as month, -sum(cut.amount_minor) as fee_minor")
            ->groupBy('month')->pluck('fee_minor', 'month');

        return response()->json(['data' => [
            'waiting_minor' => max(0, -$ledger->balance(Account::TeacherShare, userId: $user->id)),
            'payout_day' => $settings->get('classes.payout_day'),
            'months' => $months->map(fn (object $row): array => [
                'month' => $row->month, 'net_minor' => (int) $row->net_minor, 'fee_minor' => (int) ($fees[$row->month] ?? 0),
            ]),
            'payouts' => Payout::with('batch')->where('user_id', $user->id)->latest('id')->limit(24)->get()->map(fn (Payout $payout): array => [
                ...$payout->only(['id', 'amount_minor', 'status', 'hold_reason', 'method', 'sent_at']),
                'reference' => $payout->reference(), 'day' => $payout->batch->day, 'number' => PayoutAccount::mask($payout->number),
            ]),
            'account' => $account === null ? null : [
                ...$account->only(['method', 'name', 'bank_name', 'branch', 'routing', 'updated_at']), 'number' => PayoutAccount::mask($account->number),
            ],
        ]]);
    }

    /** Asks for the password: whoever changes this gets the money. */
    public function saveAccount(Request $request, Payouts $payouts): Response
    {
        $bank = $request->input('method') === PaymentMethod::Bank->value;
        $data = $request->validate([
            'method' => ['required', Rule::enum(PaymentMethod::class)->only(self::METHODS)],
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'number' => ['required', 'string', $bank ? 'regex:/^[0-9 -]{6,34}$/' : 'regex:/^01[3-9]\d{8}$/'],
            'bank_name' => [Rule::requiredIf($bank), 'nullable', 'string', 'max:100'],
            'branch' => ['nullable', 'string', 'max:100'],
            'routing' => [Rule::requiredIf($bank), 'nullable', 'digits:9'],
            'password' => ['required', 'string', 'current_password:web'],
        ]);
        unset($data['password']);
        $payouts->saveAccount($request->user(), $data);

        return response()->noContent();
    }
}
