<?php

// v1.0 — 2026-12-05 | Assignment Delay: switch from hours to minutes. Replaces
//                      assignment_delay_tiers.delay_hours with delay_minutes and renames the
//                      assignment_delay_lookback_hours setting to
//                      assignment_delay_lookback_minutes, converting existing values (*60) so
//                      already-configured delays keep their real-world duration.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assignment_delay_tiers', function (Blueprint $table) {
            $table->unsignedInteger('delay_minutes')->default(0)->after('delay_hours');
        });

        DB::table('assignment_delay_tiers')->get()->each(function ($tier) {
            DB::table('assignment_delay_tiers')
                ->where('id', $tier->id)
                ->update(['delay_minutes' => (int) round(((float) $tier->delay_hours) * 60)]);
        });

        Schema::table('assignment_delay_tiers', function (Blueprint $table) {
            $table->dropColumn('delay_hours');
        });

        $lookback = DB::table('settings')->where('key', 'assignment_delay_lookback_hours')->first();
        if ($lookback) {
            DB::table('settings')->updateOrInsert(
                ['key' => 'assignment_delay_lookback_minutes'],
                ['value' => (string) ((int) $lookback->value * 60)]
            );
            DB::table('settings')->where('key', 'assignment_delay_lookback_hours')->delete();
        }
    }

    public function down(): void
    {
        Schema::table('assignment_delay_tiers', function (Blueprint $table) {
            $table->decimal('delay_hours', 5, 2)->default(0)->after('delay_minutes');
        });

        DB::table('assignment_delay_tiers')->get()->each(function ($tier) {
            DB::table('assignment_delay_tiers')
                ->where('id', $tier->id)
                ->update(['delay_hours' => round($tier->delay_minutes / 60, 2)]);
        });

        Schema::table('assignment_delay_tiers', function (Blueprint $table) {
            $table->dropColumn('delay_minutes');
        });

        $lookback = DB::table('settings')->where('key', 'assignment_delay_lookback_minutes')->first();
        if ($lookback) {
            DB::table('settings')->updateOrInsert(
                ['key' => 'assignment_delay_lookback_hours'],
                ['value' => (string) ((int) round($lookback->value / 60))]
            );
            DB::table('settings')->where('key', 'assignment_delay_lookback_minutes')->delete();
        }
    }
};
