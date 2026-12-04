<?php

// v1.0 — 2026-12-04 | Assignment Delay feature — tiered rules (completed-assignments-in-window
//                      threshold -> delay hours) consumed by App\Services\AssignmentDelayService.
//                      No dependent rows reference a tier, so admin resubmission can hard-delete
//                      freely (see SettingController::updateAssignmentDelayTiers()).

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assignment_delay_tiers', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('min_completed_count');
            $table->decimal('delay_hours', 5, 2);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assignment_delay_tiers');
    }
};
