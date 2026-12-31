<?php

declare(strict_types=1);

namespace App\Http\Requests\KkClaim;

use App\Models\KkClaim;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListKkClaimRequest extends FormRequest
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
            'status' => ['nullable', 'string', Rule::in([
                KkClaim::STATUS_PENDING,
                KkClaim::STATUS_NEEDS_REVISION,
                KkClaim::STATUS_APPROVED,
                KkClaim::STATUS_REJECTED,
                KkClaim::STATUS_WITHDRAWN,
            ])],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }
}
