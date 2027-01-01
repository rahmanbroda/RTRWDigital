<?php

declare(strict_types=1);

namespace App\Http\Requests\Import;

use App\Models\DataImportBatch;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListDataImportRequest extends FormRequest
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
                DataImportBatch::STATUS_UPLOADED,
                DataImportBatch::STATUS_VALIDATING,
                DataImportBatch::STATUS_READY,
                DataImportBatch::STATUS_IMPORTED,
                DataImportBatch::STATUS_FAILED,
                DataImportBatch::STATUS_CANCELLED,
            ])],
            'import_type' => ['nullable', 'string', Rule::in(DataImportBatch::TYPES)],
            'rt_id' => ['nullable', 'integer', 'min:1'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }
}
