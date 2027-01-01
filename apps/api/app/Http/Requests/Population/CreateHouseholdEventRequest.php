<?php

declare(strict_types=1);

namespace App\Http\Requests\Population;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class CreateHouseholdEventRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $merge = [];

        foreach (['origin_address', 'destination_address', 'notes'] as $field) {
            if (is_string($this->input($field))) {
                $trimmed = trim($this->input($field));
                $merge[$field] = $trimmed === '' ? null : $trimmed;
            }
        }

        if (is_array($this->input('new_resident'))) {
            $newResident = $this->input('new_resident');
            $clean = [];

            foreach (['nik', 'full_name', 'birth_place', 'marital_status', 'occupation', 'relationship_to_head', 'phone', 'notes'] as $field) {
                if (array_key_exists($field, $newResident) && is_string($newResident[$field])) {
                    $trimmed = trim($newResident[$field]);
                    $clean[$field] = $trimmed === '' ? null : $trimmed;
                }
            }

            if (isset($newResident['gender']) && is_string($newResident['gender'])) {
                $clean['gender'] = strtoupper(trim($newResident['gender']));
            }

            $merge['new_resident'] = array_merge($newResident, $clean);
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
            'event_type' => ['required', 'string', Rule::in(['birth', 'death', 'move_in', 'move_out'])],
            'event_date' => ['required', 'date', 'before_or_equal:today'],
            'resident_id' => ['nullable', 'integer', 'exists:residents,id'],
            'replacement_head_resident_id' => ['nullable', 'integer', 'exists:residents,id'],
            'origin_address' => ['nullable', 'string', 'max:2000'],
            'destination_address' => ['nullable', 'string', 'max:2000'],
            'destination_rt_id' => ['nullable', 'integer', 'exists:rts,id'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'new_resident' => ['nullable', 'array'],
            'new_resident.nik' => ['nullable', 'string', 'digits:16'],
            'new_resident.full_name' => ['nullable', 'string', 'max:160'],
            'new_resident.gender' => ['nullable', 'string', Rule::in(['L', 'P'])],
            'new_resident.birth_place' => ['nullable', 'string', 'max:100'],
            'new_resident.birth_date' => ['nullable', 'date', 'before_or_equal:today'],
            'new_resident.marital_status' => ['nullable', 'string', 'max:30'],
            'new_resident.occupation' => ['nullable', 'string', 'max:120'],
            'new_resident.relationship_to_head' => ['nullable', 'string', 'max:40'],
            'new_resident.phone' => ['nullable', 'string', 'max:30'],
            'new_resident.resident_status' => ['nullable', 'string', Rule::in(['active', 'temporary', 'contract'])],
            'new_resident.is_household_head' => ['nullable', 'boolean'],
            'new_resident.notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $type = (string) $this->input('event_type');
            $hasResident = $this->input('resident_id') !== null && $this->input('resident_id') !== '';
            $newResident = $this->input('new_resident');
            $hasNew = is_array($newResident) && $newResident !== [];

            if (in_array($type, ['death', 'move_out'], true) && ! $hasResident) {
                $validator->errors()->add('resident_id', 'Warga target wajib dipilih untuk peristiwa ini.');
            }

            if ($type === 'birth' && ! $hasNew) {
                $validator->errors()->add('new_resident', 'Data anggota baru wajib diisi untuk peristiwa kelahiran.');
            }

            if ($type === 'move_in' && ! $hasResident && ! $hasNew) {
                $validator->errors()->add('resident_id', 'Pilih warga yang sudah terdata atau isi data warga baru untuk pindah masuk.');
            }

            if ($hasNew) {
                if (! is_string($newResident['nik'] ?? null) || $newResident['nik'] === '') {
                    $validator->errors()->add('new_resident.nik', 'NIK anggota baru wajib diisi.');
                }

                if (! is_string($newResident['full_name'] ?? null) || $newResident['full_name'] === '') {
                    $validator->errors()->add('new_resident.full_name', 'Nama lengkap anggota baru wajib diisi.');
                }
            }
        });
    }
}
