<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DocumentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'              => $this->id,
            'type'            => $this->type,
            'status'          => $this->status,
            'parameters'      => $this->parameters,
            'file_size_bytes' => $this->file_size_bytes,
            'expires_at'      => $this->expires_at?->toIso8601String(),
            'download_url'    => $this->isReady() && ! $this->isExpired()
                                    ? route('api.documents.download', $this->id)
                                    : null,
            'error'           => $this->when($this->status === 'failed', $this->error),
            'created_at'      => $this->created_at->toIso8601String(),
        ];
    }
}
