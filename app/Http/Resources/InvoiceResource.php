<?php

namespace App\Http\Resources;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

class InvoiceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        /** @var Filesystem $disk */
        $disk = Storage::disk('public');

        $logoUrl = $this->resolvePublicUrl($disk, $this->logo_path);
        $signatureUrl = $this->resolvePublicUrl($disk, $this->signature_path);

        return [
            'id' => $this->id,
            'userId' => $this->user_id !== null ? (int) $this->user_id : null,
            'clientId' => $this->client_id !== null ? (int) $this->client_id : null,
            'title' => $this->title,
            'status' => $this->status,

            'date' => $this->date?->toDateString(),
            'dueDate' => $this->due_date?->toDateString(),
            'paymentDate' => $this->payment_date?->toDateString(),

            'notes' => $this->notes,
            'discountPercentage' => $this->formatDecimal($this->discount_percentage, 2),

            'subtotal' => $this->formatDecimal($this->subtotal, 2),
            'discountedSubtotal' => $this->formatDecimal($this->discounted_subtotal, 2),
            'taxAmount' => $this->formatDecimal($this->tax_amount, 2),
            'total' => $this->formatDecimal($this->total, 2),

            'companyName' => $this->company_name,
            'brandColor' => $this->brand_color,
            'currency' => $this->normalizeCurrency($this->currency),
            'issuerName' => $this->issuer_name,
            'issuerTitle' => $this->issuer_title,
            'accountName' => $this->account_name,
            'accountNumber' => $this->account_number,
            'invoiceFooter' => $this->invoice_footer,
            'logoUrl' => $logoUrl,
            'signatureUrl' => $signatureUrl,

            'client' => $this->whenLoaded('client'),
            'items' => InvoiceItemResource::collection($this->whenLoaded('items')),
            'taxes' => InvoiceTaxResource::collection($this->whenLoaded('taxes')),

            'createdAt' => $this->created_at?->toIso8601String(),
            'updatedAt' => $this->updated_at?->toIso8601String(),
        ];
    }

    private function formatDecimal(mixed $value, int $scale): string
    {
        if ($value === null || $value === '') {
            return number_format(0, $scale, '.', '');
        }

        if (is_numeric($value)) {
            return number_format((float) $value, $scale, '.', '');
        }

        return (string) $value;
    }

    private function normalizeCurrency(mixed $currency): string
    {
        if (! is_string($currency)) {
            return 'NGN';
        }

        $trimmed = strtoupper(trim($currency));

        return $trimmed === '' ? 'NGN' : $trimmed;
    }

    private function resolvePublicUrl(Filesystem $disk, ?string $path): ?string
    {
        if (! is_string($path)) {
            return null;
        }

        $trimmed = trim($path);
        if ($trimmed === '') {
            return null;
        }

        if (str_starts_with($trimmed, 'http://') || str_starts_with($trimmed, 'https://')) {
            return $trimmed;
        }

        return $disk->url(ltrim($trimmed, '/'));
    }
}
