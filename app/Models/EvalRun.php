<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EvalRun extends Model
{
    protected $fillable = ['mode', 'cases', 'metrics', 'per_case'];

    protected function casts(): array
    {
        return [
            'metrics' => 'array',
            'per_case' => 'array',
        ];
    }
}
