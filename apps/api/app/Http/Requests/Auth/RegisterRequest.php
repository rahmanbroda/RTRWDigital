<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\Support\PhoneNumber;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('username'))) {
            $this->merge(['username' => trim($this->input('username'))]);
        }

        if (is_string($this->input('phone'))) {
            $trimmed = trim($this->input('phone'));
            $this->merge(['phone' => $trimmed === '' ? null : $trimmed]);
        }

        if (is_string($this->input('claimant_name'))) {
            $this->merge(['claimant_name' => trim($this->input('claimant_name'))]);
        }

        foreach (['kk_number', 'claimant_nik'] as $field) {
            if (is_string($this->input($field))) {
                $this->merge([$field => trim($this->input($field))]);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $minLength = max(8, (int) config('auth.login.min_password_length', 8));

        return [
            'username' => ['required', 'string', 'min:3', 'max:60', 'regex:/^[A-Za-z0-9._-]+$/', Rule::unique('users', 'username')],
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
            'password' => ['required', 'string', 'confirmed', Password::min($minLength)],
            'claim_type' => ['required', 'string', Rule::in(['existing', 'new_household'])],
            'kk_number' => ['required', 'string', 'regex:/^[0-9]{16}$/D'],
            'claimant_nik' => ['required', 'string', 'regex:/^[0-9]{16}$/D'],
            'claimant_name' => ['required', 'string', 'max:160'],
            'requested_rt_id' => ['required', 'integer', 'min:1', 'exists:rts,id'],
            'requested_house_id' => ['nullable', 'integer', 'min:1', 'exists:houses,id'],
            'proposed_address' => ['nullable', 'string', 'max:1000'],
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
            'password.confirmed' => 'Konfirmasi kata sandi tidak cocok.',
            'claim_type.in' => 'Jenis klaim tidak dikenal.',
            'kk_number.regex' => 'Nomor KK harus 16 digit angka.',
            'claimant_nik.regex' => 'NIK harus 16 digit angka.',
            'requested_rt_id.exists' => 'RT yang dipilih tidak ditemukan.',
            'requested_house_id.exists' => 'Rumah yang dipilih tidak ditemukan.',
        ];
    }
}
