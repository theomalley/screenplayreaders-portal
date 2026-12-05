<?php

// v1.39 — 2026-11-28 | Add video_consulting_recording_deleted_from_spaces_at (mirrors the
//                      Whereby one below) — tracks whether an admin has deleted the recording
//                      from the portal's own Spaces archive. Both deletes are now admin-only,
//                      not editor — see AssignmentPolicy::deleteWherebyRecording()/
//                      deleteSpacesRecording().
// v1.38 — 2026-11-28 | Add video_consulting_recording_deleted_from_whereby_at — tracks whether
//                      an admin/editor has cleared a call recording off Whereby's own cloud
//                      storage (the portal's Spaces archive copy is untouched by that action).
// v1.37 — 2026-11-27 | Add video_consulting_extended_until + effectiveVideoConsultingEndAt() —
//                      backs the reader "Extend +5 min" button on the call page. The hold's own
//                      slot_end stays the scheduling/payroll source of truth.
// v1.36 — 2026-11-19 | Dropped video_consulting_coupon_code_used/video_consulting_discount_amount
//                      — the reader discount-code feature was removed.
// v1.34 — 2026-11-11 | Video consulting Phase 7 (partial) — add video_consulting_call_token
//                      (backs the portal-hosted Join Call page) and
//                      video_consulting_reminder_24h_sent_at (idempotent marker for the new
//                      call-reminder sweep).
// v1.33 — 2026-11-09 | scopeAvailable(): include assignments directly requested for this
//                      reader even when they fall outside their reachable tier groups —
//                      matches AssignmentPolicy::view()/accept()'s same bypass (a directly
//                      requested reader is already authorized by the booking itself, tier
//                      membership is irrelevant). Previously the policy fix alone wasn't
//                      enough — this query is what actually populates the reader's visible
//                      list, so a video-consulting booking auto-tiered outside the reader's
//                      own tier was invisible in their Available pool even though the policy
//                      would've let them accept it via a direct URL.
// v1.32 — 2026-11-09 | Video consulting Phase 3 — add video_consulting_customer_email/
//                      video_consulting_needs_attention_reason and rescheduleOffers() relation
//                      for reader-initiated cancel/no-show/reschedule.
// v1.31 — 2026-11-07 | Video consulting Phase 2 — add TYPE_VIDEO_CONSULTING,
//                      video_consulting_hold_id/whereby_room_url/whereby_room_name/
//                      video_consulting_recording_path/video_consulting_transcript, and guard
//                      the saving() pay_rate recompute block against this type (its pay comes
//                      from ReaderVideoConsultingRate, not calculatePayRate()'s rate table).
// v1.30 — 2026-07-30 | Add take_me_enabled/take_me_style/take_me_text — admin/editor "Take Me"
//                      attention-grabber for stale unassigned assignments; auto-cleared on
//                      accept (AssignmentController::accept/updateStatus). takeMeDisplayText()
//                      falls back to a stock line per style when no custom text is set.
// v1.29 — 2026-07-27 | Add karen_alert/karen_alert_note — set by Api\IncomingAssignmentController
//                      when a webhook-created assignment's customer matches the Karen List
//                      (App\Models\Karen). Surfaced as a badge + row highlight in the admin views.
// v1.28 — 2026-07-24 | Add hidden_from_reader_ids — an admin-only (not editor) per-reader
//                      "hide this assignment" override that beats tier visibility entirely
//                      (unlike blocked_reader_ids, hidden readers don't see the row at all,
//                      not even with a badge). isHiddenFromReader() + hiddenReaderInitials()
//                      helpers; scopeAvailable()/scopeAcceptedRequests() exclude it.
// v1.27 — 2026-07-23 | BUG FIX: ensureSandboxAssignment() guarded with Schema::hasTable('tiers') —
//                      the seed_sandbox_onboarding_assignment migration (2026-07-11) runs before
//                      create_tiers_table (2026-07-20) on a fresh migrate, so a truly fresh
//                      install/test DB crashed on "no such table: tiers".
// v1.26 — 2026-07-11 | Add isOpenToTier2() — a tier-1 assignment also opens to tier-2 readers
//                      once it's sat unaccepted past Setting::getTier2ReleaseHours(); scopeAvailable()
//                      includes those for tier-2 readers, AssignmentPolicy::accept() authorizes them.
// v1.25 — 2026-07-11 | Add ensureSandboxAssignment() — idempotent get-or-create for the
//                      single shared tier-0 onboarding sandbox assignment (order_number
//                      SANDBOX-ONBOARDING, tier 0, is_test true).
// v1.24 — 2026-06-16 | Add exempt_from_capacity boolean — assignments marked exempt do not
//                      count toward any reader's concurrent assignment cap.
// v1.23 — 2026-06-15 | helpscout_draft_dismissed_by is now a shared dismissal — any
//                      admin/editor dismissing the "goback ready" notice clears it for
//                      everyone, matching the auto-clear when the draft is actually sent.
// v1.22 — 2026-06-13 | scopeAvailable() no longer hides assignments from blocked readers —
//                      they now see the assignment in their Available pool (with the
//                      "Blocked" badge) but cannot Accept it (enforced in AssignmentPolicy).
// v1.21 — 2026-06-13 | Add blocked_reader_ids (customer/editor "do not assign" list);
//                      isReaderBlocked() + blockedReaderInitials() helpers; scopeAvailable()
//                      excludes blocked readers; blockedReaderInitials() surfaced as a
//                      "Blocked: XX, YY" badge in every assignment line item.
// v1.20 — 2026-06-12 | Add woo_discount_code + generateWooDiscountCode() — portal-generated
//                      $10 single-use coupon, replacing the sr-orders Zap's coupon step.
// v1.19 — 2026-06-11 | Add helpscout_draft_dismissed_by + isHelpscoutDraftDismissedBy/dismissHelpscoutDraft for goback-ready notification
// v1.18 — 2026-06-11 | Add editorNotes() relation for internal-notes indicator on assignment listings
// v1.17 — 2026-06-11 | pageCountFlag() also suppresses over_120 when the linked order has an Oversized Fee line item
// v1.16 — 2026-06-10 | Add oversized_fee_included/manual_page_flag; pageCountFlag() for Over 120/160 badges
// v1.15 — 2026-06-05 | Add tier to fillable/casts; scopeAvailable() filters by reader tiers
// v1.14 — 2026-06-05 | Add hasCloudScript() helper — true when drive_script_file_id is a real Drive ID
// v1.13 — 2026-06-04 | Add is_test flag; auto-reset completed test assignments after 4 h
// v1.12 — 2026-06-03 | Add exempt_from_word_counts to fillable and casts
// v1.11 — 2026-06-02 | Add available_at to fillable and casts (scheduled auto-release to Available)
// v1.10 — 2026-05-30 | Add reader_declined to fillable and casts
// v1.9 — 2026-05-28 | Zero pay_rate automatically when assigned reader is an admin
// v1.8 — 2026-05-26 | Add client_id relationship for invoicing
// v1.6 — 2026-05-25 | Add needs_attention status + notes field; scopeForReader includes needs_attention
// v1.5 — 2026-05-25 | Add helpscoutConversation relationship (auto-populated by Zapier via order_number).
// v1.4 — 2026-05-24 | Remove dead isVisibleToReaders() and scopeForAdmin().
// v1.3 — 2026-05-24 | Add helpscout_draft_sent_at to fillable and casts
// v1.2 — 2026-05-17 | Replace author_first_initial/author_last_name with writer_name

// v1.31 — 2026-07-30 | Add qc_completed_by_user_id — stamped by QcController::approve() with the
//                      actual approving user, so EditorCommissionService::applyQcAdjustmentForOrder()
//                      can tell whether the order's assigned editor personally did the QC.

namespace App\Models;

use App\Services\WooCommerceService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

// v1.28 — 2026-12-04 | Add scopeNotDelayedFor() — Assignment Delay feature, chained onto
//                      scopeAvailable() in the reader's available-assignments list query. See
//                      App\Services\AssignmentDelayService.
// v1.27 — 2026-07-20 | Replace the tier tinyint with a tiers() belongsToMany (assignment_tier
//                      pivot) — an assignment can now belong to any number of dynamic tiers, or
//                      none. scopeAvailable()/scopeAcceptedRequests() delegate cross-visibility
//                      and type-restriction filtering to App\Support\TierAccess. Removed
//                      isOpenToTier2() — escalation is now a real tier transfer performed by
//                      App\Console\Commands\EscalateTierTimeouts, not a query-time visibility trick.
class Assignment extends Model
{
    // Status constants — use these everywhere instead of raw strings
    public const STATUS_INCOMING        = 'incoming';
    public const STATUS_UNASSIGNED      = 'unassigned';
    public const STATUS_ASSIGNED        = 'assigned';
    public const STATUS_COMPLETED       = 'completed';
    public const STATUS_QC              = 'qc';
    public const STATUS_CANCELLED       = 'cancelled';
    public const STATUS_ON_HOLD_CUSTOMER  = 'on_hold_customer';
    public const STATUS_ON_HOLD_SR       = 'on_hold_sr';
    public const STATUS_NEEDS_ATTENTION  = 'needs_attention';

    // Not a DB enum (assignment_type is free text) — this is the one video-consulting value.
    public const TYPE_VIDEO_CONSULTING = 'video_consulting';

    protected $fillable = [
        'order_number',
        'vendor',
        'assignment_type',
        'proofreading',
        'script_title',
        'writer_name',
        'page_count',
        'requested_reader_id',
        'blocked_reader_ids',
        'hidden_from_reader_ids',
        'customer_focus_categories',
        'customer_focus_notes',
        'customer_focus_exclude_notes',
        'rush',
        'pay_rate',
        'notes',
        'needs_attention_notes',
        'helpscout_ticket_number',
        'status',
        'drive_script_file_id',
        'spaces_script_path',
        'drive_script_filename',
        'drive_coverage_doc_id',
        'drive_coverage_pdf_id',
        'spaces_coverage_pdf_path',
        'drive_proofread_pdf_id',
        'assigned_reader_id',
        'public_opt_in',
        'unassigned_at',
        'accepted_at',
        'submitted_at',
        'completed_at',
        'qc_completed_by_user_id',
        'reader_paid_at',
        'helpscout_draft_sent_at',
        'helpscout_draft_dismissed_by',
        'cancelled_dismissed_by',
        'cancellation_reason',
        'woo_discount_code',
        'upload_link_url',
        'upload_link_generated_at',
        'client_id',
        'video_consulting_hold_id',
        'whereby_room_url',
        'whereby_room_name',
        'video_consulting_call_token',
        'video_consulting_reminder_24h_sent_at',
        'video_consulting_extended_until',
        'video_consulting_recording_path',
        'video_consulting_last_recording_id',
        'video_consulting_recording_deleted_from_whereby_at',
        'video_consulting_recording_deleted_from_spaces_at',
        'video_consulting_transcript',
        'video_consulting_transcription_id',
        'video_consulting_customer_email',
        'video_consulting_needs_attention_reason',
        'reader_declined',
        'available_at',
        'exempt_from_word_counts',
        'is_test',
        'oversized_fee_included',
        'manual_page_flag',
        'exempt_from_capacity',
        'request_fee_waived',
        'karen_alert',
        'karen_alert_note',
        'take_me_enabled',
        'take_me_style',
        'take_me_text',
    ];

    protected function casts(): array
    {
        return [
            'rush'           => 'boolean',
            'blocked_reader_ids' => 'array',
            'hidden_from_reader_ids' => 'array',
            'customer_focus_categories' => 'array',
            'public_opt_in'  => 'boolean',
            'pay_rate'       => 'decimal:2',
            'unassigned_at'  => 'datetime',
            'accepted_at'    => 'datetime',
            'submitted_at'   => 'datetime',
            'completed_at'              => 'datetime',
            'reader_paid_at'            => 'datetime',
            'helpscout_draft_sent_at'   => 'datetime',
            'helpscout_draft_dismissed_by' => 'array',
            'cancelled_dismissed_by'       => 'array',
            'reader_declined'           => 'boolean',
            'available_at'              => 'datetime',
            'exempt_from_word_counts'   => 'boolean',
            'is_test'                   => 'boolean',
            'proofreading'              => 'boolean',
            'oversized_fee_included'    => 'boolean',
            'exempt_from_capacity'      => 'boolean',
            'request_fee_waived'        => 'boolean',
            'karen_alert'               => 'boolean',
            'take_me_enabled'           => 'boolean',
            'upload_link_generated_at'  => 'datetime',
            'video_consulting_reminder_24h_sent_at' => 'datetime',
            'video_consulting_extended_until'       => 'datetime',
            'video_consulting_recording_deleted_from_whereby_at' => 'datetime',
            'video_consulting_recording_deleted_from_spaces_at'  => 'datetime',
        ];
    }

    // --- "Take Me" attention-grabber (admin/editor toggle, shown to everyone) ---

    public const TAKE_ME_STYLES = ['gold', 'rainbow', 'neon'];

    public const TAKE_ME_DEFAULT_TEXT = [
        'gold'    => '✨ Take me! ✨',
        'rainbow' => '🌈 Somebody, anybody… 🌈',
        'neon'    => '⚡ Too spicy for you? ⚡',
    ];

    /** Custom text if set, otherwise the stock line for the chosen style. */
    public function takeMeDisplayText(): string
    {
        return trim((string) $this->take_me_text) !== ''
            ? $this->take_me_text
            : (self::TAKE_ME_DEFAULT_TEXT[$this->take_me_style] ?? self::TAKE_ME_DEFAULT_TEXT['gold']);
    }

    // --- Page count flags ---

    public const PAGE_FLAG_OVER_120 = 'over_120';
    public const PAGE_FLAG_OVER_160 = 'over_160';

    // WooCommerce variation IDs for the "Oversized Fee" product (parent 54914)
    public const OVERSIZED_FEE_PRODUCT_IDS = [54923, 54926, 54930];

    /**
     * Returns 'over_160', 'over_120', or null — the page-count flag that should
     * be shown for this assignment. Page counts over 160 always flag, "no matter
     * what". Page counts in 121-160 only flag if the order doesn't already
     * include an oversized fee. A manual override (set when an editor visually
     * inspects the script) takes precedence over the recorded page count.
     */
    public function pageCountFlag(): ?string
    {
        if ($this->manual_page_flag === self::PAGE_FLAG_OVER_160 || (int) $this->page_count > 160) {
            return self::PAGE_FLAG_OVER_160;
        }

        if ($this->manual_page_flag === self::PAGE_FLAG_OVER_120
            || ((int) $this->page_count > 120 && (int) $this->page_count <= 160)) {
            if ($this->oversized_fee_included || $this->orderHasOversizedFee()) {
                return null;
            }
            return self::PAGE_FLAG_OVER_120;
        }

        return null;
    }

    /**
     * True if the assignment's WooCommerce order already includes an
     * Oversized Fee line item (acts as an automatic alternative to the
     * manual oversized_fee_included checkbox).
     */
    public function orderHasOversizedFee(): bool
    {
        $lineItems = $this->orderRevenue?->line_items_json;
        if (! is_array($lineItems)) {
            return false;
        }

        foreach ($lineItems as $item) {
            if (in_array((int) ($item['product_id'] ?? 0), self::OVERSIZED_FEE_PRODUCT_IDS, true)) {
                return true;
            }
        }

        return false;
    }

    protected static function booted(): void
    {
        static::saving(function (Assignment $assignment) {
            if ($assignment->assigned_reader_id) {
                $reader = User::find($assignment->assigned_reader_id);
                if ($reader && $reader->isAdmin()) {
                    $assignment->pay_rate = '0.00';
                    return;
                }

                // Re-price the assignment now that we know exactly who's doing it —
                // the pay_rate set at creation time (incoming webhook / admin form) only
                // had a requested reader's custom rate to go on, if any; most assignments
                // sit open in the unassigned pool with no reader known yet, so they were
                // priced off the sitewide default. Recompute whenever assigned_reader_id
                // changes (self-accept or an admin assigning/reassigning) so pay_rate always
                // reflects the actual assigned reader's own rates.
                //
                // Skipped above 160 pages: oversized fees past the 121-160 band are a
                // manually-typed one-off dollar amount (not stored on this row), so we
                // can't safely reconstruct the total here without clobbering it.
                // Video consulting pay comes from ReaderVideoConsultingRate (snapshotted onto
                // pay_rate when the booking/test-booking is created), not from the sitewide
                // rate table calculatePayRate() reads — that table has no 'video_consulting'
                // key, so running this block for it would silently zero pay_rate every time
                // assigned_reader_id changes (e.g. on accept()).
                if ($assignment->isDirty('assigned_reader_id')
                    && (int) $assignment->page_count <= 160
                    && $assignment->vendor
                    && $assignment->assignment_type
                    && $assignment->assignment_type !== self::TYPE_VIDEO_CONSULTING
                ) {
                    $rates = \App\Models\ReaderProfile::effectiveRateMap($assignment->assigned_reader_id);
                    $assignment->pay_rate = self::calculatePayRate(
                        $rates,
                        $assignment->vendor,
                        $assignment->assignment_type,
                        (bool) $assignment->rush,
                        (int) $assignment->page_count,
                        0.0,
                        $assignment->requested_reader_id,
                        (bool) $assignment->request_fee_waived,
                    );
                }
            }
        });

        // Re-sync this order's reader COGS on the revenue view now that a real reader is
        // known — pay_rate above was just finalized in saving() for this exact case.
        static::saved(function (Assignment $assignment) {
            if ($assignment->order_number && $assignment->wasChanged('assigned_reader_id') && $assignment->assigned_reader_id) {
                app(\App\Services\ReaderCogsService::class)->syncForOrder($assignment->order_number);
            }
        });

        // Auto-reset test assignments 4 hours after they reach completed
        static::updated(function (Assignment $assignment) {
            if ($assignment->is_test
                && $assignment->status === self::STATUS_COMPLETED
                && $assignment->wasChanged('status')
                && Setting::getValue('test_auto_reset', '0') === '1'
            ) {
                \App\Jobs\ResetTestAssignment::dispatch($assignment->id)
                    ->delay(now()->addHours(4));
            }
        });
    }

    /**
     * Ensures the single shared onboarding sandbox assignment exists. Idempotent — safe to
     * call on every tier-0 page load; self-heals if the row is ever deleted (e.g. via
     * Tools → Test Data → Delete All Test Data). Matches solely on order_number so it never
     * clobbers fields on an existing sandbox row (including after ResetTestAssignment resets it).
     */
    public static function ensureSandboxAssignment(): self
    {
        $assignment = static::firstOrCreate(
            ['order_number' => 'SANDBOX-ONBOARDING'],
            [
                'vendor'               => 'sr',
                'assignment_type'      => 'script_coverage',
                'script_title'         => 'The Sandbox Script',
                'writer_name'          => 'Training Writer',
                'page_count'           => 100,
                'rush'                 => false,
                'pay_rate'             => 0,
                'notes'                => 'Onboarding sandbox assignment — resets automatically after completion so new tier-0 readers can practice the full workflow.',
                'status'               => self::STATUS_UNASSIGNED,
                'drive_script_file_id' => '__LOCAL_TEST__',
                'is_test'              => true,
            ]
        );

        // Guarded: this is also invoked from a migration dated before the tiers table
        // existed (2026_07_11_000004, predating 2026_07_20's tier system) — on a genuinely
        // fresh install/test run, migrations replay in filename order and hit this line
        // before create_tiers_table has run. Safe to skip; the later backfill migration
        // (seed_and_backfill_dynamic_tiers) assigns tiers to any untiered assignment.
        if (\Illuminate\Support\Facades\Schema::hasTable('tiers') && ($onboardingTier = Tier::onboarding())) {
            $assignment->tiers()->syncWithoutDetaching([$onboardingTier->id]);
        }

        return $assignment;
    }

    // --- Status helpers ---

    public function isAvailable(): bool
    {
        return $this->status === self::STATUS_UNASSIGNED;
    }

    /** True when a script is attached (Drive file or local test placeholder). */
    public function hasCloudScript(): bool
    {
        return !empty($this->drive_script_file_id);
    }

    /** True if the given user is on this assignment's blocked-readers list. */
    public function isReaderBlocked(int $userId): bool
    {
        return \in_array($userId, $this->blocked_reader_ids ?: []);
    }

    /** Initials of every reader blocked from this assignment's order, for display in line items. */
    public function blockedReaderInitials(): array
    {
        if (empty($this->blocked_reader_ids)) {
            return [];
        }

        return User::whereIn('id', $this->blocked_reader_ids)
            ->with('readerProfile')
            ->get()
            ->map(fn (User $u) => $u->readerProfile?->initials ?? $u->name)
            ->all();
    }

    /**
     * True if an admin has hidden this assignment from the given reader. Unlike
     * isReaderBlocked(), this is a full visibility override — it takes precedence
     * over tier matching everywhere the assignment would otherwise be discoverable.
     */
    public function isHiddenFromReader(int $userId): bool
    {
        return \in_array($userId, $this->hidden_from_reader_ids ?: []);
    }

    /** Initials of every reader this assignment is hidden from, for the admin edit view. */
    public function hiddenReaderInitials(): array
    {
        if (empty($this->hidden_from_reader_ids)) {
            return [];
        }

        return User::whereIn('id', $this->hidden_from_reader_ids)
            ->with('readerProfile')
            ->get()
            ->map(fn (User $u) => $u->readerProfile?->initials ?? $u->name)
            ->all();
    }

    /** Whether the "goback ready at HelpScout" notice for this order has been dismissed (shared across admins/editors). */
    public function isHelpscoutDraftDismissed(): bool
    {
        return ! empty($this->helpscout_draft_dismissed_by);
    }

    public function isCancelledDismissedBy(int $userId): bool
    {
        return in_array($userId, $this->cancelled_dismissed_by ?: []);
    }

    public function dismissCancelledFor(int $userId): void
    {
        $ids = $this->cancelled_dismissed_by ?: [];
        if (! in_array($userId, $ids)) {
            $ids[] = $userId;
            $this->update(['cancelled_dismissed_by' => $ids]);
        }
    }

    /** Dismiss the "goback ready at HelpScout" notice for everyone, across all assignments in this order. */
    public function dismissHelpscoutDraft(int $userId): void
    {
        // Query builder update() bypasses the 'array' cast, so encode manually.
        static::where('order_number', $this->order_number)
            ->whereNotNull('helpscout_draft_sent_at')
            ->update(['helpscout_draft_dismissed_by' => json_encode([$userId])]);
    }

    /**
     * Generate a new $10 single-use WooCommerce discount coupon for this order,
     * store the code on all sibling assignments, and return it. Replaces the
     * coupon-generation step previously done by the sr-orders Zap.
     */
    public static function generateWooDiscountCode(string $orderNumber): string
    {
        $chars  = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
        $suffix = '';
        for ($i = 0; $i < 8; $i++) {
            $suffix .= $chars[random_int(0, strlen($chars) - 1)];
        }
        $prefix = Setting::getDiscountCouponSettings()['discount_coupon_prefix'] ?? 'SRZ';
        $code   = strtoupper($prefix) . $suffix;

        app(WooCommerceService::class)->createOrderDiscountCoupon($code);

        static::where('order_number', $orderNumber)->update(['woo_discount_code' => $code]);

        return $code;
    }

    /**
     * Single source of truth for the SR/WD reader pay-rate formula: a base rate for
     * $type, plus the 121-160 oversized band, rush, and reader-request add-ons —
     * all read from $rates (either the sitewide Ratebook defaults, or a specific
     * reader's effective rates via ReaderProfile::effectiveRateMap()). Used both at
     * assignment-creation time (AssignmentController, IncomingAssignmentController)
     * and by the saving() hook above when the assigned reader becomes known.
     *
     * $customOversizedFee applies only above 160 pages (a manually-typed one-off
     * amount, not in the rate table) and is passed through as-is — it is never
     * reader-specific.
     */
    public static function calculatePayRate(
        array $rates,
        string $vendor,
        string $type,
        bool $rush,
        int $pageCount,
        float $customOversizedFee,
        ?int $requestedReaderId,
        bool $requestFeeWaived = false,
    ): float {
        $baseMap = [
            'sr' => [
                'script_coverage'   => $rates['rate_sr_script_coverage'],
                'notes_only'        => $rates['rate_sr_notes_only'],
                'deep_dive'         => $rates['rate_sr_deep_dive'],
                'short'             => $rates['rate_sr_short'],
                'budget'            => $rates['rate_sr_budget'],
                'proofreading'      => $rates['rate_sr_proofreading'],
                'formatting'        => 0.00,
            ],
            'wd' => [
                'coverage'          => $rates['rate_wd_coverage'],
                'development_notes' => $rates['rate_wd_development_notes'],
            ],
        ];

        $total = (float) ($baseMap[$vendor][$type] ?? 0);

        if ($pageCount >= 121 && $pageCount <= 160) {
            $total += (float) ($vendor === 'sr' ? $rates['rate_sr_oversized_121_160'] : $rates['rate_wd_oversized_121_160']);
        } elseif ($pageCount >= 161 && $customOversizedFee > 0) {
            $total += $customOversizedFee;
        }

        if ($rush) {
            $total += (float) ($vendor === 'sr' ? $rates['rate_sr_rush'] : $rates['rate_wd_rush']);
        }

        // Advanced Script Coverage (deep_dive) includes a free reader request — never add the
        // fee. Same for any assignment explicitly flagged request_fee_waived (e.g. a bundled
        // free Reader Request tied to a Video Consulting booking with the same reader) — the
        // customer wasn't charged the naming fee, so the reader isn't paid it either; their
        // normal pay for the rest of the assignment is unaffected.
        if ($requestedReaderId && $type !== 'deep_dive' && ! $requestFeeWaived) {
            $total += (float) ($vendor === 'sr' ? $rates['rate_sr_request'] : $rates['rate_wd_request']);
        }

        return round($total, 2);
    }

    /**
     * Generate a unique order_number for manually-created assignments that have
     * no real WooCommerce order behind them (e.g. WD dev-notes jobs, scripts that
     * came in by email). Never let staff type a placeholder like "00000" for this —
     * order_number is the sole key archive/QC use to group an order's assignments,
     * so two unrelated manual entries sharing a placeholder silently merge into one
     * archive record.
     */
    public static function generateManualOrderNumber(): string
    {
        $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; // no 0/O/1/I — avoids look-alike confusion
        do {
            $suffix = '';
            for ($i = 0; $i < 6; $i++) {
                $suffix .= $chars[random_int(0, strlen($chars) - 1)];
            }
            $candidate = 'MANUAL-' . $suffix;
        } while (static::where('order_number', $candidate)->exists());

        return $candidate;
    }

    // --- Relationships ---

    public function assignedReader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_reader_id');
    }

    public function qcCompletedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'qc_completed_by_user_id');
    }

    public function requestedReader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_reader_id');
    }

    public function coverageSubmission(): HasOne
    {
        return $this->hasOne(CoverageSubmission::class);
    }

    public function videoConsultingHold(): BelongsTo
    {
        return $this->belongsTo(VideoConsultingHold::class, 'video_consulting_hold_id');
    }

    /** The call's current effective end — the hold's scheduled slot_end, or later if extended. */
    public function effectiveVideoConsultingEndAt(): ?Carbon
    {
        return $this->video_consulting_extended_until ?? $this->videoConsultingHold?->slot_end;
    }

    public function rescheduleOffers(): HasMany
    {
        return $this->hasMany(VideoConsultingRescheduleOffer::class, 'assignment_id');
    }

    public function helpscoutConversation(): HasOne
    {
        return $this->hasOne(HelpScoutConversation::class, 'order_number', 'order_number');
    }

    public function orderRevenue(): HasOne
    {
        return $this->hasOne(OrderRevenue::class, 'order_number', 'order_number');
    }

    public function editorNotes(): HasMany
    {
        return $this->hasMany(AssignmentEditorNote::class);
    }

    public function needsProofreading(): bool
    {
        return $this->assignment_type === 'proofreading'
            || (bool) $this->proofreading;
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function scriptDownloads(): HasMany
    {
        return $this->hasMany(ScriptDownload::class);
    }

    public function tiers(): BelongsToMany
    {
        return $this->belongsToMany(Tier::class, 'assignment_tier')->withTimestamps();
    }

    /** Applies a reader's App\Support\TierAccess groups as an OR'd set of whereHas/type filters. */
    public function scopeMatchingTierGroups($query, array $tierGroups)
    {
        if (empty($tierGroups)) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function ($outer) use ($tierGroups) {
            foreach ($tierGroups as $group) {
                $outer->orWhere(function ($inner) use ($group) {
                    $inner->whereHas('tiers', fn ($q) => $q->whereIn('tiers.id', $group['tierIds']));
                    if ($group['allowedTypes'] !== null) {
                        $inner->whereIn('assignment_type', $group['allowedTypes']);
                    }
                });
            }
        });
    }

    // --- Scopes ---

    /** Excludes assignments an admin has hidden from this specific reader — overrides tier visibility entirely. */
    public function scopeNotHiddenFrom($query, int $userId)
    {
        return $query->where(function ($q) use ($userId) {
            $q->whereNull('hidden_from_reader_ids')
                ->orWhereJsonDoesntContain('hidden_from_reader_ids', $userId);
        });
    }

    /**
     * Assignments visible to a specific reader in the available list, filtered to the tiers
     * they can reach (own tiers plus any cross-visibility grants, see App\Support\TierAccess).
     * Includes assignments requested for other readers (visible but not acceptable).
     * Assignments that block this reader are still included (so the reader can see why an
     * order is unavailable to them) — AssignmentPolicy::accept() prevents them from accepting.
     * Assignments hidden from this reader (hidden_from_reader_ids) are excluded entirely.
     */
    public function scopeAvailable($query, int $userId, array $tierGroups)
    {
        return $query->where('status', self::STATUS_UNASSIGNED)
            ->where(function ($q) use ($userId, $tierGroups) {
                $q->where('requested_reader_id', $userId);

                if (! empty($tierGroups)) {
                    $q->orWhere(fn ($inner) => $inner->matchingTierGroups($tierGroups));
                }
            })
            ->notHiddenFrom($userId);
    }

    /**
     * Excludes assignments still delay-gated for a specific reader under the admin-configured
     * "Assignment Delay" feature (App\Services\AssignmentDelayService) — $delayMinutes is that
     * reader's own current delay (0 = feature off / reader not currently delayed, filters
     * nothing). $rushExempt mirrors the admin's "exempt rush from delay" toggle.
     */
    public function scopeNotDelayedFor($query, int $delayMinutes, bool $rushExempt)
    {
        if ($delayMinutes <= 0) {
            return $query;
        }

        return $query->where(function ($q) use ($delayMinutes, $rushExempt) {
            $q->where('unassigned_at', '<=', now()->subMinutes($delayMinutes));

            if ($rushExempt) {
                $q->orWhere('rush', true);
            }
        });
    }

    /**
     * Requested assignments accepted by other readers — visible to all readers
     * so they can see the request was fulfilled.
     */
    public function scopeAcceptedRequests($query, int $userId, array $tierGroups)
    {
        return $query->where('status', self::STATUS_ASSIGNED)
            ->matchingTierGroups($tierGroups)
            ->whereNotNull('requested_reader_id')
            ->where('requested_reader_id', '!=', $userId)
            ->notHiddenFrom($userId);
    }

    /** A reader's own active assignments */
    public function scopeForReader($query, int $userId)
    {
        return $query->where('assigned_reader_id', $userId)
                     ->whereIn('status', [
                         self::STATUS_ASSIGNED,
                         self::STATUS_COMPLETED,
                         self::STATUS_QC,
                         self::STATUS_NEEDS_ATTENTION,
                     ]);
    }
}
