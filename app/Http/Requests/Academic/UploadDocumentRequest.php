<?php

namespace App\Http\Requests\Academic;

use Illuminate\Foundation\Http\FormRequest;

class UploadDocumentRequest extends FormRequest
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
            'file' => ['required', 'file', 'max:5120', 'mimes:pdf,jpg,jpeg,png,doc,docx'],
            'title' => ['nullable', 'string', 'max:150'],
            'type' => ['nullable', 'string', 'in:nid,certificate,cv,photo_doc,syllabus,birth_certificate,previous_result,transfer_certificate,notice_attachment,other'],
        ];
    }
}
