<?php

// v1.1 — 2026-12-05 | Switch delay_hours (decimal) to delay_minutes (integer) — see
//                      database/migrations/2026_12_05_000001_convert_assignment_delay_to_minutes.php.
// v1.0 — 2026-12-04 | Assignment Delay feature — see App\Services\AssignmentDelayService.

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AssignmentDelayTier extends Model
{
    protected $fillable = [
        'min_completed_count',
        'delay_minutes',
        'sort_order',
    ];

    protected $casts = [
        'min_completed_count' => 'integer',
        'delay_minutes'       => 'integer',
    ];
}
