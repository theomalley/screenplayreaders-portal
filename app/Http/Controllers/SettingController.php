<?php

// v2.28 — 2026-12-04 | Add servicesAssignmentDelay()/updateAssignmentDelaySettings()/
//                      updateAssignmentDelayTiers() — Assignment Delay feature (enable toggle,
//                      lookback window, rush-exempt toggle, and the tiered completed-count ->
//                      delay-hours rules), mirroring the Video Consulting durations pattern
//                      (full-resubmit-and-diff, no canBeDeleted() guard needed since no rows
//                      reference a tier). See App\Services\AssignmentDelayService.
// v2.27 — 2026-11-20 | updateVideoConsultingDurations() now also accepts base_rate_percent —
//                      the company's cut can scale with a reader's own rate instead of staying
//                      flat, now that reader rates can go as high as $5000. Also removed the
//                      theme's now-fully-redundant "SR Tools > SR Video Consulting" durations UI
//                      (and its API-only proxy controller) so this Settings tab is the one and
//                      only place durations are edited.
// v2.26 — 2026-11-19 | Add updateVideoConsultingDurations() — CRUD for video-consulting
//                      call-length durations (minutes, base rate, min/max reader-rate bounds)
//                      directly on the Settings > Assignments tab; previously only manageable
//                      via the WP theme's "SR Tools > SR Video Consulting" admin page, which
//                      proxies the same data over the API. assignments() now also passes
//                      $videoConsultingDurations to the view.
// v2.25 — 2026-11-15 | updateVideoConsultingEnabled() also saves admin-configurable min/max
//                      bounds (Setting::getVideoConsultingLeadHoursBounds()) on how much lead
//                      time a reader can require before their first bookable call slot.
// v2.24 — 2026-11-07 | Add updateVideoConsultingEnabled() — sitewide on/off toggle for the
//                     video consulting feature (combined with the per-reader toggle via
//                     App\Support\VideoConsultingAccess); assignments() passes the current
//                     flag to the view.
// v2.23 — 2026-09-12 | testCompletionDraft()/testFollowupResponseDraft(): use the
//                      test_helpscout_conversation_id sent by the "Send Test Draft" button
//                      (the field's current value) instead of only the last-saved setting,
//                      and resolve short conversation numbers to HelpScout's internal ID.
// v2.22 — 2026-07-30 | Add updateQcCommissionPenalty() — admin on/off toggle for
//                     EditorCommissionService::applyQcAdjustmentForOrder()'s QC-based
//                     commission reduction; orders() passes the current flag to the view.
// v2.21 — 2026-07-23 | Authorization moved to two Gate abilities (manage-settings,
//                     manage-settings-admin-only — AppServiceProvider), replacing 39
//                     individual abort_unless(...) calls that reduced to the same two
//                     rules (canManageAssignments()/isAdminOrEditor() are the same check
//                     under two names). Covered by tests/Feature/SettingControllerTest.php.
// v2.20 — 2026-07-20 | Remove updateTier2ReleaseHours() — superseded by the new dynamic Tiers
//                      settings page (Tools > Settings > Tiers, App\Http\Controllers\TierController),
//                      where per-tier timeout_hours/escalates_to_tier_id now live.
// v2.19 — 2026-07-11 | Add updateTier2ReleaseHours() — admin-configurable hours before an
//                      unaccepted tier-1 assignment also opens to tier-2 readers.
// v2.18 — 2026-06-24 | Split settings into 4 tabbed sub-pages: General, Assignments & Coverage,
//                      Emails & Notifications, Orders & Payments. Each loads only its own data.
// v2.17 — 2026-06-23 | Add discount coupon settings — admin-configurable type, amount, duration,
//                      product restrictions, usage limits for post-coverage coupons.
// v2.16 — 2026-06-16 | updateCapacityOverride() saves capacity_override_excludes_rush_requests;
//                      index() passes $capacityOverrideExcludesRushRequests to view.
// v2.15 — 2026-06-15 | Add updateNotificationHistoryRetention() — admin-configurable
//                      expiry (in days) for Notification History rows, enforced by the
//                      notifications:prune-history scheduled command.
// v2.14 — 2026-06-15 | Add updateBlockedReaderLimits() — admin-configurable cap on how many
//                      readers a customer can block per order (1-reader vs 2R/3R tiers).
// v2.13 — 2026-06-12 | testCompletionDraft(): substitute a placeholder for {{woodiscountcode}}
//                      (no real coupon created for the test draft).
// v2.12 — 2026-06-12 | Completion draft email template — admin-editable body + send-test-draft action.
// v2.11 — 2026-06-10 | Reader download watermark — admin-configurable field toggles + custom text.
// v2.10 — 2026-06-07 | Pay period start/end day+time — admin-configurable via settings.
// v2.9 — 2026-06-03 | Word count minimums — per-field admin settings + global enable/disable.
// v2.8 — 2026-05-31 | Followup form HTML — before/after injection via settings.
// v2.7 — 2026-05-30 | Email notification text settings (headers + body messages per notification type).
// v2.6 — 2026-05-29 | QC saved replies — admin-customizable quick-insert notes for Send Back modal.
// v2.5 — 2026-05-28 | Dev autofill toggle per role (admin/editor/reader) for coverage forms.
// v2.4 — 2026-05-28 | App timezone setting (admin-configurable; used for assignment date display and input).
// v2.3 — 2026-05-27 | Age thresholds use hours (max 8760); On Desk column on all assignment tables.
// v2.2 — 2026-05-27 | Add age-threshold settings (per assignment type, configurable colour bands).
// v2.1 — 2026-05-27 | Gate logo/login-logo/favicon/session-timeout/invoice as admin-only.
// v2.0 — 2026-05-26 | Portal theme setting (Default, Midnight, Forest, Warm).
// v1.9 — 2026-05-26 | Add sr_invoice_address and invoice_email_body settings for client invoicing.
// v1.8 — 2026-05-25 | Session timeout setting.
// v1.7 — 2026-05-24 | Consolidate permissions, filenames, coverage-success into settings index.
// v1.6 — 2026-05-24 | Add favicon upload.
// v1.5 — 2026-05-24 | Use MIME-derived extension for logo uploads; add image type allowlist.
// v1.4 — 2026-05-24 | Global capacity override setting.
// v1.3 — 2026-05-24 | Coverage submission success page: admin-editable custom HTML
// v1.2 — 2026-05-23 | Separate login logo upload; nav logo no longer clickable
// v1.1 — 2026-05-23 | Add settings index page; redirect to settings after upload
// v1.0 — 2026-05-17 | Portal-wide settings: logo upload

namespace App\Http\Controllers;

use App\Models\Assignment;
use App\Models\AssignmentDelayTier;
use App\Models\FollowupToken;
use App\Models\Setting;
use App\Models\User;
use App\Models\VideoConsultingDuration;
use App\Services\HelpScoutService;
use App\Support\FilenameGenerator;
use App\Support\PayPeriod;
use App\Support\Permission;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SettingController extends Controller
{
    public function index(): View
    {
        $this->authorize('manage-settings');

        $isAdmin       = auth()->user()->isAdmin();
        $appTimezone   = Setting::getAppTimezone();
        $sessionTimeout = (int) Setting::getValue('session_timeout_minutes', 120);
        $permissionsGrid = $isAdmin ? Permission::all() : null;

        return view('settings.general', compact(
            'isAdmin', 'appTimezone', 'sessionTimeout', 'permissionsGrid',
        ));
    }

    public function appearance(): View
    {
        $this->authorize('manage-settings');

        $isAdmin       = auth()->user()->isAdmin();
        $portalTheme   = Setting::getValue('portal_theme', 'default');

        $metaFile     = storage_path('app/portal-logo-path.txt');
        $logoUrl      = is_readable($metaFile) ? asset('storage/' . trim(file_get_contents($metaFile))) : null;

        $loginMetaFile = storage_path('app/portal-login-logo-path.txt');
        $loginLogoUrl  = is_readable($loginMetaFile) ? asset('storage/' . trim(file_get_contents($loginMetaFile))) : null;

        $faviconMetaFile = storage_path('app/portal-favicon-path.txt');
        $faviconUrl      = is_readable($faviconMetaFile) ? asset('storage/' . trim(file_get_contents($faviconMetaFile))) : null;

        return view('settings.appearance', compact(
            'isAdmin', 'portalTheme', 'logoUrl', 'loginLogoUrl', 'faviconUrl',
        ));
    }

    public function servicesCoverage(): View
    {
        $this->authorize('manage-settings');

        $isAdmin = auth()->user()->isAdmin();

        $capacityOverride                     = (int) Setting::getValue('capacity_override', 0);
        $capacityOverrideEffective             = \App\Models\ReaderProfile::globalDefaultCap();
        $capacityOverrideExcludesRushRequests = (bool) Setting::getValue('capacity_override_excludes_rush_requests', true);
        $ageThresholds     = Setting::getAgeThresholds();
        $ageThresholdTypes = Setting::AGE_THRESHOLD_TYPES;
        $filenameSuffixes  = $isAdmin ? FilenameGenerator::allSuffixes() : null;
        $qcSavedReplies    = Setting::getSavedReplies();
        $coverageSuccessHtml = $isAdmin ? Setting::getValue('coverage_success_html', '') : null;
        $devAutofill = [
            'admin'  => (bool) Setting::getValue('dev_autofill_admin',  false),
            'editor' => (bool) Setting::getValue('dev_autofill_editor', false),
            'reader' => (bool) Setting::getValue('dev_autofill_reader', false),
        ];
        $wordCounts          = $isAdmin ? Setting::getWordCounts() : null;

        return view('settings.services.coverage', compact(
            'isAdmin', 'capacityOverride', 'capacityOverrideEffective', 'capacityOverrideExcludesRushRequests',
            'ageThresholds', 'ageThresholdTypes', 'filenameSuffixes',
            'qcSavedReplies', 'coverageSuccessHtml', 'devAutofill', 'wordCounts',
        ));
    }

    public function servicesVideoConsulting(): View
    {
        $this->authorize('manage-settings');

        $isAdmin = auth()->user()->isAdmin();

        $videoConsultingEnabled = \App\Support\VideoConsultingAccess::enabledGlobally();
        $videoConsultingLeadHoursBounds = Setting::getVideoConsultingLeadHoursBounds();
        $videoConsultingDurations = $isAdmin ? VideoConsultingDuration::orderBy('sort_order')->get() : null;

        return view('settings.services.video-consulting', compact(
            'isAdmin', 'videoConsultingEnabled', 'videoConsultingLeadHoursBounds', 'videoConsultingDurations',
        ));
    }

    public function servicesAssignmentDelay(): View
    {
        $this->authorize('manage-settings');

        $isAdmin = auth()->user()->isAdmin();

        $assignmentDelaySettings = Setting::getAssignmentDelaySettings();
        $assignmentDelayTiers = $isAdmin ? AssignmentDelayTier::orderByDesc('min_completed_count')->get() : null;

        return view('settings.services.assignment-delay', compact(
            'isAdmin', 'assignmentDelaySettings', 'assignmentDelayTiers',
        ));
    }

    public function emails(): View
    {
        $this->authorize('manage-settings');

        $isAdmin              = auth()->user()->isAdmin();
        $emailNotifTexts      = Setting::getEmailNotificationTexts();
        $completionDraftBody  = $isAdmin ? Setting::getCompletionDraftBody() : null;
        $testHelpscoutConvId  = $isAdmin ? Setting::getTestHelpscoutConversationId() : null;
        $followupResponseDraftBody = $isAdmin ? Setting::getFollowupResponseDraftBody() : null;
        $followupBeforeHtml   = Setting::getValue('followup_before_html', '');
        $followupAfterHtml    = Setting::getValue('followup_after_html', '');
        $followupHeading      = Setting::getValue('followup_heading', '');
        $notificationHistoryRetentionDays = $isAdmin ? Setting::getNotificationHistoryRetentionDays() : null;

        return view('settings.emails', compact(
            'isAdmin', 'emailNotifTexts', 'completionDraftBody', 'testHelpscoutConvId',
            'followupResponseDraftBody',
            'followupBeforeHtml', 'followupAfterHtml', 'followupHeading', 'notificationHistoryRetentionDays',
        ));
    }

    public function orders(): View
    {
        $this->authorize('manage-settings');

        $isAdmin         = auth()->user()->isAdmin();
        $appTimezone     = Setting::getAppTimezone();
        $payPeriod       = $isAdmin ? Setting::getPayPeriod() : null;
        $payoutSchedule  = $isAdmin ? Setting::getPayoutSchedule() : null;
        $nextPayout      = $isAdmin ? PayPeriod::nextPayoutDate() : null;
        $srInvoiceAddress = Setting::getValue('sr_invoice_address', '');
        $invoiceEmailBody = Setting::getValue('invoice_email_body', '');
        $discountCoupon   = $isAdmin ? Setting::getDiscountCouponSettings() : null;

        return view('settings.orders', compact(
            'isAdmin', 'appTimezone', 'payPeriod', 'payoutSchedule', 'nextPayout',
            'srInvoiceAddress', 'invoiceEmailBody', 'discountCoupon',
        ));
    }

    public function uploadLogo(Request $request): RedirectResponse
    {
        $this->authorize('manage-settings-admin-only');

        $request->validate(['logo' => 'required|image|mimes:jpeg,jpg,png,gif,webp|max:4096']);

        $metaFile = storage_path('app/portal-logo-path.txt');

        if (is_readable($metaFile)) {
            $old = trim(file_get_contents($metaFile));
            if ($old) {
                Storage::disk('public')->delete($old);
            }
        }

        $ext      = $request->file('logo')->extension();
        $filename = 'portal/portal-logo.' . $ext;
        Storage::disk('public')->putFileAs('portal', $request->file('logo'), 'portal-logo.' . $ext);
        file_put_contents($metaFile, $filename);

        return redirect()->route('settings.index')->with('success', 'Logo updated.');
    }

    public function uploadLoginLogo(Request $request): RedirectResponse
    {
        $this->authorize('manage-settings-admin-only');

        $request->validate(['login_logo' => 'required|image|mimes:jpeg,jpg,png,gif,webp|max:4096']);

        $metaFile = storage_path('app/portal-login-logo-path.txt');

        if (is_readable($metaFile)) {
            $old = trim(file_get_contents($metaFile));
            if ($old) {
                Storage::disk('public')->delete($old);
            }
        }

        $ext      = $request->file('login_logo')->extension();
        $filename = 'portal/portal-login-logo.' . $ext;
        Storage::disk('public')->putFileAs('portal', $request->file('login_logo'), 'portal-login-logo.' . $ext);
        file_put_contents($metaFile, $filename);

        return redirect()->route('settings.index')->with('success', 'Login logo updated.');
    }

    public function uploadFavicon(Request $request): RedirectResponse
    {
        $this->authorize('manage-settings-admin-only');

        $request->validate(['favicon' => 'required|file|mimes:png,ico,svg,webp|max:512']);

        $metaFile = storage_path('app/portal-favicon-path.txt');

        if (is_readable($metaFile)) {
            $old = trim(file_get_contents($metaFile));
            if ($old) {
                Storage::disk('public')->delete($old);
            }
        }

        $ext      = $request->file('favicon')->extension();
        $filename = 'portal/portal-favicon.' . $ext;
        Storage::disk('public')->putFileAs('portal', $request->file('favicon'), 'portal-favicon.' . $ext);
        file_put_contents($metaFile, $filename);

        return redirect()->route('settings.index')->with('success', 'Favicon updated.');
    }

    public function updateCapacityOverride(Request $request): RedirectResponse
    {
        $this->authorize('manage-settings');

        $request->validate(['capacity_override' => 'nullable|integer|min:0|max:99']);

        $value = (int) $request->input('capacity_override', 0);
        Setting::setValue('capacity_override', $value);
        Setting::setValue(
            'capacity_override_excludes_rush_requests',
            $request->boolean('capacity_override_excludes_rush_requests') ? '1' : '0'
        );

        $effective = $value > 0 ? $value : \App\Models\ReaderProfile::globalDefaultCap();

        return redirect()->route('settings.services.coverage')->with('success',
            "Default capacity set to {$effective} assignment" . ($effective === 1 ? '' : 's') . ' for all readers (individual overrides still apply).');
    }

    /**
     * Sitewide kill switch for video consulting (see App\Support\VideoConsultingAccess), plus
     * the admin-configurable min/max bounds on how much lead time a reader can require before
     * their first bookable slot (ReaderProfile.video_consulting_min_lead_hours) — enforced in
     * VideoConsultingAvailabilityController::update() and
     * ReaderProfileController::updateVideoConsultingAvailability().
     */
    public function updateVideoConsultingEnabled(Request $request): RedirectResponse
    {
        $this->authorize('manage-settings');

        $data = $request->validate([
            'lead_hours_min' => ['nullable', 'integer', 'min:0', 'max:720'],
            'lead_hours_max' => ['nullable', 'integer', 'min:0', 'max:720', 'gte:lead_hours_min'],
        ]);

        Setting::setValue('video_consulting_enabled', $request->boolean('video_consulting_enabled') ? '1' : '0');
        Setting::setValue('video_consulting_lead_hours_min', $data['lead_hours_min'] ?? Setting::VIDEO_CONSULTING_LEAD_HOURS_DEFAULTS['min']);
        Setting::setValue('video_consulting_lead_hours_max', $data['lead_hours_max'] ?? Setting::VIDEO_CONSULTING_LEAD_HOURS_DEFAULTS['max']);

        return redirect()->route('settings.services.video-consulting')->with('success', 'Video consulting setting updated.');
    }

    /**
     * Call-length durations for video consulting — minutes, admin base rate (+ base rate %,
     * added 2026-11-20 so the company's cut can scale with a reader's own rate — see
     * VideoConsultingDuration::effectiveBaseRate()), and the min/max reader-rate bounds enforced
     * wherever a reader sets their own rate (VideoConsultingRateController,
     * ReaderProfileController/EditorProfileController's rate-update methods). The whole list is
     * resubmitted on every save (same convention as updateQcSavedReplies()); a row missing from the
     * resubmission is deleted if it has no rate/booking history yet, otherwise just disabled —
     * mirrors VideoConsultingDuration::canBeDeleted()'s guard.
     */
    public function updateVideoConsultingDurations(Request $request): RedirectResponse
    {
        $this->authorize('manage-settings-admin-only');

        $data = $request->validate([
            'durations'                   => 'nullable|array',
            'durations.*.id'              => 'nullable|integer',
            'durations.*.minutes'         => 'required|integer|min:1|max:600',
            'durations.*.label'           => 'required|string|max:255',
            'durations.*.base_rate'       => 'required|numeric|min:0|max:9999.99',
            'durations.*.base_rate_percent' => 'nullable|numeric|min:0|max:100',
            'durations.*.min_reader_rate' => 'required|numeric|min:0|max:9999.99',
            'durations.*.max_reader_rate' => 'required|numeric|min:0|max:9999.99',
            'durations.*.enabled'         => 'nullable|boolean',
        ]);

        $rows = $data['durations'] ?? [];

        foreach ($rows as $i => $row) {
            if ((float) $row['max_reader_rate'] < (float) $row['min_reader_rate']) {
                return back()->withErrors(["durations.{$i}.max_reader_rate" => 'Max reader rate must be >= min reader rate.'])->withInput();
            }
        }

        $kept     = [];
        $warnings = [];

        foreach ($rows as $i => $row) {
            $attrs = [
                'minutes'         => (int) $row['minutes'],
                'label'           => trim($row['label']),
                'base_rate'         => (float) $row['base_rate'],
                'base_rate_percent' => (float) ($row['base_rate_percent'] ?? 0),
                'min_reader_rate' => (float) $row['min_reader_rate'],
                'max_reader_rate' => (float) $row['max_reader_rate'],
                'enabled'         => ! empty($row['enabled']),
                'sort_order'      => $i,
            ];

            $duration = ! empty($row['id']) ? VideoConsultingDuration::find($row['id']) : null;

            if ($duration) {
                $duration->update($attrs);
            } else {
                $duration = VideoConsultingDuration::create($attrs);
            }

            $kept[] = $duration->id;
        }

        foreach (VideoConsultingDuration::whereNotIn('id', $kept)->get() as $removed) {
            if ($removed->canBeDeleted()) {
                $removed->delete();
            } else {
                $removed->update(['enabled' => false]);
                $warnings[] = "\"{$removed->label}\" has reader rates or bookings attached — disabled instead of removed.";
            }
        }

        if (! empty($warnings)) {
            return redirect()->route('settings.services.video-consulting')->with('warning', implode(' ', $warnings));
        }

        return redirect()->route('settings.services.video-consulting')->with('success', 'Video consulting durations saved.');
    }

    /**
     * Assignment Delay scalars: on/off, the global lookback window (minutes) used by every tier,
     * and whether rush assignments are exempt from the delay entirely. See
     * App\Services\AssignmentDelayService.
     */
    public function updateAssignmentDelaySettings(Request $request): RedirectResponse
    {
        $this->authorize('manage-settings');

        $data = $request->validate([
            'lookback_minutes' => ['required', 'integer', 'min:1', 'max:43200'],
        ]);

        Setting::setValue('assignment_delay_enabled', $request->boolean('assignment_delay_enabled') ? '1' : '0');
        Setting::setValue('assignment_delay_lookback_minutes', $data['lookback_minutes']);
        Setting::setValue('assignment_delay_rush_exempt', $request->boolean('assignment_delay_rush_exempt') ? '1' : '0');

        return redirect()->route('settings.services.assignment-delay')->with('success', 'Assignment delay settings updated.');
    }

    /**
     * Tiered rules (completed-assignments-in-window threshold -> delay minutes). The whole list
     * is resubmitted on every save (same convention as updateVideoConsultingDurations()); unlike
     * video consulting durations, no rows reference a tier, so one missing from the resubmission
     * is simply deleted — no canBeDeleted()-style guard needed.
     */
    public function updateAssignmentDelayTiers(Request $request): RedirectResponse
    {
        $this->authorize('manage-settings-admin-only');

        $data = $request->validate([
            'tiers'                        => 'nullable|array',
            'tiers.*.id'                   => 'nullable|integer',
            'tiers.*.min_completed_count'  => 'required|integer|min:0|max:1000',
            'tiers.*.delay_minutes'        => 'required|integer|min:0|max:43200',
        ]);

        $rows = $data['tiers'] ?? [];

        $thresholds = array_map(fn ($row) => (int) $row['min_completed_count'], $rows);
        if (count($thresholds) !== count(array_unique($thresholds))) {
            return back()->withErrors(['tiers' => 'Each tier must have a different "completed assignments" threshold.'])->withInput();
        }

        $kept = [];

        foreach ($rows as $i => $row) {
            $attrs = [
                'min_completed_count' => (int) $row['min_completed_count'],
                'delay_minutes'       => (int) $row['delay_minutes'],
                'sort_order'          => $i,
            ];

            $tier = ! empty($row['id']) ? AssignmentDelayTier::find($row['id']) : null;

            if ($tier) {
                $tier->update($attrs);
            } else {
                $tier = AssignmentDelayTier::create($attrs);
            }

            $kept[] = $tier->id;
        }

        AssignmentDelayTier::whereNotIn('id', $kept)->delete();

        return redirect()->route('settings.services.assignment-delay')->with('success', 'Assignment delay tiers saved.');
    }

    public function updateSessionTimeout(Request $request): RedirectResponse
    {
        $this->authorize('manage-settings-admin-only');

        $request->validate(['session_timeout_minutes' => 'required|integer|min:5|max:1440']);

        $value = (int) $request->input('session_timeout_minutes');
        Setting::setValue('session_timeout_minutes', $value);

        return redirect()->route('settings.index')->with('success', "Session timeout set to {$value} minute" . ($value === 1 ? '' : 's') . '.');
    }

    public function updateInvoiceSettings(Request $request): RedirectResponse
    {
        $this->authorize('manage-settings-admin-only');

        $request->validate([
            'sr_invoice_address' => 'nullable|string|max:1000',
            'invoice_email_body' => 'nullable|string',
        ]);

        Setting::setValue('sr_invoice_address', trim($request->input('sr_invoice_address', '')));
        Setting::setValue('invoice_email_body', trim($request->input('invoice_email_body', '')));

        return back()->with('success', 'Invoice settings saved.');
    }

    public function updateTheme(Request $request): RedirectResponse
    {
        $this->authorize('manage-settings');

        $request->validate(['portal_theme' => 'required|in:default,midnight,forest,warm,ocean,slate,rose,dusk,crimson,steel,teal,mocha,arctic,noir']);

        Setting::setValue('portal_theme', $request->input('portal_theme'));

        return back()->with('success', 'Theme updated.');
    }

    public function updateAgeThresholds(Request $request): RedirectResponse
    {
        $this->authorize('manage-settings-admin-only');

        $types = array_keys(Setting::AGE_THRESHOLD_TYPES);
        $rules = [];
        foreach ($types as $type) {
            $rules["yellow_{$type}"] = 'required|integer|min:1|max:8760';
            $rules["orange_{$type}"] = 'required|integer|min:1|max:8760';
            $rules["red_{$type}"]    = 'required|integer|min:1|max:8760';
        }
        $data = $request->validate($rules);

        foreach ($types as $type) {
            Setting::setValue("age_yellow_{$type}", (int) $data["yellow_{$type}"]);
            Setting::setValue("age_orange_{$type}", (int) $data["orange_{$type}"]);
            Setting::setValue("age_red_{$type}",    (int) $data["red_{$type}"]);
        }

        return back()->with('success', 'Age thresholds saved.');
    }

    public function editCoverageSuccess(): View
    {
        $this->authorize('manage-settings-admin-only');

        $content = Setting::getValue('coverage_success_html', '');
        return view('settings.coverage-success', compact('content'));
    }

    public function updateCoverageSuccess(Request $request): RedirectResponse
    {
        $this->authorize('manage-settings-admin-only');

        $request->validate(['content' => ['nullable', 'string']]);
        Setting::setValue('coverage_success_html', trim($request->input('content', '')));

        return back()->with('success', 'Coverage submission page updated.');
    }

    public function updateDevAutofill(Request $request): RedirectResponse
    {
        $this->authorize('manage-settings-admin-only');

        Setting::setValue('dev_autofill_admin',  $request->boolean('dev_autofill_admin')  ? '1' : '0');
        Setting::setValue('dev_autofill_editor', $request->boolean('dev_autofill_editor') ? '1' : '0');
        Setting::setValue('dev_autofill_reader', $request->boolean('dev_autofill_reader') ? '1' : '0');

        return back()->with('success', 'Autofill settings saved.');
    }

    public function updateWatermark(Request $request): RedirectResponse
    {
        $this->authorize('manage-settings-admin-only');

        $request->validate([
            'watermark_show_name'     => 'nullable|boolean',
            'watermark_show_order'    => 'nullable|boolean',
            'watermark_show_datetime' => 'nullable|boolean',
            'watermark_show_ref'      => 'nullable|boolean',
            'watermark_custom_text'   => 'nullable|string|max:200',
        ]);

        foreach (['watermark_show_name', 'watermark_show_order', 'watermark_show_datetime', 'watermark_show_ref'] as $key) {
            Setting::setValue($key, $request->boolean($key) ? '1' : '0');
        }
        Setting::setValue('watermark_custom_text', trim($request->input('watermark_custom_text', '')));

        return back()->with('success', 'Watermark settings saved.');
    }

    public function updateQcSavedReplies(Request $request): RedirectResponse
    {
        $this->authorize('manage-settings-admin-only');

        $request->validate([
            'replies'           => 'nullable|array',
            'replies.*.name'    => 'required|string|max:100',
            'replies.*.body'    => 'required|string|max:2000',
        ]);

        $replies = collect($request->input('replies', []))
            ->map(fn($r) => ['name' => trim($r['name']), 'body' => trim($r['body'])])
            ->filter(fn($r) => $r['name'] !== '' && $r['body'] !== '')
            ->values()
            ->all();

        Setting::setSavedReplies($replies);

        return back()->with('success', 'QC saved replies updated.');
    }

    public function updateEmailNotificationTexts(Request $request): RedirectResponse
    {
        $this->authorize('manage-settings-admin-only');

        $keys  = array_keys(Setting::EMAIL_NOTIFICATION_DEFAULTS);
        $rules = array_fill_keys($keys, 'required|string|max:500');
        $data  = $request->validate($rules);

        foreach ($data as $key => $value) {
            Setting::setValue($key, trim($value));
        }

        return back()->with('success', 'Email notification text saved.');
    }

    public function updateTimezone(Request $request): RedirectResponse
    {
        $this->authorize('manage-settings-admin-only');

        $request->validate(['app_timezone' => ['required', 'timezone']]);

        Setting::setValue('app_timezone', $request->input('app_timezone'));

        return back()->with('success', 'Timezone updated.');
    }

    public function emailAllReaders(Request $request): JsonResponse
    {
        $this->authorize('manage-settings');

        $emails = User::where('role', 'reader')
            ->whereNotNull('email')
            ->pluck('email')
            ->filter()
            ->values()
            ->all();

        if (empty($emails)) {
            return response()->json(['error' => 'No reader email addresses found.'], 422);
        }

        try {
            $url = app(HelpScoutService::class)->createReaderBroadcastDraft($emails);
            return response()->json(['url' => $url]);
        } catch (\Throwable $e) {
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    public function updateFollowupHtml(Request $request): RedirectResponse
    {
        $this->authorize('manage-settings-admin-only');

        $request->validate([
            'followup_heading'     => 'nullable|string|max:200',
            'followup_before_html' => 'nullable|string',
            'followup_after_html'  => 'nullable|string',
        ]);

        Setting::setValue('followup_heading',     trim($request->input('followup_heading', '')));
        Setting::setValue('followup_before_html', trim($request->input('followup_before_html', '')));
        Setting::setValue('followup_after_html',  trim($request->input('followup_after_html', '')));

        return back()->with('success', 'Followup form HTML saved.');
    }

    public function updateFollowupResponseDraft(Request $request): RedirectResponse
    {
        $this->authorize('manage-settings-admin-only');

        $request->validate(['followup_response_draft_body' => 'required|string']);

        Setting::setFollowupResponseDraftBody(trim($request->input('followup_response_draft_body')));

        return redirect(route('settings.emails') . '#followup-response-email')->with('success', 'Followup response template saved.');
    }

    public function updateCompletionDraft(Request $request): RedirectResponse
    {
        $this->authorize('manage-settings-admin-only');

        $request->validate([
            'completion_draft_body'           => 'required|string',
            'test_helpscout_conversation_id'  => 'required|string|max:50',
        ]);

        Setting::setCompletionDraftBody(trim($request->input('completion_draft_body')));
        Setting::setTestHelpscoutConversationId(trim($request->input('test_helpscout_conversation_id')));

        return redirect(route('settings.emails') . '#goback-email')->with('success', 'GoBack email template saved.');
    }

    /**
     * Send the completion draft template to a HelpScout sandbox conversation so it can be
     * previewed without running a real order through writing/QC. Uses an existing is_test
     * order for the followup link (if one exists) and attaches a placeholder PDF.
     */
    public function testCompletionDraft(Request $request): JsonResponse
    {
        $this->authorize('manage-settings-admin-only');

        try {
            $helpScout      = new HelpScoutService();
            $conversationId = $this->resolveTestConversationId($helpScout, $this->testConversationIdInput($request));

            $testAssignment = Assignment::where('is_test', true)
                ->whereNotNull('assigned_reader_id')
                ->first();

            if ($testAssignment) {
                $orderNumber   = $testAssignment->order_number;
                $assignmentIds = Assignment::where('order_number', $orderNumber)
                    ->whereNotNull('assigned_reader_id')
                    ->pluck('id')->values()->all();
            } else {
                $orderNumber   = 'TEST-DRAFT-PREVIEW';
                $assignmentIds = [];
            }

            $followupUrl = FollowupToken::urlForOrder($orderNumber, $assignmentIds);

            $body      = Setting::getCompletionDraftBody();
            $body      = str_replace('{{script_title}}', $testAssignment->script_title ?? 'Sample Script Title', $body);
            $body      = str_replace('{{followup_url}}', $followupUrl, $body);
            // No real coupon is created for the test draft — placeholder only.
            $body      = str_replace('{{woodiscountcode}}', 'SRZ-TEST-CODE', $body);
            $body      = $helpScout->resolveBodyVariables($body, $conversationId);

            $helpScout->createDraftReply($conversationId, $body, [$this->placeholderPdfAttachment()]);

            return response()->json(['url' => 'https://secure.helpscout.net/conversation/' . $conversationId . '/']);
        } catch (\Throwable $e) {
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    public function testFollowupResponseDraft(Request $request): JsonResponse
    {
        $this->authorize('manage-settings-admin-only');

        try {
            $helpScout      = new HelpScoutService();
            $conversationId = $this->resolveTestConversationId($helpScout, $this->testConversationIdInput($request));

            $body = Setting::getFollowupResponseDraftBody();
            $body = str_replace('{{reader_initials}}', 'KD', $body);
            $body = str_replace('{{script_title}}', 'Sample Script Title', $body);
            $body = str_replace('{{reader_response}}', nl2br(e("Thank you for your questions. Here are my thoughts on your screenplay.\n\nThe pacing in Act 2 could benefit from tighter scene transitions, and the protagonist's motivation becomes clearer if you seed it earlier in Act 1.")), $body);

            $body = $helpScout->resolveBodyVariables($body, $conversationId);

            $helpScout->createDraftReply($conversationId, $body);

            return response()->json(['url' => 'https://secure.helpscout.net/conversation/' . $conversationId . '/']);
        } catch (\Throwable $e) {
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * The "Send Test Draft" buttons send whatever is currently typed into the conversation-ID
     * field, even if it hasn't been saved yet — fall back to the saved setting only if the
     * field was sent blank (e.g. a direct API call with no body).
     */
    private function testConversationIdInput(Request $request): string
    {
        $id = trim((string) $request->input('test_helpscout_conversation_id', ''));

        return $id !== '' ? $id : Setting::getTestHelpscoutConversationId();
    }

    /**
     * The "Test HelpScout conversation ID" setting may hold either a short, human-facing
     * conversation number or the large internal conversation ID that HelpScout's API
     * requires — resolve the former to the latter so the test-draft lookup doesn't 404.
     */
    private function resolveTestConversationId(HelpScoutService $helpScout, string $conversationId): string
    {
        if (is_numeric($conversationId) && (int) $conversationId < HelpScoutService::TICKET_NUMBER_MAX) {
            $resolved = $helpScout->findConversationIdByTicketNumber($conversationId);
            if ($resolved) {
                return $resolved;
            }
        }

        return $conversationId;
    }

    /**
     * A small one-page PDF used to exercise the attachment-upload path when sending test drafts.
     */
    private function placeholderPdfAttachment(): array
    {
        $pdf = new \FPDF();
        $pdf->AddPage();
        $pdf->SetFont('Arial', 'B', 16);
        $pdf->Cell(0, 10, 'TEST COVERAGE', 0, 1, 'C');
        $pdf->SetFont('Arial', '', 12);
        $pdf->Ln(10);
        $pdf->MultiCell(0, 8, "This is a placeholder attachment generated by 'Send Test Draft'.\nNo real coverage content.");

        return [
            'fileName' => 'TEST-Coverage.pdf',
            'mimeType' => 'application/pdf',
            'data'     => base64_encode($pdf->Output('S')),
        ];
    }

    public function updateWordCounts(Request $request): RedirectResponse
    {
        $this->authorize('manage-settings-admin-only');

        $keys  = array_keys(Setting::WORD_COUNT_DEFAULTS);
        $rules = ['wc_enabled' => 'required|boolean'];
        foreach ($keys as $key) {
            if ($key === 'wc_enabled') continue;
            $rules[$key] = 'required|integer|min:0|max:99999';
        }

        $data = $request->validate($rules);

        foreach ($data as $key => $value) {
            Setting::setValue($key, (int) $value);
        }

        return back()->with('success', 'Word count minimums saved.');
    }

    public function updateBlockedReaderLimits(Request $request): RedirectResponse
    {
        $this->authorize('manage-settings-admin-only');

        $request->validate([
            'max_blockable_1r'    => 'required|integer|min:0|max:10',
            'max_blockable_multi' => 'required|integer|min:0|max:10',
        ]);

        Setting::setValue('max_blockable_1r',    (int) $request->input('max_blockable_1r'));
        Setting::setValue('max_blockable_multi', (int) $request->input('max_blockable_multi'));

        return back()->with('success', 'Block-reader limits saved.');
    }

    public function updateNotificationHistoryRetention(Request $request): RedirectResponse
    {
        $this->authorize('manage-settings-admin-only');

        $request->validate([
            'notification_history_retention_days' => 'required|integer|min:0|max:3650',
        ]);

        Setting::setValue('notification_history_retention_days', (int) $request->input('notification_history_retention_days'));

        return back()->with('success', 'Notification history retention saved.');
    }

    public function uploadPortalPhoto(Request $request): RedirectResponse
    {
        $this->authorize('manage-settings-admin-only');

        $request->validate(['photo' => 'required|image|max:4096']);

        $path    = $request->file('photo')->store('editor-photos', 'public');
        $profile = auth()->user()->editorProfile;

        if ($profile) {
            if ($profile->photo) \Illuminate\Support\Facades\Storage::disk('public')->delete($profile->photo);
            $profile->update(['photo' => $path]);
        } else {
            auth()->user()->editorProfile()->create(['photo' => $path]);
        }

        return back()->with('success', 'Portal profile photo updated.');
    }

    public function updatePayPeriod(Request $request): RedirectResponse
    {
        $this->authorize('manage-settings-admin-only');

        $validDays = implode(',', range(0, 6));

        $request->validate([
            'period_start_day'  => ['required', "in:{$validDays}"],
            'period_start_time' => ['required', 'regex:/^\d{2}:\d{2}$/'],
            'period_end_day'    => ['required', "in:{$validDays}"],
            'period_end_time'   => ['required', 'regex:/^\d{2}:\d{2}$/'],
        ]);

        foreach (['period_start_time', 'period_end_time'] as $field) {
            [$hh, $mm] = explode(':', $request->input($field));
            abort_if((int) $hh > 23 || (int) $mm > 59, 422, 'Invalid time value.');
        }

        Setting::setValue('period_start_day',  $request->input('period_start_day'));
        Setting::setValue('period_start_time', $request->input('period_start_time'));
        Setting::setValue('period_end_day',    $request->input('period_end_day'));
        Setting::setValue('period_end_time',   $request->input('period_end_time'));

        // Keep payout_day/payout_time in sync so any legacy references stay accurate.
        Setting::setValue('payout_day',  $request->input('period_start_day'));
        Setting::setValue('payout_time', $request->input('period_start_time'));

        return back()->with('success', 'Pay period updated.');
    }

    public function resetAllLastSeen(): RedirectResponse
    {
        $this->authorize('manage-settings-admin-only');

        \App\Models\User::query()->update(['last_seen_at' => null]);

        return back()->with('success', 'All last-seen times cleared.');
    }

    public function resetMyLastSeen(): RedirectResponse
    {
        $this->authorize('manage-settings-admin-only');

        auth()->user()->update(['last_seen_at' => null]);

        return back()->with('success', 'Your last-seen time cleared.');
    }

    public function updateDefaultEditor(Request $request): RedirectResponse
    {
        $this->authorize('manage-settings-admin-only');

        $data = $request->validate([
            'editor_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('role', 'editor')],
        ]);

        if (empty($data['editor_id'])) {
            Setting::where('key', 'default_editor_id')->delete();
        } else {
            Setting::setValue('default_editor_id', $data['editor_id']);
        }

        return back()->with('success', 'Default editor updated.');
    }

    public function updateQcCommissionPenalty(Request $request): RedirectResponse
    {
        $this->authorize('manage-settings-admin-only');

        Setting::setValue('qc_commission_penalty_enabled', $request->boolean('qc_commission_penalty_enabled') ? '1' : '0');

        return back()->with('success', 'QC commission penalty setting updated.');
    }

    public function updateOrderLogEditor(Request $request): RedirectResponse
    {
        $this->authorize('manage-settings-admin-only');

        $data = $request->validate([
            'blocked_product_ids' => ['nullable', 'string', 'max:500'],
            'hidden_columns'      => ['nullable', 'array'],
            'hidden_columns.*'    => ['string', Rule::in(array_keys(Setting::ORDER_LOG_COLUMNS))],
        ]);

        Setting::setValue('order_log_editor_hide_zero_dollar',    $request->boolean('hide_zero_dollar')    ? '1' : '0');
        Setting::setValue('order_log_editor_hide_woo_orders',     $request->boolean('hide_woo_orders')     ? '1' : '0');
        Setting::setValue('order_log_editor_hide_invoice_orders', $request->boolean('hide_invoice_orders') ? '1' : '0');

        $ids = implode(',', array_filter(array_map(fn($v) => (string)(int)trim($v), explode(',', $data['blocked_product_ids'] ?? ''))));
        Setting::setValue('order_log_editor_blocked_product_ids', $ids);

        Setting::setValue('order_log_editor_hidden_columns', json_encode($data['hidden_columns'] ?? []));

        return back()->with('success', 'Order log editor visibility updated.');
    }

    public function updateDiscountCoupon(Request $request): RedirectResponse
    {
        $this->authorize('manage-settings-admin-only');

        $data = $request->validate([
            'discount_coupon_prefix'               => 'required|string|min:1|max:10|regex:/^[A-Za-z0-9\-_]+$/',
            'discount_coupon_type'                 => 'required|in:fixed_cart,percent',
            'discount_coupon_amount'               => 'required|numeric|min:0|max:99999',
            'discount_coupon_duration_days'        => 'required|integer|min:1|max:3650',
            'discount_coupon_product_ids'          => 'nullable|string|max:500',
            'discount_coupon_individual_use'       => 'nullable|boolean',
            'discount_coupon_free_shipping'        => 'nullable|boolean',
            'discount_coupon_usage_limit'          => 'required|integer|min:0|max:9999',
            'discount_coupon_usage_limit_per_user' => 'required|integer|min:0|max:9999',
            'discount_coupon_description'          => 'nullable|string|max:500',
        ]);

        Setting::setValue('discount_coupon_prefix', strtoupper(trim($data['discount_coupon_prefix'])));
        Setting::setValue('discount_coupon_type',   $data['discount_coupon_type']);
        Setting::setValue('discount_coupon_amount', number_format((float) $data['discount_coupon_amount'], 2, '.', ''));
        Setting::setValue('discount_coupon_duration_days', (int) $data['discount_coupon_duration_days']);

        $ids = implode(',', array_filter(array_map(fn($v) => (string)(int)trim($v), explode(',', $data['discount_coupon_product_ids'] ?? ''))));
        Setting::setValue('discount_coupon_product_ids', $ids);

        Setting::setValue('discount_coupon_individual_use',       $request->boolean('discount_coupon_individual_use') ? '1' : '0');
        Setting::setValue('discount_coupon_free_shipping',        $request->boolean('discount_coupon_free_shipping') ? '1' : '0');
        Setting::setValue('discount_coupon_usage_limit',          (int) $data['discount_coupon_usage_limit']);
        Setting::setValue('discount_coupon_usage_limit_per_user', (int) $data['discount_coupon_usage_limit_per_user']);
        Setting::setValue('discount_coupon_description',          trim($data['discount_coupon_description'] ?? ''));

        return back()->with('success', 'Discount coupon settings saved.');
    }

    public function addCommissionProduct(Request $request): RedirectResponse
    {
        $this->authorize('manage-settings-admin-only');

        $data = $request->validate([
            'product_id'    => ['required', 'integer', 'min:1'],
            'product_label' => ['required', 'string', 'max:100'],
            'commission'    => ['boolean'],
        ]);

        $custom = json_decode(Setting::getValue('commission_custom_products', '[]'), true) ?: [];

        foreach ($custom as $p) {
            if ((int) $p['id'] === (int) $data['product_id']) {
                return back()->with('error', 'Product ID ' . $data['product_id'] . ' already exists.');
            }
        }

        if (isset(\App\Models\EditorProductCommission::PRODUCTS[(int) $data['product_id']])) {
            return back()->with('error', 'Product ID ' . $data['product_id'] . ' is already a built-in product.');
        }

        $custom[] = [
            'id'         => (int) $data['product_id'],
            'label'      => $data['product_label'],
            'commission' => $request->boolean('commission'),
        ];

        Setting::setValue('commission_custom_products', json_encode($custom));

        return back()->with('success', 'Product "' . $data['product_label'] . '" added to commission list.');
    }

    public function removeCommissionProduct(Request $request): RedirectResponse
    {
        $this->authorize('manage-settings-admin-only');

        $productId = (int) $request->input('product_id');
        $custom    = json_decode(Setting::getValue('commission_custom_products', '[]'), true) ?: [];
        $custom    = array_values(array_filter($custom, fn($p) => (int) $p['id'] !== $productId));

        Setting::setValue('commission_custom_products', json_encode($custom));

        return back()->with('success', 'Product removed from commission list.');
    }
}
