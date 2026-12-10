<?php

namespace App\Models;

use App\Enums\FindingSeverity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One compliance finding. Every finding points at a regulation clause that
 * exists in the clauses table (checked in code before it is saved).
 */
class Finding extends Model
{
    protected $fillable = [
        'application_id', 'check_run_id', 'rule_code', 'source', 'severity', 'title', 'detail',
        'clause_id', 'clause_ref', 'clause_quote', 'verified', 'confidence',
    ];

    protected function casts(): array
    {
        return [
            'severity' => FindingSeverity::class,
            'verified' => 'boolean',
            'confidence' => 'float',
        ];
    }

    public function clause(): BelongsTo
    {
        return $this->belongsTo(Clause::class);
    }
}
