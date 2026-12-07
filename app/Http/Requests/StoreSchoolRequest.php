<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSchoolRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'program' => ['required', 'string', Rule::in(['revitalisasi', 'ifp'])],
            'bo_id' => ['required', 'string', 'exists:branch_offices,bo_id'],
            'nama_sekolah' => ['required', 'string', 'max:180'],
            'npsn' => ['required', 'string', 'max:32'],
            'provinsi' => ['nullable', 'string', 'max:120'],
            'kota' => ['nullable', 'string', 'max:120'],
            'kecamatan' => ['nullable', 'string', 'max:120'],
            'desa' => ['nullable', 'string', 'max:120'],
            'jenjang' => ['nullable', 'string', 'max:32'],
        ];
    }
}
