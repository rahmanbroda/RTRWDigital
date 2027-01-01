<?php

declare(strict_types=1);

namespace App\Http\Requests\Region;

use Illuminate\Foundation\Http\FormRequest;

class UpdateRtRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $merge = [];

        foreach (['rt_number', 'name', 'address_description'] as $field) {
            if (is_string($this->input($field))) {
                $trimmed = trim($this->input($field));
                $merge[$field] = $trimmed === '' && $field !== 'rt_number' ? null : $trimmed;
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
            'rt_number' => ['sometimes', 'required', 'string', 'max:10', 'regex:/^[A-Za-z0-9._-]+$/'],
            'name' => ['sometimes', 'nullable', 'string', 'max:100'],
            'address_description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
