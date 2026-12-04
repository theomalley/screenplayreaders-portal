<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\AssignmentDelayTier;
use App\Models\Setting;
use App\Models\User;
use App\Services\AssignmentDelayService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AssignmentDelayServiceTest extends TestCase
{
    use RefreshDatabase;

    private function makeReader(): User
    {
        $user = User::factory()->create(['role' => 'reader']);
        $user->readerProfile()->create([
            'initials'   => strtoupper(substr($user->name, 0, 2)),
            'first_name' => 'Test',
            'last_name'  => 'Reader',
        ]);

        return $user->fresh('readerProfile');
    }

    private function makeCompletedAssignment(User $reader, \DateTimeInterface|string $completedAt): Assignment
    {
        return Assignment::create([
            'order_number'        => 'TEST-' . random_int(100000, 999999),
            'script_title'        => 'Test Script',
            'writer_name'         => 'Test Writer',
            'page_count'          => 100,
            'pay_rate'            => 50,
            'status'              => Assignment::STATUS_COMPLETED,
            'assigned_reader_id'  => $reader->id,
            'completed_at'        => $completedAt,
        ]);
    }

    private function enable(int $lookbackHours = 24, bool $rushExempt = true): void
    {
        Setting::setValue('assignment_delay_enabled', '1');
        Setting::setValue('assignment_delay_lookback_hours', $lookbackHours);
        Setting::setValue('assignment_delay_rush_exempt', $rushExempt ? '1' : '0');
    }

    public function test_delay_is_zero_when_feature_disabled(): void
    {
        $reader = $this->makeReader();
        $this->makeCompletedAssignment($reader, now());
        AssignmentDelayTier::create(['min_completed_count' => 1, 'delay_hours' => 5, 'sort_order' => 0]);

        $this->assertSame(0.0, (new AssignmentDelayService())->delayHoursFor($reader));
    }

    public function test_delay_is_zero_for_a_non_reader(): void
    {
        $this->enable();
        AssignmentDelayTier::create(['min_completed_count' => 0, 'delay_hours' => 5, 'sort_order' => 0]);

        $admin = User::factory()->create(['role' => 'admin']);

        $this->assertSame(0.0, (new AssignmentDelayService())->delayHoursFor($admin));
    }

    public function test_highest_qualifying_tier_wins(): void
    {
        $this->enable();
        AssignmentDelayTier::create(['min_completed_count' => 1, 'delay_hours' => 1, 'sort_order' => 0]);
        AssignmentDelayTier::create(['min_completed_count' => 2, 'delay_hours' => 2, 'sort_order' => 1]);
        AssignmentDelayTier::create(['min_completed_count' => 3, 'delay_hours' => 3, 'sort_order' => 2]);

        $reader = $this->makeReader();
        $this->makeCompletedAssignment($reader, now());
        $this->makeCompletedAssignment($reader, now());

        $service = new AssignmentDelayService();
        $this->assertSame(2, $service->completedCountInWindow($reader));
        $this->assertSame(2.0, $service->delayHoursFor($reader));
    }

    public function test_no_delay_when_reader_is_under_every_tier_threshold(): void
    {
        $this->enable();
        AssignmentDelayTier::create(['min_completed_count' => 1, 'delay_hours' => 1, 'sort_order' => 0]);

        $reader = $this->makeReader();

        $this->assertSame(0.0, (new AssignmentDelayService())->delayHoursFor($reader));
    }

    public function test_completed_count_respects_the_lookback_window(): void
    {
        $this->enable(lookbackHours: 24);

        $reader = $this->makeReader();
        $this->makeCompletedAssignment($reader, now()->subHours(23)); // inside window
        $this->makeCompletedAssignment($reader, now()->subHours(25)); // outside window

        $this->assertSame(1, (new AssignmentDelayService())->completedCountInWindow($reader));
    }

    public function test_remaining_delay_is_zero_for_rush_when_rush_exempt(): void
    {
        $this->enable(rushExempt: true);
        AssignmentDelayTier::create(['min_completed_count' => 1, 'delay_hours' => 1, 'sort_order' => 0]);

        $reader = $this->makeReader();
        $this->makeCompletedAssignment($reader, now());

        $assignment = Assignment::create([
            'order_number' => 'TEST-' . random_int(100000, 999999),
            'script_title' => 'Test Script',
            'writer_name'  => 'Test Writer',
            'page_count'   => 100,
            'pay_rate'     => 50,
            'status'       => Assignment::STATUS_UNASSIGNED,
            'unassigned_at' => now(),
            'rush'         => true,
        ]);

        $this->assertSame(0, (new AssignmentDelayService())->remainingDelaySeconds($reader, $assignment));
        $this->assertTrue((new AssignmentDelayService())->isVisibleNow($reader, $assignment));
    }

    public function test_remaining_delay_counts_down_from_unassigned_at(): void
    {
        $this->enable(rushExempt: false);
        AssignmentDelayTier::create(['min_completed_count' => 1, 'delay_hours' => 2, 'sort_order' => 0]);

        $reader = $this->makeReader();
        $this->makeCompletedAssignment($reader, now());

        $assignment = Assignment::create([
            'order_number'  => 'TEST-' . random_int(100000, 999999),
            'script_title'  => 'Test Script',
            'writer_name'   => 'Test Writer',
            'page_count'    => 100,
            'pay_rate'      => 50,
            'status'        => Assignment::STATUS_UNASSIGNED,
            'unassigned_at' => now()->subHour(),
        ]);

        $service = new AssignmentDelayService();
        $this->assertFalse($service->isVisibleNow($reader, $assignment));
        $this->assertGreaterThan(0, $service->remainingDelaySeconds($reader, $assignment));

        $assignment->update(['unassigned_at' => now()->subHours(3)]);
        $this->assertTrue($service->isVisibleNow($reader->fresh(), $assignment->fresh()));
    }
}
