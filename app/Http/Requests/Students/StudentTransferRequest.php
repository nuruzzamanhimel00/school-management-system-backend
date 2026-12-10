<?php

namespace App\Http\Requests\Students;

use App\Enums\TransferType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StudentTransferRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::enum(TransferType::class)],
            'transfer_date' => ['required', 'date_format:Y-m-d'],
            'to_section_id' => ['required_if:type,internal', 'nullable', 'integer', Rule::exists('sections', 'id')],
            'destination_school' => ['nullable', 'string', 'max:255'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
