<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\AssignmentDelayTier;
use App\Models\Setting;
use App\Models\Tier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Assignment Delay feature: the reader's available-assignments list (AssignmentController::
 * index()) excludes an assignment still delay-gated for that specific reader, and the check is
 * recomputed live on every page load rather than snapshotted.
 */
class AssignmentControllerAvailableListDelayTest extends TestCase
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
            'order_number'    => 'TEST-' . random_int(100000, 999999),
            'assignment_type' => 'script_coverage',
            'writer_name'     => 'Test Writer',
            'page_count'      => 100,
            'pay_rate'        => 50,
            'status'          => Assignment::STATUS_UNASSIGNED,
            'unassigned_at'   => now(),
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

    public function test_still_delayed_assignment_is_excluded_from_the_list(): void
    {
        $this->enable();
        AssignmentDelayTier::create(['min_completed_count' => 1, 'delay_minutes' => 60, 'sort_order' => 0]);

        $tier1 = Tier::create(['name' => 'Tier 1', 'position' => 1]);
        $reader = $this->makeReader([$tier1->id]);
        $this->markCompleted($reader);

        $this->makeAssignment([$tier1->id], ['script_title' => 'Still Delayed Script', 'unassigned_at' => now()]);

        $response = $this->actingAs($reader)->get('/assignments');

        $response->assertOk();
        $response->assertDontSee('Still Delayed Script');
    }

    public function test_assignment_appears_once_delay_elapses(): void
    {
        $this->enable();
        AssignmentDelayTier::create(['min_completed_count' => 1, 'delay_minutes' => 60, 'sort_order' => 0]);

        $tier1 = Tier::create(['name' => 'Tier 1', 'position' => 1]);
        $reader = $this->makeReader([$tier1->id]);
        $this->markCompleted($reader);

        $this->makeAssignment([$tier1->id], ['script_title' => 'Elapsed Script', 'unassigned_at' => now()->subHours(2)]);

        $response = $this->actingAs($reader)->get('/assignments');

        $response->assertOk();
        $response->assertSee('Elapsed Script');
    }

    public function test_reader_with_no_recent_completions_sees_it_immediately(): void
    {
        $this->enable();
        AssignmentDelayTier::create(['min_completed_count' => 1, 'delay_minutes' => 60, 'sort_order' => 0]);

        $tier1 = Tier::create(['name' => 'Tier 1', 'position' => 1]);
        $reader = $this->makeReader([$tier1->id]);
        // No completed assignments at all — under every tier threshold.

        $this->makeAssignment([$tier1->id], ['script_title' => 'Fresh Script', 'unassigned_at' => now()]);

        $response = $this->actingAs($reader)->get('/assignments');

        $response->assertOk();
        $response->assertSee('Fresh Script');
    }

    public function test_visibility_is_recomputed_live_not_snapshotted(): void
    {
        $this->enable();
        AssignmentDelayTier::create(['min_completed_count' => 1, 'delay_minutes' => 60, 'sort_order' => 0]);

        $tier1 = Tier::create(['name' => 'Tier 1', 'position' => 1]);
        $reader = $this->makeReader([$tier1->id]);

        $this->makeAssignment([$tier1->id], ['script_title' => 'Live Recompute Script', 'unassigned_at' => now()]);

        // Before completing anything, the reader is under every tier threshold — visible.
        $this->actingAs($reader)->get('/assignments')->assertSee('Live Recompute Script');

        // Completes a script mid-session, escalating into the 1-hour-delay tier.
        $this->markCompleted($reader);

        // Same request, recomputed fresh — now excluded, with no stored "visible_at" to update.
        $this->actingAs($reader)->get('/assignments')->assertDontSee('Live Recompute Script');
    }

    public function test_rush_assignment_is_not_delayed_when_rush_is_exempt(): void
    {
        $this->enable(rushExempt: true);
        AssignmentDelayTier::create(['min_completed_count' => 1, 'delay_minutes' => 60, 'sort_order' => 0]);

        $tier1 = Tier::create(['name' => 'Tier 1', 'position' => 1]);
        $reader = $this->makeReader([$tier1->id]);
        $this->markCompleted($reader);

        $this->makeAssignment([$tier1->id], ['script_title' => 'Rush Script', 'unassigned_at' => now(), 'rush' => true]);

        $response = $this->actingAs($reader)->get('/assignments');

        $response->assertOk();
        $response->assertSee('Rush Script');
    }
}
