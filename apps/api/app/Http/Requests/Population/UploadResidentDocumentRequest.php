<?php

declare(strict_types=1);

namespace App\Http\Requests\Population;

use Illuminate\Foundation\Http\FormRequest;

class UploadResidentDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $merge = [];

        foreach (['document_type', 'notes'] as $field) {
            if (is_string($this->input($field))) {
                $trimmed = trim($this->input($field));
                $merge[$field] = $trimmed === '' && $field === 'notes' ? null : $trimmed;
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
            'file' => ['required', 'file', 'max:5120'],
            'document_type' => ['required', 'string', 'max:50', 'regex:/^[A-Za-z0-9._-]+$/'],
            'document_date' => ['nullable', 'date', 'before_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'resident_event_id' => ['nullable', 'integer', 'exists:resident_events,id'],
        ];
    }
}
