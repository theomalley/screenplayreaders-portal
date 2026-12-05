<?php

// v1.1 — 2026-12-05 | Switch from hours to minutes — see
//                      database/migrations/2026_12_05_000001_convert_assignment_delay_to_minutes.php.
// v1.0 — 2026-12-04 | Assignment Delay feature — admin-configurable, tiered delay (based on how
//                      many assignments a reader has completed/sent-to-QC within a lookback
//                      window) before a newly-available assignment becomes visible to / notifies
//                      that reader. Never applies to admins/editors. Consumed by
//                      AssignmentPolicy::accept() (gates both the Accept button and, because
//                      ReaderNotificationService reuses that same gate, immediate notification),
//                      Assignment::scopeNotDelayedFor() (the reader's available-assignments list),
//                      and ReaderNotificationService (decides immediate send vs. a delayed job).

namespace App\Services;

use App\Models\Assignment;
use App\Models\AssignmentDelayTier;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Collection;

class AssignmentDelayService
{
    public function isEnabled(): bool
    {
        return Setting::getAssignmentDelaySettings()['enabled'];
    }

    public function lookbackMinutes(): int
    {
        return Setting::getAssignmentDelaySettings()['lookback_minutes'];
    }

    public function rushExempt(): bool
    {
        return Setting::getAssignmentDelaySettings()['rush_exempt'];
    }

    /** Configured tiers, highest threshold first — so the first match is the highest-qualifying tier. */
    public function tiers(): Collection
    {
        return AssignmentDelayTier::orderByDesc('min_completed_count')->get();
    }

    /** Assignments this reader has completed (sent to QC) within the configured lookback window. */
    public function completedCountInWindow(User $reader): int
    {
        return Assignment::where('assigned_reader_id', $reader->id)
            ->where('status', Assignment::STATUS_COMPLETED)
            ->where('completed_at', '>=', now()->subMinutes($this->lookbackMinutes()))
            ->count();
    }

    /** Minutes this reader is currently delayed by — 0 if disabled, not a reader, or no tier matches. */
    public function delayMinutesFor(User $reader): int
    {
        if (! $this->isEnabled() || ! $reader->isReader()) {
            return 0;
        }

        $count = $this->completedCountInWindow($reader);

        $tier = $this->tiers()->first(fn (AssignmentDelayTier $t) => $count >= $t->min_completed_count);

        return $tier ? (int) $tier->delay_minutes : 0;
    }

    /**
     * Seconds remaining until $assignment becomes visible/acceptable to $reader.
     * 0 if already eligible, the reader isn't currently delayed, or the assignment is
     * rush and rush is exempt from the delay.
     */
    public function remainingDelaySeconds(User $reader, Assignment $assignment): int
    {
        if ($this->rushExempt() && $assignment->rush) {
            return 0;
        }

        $delayMinutes = $this->delayMinutesFor($reader);
        if ($delayMinutes <= 0) {
            return 0;
        }

        // Every status-write path to STATUS_UNASSIGNED also sets unassigned_at in the same
        // write, so this fallback is defensive only.
        $base = $assignment->unassigned_at ?? $assignment->created_at;
        $availableAt = $base->copy()->addMinutes($delayMinutes);

        if (! $availableAt->isFuture()) {
            return 0;
        }

        return (int) now()->diffInSeconds($availableAt);
    }

    public function isVisibleNow(User $reader, Assignment $assignment): bool
    {
        return $this->remainingDelaySeconds($reader, $assignment) <= 0;
    }
}
