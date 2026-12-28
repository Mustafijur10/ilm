<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Throwable;

class HealthController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $database = $this->databaseWorks();

        return response()->json([
            'data' => [
                'status' => $database ? 'ok' : 'degraded',
                'checks' => ['database' => $database],
            ],
        ], $database ? 200 : 503);
    }

    private function databaseWorks(): bool
    {
        try {
            DB::select('select 1');

            return true;
        } catch (Throwable $exception) {
            report($exception);

            return false;
        }
    }
}
