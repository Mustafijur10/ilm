<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Academy\Countries;
use App\Domain\Academy\Trials;
use App\Domain\Accounts\Support\AnyPhone;
use App\Domain\Accounts\Support\PhoneNumber;
use App\Http\Controllers\Controller;
use App\Models\AcademyCourse;
use App\Models\AcademyPlan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The public page of the online academy. */
class AcademyController extends Controller
{
    public function index(): JsonResponse
    {
        $locale = app()->getLocale();

        return response()->json(['data' => [
            'courses' => AcademyCourse::where('is_active', true)->orderBy('sort')->orderBy('id')->get()->map(fn (AcademyCourse $course): array => [
                ...$course->only(['id', 'slug', 'topic']),
                'title' => $course->getAttribute("title_{$locale}"), 'body' => $course->getAttribute("body_{$locale}"), 'ages' => $course->getAttribute("ages_{$locale}"),
            ]),
            'plans' => AcademyPlan::where('is_active', true)->orderBy('sort')->orderBy('id')->get()->map(fn (AcademyPlan $plan): array => [
                ...$plan->only(['id', 'days_per_week', 'classes', 'minutes', 'price_minor', 'is_popular']),
                'name' => $plan->getAttribute("name_{$locale}"), 'features' => $plan->getAttribute("features_{$locale}"),
            ]),
            'zones' => Countries::ZONES,
        ]]);
    }

    public function trial(Request $request, Trials $trials): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'phone' => ['required', 'string', new AnyPhone],
            'email' => ['nullable', 'string', 'email', 'max:190'],
            ...Countries::rules($request->string('country')->value()),
            'academy_course_id' => ['required', 'integer', Rule::exists('academy_courses', 'id')->where('is_active', true)],
            'student_age' => ['required', 'integer', 'between:4,90'],
            'teacher_gender' => ['nullable', Rule::in(['female', 'male'])],
            'message' => ['nullable', 'string', 'max:500'],
        ]);
        $trials->request([...$data, 'phone' => PhoneNumber::normalize($data['phone'])], $request->user('sanctum'));

        return response()->json(['data' => ['ok' => true]], 201);
    }
}
