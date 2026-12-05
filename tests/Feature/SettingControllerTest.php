<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * SettingController has ~39 actions but only two distinct authorization rules:
 * canManageAssignments() (admin or editor — 7 actions, including emailAllReaders
 * which spells it isAdminOrEditor(), an identical check) and isAdmin() (32 actions).
 * Asserts the authorization boundary, not full business-logic success — many of
 * these write actions need specific request bodies unrelated to what's tested here.
 */
class SettingControllerTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{0: string, 1: string}> admin-or-editor routes */
    private function adminOrEditorRoutes(): array
    {
        return [
            'index'                  => ['GET', '/settings'],
            'appearance'             => ['GET', '/settings/appearance'],
            'services-coverage'      => ['GET', '/settings/services/coverage'],
            'services-video-consulting' => ['GET', '/settings/services/video-consulting'],
            'services-assignment-delay' => ['GET', '/settings/services/assignment-delay'],
            'emails'                 => ['GET', '/settings/emails'],
            'orders'                 => ['GET', '/settings/orders'],
            'capacity-override'      => ['PATCH', '/settings/capacity-override'],
            'video-consulting'       => ['PATCH', '/settings/video-consulting'],
            'assignment-delay'       => ['PATCH', '/settings/assignment-delay'],
            'theme'                  => ['PATCH', '/settings/theme'],
            'email-all-readers'      => ['POST', '/settings/email-all-readers'],
        ];
    }

    /** @return array<string, array{0: string, 1: string}> admin-only routes */
    private function adminOnlyRoutes(): array
    {
        return [
            'logo'                              => ['POST', '/settings/logo'],
            'login-logo'                         => ['POST', '/settings/login-logo'],
            'favicon'                            => ['POST', '/settings/favicon'],
            'session-timeout'                    => ['PATCH', '/settings/session-timeout'],
            'invoice'                            => ['PATCH', '/settings/invoice'],
            'age-thresholds'                     => ['PATCH', '/settings/age-thresholds'],
            'coverage-success (view)'            => ['GET', '/settings/coverage-success'],
            'coverage-success (update)'          => ['PATCH', '/settings/coverage-success'],
            'dev-autofill'                       => ['PATCH', '/settings/dev-autofill'],
            'watermark'                          => ['PATCH', '/settings/watermark'],
            'qc-saved-replies'                   => ['PATCH', '/settings/qc-saved-replies'],
            'email-notifications'                => ['PATCH', '/settings/email-notifications'],
            'timezone'                           => ['PATCH', '/settings/timezone'],
            'followup-html'                      => ['PATCH', '/settings/followup-html'],
            'followup-response-draft'            => ['PATCH', '/settings/followup-response-draft'],
            'followup-response-draft.test'       => ['POST', '/settings/followup-response-draft/test'],
            'completion-draft'                   => ['PATCH', '/settings/completion-draft'],
            'completion-draft.test'              => ['POST', '/settings/completion-draft/test'],
            'word-counts'                        => ['PATCH', '/settings/word-counts'],
            'blocked-reader-limits'              => ['PATCH', '/settings/blocked-reader-limits'],
            'notification-history-retention'     => ['PATCH', '/settings/notification-history-retention'],
            'portal-photo'                       => ['POST', '/settings/portal-photo'],
            'about-photo'                        => ['POST', '/settings/about-photo'],
            'pay-period'                          => ['PATCH', '/settings/pay-period'],
            'reset-last-seen-all'                => ['POST', '/settings/reset-last-seen-all'],
            'reset-last-seen-me'                 => ['POST', '/settings/reset-last-seen-me'],
            'default-editor'                     => ['PATCH', '/settings/default-editor'],
            'order-log-editor'                   => ['PATCH', '/settings/order-log-editor'],
            'discount-coupon'                    => ['PATCH', '/settings/discount-coupon'],
            'commission-products.add'            => ['POST', '/settings/commission-products/add'],
            'commission-products.remove'         => ['POST', '/settings/commission-products/remove'],
            'video-consulting-durations'         => ['PATCH', '/settings/video-consulting-durations'],
            'assignment-delay-tiers'             => ['PATCH', '/settings/assignment-delay-tiers'],
        ];
    }

    private function hit(User $user, string $method, string $uri): TestResponse
    {
        return $this->actingAs($user)->call($method, $uri);
    }

    public function test_reader_is_forbidden_from_every_setting_action(): void
    {
        $reader = User::factory()->create(['role' => 'reader']);

        foreach (array_merge($this->adminOrEditorRoutes(), $this->adminOnlyRoutes()) as $name => [$method, $uri]) {
            $this->assertSame(403, $this->hit($reader, $method, $uri)->getStatusCode(), "reader should be forbidden from $name");
        }
    }

    public function test_admin_and_editor_are_admitted_to_admin_or_editor_routes(): void
    {
        $admin  = User::factory()->create(['role' => 'admin']);
        $editor = User::factory()->create(['role' => 'editor']);

        foreach ($this->adminOrEditorRoutes() as $name => [$method, $uri]) {
            $this->assertNotEquals(403, $this->hit($admin, $method, $uri)->getStatusCode(), "admin should not be forbidden from $name");
            $this->assertNotEquals(403, $this->hit($editor, $method, $uri)->getStatusCode(), "editor should not be forbidden from $name");
        }
    }

    public function test_editor_is_forbidden_from_admin_only_routes(): void
    {
        $editor = User::factory()->create(['role' => 'editor']);

        foreach ($this->adminOnlyRoutes() as $name => [$method, $uri]) {
            $this->assertSame(403, $this->hit($editor, $method, $uri)->getStatusCode(), "editor should be forbidden from $name");
        }
    }

    public function test_admin_is_admitted_to_admin_only_routes(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        foreach ($this->adminOnlyRoutes() as $name => [$method, $uri]) {
            $status = $this->hit($admin, $method, $uri)->getStatusCode();
            $this->assertNotEquals(403, $status, "admin should not be forbidden from $name (got $status)");
        }
    }

    public function test_admin_can_save_a_video_consulting_duration_with_base_rate_percent(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $response = $this->actingAs($admin)->patch('/settings/video-consulting-durations', [
            'durations' => [[
                'id' => null, 'minutes' => 60, 'label' => '60 Minutes',
                'base_rate' => 100, 'base_rate_percent' => 15,
                'min_reader_rate' => 149, 'max_reader_rate' => 5000, 'enabled' => true,
            ]],
        ]);

        $response->assertRedirect(route('settings.services.video-consulting'));
        $this->assertDatabaseHas('video_consulting_durations', [
            'minutes' => 60, 'label' => '60 Minutes', 'base_rate_percent' => 15,
        ]);
    }

    public function test_video_consulting_duration_base_rate_percent_over_100_is_rejected(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $response = $this->actingAs($admin)->patch('/settings/video-consulting-durations', [
            'durations' => [[
                'id' => null, 'minutes' => 60, 'label' => '60 Minutes',
                'base_rate' => 100, 'base_rate_percent' => 101,
                'min_reader_rate' => 149, 'max_reader_rate' => 5000, 'enabled' => true,
            ]],
        ]);

        $response->assertSessionHasErrors('durations.0.base_rate_percent');
    }

    public function test_video_consulting_duration_base_rate_percent_defaults_to_zero_when_omitted(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $response = $this->actingAs($admin)->patch('/settings/video-consulting-durations', [
            'durations' => [[
                'id' => null, 'minutes' => 30, 'label' => '30 Minutes',
                'base_rate' => 20, 'min_reader_rate' => 10, 'max_reader_rate' => 100, 'enabled' => true,
            ]],
        ]);

        $response->assertRedirect(route('settings.services.video-consulting'));
        $this->assertDatabaseHas('video_consulting_durations', ['minutes' => 30, 'base_rate_percent' => 0]);
    }

    public function test_admin_can_save_assignment_delay_settings(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $response = $this->actingAs($admin)->patch('/settings/assignment-delay', [
            'assignment_delay_enabled'     => '1',
            'lookback_minutes'             => 2880,
            'assignment_delay_rush_exempt' => '1',
        ]);

        $response->assertRedirect(route('settings.services.assignment-delay'));
        $this->assertSame(['enabled' => true, 'lookback_minutes' => 2880, 'rush_exempt' => true], \App\Models\Setting::getAssignmentDelaySettings());
    }

    public function test_admin_can_save_assignment_delay_tiers(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $response = $this->actingAs($admin)->patch('/settings/assignment-delay-tiers', [
            'tiers' => [
                ['id' => null, 'min_completed_count' => 1, 'delay_minutes' => 60],
                ['id' => null, 'min_completed_count' => 2, 'delay_minutes' => 120],
            ],
        ]);

        $response->assertRedirect(route('settings.services.assignment-delay'));
        $this->assertDatabaseHas('assignment_delay_tiers', ['min_completed_count' => 1, 'delay_minutes' => 60]);
        $this->assertDatabaseHas('assignment_delay_tiers', ['min_completed_count' => 2, 'delay_minutes' => 120]);
    }

    public function test_assignment_delay_tiers_with_duplicate_thresholds_are_rejected(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $response = $this->actingAs($admin)->patch('/settings/assignment-delay-tiers', [
            'tiers' => [
                ['id' => null, 'min_completed_count' => 1, 'delay_minutes' => 60],
                ['id' => null, 'min_completed_count' => 1, 'delay_minutes' => 180],
            ],
        ]);

        $response->assertSessionHasErrors('tiers');
        $this->assertDatabaseCount('assignment_delay_tiers', 0);
    }

    public function test_resubmitting_assignment_delay_tiers_without_a_row_deletes_it(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $tier = \App\Models\AssignmentDelayTier::create(['min_completed_count' => 1, 'delay_minutes' => 60, 'sort_order' => 0]);

        $this->actingAs($admin)->patch('/settings/assignment-delay-tiers', ['tiers' => []]);

        $this->assertDatabaseMissing('assignment_delay_tiers', ['id' => $tier->id]);
    }
}
