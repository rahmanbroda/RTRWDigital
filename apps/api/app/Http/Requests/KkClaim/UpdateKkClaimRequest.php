<?php

declare(strict_types=1);

namespace App\Http\Requests\KkClaim;

use Illuminate\Foundation\Http\FormRequest;

class UpdateKkClaimRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        foreach (['kk_number', 'claimant_nik', 'claimant_name'] as $field) {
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
        return [
            'kk_number' => ['required', 'string', 'regex:/^[0-9]{16}$/D'],
            'claimant_nik' => ['required', 'string', 'regex:/^[0-9]{16}$/D'],
            'claimant_name' => ['required', 'string', 'max:160'],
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
            'kk_number.regex' => 'Nomor KK harus 16 digit angka.',
            'claimant_nik.regex' => 'NIK harus 16 digit angka.',
            'requested_house_id.exists' => 'Rumah yang dipilih tidak ditemukan.',
        ];
    }
}
