<?php

// v1.0 — 2026-12-04 | Assignment Delay feature — dispatched (with ->delay()) by
//                      ReaderNotificationService::notifyNewAssignment() instead of sending
//                      immediately, when AssignmentDelayService says the reader is still inside
//                      their delay window. Re-checks eligibility fresh when it fires: if the
//                      reader's completed-count escalated them into a longer tier during the
//                      wait, reschedules itself for the new remaining delay instead of sending or
//                      dropping (bounded — see handle()); if ineligible for any other reason
//                      (taken, cancelled, hidden, blocked), drops silently, matching today's
//                      behavior when AssignmentPolicy::accept() denies.

namespace App\Jobs;

use App\Models\Assignment;
use App\Models\User;
use App\Services\AssignmentDelayService;
use App\Services\ReaderNotificationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;

class SendDelayedAssignmentNotification implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        public readonly int $assignmentId,
        public readonly int $readerId,
        public readonly string $context,
    ) {}

    public function handle(AssignmentDelayService $delayService, ReaderNotificationService $notifier): void
    {
        $assignment = Assignment::find($this->assignmentId);
        $reader = User::with('readerProfile')->find($this->readerId);

        if (! $assignment || ! $reader) {
            return;
        }

        // The reader may have completed more work during the wait and escalated into a
        // longer-delay tier — reschedule for the fresh remaining time instead of sending or
        // dropping. Bounded, not an infinite loop: delayMinutesFor() is capped at the largest
        // configured tier's delay_minutes, and unassigned_at is fixed, so there's a hard finite
        // horizon after which this can only return 0.
        $remaining = $delayService->remainingDelaySeconds($reader, $assignment);
        if ($remaining > 0) {
            Log::info('Delayed assignment notification rescheduled — reader still inside delay window', [
                'assignment_id'    => $this->assignmentId,
                'reader_id'        => $this->readerId,
                'remaining_seconds' => $remaining,
            ]);

            self::dispatch($this->assignmentId, $this->readerId, $this->context)
                ->delay(now()->addSeconds($remaining));

            return;
        }

        // Delay has elapsed — re-run the exact same gate the Accept button and the immediate-send
        // path use. Any false result now is for a reason that can't self-heal by waiting (taken,
        // cancelled, hidden, blocked, tier mismatch) — drop silently.
        if (! Gate::forUser($reader)->allows('accept', $assignment)) {
            return;
        }

        $notifier->sendDelayedNotification($assignment, $reader, $this->context);
    }
}
