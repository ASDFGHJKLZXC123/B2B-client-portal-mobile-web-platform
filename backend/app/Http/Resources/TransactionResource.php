<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TransactionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'            => $this->id,
            'type'          => $this->type,            // 'credit' | 'debit'
            'amount'        => number_format((float) $this->amount, 2, '.', ''),
            'balance_after' => number_format((float) $this->balance_after, 2, '.', ''),
            'currency'      => $this->currency,
            'description'   => $this->description,
            'reference'     => $this->reference,
            'created_at'    => $this->created_at->toIso8601String(),
        ];
    }
}
