<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use RuntimeException;

/** Append-only audit log entry. Every row hashes the previous row's hash. */
class AuditEvent extends Model
{
    public $timestamps = false;

    /** Preserve microseconds when writing occurred_at to Postgres timestamptz(6). */
    protected $dateFormat = 'Y-m-d H:i:s.uP';

    protected $fillable = [
        'sequence',
        'occurred_at',
        'actor_id',
        'action',
        'subject_type',
        'subject_id',
        'payload',
        'prev_hash',
        'hash',
    ];

    protected function casts(): array
    {
        return [
            'occurred_at' => 'datetime',
            'payload' => 'array',
            'sequence' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (): never {
            throw new RuntimeException('Audit events are append-only and cannot be updated.');
        });

        static::deleting(function (): never {
            throw new RuntimeException('Audit events are append-only and cannot be deleted.');
        });
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
