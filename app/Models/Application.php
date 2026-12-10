<?php

namespace App\Models;

use App\Enums\ApplicationStatus;
use App\Enums\LicenceType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A licence application. Its status only changes through ApplicationWorkflow.
 *
 * @property int $id
 * @property string $reference
 * @property ApplicationStatus $status
 * @property LicenceType $licence_type
 * @property array $declared
 * @property array|null $extraction
 * @property Carbon $submitted_at
 * @property Carbon|null $claimed_at
 * @property Carbon|null $decided_at
 * @property Carbon|null $checked_at
 * @property string|null $decision_reason
 * @property string|null $last_check_run_id
 * @property string|null $ai_mode
 * @property int $check_revision
 */
class Application extends Model
{
    protected $fillable = [
        'reference', 'applicant_id', 'inspector_id', 'licence_type', 'status', 'declared', 'extraction',
        'submitted_at', 'claimed_at', 'decided_at', 'decision_reason', 'last_check_run_id', 'checked_at', 'ai_mode',
        'check_revision',
    ];

    protected function casts(): array
    {
        return [
            'status' => ApplicationStatus::class,
            'licence_type' => LicenceType::class,
            'declared' => 'array',
            'extraction' => 'array',
            'submitted_at' => 'datetime',
            'claimed_at' => 'datetime',
            'decided_at' => 'datetime',
            'checked_at' => 'datetime',
            'check_revision' => 'integer',
        ];
    }

    public function applicant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'applicant_id');
    }

    public function inspector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'inspector_id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(ApplicationDocument::class);
    }

    public function statusChanges(): HasMany
    {
        return $this->hasMany(StatusChange::class)->orderBy('created_at')->orderBy('id');
    }

    public function findings(): HasMany
    {
        return $this->hasMany(Finding::class);
    }

    /** Findings from the most recent compliance check only. */
    public function latestFindings(): HasMany
    {
        return $this->findings()->where('check_run_id', $this->last_check_run_id);
    }

    public function scopeForStatus(Builder $query, ?ApplicationStatus $status): Builder
    {
        return $status ? $query->where('status', $status) : $query;
    }

    public function declaredName(): string
    {
        return $this->declared['full_name'] ?? '';
    }

    /** Whole days since submission (counts until the decision for closed cases). */
    public function daysWaiting(): int
    {
        return (int) $this->submitted_at->diffInDays($this->decided_at ?? now());
    }
}
