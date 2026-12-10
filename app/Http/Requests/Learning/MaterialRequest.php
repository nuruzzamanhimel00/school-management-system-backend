<?php

namespace App\Http\Requests\Learning;

use App\Enums\MaterialType;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MaterialRequest extends FormRequest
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
        $type = MaterialType::tryFrom($this->string('type')->toString());

        $file = ['nullable', 'file', 'max:20480', 'mimes:'.($type?->mimes() ?? 'pdf')];

        if ($type?->needsFile()) {
            $file[0] = 'required';
        }

        $host = function (string $attribute, mixed $value, Closure $fail) use ($type): void {
            $parts = is_string($value) ? parse_url($value) : false;

            if (! is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || ! in_array(strtolower($parts['host'] ?? ''), $type?->hosts() ?? [], true)) {
                $fail(__('learning.invalid_link'));
            }
        };

        return [
            'type' => ['required', Rule::enum(MaterialType::class)],
            'title' => ['required', 'string', 'max:150'],
            'file' => $type?->isLink() ? ['exclude'] : $file,
            'url' => $type?->isLink() ? ['required', 'string', 'max:500', $host] : ['exclude'],
            'body' => $type === MaterialType::Note ? ['required_without:file', 'nullable', 'string', 'max:20000'] : ['nullable', 'string', 'max:20000'],
        ];
    }
}
