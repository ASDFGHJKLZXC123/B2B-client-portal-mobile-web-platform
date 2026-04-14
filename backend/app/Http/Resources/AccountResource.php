<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AccountResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'             => $this->id,
            'account_number' => $this->account_number,
            // Decimal string — no floating-point ambiguity on the client
            'balance'        => number_format((float) $this->balance, 2, '.', ''),
            'currency'       => $this->currency,
            'status'         => $this->status,
            // Included only when explicitly loaded (manager/admin views)
            'owner'          => new UserResource($this->whenLoaded('user')),
            'created_at'     => $this->created_at->toIso8601String(),
        ];
    }
}
