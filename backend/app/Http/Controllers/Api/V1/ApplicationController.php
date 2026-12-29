<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Matching\Applications;
use App\Http\Controllers\Controller;
use App\Models\Application;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** What the guardian and the tutor can both do after a shortlist. */
class ApplicationController extends Controller
{
    public function __construct(private readonly Applications $applications) {}

    public function phone(Request $request, int $application): JsonResponse
    {
        return response()->json(['data' => [
            'phone' => $this->applications->reveal($this->find($request, $application), $request->user()),
        ]]);
    }

    public function proposeDemo(Request $request, int $application): Response
    {
        $data = $request->validate(['starts_at' => ['required', 'date_format:Y-m-d\TH:i', 'after:now', 'before:+60 days']]);
        // The form sends the time in Bangladesh.
        $this->applications->proposeDemo(
            $this->find($request, $application), $request->user(),
            CarbonImmutable::parse($data['starts_at'], 'Asia/Dhaka')->utc(),
        );

        return response()->noContent();
    }

    public function answerDemo(Request $request, int $application): Response
    {
        $accept = $request->validate(['accept' => ['required', 'boolean']])['accept'];
        $this->applications->answerDemo($this->find($request, $application), $request->user(), (bool) $accept);

        return response()->noContent();
    }

    private function find(Request $request, int $id): Application
    {
        $me = $request->user()->id;

        return Application::with(['requirement.guardian', 'tutorProfile.user'])
            ->where(fn (Builder $either) => $either
                ->whereHas('requirement', fn (Builder $mine) => $mine->where('guardian_id', $me))
                ->orWhereHas('tutorProfile', fn (Builder $mine) => $mine->where('user_id', $me)))
            ->findOrFail($id);
    }
}
