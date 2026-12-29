<?php

namespace App\Http\Controllers\Api\V1\Consultant;

use App\Domain\Accounts\Support\WithoutContact;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Models\Consultant;
use App\Models\ConsultantCredential;
use App\Models\ConsultCategory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** Experts describe themselves, show their papers and say when they have time. */
class ProfileController extends Controller
{
    public const string DISK = 'local';

    private const int MOST_FILES = 6;

    public function show(Request $request): JsonResponse
    {
        $consultant = Consultant::for($request->user())->load(['credentials', 'times', 'daysOff']);

        return response()->json(['data' => [
            ...$consultant->only(['slug', 'consult_category_id', 'title', 'focus', 'about', 'languages', 'modes', 'fee_minor', 'minutes', 'status', 'staff_note']),
            'gender' => $request->user()->gender,
            'credentials' => $consultant->credentials->map->only(['id', 'kind', 'title', 'number', 'mime']),
            'times' => $consultant->times->map(fn ($time): array => ['weekday' => $time->weekday, 'starts_at' => substr($time->starts_at, 0, 5), 'ends_at' => substr($time->ends_at, 0, 5)]),
            'days_off' => $consultant->daysOff->map(fn ($row): string => substr((string) $row->day, 0, 10))->filter(fn (string $day): bool => $day >= now('Asia/Dhaka')->toDateString())->values(),
            'categories' => ConsultCategory::where('is_active', true)->orderBy('sort')->get()->map(fn (ConsultCategory $category): array => [
                ...$category->only(['id', 'proof', 'commission_percent']), 'name' => $category->name(),
            ]),
        ]]);
    }

    /** Fees and texts can change at any time; another subject is checked again. */
    public function update(Request $request): Response
    {
        $data = $request->validate([
            'consult_category_id' => ['required', 'integer', Rule::exists('consult_categories', 'id')->where('is_active', true)],
            'gender' => ['required', Rule::in(['female', 'male'])],
            'title' => ['required', 'string', 'min:3', 'max:100', new WithoutContact],
            'focus' => ['required', 'string', 'min:3', 'max:160', new WithoutContact],
            'about' => ['required', 'string', 'min:20', 'max:1500', new WithoutContact],
            'languages' => ['required', 'array', 'min:1'], 'languages.*' => ['distinct', Rule::in(Consultant::LANGUAGES)],
            'modes' => ['required', 'array', 'min:1'], 'modes.*' => ['distinct', Rule::in(Consultant::MODES)],
            'fee_minor' => ['required', 'integer', 'between:10000,2000000'],
            'minutes' => ['required', 'integer', Rule::in([30, 40, 45, 50, 60])],
        ]);
        $user = $request->user();
        DB::transaction(function () use ($user, $data): void {
            $consultant = Consultant::lockForUpdate()->findOrFail(Consultant::for($user)->id);
            $user->update(['gender' => $data['gender']]);
            unset($data['gender']);
            $again = in_array($consultant->status, ['verified', 'paused'], true) && $consultant->consult_category_id !== $data['consult_category_id'];
            $consultant->update([...$data, ...($again ? ['status' => 'review', 'submitted_at' => now()] : [])]);
        });

        return response()->noContent();
    }

    public function updateTimes(Request $request): Response
    {
        $data = $request->validate([
            'times' => ['present', 'array', 'max:21'],
            'times.*.weekday' => ['required', 'integer', 'between:0,6'],
            'times.*.starts_at' => ['required', 'date_format:H:i'],
            'times.*.ends_at' => ['required', 'date_format:H:i', 'after:times.*.starts_at'],
            'days_off' => ['present', 'array', 'max:60'],
            'days_off.*' => ['required', 'date_format:Y-m-d', 'distinct'],
        ], ['times.*.ends_at.after' => __('validation.ends_after')]);
        DB::transaction(function () use ($request, $data): void {
            $consultant = Consultant::lockForUpdate()->findOrFail(Consultant::for($request->user())->id);
            $consultant->times()->delete();
            $consultant->times()->createMany($data['times']);
            $consultant->daysOff()->delete();
            $consultant->daysOff()->createMany(array_map(fn (string $day): array => ['day' => $day], $data['days_off']));
        });

        return response()->noContent();
    }

    public function upload(Request $request): JsonResponse
    {
        $consultant = Consultant::for($request->user());
        $data = $request->validate([
            'kind' => ['required', Rule::in(ConsultantCredential::KINDS)], 'title' => ['required', 'string', 'min:3', 'max:120'],
            'number' => ['nullable', 'string', 'max:60'], 'file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:'.config('ilm.documents.max_kb', 10240)],
        ]);

        if ($consultant->credentials()->count() >= self::MOST_FILES) {
            throw new ApiException('too_many_files', 409);
        }

        $file = $request->file('file');
        $credential = $consultant->credentials()->create([
            'kind' => $data['kind'], 'title' => $data['title'], 'number' => $data['number'] ?? null,
            'path' => $file->store("consultants/{$consultant->id}", self::DISK), 'mime' => $file->getMimeType(), 'size' => $file->getSize(),
        ]);
        // A verified expert stays bookable; staff see the new paper in the profile.
        $consultant->touch();

        return response()->json(['data' => ['id' => $credential->id]], 201);
    }

    public function removeCredential(Request $request, ConsultantCredential $credential): Response
    {
        abort_unless($credential->consultant->user_id === $request->user()->id, 404);

        if (in_array($credential->consultant->status, ['review', 'verified', 'paused'], true)) {
            throw new ApiException('verification_closed', 409);
        }

        $credential->delete();
        Storage::disk(self::DISK)->delete($credential->path);

        return response()->noContent();
    }

    public function submit(Request $request): Response
    {
        $consultant = Consultant::for($request->user())->load('category');

        if ($consultant->fee_minor === null || $consultant->category === null || $consultant->times()->doesntExist()) {
            throw new ApiException('consult_profile_incomplete', 409);
        }

        $proof = $consultant->category->proof;

        if ($consultant->credentials()->when($proof !== 'none', fn ($query) => $query->where('kind', $proof))->doesntExist()) {
            throw new ApiException('documents_incomplete', 409);
        }

        if (Consultant::whereKey($consultant->id)->whereIn('status', ['draft', 'returned'])->update(['status' => 'review', 'submitted_at' => now()]) === 0) {
            throw new ApiException('verification_closed', 409);
        }

        return response()->noContent();
    }
}
