<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class InvoiceTaxResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $discountedSubtotal = $this->resource->relationLoaded('invoice')
            ? $this->invoice->discounted_subtotal
            : '0.00';

        return [
            'id' => $this->id,
            'name' => $this->name,
            'rate' => $this->rate,
            'amount' => $this->amountForSubtotal($discountedSubtotal),
        ];
    }
}