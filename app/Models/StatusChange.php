<?php

namespace App\Models;

use App\Enums\ApplicationStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One row per workflow move: who moved the application, from what, to what, and why. */
class StatusChange extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['application_id', 'from_status', 'to_status', 'actor_id', 'reason'];

    protected function casts(): array
    {
        return [
            'from_status' => ApplicationStatus::class,
            'to_status' => ApplicationStatus::class,
        ];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
