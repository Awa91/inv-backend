<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserProfileResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'full_name' => $this->full_name,
            'phone' => $this->phone,
            'company_name' => $this->company_name,
            'avatar_url' => $this->avatar_url,
            'account_deleted' => $this->account_deleted_at !== null,
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
