<?php

namespace App\Http\Controllers\Api\V1\Tutor;

use App\Domain\Accounts\Support\PhoneNumber;
use App\Domain\Accounts\Support\WithoutContact;
use App\Domain\Content\SafeImage;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Resources\TutorProfileResource;
use App\Models\Area;
use App\Models\Category;
use App\Models\TutorProfile;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProfileController extends Controller
{
    private const int MAX_REFERENCES = 4;

    public function show(Request $request): TutorProfileResource
    {
        return new TutorProfileResource(TutorProfile::for($request->user())->load(TutorProfileResource::RELATIONS));
    }

    public function updateBasics(Request $request): Response
    {
        $data = $request->validate([
            'headline' => ['nullable', 'string', 'max:120', new WithoutContact],
            'about' => ['required', 'string', 'min:40', 'max:1500', new WithoutContact],
            'institution' => ['required', 'string', 'max:120', new WithoutContact],
            'qualification' => ['nullable', 'string', 'max:120', new WithoutContact],
            'experience_years' => ['required', 'integer', 'between:0,60'],
            'teach_mode' => ['required', Rule::in(Category::MODES)],
            'is_school_teacher' => ['required', 'boolean'],
            'declaration' => ['required_if_accepted:is_school_teacher', 'boolean'],
        ]);
        $profile = TutorProfile::for($request->user());

        if ($request->boolean('is_school_teacher') && ! $request->boolean('declaration')) {
            throw ValidationException::withMessages(['declaration' => __('validation.accepted')]);
        }

        // Someone verified for online teaching needs reference calls before entering homes.
        if ($profile->level >= 2
            && ! $profile->teachesInHomes()
            && $data['teach_mode'] !== 'online'
            && $profile->references()->whereNotNull('called_at')->count() < 2) {
            throw new ApiException('references_not_called', 409);
        }

        unset($data['declaration']);
        $profile->update([
            ...$data,
            'declaration_signed_at' => $data['is_school_teacher'] ? ($profile->declaration_signed_at ?? now()) : null,
        ]);

        return response()->noContent();
    }

    public function updateSubjects(Request $request): Response
    {
        $profile = TutorProfile::for($request->user());
        // A subject the tutor already has stays valid after its category closes.
        $allowed = Category::query()->openSkills()->pluck('id')->merge($profile->subjects()->pluck('category_id'));
        $subjects = $request->validate([
            'subjects' => ['present', 'array', 'max:15'],
            'subjects.*.category_id' => ['required', 'integer', 'distinct', Rule::in($allowed)],
            'subjects.*.salary_minor' => ['nullable', 'integer', 'between:50000,100000000'],
            'subjects.*.class_level_ids' => ['present', 'array'],
            'subjects.*.class_level_ids.*' => ['integer', 'exists:class_levels,id'],
            'subjects.*.curriculum_ids' => ['present', 'array'],
            'subjects.*.curriculum_ids.*' => ['integer', 'exists:curricula,id'],
        ])['subjects'];

        DB::transaction(function () use ($profile, $subjects): void {
            $profile->subjects()->delete();

            foreach ($subjects as $data) {
                $subject = $profile->subjects()->create([
                    'category_id' => $data['category_id'], 'salary_minor' => $data['salary_minor'] ?? null,
                ]);
                $subject->classLevels()->sync($data['class_level_ids']);
                $subject->curricula()->sync($data['curriculum_ids']);
            }
        });

        return response()->noContent();
    }

    public function updateSchedule(Request $request): Response
    {
        $data = $request->validate([
            'area_ids' => ['present', 'array', 'max:60'],
            'area_ids.*' => ['integer', 'distinct', Rule::exists('areas', 'id')->whereNot('kind', Area::CITY)],
            'availability' => ['present', 'array', 'max:21'],
            'availability.*.weekday' => ['required', 'integer', 'between:0,6'],
            'availability.*.slot' => ['required', Rule::in(TutorProfile::SLOTS)],
        ]);
        $profile = TutorProfile::for($request->user());

        DB::transaction(function () use ($profile, $data): void {
            $profile->areas()->sync($data['area_ids']);
            $profile->availability()->delete();
            $profile->availability()->createMany(
                collect($data['availability'])->unique(fn (array $free): string => "{$free['weekday']}{$free['slot']}"),
            );
        });

        return response()->noContent();
    }

    public function storeReference(Request $request): Response
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'phone' => ['required', 'string', 'max:30'],
            'relation' => ['required', 'string', 'max:80'],
        ]);
        $phone = PhoneNumber::normalize($data['phone']);
        $profile = TutorProfile::for($request->user());

        if ($phone === null || $phone === $request->user()->phone || $profile->references()->where('phone', $phone)->exists()) {
            throw ValidationException::withMessages(['phone' => __('validation.reference_phone')]);
        }

        if ($profile->references()->count() >= self::MAX_REFERENCES) {
            throw new ApiException('too_many_references');
        }

        $profile->references()->create([...$data, 'phone' => $phone]);

        return response()->noContent(201);
    }

    /** People we already called stay on file. */
    public function destroyReference(Request $request, int $reference): Response
    {
        TutorProfile::for($request->user())->references()->whereNull('called_at')->findOrFail($reference)->delete();

        return response()->noContent();
    }

    /** Saved as a new small image, which also removes the place and time hidden in photos. */
    public function updatePhoto(Request $request): Response
    {
        $request->validate(['photo' => ['required', ...SafeImage::RULES]]);
        $profile = TutorProfile::for($request->user());
        $old = $profile->photo;
        $profile->update(['photo' => SafeImage::publish($request->file('photo'), 'photo', 512, 512)]);
        SafeImage::unpublish($old);

        return response()->noContent();
    }
}
