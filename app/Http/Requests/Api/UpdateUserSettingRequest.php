<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUserSettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $clean = static function (?string $value, int $max, bool $allowNewlines = false): ?string {
            if ($value === null) {
                return null;
            }

            $stripped = strip_tags($value);
            $pattern = $allowNewlines
                ? '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u'
                : '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F\r\n]+/u';
            $normalized = preg_replace($pattern, $allowNewlines ? '' : ' ', $stripped) ?? '';

            return mb_substr(trim($normalized), 0, $max);
        };

        $merge = [];
        foreach (['company_name', 'issuer_name', 'issuer_title', 'account_name'] as $field) {
            if ($this->has($field)) {
                $merge[$field] = $clean($this->input($field), 255);
            }
        }
        if ($this->has('account_number')) {
            $merge['account_number'] = $clean($this->input('account_number'), 64);
        }
        if ($this->has('invoice_footer')) {
            $merge['invoice_footer'] = $clean($this->input('invoice_footer'), 2000, allowNewlines: true);
        }

        if ($merge !== []) {
            $this->merge($merge);
        }
    }

    public function rules(): array
    {
        return [
            'company_name' => ['nullable', 'string', 'max:255'],
            'theme' => ['sometimes', 'string', Rule::in(['light', 'dark', 'system'])],
            'brand_color' => ['sometimes', 'string', 'regex:/^#[0-9A-Fa-f]{6}([0-9A-Fa-f]{2})?$/'],
            'currency' => ['sometimes', 'string', Rule::in(['NGN', 'USD', 'EUR', 'GBP'])],
            'issuer_name' => ['nullable', 'string', 'max:255'],
            'issuer_title' => ['nullable', 'string', 'max:255'],
            'account_name' => ['nullable', 'string', 'max:255'],
            'account_number' => ['nullable', 'string', 'max:64'],
            'invoice_footer' => ['nullable', 'string', 'max:2000'],
            'locale' => ['sometimes', 'string', Rule::in(['en', 'fr', 'ha', 'ig', 'yo'])],
            'logo' => [
                'nullable',
                'image',
                'mimes:png,jpg,jpeg,webp',
                'max:512',
                'dimensions:min_width=64,min_height=64,max_width=1024,max_height=1024',
            ],
            'signature' => [
                'nullable',
                'image',
                'mimes:png',
                'max:512',
                'dimensions:max_width=1200,max_height=600',
            ],
            'remove_logo' => ['sometimes', 'boolean'],
            'remove_signature' => ['sometimes', 'boolean'],
        ];
    }
}