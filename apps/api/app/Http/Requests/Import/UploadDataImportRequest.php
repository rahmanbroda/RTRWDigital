<?php

declare(strict_types=1);

namespace App\Http\Requests\Import;

use App\Models\DataImportBatch;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UploadDataImportRequest extends FormRequest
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
            'file' => ['required', 'file', 'max:5120'],
            'import_type' => ['required', 'string', Rule::in(DataImportBatch::TYPES)],
            'rt_id' => ['required', 'integer', 'exists:rts,id'],
        ];
    }
}
