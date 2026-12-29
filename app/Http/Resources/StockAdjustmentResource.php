<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StockAdjustmentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'productId' => $this->product_id,
            'adjustment' => $this->adjustment,
            'newStock' => $this->new_stock,
            'reason' => $this->reason,
            'adjustedByEmail' => $this->adjusted_by_email,
            'createdAt' => $this->created_at?->toIso8601String(),
        ];
    }
}