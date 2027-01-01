<?php

declare(strict_types=1);

namespace App\Http\Requests\Population;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateHouseholdRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $merge = [];

        foreach (['kk_number', 'address_override', 'notes'] as $field) {
            if (is_string($this->input($field))) {
                $trimmed = trim($this->input($field));
                $merge[$field] = $trimmed === '' && $field !== 'kk_number' ? null : $trimmed;
            }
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
            'house_id' => ['sometimes', 'nullable', 'integer', 'exists:houses,id'],
            'kk_number' => ['sometimes', 'required', 'string', 'digits:16'],
            'head_resident_id' => ['sometimes', 'nullable', 'integer', 'exists:residents,id'],
            'household_status' => ['sometimes', 'required', 'string', Rule::in(['active', 'inactive', 'moved_out', 'archived'])],
            'address_override' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'moved_in_at' => ['sometimes', 'nullable', 'date'],
            'moved_out_at' => ['sometimes', 'nullable', 'date'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }
}
