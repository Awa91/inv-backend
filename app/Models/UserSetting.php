<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class UserSetting extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'company_name',
        'theme',
        'brand_color',
        'currency',
        'issuer_name',
        'issuer_title',
        'account_name',
        'account_number',
        'invoice_footer',
        'logo_path',
        'signature_path',
        'locale',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function logoUrl(): ?string
    {
        return $this->logo_path
            ? Storage::disk('public')->url($this->logo_path)
            : null;
    }

    public function signatureUrl(): ?string
    {
        return $this->signature_path
            ? Storage::disk('public')->url($this->signature_path)
            : null;
    }
}
