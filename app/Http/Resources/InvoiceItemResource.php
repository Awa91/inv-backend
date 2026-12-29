<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class InvoiceItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'product' => $this->whenLoaded('product'),
            'product_id' => $this->product_id,
            'quantity' => $this->quantity,
            'item_total' => $this->line_total,
        ];
    }
}