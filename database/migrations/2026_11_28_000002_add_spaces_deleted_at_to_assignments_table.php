<?php

// v1.0 — 2026-11-28 | Mirrors video_consulting_recording_deleted_from_whereby_at — tracks
//                      when an admin deleted the call recording from the portal's own Spaces
//                      archive (video_consulting_recording_path is left in place as a record
//                      of what the file was; this flag is what the UI checks before offering
//                      playback/download).

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assignments', function (Blueprint $table) {
            $table->timestamp('video_consulting_recording_deleted_from_spaces_at')->nullable()->after('video_consulting_recording_deleted_from_whereby_at');
        });
    }

    public function down(): void
    {
        Schema::table('assignments', function (Blueprint $table) {
            $table->dropColumn('video_consulting_recording_deleted_from_spaces_at');
        });
    }
};
