<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Domain\Accounts\MyData;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

/** People may take their data with them or end their account. Staff accounts belong to the company. */
class MyDataController extends Controller
{
    public function show(Request $request, MyData $data): JsonResponse
    {
        abort_if($request->user()->isStaff(), 403);

        return response()->json($data->copy($request->user()), headers: [
            'Content-Disposition' => 'attachment; filename="ilm-my-data.json"',
            'Cache-Control' => 'no-store, private',
        ], options: JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public function destroy(Request $request, MyData $data): Response
    {
        $user = $request->user();
        abort_if($user->isStaff(), 403);
        $request->validate(['password' => ['required', 'string', 'current_password:web']]);

        $data->erase($user);
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }
}
