<?php

// v1.0 — 2026-11-28 | Tracks when an admin/editor deleted a video consulting recording from
//                      Whereby's cloud storage (via WherebyService::deleteRecording()). The
//                      portal's own Spaces archive copy (video_consulting_recording_path) is
//                      deliberately untouched by that action, so this is purely a "has this
//                      already been cleared off Whereby" flag for the UI.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assignments', function (Blueprint $table) {
            $table->timestamp('video_consulting_recording_deleted_from_whereby_at')->nullable()->after('video_consulting_last_recording_id');
        });
    }

    public function down(): void
    {
        Schema::table('assignments', function (Blueprint $table) {
            $table->dropColumn('video_consulting_recording_deleted_from_whereby_at');
        });
    }
};
