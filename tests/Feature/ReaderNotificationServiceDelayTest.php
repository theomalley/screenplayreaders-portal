<?php

namespace Tests\Feature;

use App\Jobs\SendDelayedAssignmentNotification;
use App\Mail\NewAssignmentMail;
use App\Models\Assignment;
use App\Models\AssignmentDelayTier;
use App\Models\Setting;
use App\Models\Tier;
use App\Models\User;
use App\Services\ReaderNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ReaderNotificationServiceDelayTest extends TestCase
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

    public function test_delayed_reader_gets_a_dispatched_job_instead_of_an_immediate_mail(): void
    {
        Mail::fake();
        Queue::fake();
        $this->enable();
        AssignmentDelayTier::create(['min_completed_count' => 1, 'delay_minutes' => 60, 'sort_order' => 0]);

        $tier1 = Tier::create(['name' => 'Tier 1', 'position' => 1]);
        $reader = $this->makeReader([$tier1->id]);
        $this->markCompleted($reader);

        $assignment = $this->makeAssignment([$tier1->id]);

        (new ReaderNotificationService())->notifyNewAssignment($assignment);

        Mail::assertNothingSent();
        Queue::assertPushed(SendDelayedAssignmentNotification::class, function ($job) use ($assignment, $reader) {
            return $job->assignmentId === $assignment->id && $job->readerId === $reader->id;
        });
    }

    public function test_non_delayed_reader_still_gets_an_immediate_mail(): void
    {
        Mail::fake();
        Queue::fake();
        $this->enable();
        AssignmentDelayTier::create(['min_completed_count' => 1, 'delay_minutes' => 60, 'sort_order' => 0]);

        $tier1 = Tier::create(['name' => 'Tier 1', 'position' => 1]);
        $reader = $this->makeReader([$tier1->id]);
        // No completions — under every tier threshold.

        $assignment = $this->makeAssignment([$tier1->id]);

        (new ReaderNotificationService())->notifyNewAssignment($assignment);

        Mail::assertQueued(NewAssignmentMail::class, fn ($mail) => $mail->hasTo($reader->email));
        Queue::assertNotPushed(SendDelayedAssignmentNotification::class);
    }

    public function test_feature_disabled_never_delays_notification(): void
    {
        Mail::fake();
        Queue::fake();
        AssignmentDelayTier::create(['min_completed_count' => 0, 'delay_minutes' => 6000, 'sort_order' => 0]);

        $tier1 = Tier::create(['name' => 'Tier 1', 'position' => 1]);
        $reader = $this->makeReader([$tier1->id]);

        $assignment = $this->makeAssignment([$tier1->id]);

        (new ReaderNotificationService())->notifyNewAssignment($assignment);

        Mail::assertQueued(NewAssignmentMail::class, fn ($mail) => $mail->hasTo($reader->email));
    }
}
