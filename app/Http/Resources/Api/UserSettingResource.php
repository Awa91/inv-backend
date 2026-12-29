<?php

namespace App\Http\Resources\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserSettingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'company_name' => $this->company_name,
            'theme' => $this->theme,
            'brand_color' => $this->brand_color,
            'currency' => $this->currency,
            'issuer_name' => $this->issuer_name,
            'issuer_title' => $this->issuer_title,
            'account_name' => $this->account_name,
            'account_number' => $this->account_number,
            'invoice_footer' => $this->invoice_footer,
            'logo_path' => $this->logo_path,
            'logo_url' => $this->logoUrl(),
            'signature_path' => $this->signature_path,
            'signature_url' => $this->signatureUrl(),
            'locale' => $this->locale,
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}