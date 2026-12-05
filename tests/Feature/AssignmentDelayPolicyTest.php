<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\AssignmentDelayTier;
use App\Models\Setting;
use App\Models\Tier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AssignmentDelayPolicyTest extends TestCase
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
            'initials'   => strtoupper(substr($user->name, 0, 2)),
            'first_name' => 'Test',
            'last_name'  => 'Reader',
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

    public function test_reader_still_inside_delay_window_cannot_accept(): void
    {
        $this->enable();
        AssignmentDelayTier::create(['min_completed_count' => 1, 'delay_minutes' => 60, 'sort_order' => 0]);

        $tier1 = Tier::create(['name' => 'Tier 1', 'position' => 1]);
        $reader = $this->makeReader([$tier1->id]);

        Assignment::create([
            'order_number' => 'TEST-' . random_int(100000, 999999),
            'script_title' => 'x', 'writer_name' => 'x', 'page_count' => 1, 'pay_rate' => 50,
            'status' => Assignment::STATUS_COMPLETED, 'assigned_reader_id' => $reader->id, 'completed_at' => now(),
        ]);

        $assignment = $this->makeAssignment([$tier1->id], ['unassigned_at' => now()]);

        $this->assertFalse($reader->can('accept', $assignment));
    }

    public function test_reader_can_accept_once_delay_elapses(): void
    {
        $this->enable();
        AssignmentDelayTier::create(['min_completed_count' => 1, 'delay_minutes' => 60, 'sort_order' => 0]);

        $tier1 = Tier::create(['name' => 'Tier 1', 'position' => 1]);
        $reader = $this->makeReader([$tier1->id]);

        Assignment::create([
            'order_number' => 'TEST-' . random_int(100000, 999999),
            'script_title' => 'x', 'writer_name' => 'x', 'page_count' => 1, 'pay_rate' => 50,
            'status' => Assignment::STATUS_COMPLETED, 'assigned_reader_id' => $reader->id, 'completed_at' => now(),
        ]);

        $assignment = $this->makeAssignment([$tier1->id], ['unassigned_at' => now()->subHours(2)]);

        $this->assertTrue($reader->can('accept', $assignment));
    }

    public function test_admin_and_editor_always_bypass_the_delay(): void
    {
        $this->enable();
        AssignmentDelayTier::create(['min_completed_count' => 0, 'delay_minutes' => 6000, 'sort_order' => 0]);

        $tier1 = Tier::create(['name' => 'Tier 1', 'position' => 1]);
        $admin = User::factory()->create(['role' => 'admin']);
        $editor = User::factory()->create(['role' => 'editor']);

        $assignment = $this->makeAssignment([$tier1->id], ['unassigned_at' => now()]);

        $this->assertTrue($admin->can('accept', $assignment));
        $this->assertTrue($editor->can('accept', $assignment));
    }

    public function test_rush_assignment_bypasses_the_delay_when_rush_is_exempt(): void
    {
        $this->enable(rushExempt: true);
        AssignmentDelayTier::create(['min_completed_count' => 1, 'delay_minutes' => 60, 'sort_order' => 0]);

        $tier1 = Tier::create(['name' => 'Tier 1', 'position' => 1]);
        $reader = $this->makeReader([$tier1->id]);

        Assignment::create([
            'order_number' => 'TEST-' . random_int(100000, 999999),
            'script_title' => 'x', 'writer_name' => 'x', 'page_count' => 1, 'pay_rate' => 50,
            'status' => Assignment::STATUS_COMPLETED, 'assigned_reader_id' => $reader->id, 'completed_at' => now(),
        ]);

        $assignment = $this->makeAssignment([$tier1->id], ['unassigned_at' => now(), 'rush' => true]);

        $this->assertTrue($reader->can('accept', $assignment));
    }

    public function test_feature_disabled_never_delays_anyone(): void
    {
        AssignmentDelayTier::create(['min_completed_count' => 0, 'delay_minutes' => 6000, 'sort_order' => 0]);

        $tier1 = Tier::create(['name' => 'Tier 1', 'position' => 1]);
        $reader = $this->makeReader([$tier1->id]);

        $assignment = $this->makeAssignment([$tier1->id], ['unassigned_at' => now()]);

        $this->assertTrue($reader->can('accept', $assignment));
    }
}
