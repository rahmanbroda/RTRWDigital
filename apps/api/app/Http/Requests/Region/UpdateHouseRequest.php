<?php

declare(strict_types=1);

namespace App\Http\Requests\Region;

use Illuminate\Foundation\Http\FormRequest;

class UpdateHouseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $merge = [];

        foreach (['house_code', 'street_name', 'house_number', 'block_name', 'address_detail', 'occupancy_status', 'notes'] as $field) {
            if (is_string($this->input($field))) {
                $trimmed = trim($this->input($field));
                $merge[$field] = $trimmed === '' ? null : $trimmed;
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
            'house_code' => ['sometimes', 'nullable', 'string', 'max:40'],
            'street_name' => ['sometimes', 'nullable', 'string', 'max:150'],
            'house_number' => ['sometimes', 'nullable', 'string', 'max:30'],
            'block_name' => ['sometimes', 'nullable', 'string', 'max:30'],
            'address_detail' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'occupancy_status' => ['sometimes', 'required', 'string', 'max:30', 'regex:/^[a-z0-9_]+$/'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }
}
