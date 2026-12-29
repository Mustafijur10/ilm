<?php

namespace App\Http\Requests;

use App\Domain\Accounts\Enums\Role;
use App\Domain\Accounts\Support\PhoneNumber;
use App\Domain\Settings\Settings;
use App\Models\Area;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class RegisterRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $email = $this->input('email');

        $this->merge(['email' => is_string($email) ? Str::lower(trim($email)) ?: null : $email]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'role' => ['required', Rule::enum(Role::class)->only(Role::SELF_REGISTER)],
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'phone' => ['required', 'string', 'max:30', function (string $attribute, mixed $value, Closure $fail): void {
                $phone = PhoneNumber::normalize($value);

                if ($phone === null) {
                    $fail(__('validation.phone'));
                } elseif ($this->input('role') !== Role::Family->value && ! PhoneNumber::isBangladeshi($phone)) {
                    $fail(__('validation.phone_bd'));
                }
            }],
            'email' => [app(Settings::class)->get('registration.require_email') ? 'required' : 'nullable', 'string', 'email', 'max:190', 'unique:users,email'],
            'abroad' => ['boolean'],
            'area_id' => ['nullable', Rule::requiredIf($this->input('role') !== Role::Consultant->value && ! $this->boolean('abroad')), 'integer', Rule::exists('areas', 'id')->whereNot('kind', Area::CITY)],
            'gender' => ['nullable', 'required_if:role,tutor', Rule::in(['female', 'male'])],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
            'terms' => ['accepted'],
        ];
    }

    public function phone(): string
    {
        return (string) PhoneNumber::normalize($this->validated('phone'));
    }

    /**
     * Safe to keep in the session until the phone number is confirmed.
     *
     * @return array<string, mixed>
     */
    public function account(): array
    {
        $data = $this->safe()->only(['role', 'name', 'email', 'area_id', 'gender']);

        return [
            ...$data,
            'area_id' => $this->boolean('abroad') ? null : ($data['area_id'] ?? null),
            'gender' => $data['role'] === Role::Tutor->value ? $data['gender'] : null,
            'password' => Hash::make($this->validated('password')),
            'locale' => app()->getLocale(),
        ];
    }
}
