<?php

declare(strict_types=1);

namespace App\Http\Requests\KkClaim;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReviewKkClaimRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'action' => ['required', 'string', Rule::in(['approve', 'reject', 'needs_revision'])],
            'review_notes' => [
                'nullable',
                'string',
                'max:2000',
                Rule::requiredIf(fn (): bool => in_array($this->input('action'), ['reject', 'needs_revision'], true)),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'action.in' => 'Aksi verifikasi tidak dikenal.',
            'review_notes.required' => 'Catatan verifikasi wajib diisi untuk penolakan atau permintaan revisi.',
        ];
    }
}
