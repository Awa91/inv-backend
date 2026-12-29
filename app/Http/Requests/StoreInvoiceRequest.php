<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreInvoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        $userId = (int) $this->user()->id;

        return [
            'title' => ['nullable', 'string', 'max:255'],
            'client_id' => [
                'required',
                'integer',
                Rule::exists('clients', 'id')->where(fn ($q) => $q->where('user_id', $userId)),
            ],
            'date' => ['nullable', 'date'],
            'due_date' => ['required', 'date'],
            'payment_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string'],
            'discount_percentage' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'status' => ['nullable', Rule::in(['pending', 'paid', 'draft'])],

            // Optional branding snapshot overrides (also accepted in camelCase).
            'company_name' => ['nullable', 'string', 'max:255'],
            'companyName' => ['nullable', 'string', 'max:255'],
            'brand_color' => ['nullable', 'string', 'max:20'],
            'brandColor' => ['nullable', 'string', 'max:20'],
            'currency' => ['nullable', 'string', 'max:8'],
            'issuer_name' => ['nullable', 'string', 'max:255'],
            'issuerName' => ['nullable', 'string', 'max:255'],
            'issuer_title' => ['nullable', 'string', 'max:255'],
            'issuerTitle' => ['nullable', 'string', 'max:255'],
            'account_name' => ['nullable', 'string', 'max:255'],
            'accountName' => ['nullable', 'string', 'max:255'],
            'account_number' => ['nullable', 'string', 'max:64'],
            'accountNumber' => ['nullable', 'string', 'max:64'],
            'invoice_footer' => ['nullable', 'string'],
            'invoiceFooter' => ['nullable', 'string'],

            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => [
                'required',
                'integer',
                Rule::exists('products', 'id')->where(fn ($q) => $q->where('user_id', $userId)),
            ],
            'items.*.quantity' => ['required', 'integer', 'min:1'],

            'taxes' => ['nullable', 'array'],
            'taxes.*.id' => ['nullable', 'integer'],
            'taxes.*.name' => ['required', 'string', 'max:50'],
            'taxes.*.rate' => ['required', 'numeric', 'min:0', 'max:100'],
        ];
    }
}
