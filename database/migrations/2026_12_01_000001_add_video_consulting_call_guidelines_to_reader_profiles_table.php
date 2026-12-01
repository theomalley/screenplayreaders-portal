<?php

// v1.0 — 2026-12-01 | Reader-authored "call guidelines" — the rules of the road for their
//                      consulting calls (what they will/won't discuss, technical/content/
//                      etiquette preferences), shown on the Script Consulting page and in the
//                      booking/reminder emails. Goes through the same video_consulting_listing_pending
//                      approval queue as blurb/blurb_header/note.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reader_profiles', function (Blueprint $table) {
            $table->text('video_consulting_call_guidelines')->nullable()->after('video_consulting_blurb');
        });
    }

    public function down(): void
    {
        Schema::table('reader_profiles', function (Blueprint $table) {
            $table->dropColumn('video_consulting_call_guidelines');
        });
    }
};
