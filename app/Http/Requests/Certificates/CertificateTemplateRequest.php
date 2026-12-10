<?php

namespace App\Http\Requests\Certificates;

use App\Enums\CertificateType;
use App\Services\Certificates\CertificatePlaceholders;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class CertificateTemplateRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in(CertificateType::values())],
            'name' => ['required', 'string', 'max:150'],
            'title' => ['required', 'string', 'max:150'],
            'title_bn' => ['nullable', 'string', 'max:150'],
            'body' => ['required', 'string', 'max:5000'],
            'body_bn' => ['nullable', 'string', 'max:5000'],
            'signatory_title' => ['nullable', 'string', 'max:120'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $type = CertificateType::tryFrom((string) $this->input('type'));

            if ($type === null) {
                return;
            }

            foreach (['body', 'body_bn'] as $field) {
                $unknown = CertificatePlaceholders::unknown($type, (string) $this->input($field));

                if ($unknown !== []) {
                    $validator->errors()->add($field, __('certificates.unknown_placeholder', ['names' => implode(', ', $unknown)]));
                }
            }
        }];
    }
}
