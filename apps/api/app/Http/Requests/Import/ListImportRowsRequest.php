<?php

declare(strict_types=1);

namespace App\Http\Requests\Import;

use App\Models\DataImportRow;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListImportRowsRequest extends FormRequest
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
                DataImportRow::STATUS_PENDING,
                DataImportRow::STATUS_VALID,
                DataImportRow::STATUS_INVALID,
                DataImportRow::STATUS_IMPORTED,
                DataImportRow::STATUS_SKIPPED,
            ])],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }
}
