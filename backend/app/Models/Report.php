<?php

namespace App\Models;

use Database\Factories\ReportFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Report extends Model
{
    /** @use HasFactory<ReportFactory> */
    use HasFactory;

    protected $fillable = [
        'type',
        'status',
        'parameters',
        'file_disk',
        'file_path',
        'file_size_bytes',
        'row_count',
        'generated_by',
        'error',
    ];

    protected function casts(): array
    {
        return [
            'parameters' => 'array',
        ];
    }

    public function generatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'generated_by');
    }

    public function isReady(): bool
    {
        return $this->status === 'ready';
    }

    /** Human-readable label for use in views. */
    public function typeLabel(): string
    {
        return match ($this->type) {
            'daily_transactions'  => 'Daily Transactions',
            'monthly_summary'     => 'Monthly Account Summary',
            default               => ucwords(str_replace('_', ' ', $this->type)),
        };
    }
}
