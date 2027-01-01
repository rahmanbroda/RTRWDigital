<?php

declare(strict_types=1);

namespace App\Http\Requests\Account;

use App\Models\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AssignRoleRequest extends FormRequest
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
            'role_code' => ['required', 'string', Rule::in(Role::MVP_CODES)],
            'rw_id' => ['nullable', 'integer', 'min:1'],
            'rt_id' => ['nullable', 'integer', 'min:1'],
            'valid_from' => ['nullable', 'date_format:Y-m-d'],
            'valid_until' => ['nullable', 'date_format:Y-m-d'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'role_code.required' => 'Kode role wajib diisi.',
            'role_code.in' => 'Role tidak dikenal atau tidak diizinkan pada MVP.',
            'valid_from.date_format' => 'Tanggal mulai harus berformat YYYY-MM-DD.',
            'valid_until.date_format' => 'Tanggal selesai harus berformat YYYY-MM-DD.',
        ];
    }
}
