<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InvoiceTax extends Model
{
    protected $fillable = [
        'invoice_id',
        'name',
        'rate',
    ];

    protected function casts(): array
    {
        return [
            'rate' => 'decimal:2',
        ];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function amountForSubtotal(string $discountedSubtotal): string
    {
        $rateFactor = bcdiv((string) $this->rate, '100', 4);

        return bcmul($discountedSubtotal, $rateFactor, 2);
    }

    public function getAmountAttribute(): string
    {
        $subtotal = $this->invoice
            ? $this->invoice->discounted_subtotal
            : '0.00';

        return $this->amountForSubtotal($subtotal);
    }
}
