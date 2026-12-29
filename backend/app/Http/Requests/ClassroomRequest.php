<?php

namespace App\Http\Requests;

use App\Domain\Accounts\Support\WithoutContact;
use App\Domain\Classes\Enums\Audience;
use App\Models\Category;
use App\Models\Enrolment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ClassroomRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'min:5', 'max:120', new WithoutContact],
            'about' => ['nullable', 'string', 'max:3000', new WithoutContact],
            'category_id' => ['required', 'integer', Rule::in(Category::query()->openSkills()->pluck('id')->all())],
            'class_level_id' => ['nullable', 'integer', 'exists:class_levels,id'],
            'audience' => ['required', Rule::enum(Audience::class)],
            'is_recorded' => ['boolean'],
            'seats' => ['required', 'integer', 'between:1,100'],
            'fee_minor' => ['required', 'integer', 'between:10000,5000000'],
            'starts_on' => ['required', 'date_format:Y-m-d', ...($this->isMethod('post') ? ['after_or_equal:'.Enrolment::today()->toDateString()] : [])],
            'chapters' => ['nullable', 'integer', 'between:1,200'],
            'chapters_done' => ['integer', 'between:0,200', ...($this->filled('chapters') ? ['lte:chapters'] : [])],
            'times' => ['required', 'array', 'min:1', 'max:14'],
            'times.*.weekday' => ['required', 'integer', 'between:0,6'],
            'times.*.starts_at' => ['required', 'date_format:H:i'],
            'times.*.minutes' => ['required', 'integer', 'between:20,240'],
        ];
    }

    protected function passedValidation(): void
    {
        $times = collect($this->input('times'))->map(fn (array $time): string => "{$time['weekday']} {$time['starts_at']}");

        if ($times->duplicates()->isNotEmpty()) {
            throw ValidationException::withMessages(['times' => __('validation.distinct', ['attribute' => 'times'])]);
        }
    }
}
