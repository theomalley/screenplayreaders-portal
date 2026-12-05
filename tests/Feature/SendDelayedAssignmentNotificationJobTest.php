<?php

namespace Tests\Feature;

use App\Jobs\SendDelayedAssignmentNotification;
use App\Mail\NewAssignmentMail;
use App\Models\Assignment;
use App\Models\AssignmentDelayTier;
use App\Models\Setting;
use App\Models\Tier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class SendDelayedAssignmentNotificationJobTest extends TestCase
{
    use RefreshDatabase;

    private function enable(int $lookbackMinutes = 1440, bool $rushExempt = false): void
    {
        Setting::setValue('assignment_delay_enabled', '1');
        Setting::setValue('assignment_delay_lookback_minutes', $lookbackMinutes);
        Setting::setValue('assignment_delay_rush_exempt', $rushExempt ? '1' : '0');
    }

    private function makeReader(array $tierIds = []): User
    {
        $user = User::factory()->create(['role' => 'reader']);
        $profile = $user->readerProfile()->create([
            'initials'              => strtoupper(substr($user->name, 0, 2)),
            'first_name'            => 'Test',
            'last_name'             => 'Reader',
            'email_notifications'   => true,
            'email_notify_any'      => true,
            'email_notify_rush'     => true,
            'email_notify_requests' => true,
        ]);
        if ($tierIds) {
            $profile->tiers()->sync($tierIds);
        }

        return $user->fresh('readerProfile');
    }

    private function makeAssignment(array $tierIds, array $overrides = []): Assignment
    {
        $assignment = Assignment::create(array_merge([
            'order_number'  => 'TEST-' . random_int(100000, 999999),
            'script_title'  => 'Test Script',
            'writer_name'   => 'Test Writer',
            'page_count'    => 100,
            'pay_rate'      => 50,
            'status'        => Assignment::STATUS_UNASSIGNED,
            'unassigned_at' => now(),
        ], $overrides));

        $assignment->tiers()->sync($tierIds);

        return $assignment->fresh('tiers');
    }

    private function markCompleted(User $reader): void
    {
        Assignment::create([
            'order_number' => 'TEST-' . random_int(100000, 999999),
            'script_title' => 'Completed', 'writer_name' => 'x', 'page_count' => 1, 'pay_rate' => 50,
            'status' => Assignment::STATUS_COMPLETED, 'assigned_reader_id' => $reader->id, 'completed_at' => now(),
        ]);
    }

    public function test_job_sends_once_eligible(): void
    {
        Mail::fake();
        $this->enable();
        AssignmentDelayTier::create(['min_completed_count' => 1, 'delay_minutes' => 60, 'sort_order' => 0]);

        $tier1 = Tier::create(['name' => 'Tier 1', 'position' => 1]);
        $reader = $this->makeReader([$tier1->id]);
        $this->markCompleted($reader);

        // Delay already elapsed by the time the job runs.
        $assignment = $this->makeAssignment([$tier1->id], ['unassigned_at' => now()->subHours(2)]);

        (new SendDelayedAssignmentNotification($assignment->id, $reader->id, 'any'))->handle(
            app(\App\Services\AssignmentDelayService::class),
            app(\App\Services\ReaderNotificationService::class),
        );

        Mail::assertQueued(NewAssignmentMail::class, fn ($mail) => $mail->hasTo($reader->email));
    }

    public function test_job_drops_silently_when_assignment_was_taken_in_the_meantime(): void
    {
        Mail::fake();
        $this->enable();
        AssignmentDelayTier::create(['min_completed_count' => 1, 'delay_minutes' => 60, 'sort_order' => 0]);

        $tier1 = Tier::create(['name' => 'Tier 1', 'position' => 1]);
        $reader = $this->makeReader([$tier1->id]);
        $this->markCompleted($reader);

        $assignment = $this->makeAssignment([$tier1->id], ['unassigned_at' => now()->subHours(2)]);
        $assignment->update(['status' => Assignment::STATUS_ASSIGNED, 'assigned_reader_id' => $reader->id]);

        (new SendDelayedAssignmentNotification($assignment->id, $reader->id, 'any'))->handle(
            app(\App\Services\AssignmentDelayService::class),
            app(\App\Services\ReaderNotificationService::class),
        );

        Mail::assertNothingQueued();
    }

    public function test_job_reschedules_itself_when_reader_escalated_into_a_longer_tier(): void
    {
        Mail::fake();
        Queue::fake();
        $this->enable();
        AssignmentDelayTier::create(['min_completed_count' => 1, 'delay_minutes' => 60, 'sort_order' => 0]);
        AssignmentDelayTier::create(['min_completed_count' => 2, 'delay_minutes' => 300, 'sort_order' => 1]);

        $tier1 = Tier::create(['name' => 'Tier 1', 'position' => 1]);
        $reader = $this->makeReader([$tier1->id]);

        // Assignment unassigned 2 hours ago — a 1-hour delay would already have elapsed.
        $assignment = $this->makeAssignment([$tier1->id], ['unassigned_at' => now()->subHours(2)]);

        // Reader completed a second script since the job was first dispatched, escalating
        // them into the 5-hour tier.
        $this->markCompleted($reader);
        $this->markCompleted($reader);

        (new SendDelayedAssignmentNotification($assignment->id, $reader->id, 'any'))->handle(
            app(\App\Services\AssignmentDelayService::class),
            app(\App\Services\ReaderNotificationService::class),
        );

        Mail::assertNothingQueued();
        Queue::assertPushed(SendDelayedAssignmentNotification::class, function ($job) use ($assignment, $reader) {
            return $job->assignmentId === $assignment->id && $job->readerId === $reader->id;
        });
    }

    public function test_job_respects_the_notification_ledger_claim(): void
    {
        Mail::fake();
        $this->enable();
        AssignmentDelayTier::create(['min_completed_count' => 1, 'delay_minutes' => 60, 'sort_order' => 0]);

        $tier1 = Tier::create(['name' => 'Tier 1', 'position' => 1]);
        $reader = $this->makeReader([$tier1->id]);
        $this->markCompleted($reader);

        $assignment = $this->makeAssignment([$tier1->id], ['unassigned_at' => now()->subHours(2)]);

        $run = fn () => (new SendDelayedAssignmentNotification($assignment->id, $reader->id, 'any'))->handle(
            app(\App\Services\AssignmentDelayService::class),
            app(\App\Services\ReaderNotificationService::class),
        );

        $run();
        $run();

        Mail::assertQueued(NewAssignmentMail::class, 1);
    }
}
