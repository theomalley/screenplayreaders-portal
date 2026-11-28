<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Deleting a call recording off Whereby's cloud storage or the portal's own Spaces
 * archive is admin-only — editors can still view/download (see
 * AssignmentControllerExtraActionsTest's streamRecording coverage) but not delete either copy.
 */
class VideoConsultingRecordingDeletionTest extends TestCase
{
    use RefreshDatabase;

    private function makeAssignment(array $overrides = []): Assignment
    {
        return Assignment::create(array_merge([
            'order_number'                      => 'TEST-VC-' . random_int(100000, 999999),
            'assignment_type'                    => Assignment::TYPE_VIDEO_CONSULTING,
            'script_title'                       => '30 Minutes Video Consulting Call',
            'writer_name'                        => 'N/A (test booking)',
            'pay_rate'                            => 50,
            'status'                              => Assignment::STATUS_QC,
            'is_test'                             => true,
            'video_consulting_recording_path'    => 'video-consulting/TEST-VC/1-recording.mp4',
            'video_consulting_last_recording_id' => 'rec-123',
        ], $overrides));
    }

    public function test_editor_is_forbidden_from_deleting_whereby_recording(): void
    {
        $editor     = User::factory()->create(['role' => 'editor']);
        $assignment = $this->makeAssignment();

        $this->actingAs($editor)
            ->delete("/assignments/{$assignment->id}/recording/whereby")
            ->assertForbidden();

        $this->assertNull($assignment->fresh()->video_consulting_recording_deleted_from_whereby_at);
    }

    public function test_editor_is_forbidden_from_deleting_spaces_recording(): void
    {
        $editor     = User::factory()->create(['role' => 'editor']);
        $assignment = $this->makeAssignment();

        $this->actingAs($editor)
            ->delete("/assignments/{$assignment->id}/recording/spaces")
            ->assertForbidden();

        $this->assertNull($assignment->fresh()->video_consulting_recording_deleted_from_spaces_at);
    }

    public function test_reader_is_forbidden_from_deleting_either_copy(): void
    {
        $reader     = User::factory()->create(['role' => 'reader']);
        $assignment = $this->makeAssignment();

        $this->actingAs($reader)->delete("/assignments/{$assignment->id}/recording/whereby")->assertForbidden();
        $this->actingAs($reader)->delete("/assignments/{$assignment->id}/recording/spaces")->assertForbidden();
    }

    public function test_admin_can_delete_whereby_recording(): void
    {
        config(['services.whereby.api_key' => 'test-api-key']);
        Http::fake(['api.whereby.dev/v1/recordings/*' => Http::response('', 204)]);

        $admin      = User::factory()->create(['role' => 'admin']);
        $assignment = $this->makeAssignment();

        $this->actingAs($admin)
            ->delete("/assignments/{$assignment->id}/recording/whereby")
            ->assertRedirect();

        Http::assertSent(fn ($request) => $request->url() === 'https://api.whereby.dev/v1/recordings/rec-123'
            && $request->method() === 'DELETE');

        $this->assertNotNull($assignment->fresh()->video_consulting_recording_deleted_from_whereby_at);
        // The Spaces copy is a separate action entirely.
        $this->assertNull($assignment->fresh()->video_consulting_recording_deleted_from_spaces_at);
    }

    public function test_admin_can_delete_spaces_recording(): void
    {
        Storage::fake('do_spaces');
        $assignment = $this->makeAssignment();
        Storage::disk('do_spaces')->put($assignment->video_consulting_recording_path, 'fake-video-bytes');

        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->delete("/assignments/{$assignment->id}/recording/spaces")
            ->assertRedirect();

        Storage::disk('do_spaces')->assertMissing($assignment->video_consulting_recording_path);
        $this->assertNotNull($assignment->fresh()->video_consulting_recording_deleted_from_spaces_at);
        // Whereby's own copy is a separate action entirely.
        $this->assertNull($assignment->fresh()->video_consulting_recording_deleted_from_whereby_at);
    }

    public function test_deleted_spaces_recording_404s_on_playback_and_download(): void
    {
        $admin      = User::factory()->create(['role' => 'admin']);
        $assignment = $this->makeAssignment([
            'video_consulting_recording_deleted_from_spaces_at' => now(),
        ]);

        $this->actingAs($admin)->get("/assignments/{$assignment->id}/recording")->assertNotFound();
        $this->actingAs($admin)->get("/assignments/{$assignment->id}/recording/download")->assertNotFound();
    }
}
