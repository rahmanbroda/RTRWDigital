<?php

declare(strict_types=1);

namespace App\Http\Requests\Population;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreHouseholdRequest extends FormRequest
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
            'rt_id' => ['required', 'integer', 'exists:rts,id'],
            'house_id' => ['nullable', 'integer', 'exists:houses,id'],
            'kk_number' => ['required', 'string', 'digits:16'],
            'household_status' => ['nullable', 'string', Rule::in(['active', 'inactive', 'moved_out', 'archived'])],
            'address_override' => ['nullable', 'string', 'max:2000'],
            'moved_in_at' => ['nullable', 'date'],
            'moved_out_at' => ['nullable', 'date', 'after_or_equal:moved_in_at'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
