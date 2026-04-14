<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ThirdPartySyncLog extends Model
{
    protected $fillable = [
        'direction',
        'entity_type',
        'entity_id',
        'external_id',
        'operation',
        'request_payload',
        'response_payload',
        'status',
        'duration_ms',
        'error',
    ];

    protected function casts(): array
    {
        return [
            'request_payload'  => 'array',
            'response_payload' => 'array',
        ];
    }

    /**
     * Record an outbound call to the provider.
     *
     * @param array<string, mixed>|null $requestPayload
     * @param array<string, mixed>|null $responsePayload
     */
    public static function record(
        string $direction,
        string $operation,
        ?string $entityType,
        ?string $externalId,
        ?array  $requestPayload,
        ?array  $responsePayload,
        string  $status,
        int     $durationMs,
        ?string $error = null,
        ?int    $entityId = null,
    ): static {
        return static::create([
            'direction'        => $direction,
            'entity_type'      => $entityType,
            'entity_id'        => $entityId,
            'external_id'      => $externalId,
            'operation'        => $operation,
            'request_payload'  => $requestPayload,
            'response_payload' => $responsePayload,
            'status'           => $status,
            'duration_ms'      => $durationMs,
            'error'            => $error,
        ]);
    }
}
