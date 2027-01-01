<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Invoice extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'client_id',
        'invoice_number',
        'title',
        'date',
        'due_date',
        'payment_date',
        'notes',
        'discount_percentage',
        'status',
        'subtotal',
        'tax_total',
        'total',
        'company_name',
        'brand_color',
        'currency',
        'issuer_name',
        'issuer_title',
        'account_name',
        'account_number',
        'invoice_footer',
        'logo_path',
        'signature_path',
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'client_id' => 'integer',
            'date' => 'date',
            'due_date' => 'date',
            'payment_date' => 'date',
            'discount_percentage' => 'decimal:2',
            'subtotal' => 'decimal:2',
            'tax_total' => 'decimal:2',
            'total' => 'decimal:2',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class);
    }

    public function taxes(): HasMany
    {
        return $this->hasMany(InvoiceTax::class);
    }

    public function getSubtotalAttribute(): string
    {
        if ($this->items->isNotEmpty()) {
            $sum = '0.00';
            foreach ($this->items as $item) {
                $sum = bcadd($sum, $item->line_total, 2);
            }

            return $sum;
        }

        return number_format((float) ($this->attributes['subtotal'] ?? 0), 2, '.', '');
    }

    public function getDiscountedSubtotalAttribute(): string
    {
        $factor = bcsub('1', bcdiv((string) $this->discount_percentage, '100', 4), 4);

        return bcmul($this->subtotal, $factor, 2);
    }

    public function getTaxAmountAttribute(): string
    {
        if ($this->taxes->isNotEmpty()) {
            $sum = '0.00';
            foreach ($this->taxes as $tax) {
                $sum = bcadd($sum, $tax->amountForSubtotal($this->discounted_subtotal), 2);
            }

            return $sum;
        }

        return number_format((float) ($this->attributes['tax_total'] ?? 0), 2, '.', '');
    }

    public function getTotalAttribute(): string
    {
        if ($this->items->isNotEmpty() || $this->taxes->isNotEmpty()) {
            return bcadd($this->discounted_subtotal, $this->tax_amount, 2);
        }

        if (isset($this->attributes['total']) && (float) $this->attributes['total'] > 0) {
            return number_format((float) $this->attributes['total'], 2, '.', '');
        }

        return bcadd($this->discounted_subtotal, $this->tax_amount, 2);
    }
}