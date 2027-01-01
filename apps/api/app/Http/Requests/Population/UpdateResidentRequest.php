<?php

declare(strict_types=1);

namespace App\Http\Requests\Population;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateResidentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $merge = [];

        foreach (['nik', 'full_name', 'birth_place', 'marital_status', 'occupation', 'relationship_to_head', 'phone', 'notes'] as $field) {
            if (is_string($this->input($field))) {
                $trimmed = trim($this->input($field));
                $merge[$field] = $trimmed === '' ? null : $trimmed;
            }
        }

        if (is_string($this->input('gender'))) {
            $merge['gender'] = strtoupper(trim($this->input('gender')));
        }

        if ($merge !== []) {
            $this->merge($merge);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'household_id' => ['sometimes', 'required', 'integer', 'exists:households,id'],
            'nik' => ['sometimes', 'nullable', 'string', 'digits:16'],
            'full_name' => ['sometimes', 'required', 'string', 'max:160'],
            'gender' => ['sometimes', 'nullable', 'string', Rule::in(['L', 'P'])],
            'birth_place' => ['sometimes', 'nullable', 'string', 'max:100'],
            'birth_date' => ['sometimes', 'nullable', 'date', 'before_or_equal:today'],
            'marital_status' => ['sometimes', 'nullable', 'string', 'max:30'],
            'occupation' => ['sometimes', 'nullable', 'string', 'max:120'],
            'relationship_to_head' => ['sometimes', 'nullable', 'string', 'max:40'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'resident_status' => ['sometimes', 'required', 'string', Rule::in(['active', 'temporary', 'contract', 'moved_out', 'deceased', 'inactive'])],
            'is_household_head' => ['sometimes', 'boolean'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }
}
