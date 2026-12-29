<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Accounts\Enums\Role;
use App\Domain\Growth\Referrals;
use App\Domain\Settings\Settings;
use App\Http\Controllers\Controller;
use App\Models\Credit;
use App\Models\Referral;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/** Inviting others, and saying no to offers. */
class ReferralController extends Controller
{
    public function show(Request $request, Referrals $referrals, Settings $settings): JsonResponse
    {
        $user = $request->user();
        abort_if(in_array($user->role(), Role::STAFF, true), 403);
        $asCredit = ! in_array($user->role(), [Role::Tutor, Role::Consultant], true);

        return response()->json(['data' => [
            'link' => config('ilm.site_url').'/?ref='.$referrals->codeOf($user),
            'as_credit' => $asCredit,
            'reward_minor' => $settings->get($asCredit ? 'referrals.guardian_credit_minor' : 'referrals.tutor_reward_minor'),
            'credit_minor' => $asCredit ? Credit::balanceOf($user) : null,
            'earned_minor' => (int) Referral::where('referrer_id', $user->id)->sum('reward_minor'),
            // First names only: they did not agree to more.
            'people' => Referral::with('user')->where('referrer_id', $user->id)->latest('id')->limit(100)->get()->map(fn (Referral $referral): array => [
                'id' => $referral->id, 'name' => Str::before($referral->user->name, ' '), 'joined_at' => $referral->created_at, 'reward_minor' => $referral->reward_minor,
            ]),
        ]]);
    }

    public function offers(Request $request): Response
    {
        $request->user()->update($request->validate(['offers_by_sms' => ['required', 'boolean']]));

        return response()->noContent();
    }
}
