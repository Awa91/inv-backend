<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'price' => (float) $this->price,
            'initialStock' => $this->initial_stock,
            'stock' => $this->stock,
            'updatedAt' => $this->updated_at?->toIso8601String(),
            'priceHistory' => PriceHistoryResource::collection($this->whenLoaded('priceHistories')),
            'stockAdjustments' => StockAdjustmentResource::collection($this->whenLoaded('stockAdjustments')),
        ];
    }
}