<?php

namespace App\Http\Requests;

use App\Domain\Accounts\Support\PhoneNumber;
use App\Domain\Accounts\Support\WithoutContact;
use App\Models\Area;
use App\Models\Category;
use App\Models\TutorProfile;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Used by guardians on the website and by staff who take a phone call. */
class RequirementRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'subject_ids' => ['required', 'array', 'max:8'],
            'subject_ids.*' => ['integer', 'distinct', Rule::in(Category::query()->openSkills()->pluck('id'))],
            'class_level_id' => ['nullable', 'integer', 'exists:class_levels,id'],
            'curriculum_id' => ['nullable', 'integer', 'exists:curricula,id'],
            'student_gender' => ['required', Rule::in(['female', 'male'])],
            'mode' => ['required', Rule::in(['home', 'online'])],
            'area_id' => ['nullable', 'required_if:mode,home', 'integer', Rule::exists('areas', 'id')->whereNot('kind', Area::CITY)],
            'landmark' => ['nullable', 'string', 'max:120', new WithoutContact],
            'days' => ['required', 'array', 'max:7'],
            'days.*' => ['integer', 'between:0,6', 'distinct'],
            'slot' => ['required', Rule::in(TutorProfile::SLOTS)],
            'tutor_gender' => ['nullable', Rule::in(['female', 'male'])],
            'salary_minor' => ['required', 'integer', 'between:50000,100000000'],
            'start_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today', 'before:+1 year'],
            'relation' => ['required', Rule::in(['mother', 'father', 'other'])],
            'note' => ['nullable', 'string', 'max:500', new WithoutContact],
        ];
    }

    /** @return array{phone: string, name: string} */
    public function caller(): array
    {
        $caller = $this->validate([
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'phone' => ['required', 'string', 'max:30', function (string $attribute, mixed $value, Closure $fail): void {
                $phone = PhoneNumber::normalize($value);

                if ($phone === null || ! PhoneNumber::isBangladeshi($phone)) {
                    $fail(__('validation.phone_bd'));
                }
            }],
        ]);

        return ['name' => $caller['name'], 'phone' => (string) PhoneNumber::normalize($caller['phone'])];
    }
}
