<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PriceHistoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'productId' => $this->product_id,
            'oldPrice' => (float) $this->old_price,
            'newPrice' => (float) $this->new_price,
            'reason' => $this->reason,
            'changeDate' => $this->change_date?->toIso8601String(),
        ];
    }
}