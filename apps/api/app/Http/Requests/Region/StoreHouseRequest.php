<?php

declare(strict_types=1);

namespace App\Http\Requests\Region;

use Illuminate\Foundation\Http\FormRequest;

class StoreHouseRequest extends FormRequest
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

        if ($merge !== [] && array_key_exists('occupancy_status', $merge) && $merge['occupancy_status'] === null) {
            unset($merge['occupancy_status']);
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
            'house_code' => ['nullable', 'string', 'max:40'],
            'street_name' => ['nullable', 'string', 'max:150'],
            'house_number' => ['nullable', 'string', 'max:30'],
            'block_name' => ['nullable', 'string', 'max:30'],
            'address_detail' => ['nullable', 'string', 'max:2000'],
            'occupancy_status' => ['nullable', 'string', 'max:30', 'regex:/^[a-z0-9_]+$/'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
