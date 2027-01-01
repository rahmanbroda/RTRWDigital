<?php

declare(strict_types=1);

namespace App\Http\Requests\Account;

use App\Support\PhoneNumber;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateHouseholdAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        foreach (['username', 'email'] as $field) {
            if (is_string($this->input($field))) {
                $value = trim($this->input($field));
                $this->merge([$field => $value === '' ? null : $value]);
            }
        }

        if (is_string($this->input('phone'))) {
            $value = trim($this->input('phone'));
            $this->merge(['phone' => $value === '' ? null : $value]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'username' => ['nullable', 'string', 'min:3', 'max:60', 'regex:/^[A-Za-z0-9._-]+$/', Rule::unique('users', 'username')],
            'phone' => [
                'nullable',
                'string',
                'max:40',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if ($value !== null && PhoneNumber::normalize((string) $value) === null) {
                        $fail('Format nomor HP tidak valid.');
                    }
                },
            ],
            'email' => ['nullable', 'string', 'email', 'max:190', Rule::unique('users', 'email')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'username.regex' => 'Username hanya boleh berisi huruf, angka, titik, garis bawah, dan tanda hubung.',
            'username.unique' => 'Username sudah digunakan.',
            'email.unique' => 'Email sudah digunakan.',
        ];
    }
}
