<?php

// v1.0 — 2026-12-04 | Assignment Delay feature — see App\Services\AssignmentDelayService.

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AssignmentDelayTier extends Model
{
    protected $fillable = [
        'min_completed_count',
        'delay_hours',
        'sort_order',
    ];

    protected $casts = [
        'min_completed_count' => 'integer',
        'delay_hours'         => 'decimal:2',
    ];
}
