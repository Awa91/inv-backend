<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['product_id', 'adjustment', 'new_stock', 'reason', 'adjusted_by_email'])]
class StockAdjustment extends Model
{
    protected function casts(): array
    {
        return [
            'adjustment' => 'integer',
            'new_stock' => 'integer',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function scopeForUser(Builder $query, int $userId): Builder
    {
        return $query->whereHas('product', fn (Builder $q) => $q->where('user_id', $userId));
    }
}