<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSchoolStageRequest extends FormRequest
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
        $validStatuses = ['belum_mulai', 'proses', 'selesai', 'kendala'];

        return [
            'status' => ['required', 'string', Rule::in($validStatuses)],
            'tanggal_mulai' => ['nullable', 'date'],
            'tanggal_selesai' => [
                'nullable',
                'date',
                Rule::when($this->filled('tanggal_mulai'), ['after_or_equal:tanggal_mulai']),
            ],
            'catatan' => ['nullable', 'string', 'max:2000'],
            'sub_steps' => ['nullable', 'array'],
            'sub_steps.*' => ['required', 'string', Rule::in($validStatuses)],
        ];
    }

    /**
     * Get custom validation messages.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'tanggal_selesai.after_or_equal' => 'Tanggal Selesai tidak boleh lebih awal dari Tanggal Mulai.',
        ];
    }
}
