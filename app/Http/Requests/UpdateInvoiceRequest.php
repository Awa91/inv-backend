<?php

namespace App\Http\Requests;

use App\Models\Invoice;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateInvoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        $invoice = $this->route('invoice');
        $user = $this->user();

        if (! $invoice instanceof Invoice || $user === null) {
            return true;
        }

        return (int) $invoice->user_id === (int) $user->id;
    }

    public function rules(): array
    {
        $userId = (int) $this->user()->id;

        return [
            'title' => ['sometimes', 'nullable', 'string', 'max:255'],
            'client_id' => [
                'sometimes',
                'integer',
                Rule::exists('clients', 'id')->where(fn ($q) => $q->where('user_id', $userId)),
            ],
            'date' => ['sometimes', 'date'],
            'due_date' => ['sometimes', 'date'],
            'payment_date' => ['sometimes', 'nullable', 'date'],
            'notes' => ['sometimes', 'nullable', 'string'],
            'discount_percentage' => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'status' => ['sometimes', Rule::in(['pending', 'paid', 'draft'])],

            // Optional branding snapshot overrides on draft invoices.
            'company_name' => ['sometimes', 'nullable', 'string', 
'max:255'],
            'companyName' => ['sometimes', 'nullable', 'string', 'max:255'],
            'brand_color' => ['sometimes', 'nullable', 'string', 'max:20'],
            'brandColor' => ['sometimes', 'nullable', 'string', 'max:20'],
            'currency' => ['sometimes', 'string', 'max:8'],
            'issuer_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'issuerName' => ['sometimes', 'nullable', 'string', 'max:255'],
            'issuer_title' => ['sometimes', 'nullable', 'string', 'max:255'],
            'issuerTitle' => ['sometimes', 'nullable', 'string', 'max:255'],
            'account_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'accountName' => ['sometimes', 'nullable', 'string', 'max:255'],
            'account_number' => ['sometimes', 'nullable', 'string', 'max:64'],
            'accountNumber' => ['sometimes', 'nullable', 'string', 'max:64'],
            'invoice_footer' => ['sometimes', 'nullable', 'string'],
            'invoiceFooter' => ['sometimes', 'nullable', 'string'],

            'items' => ['sometimes', 'array', 'min:1'],
            'items.*.id' => ['nullable', 'integer'],
            'items.*.product_id' => [
                'required_with:items',
                'integer',
                Rule::exists('products', 'id')->where(fn ($q) => $q->where('user_id', $userId)),
            ],
            'items.*.quantity' => ['required_with:items', 'integer', 'min:1'],

            'taxes' => ['sometimes', 'array'],
            'taxes.*.id' => ['nullable', 'integer'],
            'taxes.*.name' => ['required_with:taxes', 'string', 'max:50'],
            'taxes.*.rate' => ['required_with:taxes', 'numeric', 'min:0', 'max:100'],
        ];
    }
}
