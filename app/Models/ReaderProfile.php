<?php

// v1.31 — 2026-11-23 | Add video_consulting_listing_pending/video_consulting_listing_rejection_note
//                      — video_consulting_blurb_header/video_consulting_blurb/video_consulting_note
//                      now go through the same admin-approval gate as bio/photo/about_photo
//                      before going live (reader/editor submissions only; admin bypasses, same
//                      as bio). All three are reviewed together as one JSON bundle since
//                      they're submitted from the same form.
// v1.30 — 2026-11-23 | Add video_consulting_blurb_header/video_consulting_blurb — a
//                      reader-authored header + paragraph shown on the Script Consulting page,
//                      replacing the generic About-page bio that used to be shown there.
// v1.29 — 2026-11-22 | Add initialsTaken() — initials are the primary display identifier
//                      throughout the app, but nothing checked uniqueness across either table
//                      it lives on (reader_profiles, editor_profiles), so two people could
//                      collide on the same ones. Used by ReaderProfileController/
//                      EditorProfileController's store()/update() validation.
// v1.28 — 2026-11-22 | Add video_consulting_fee_override_enabled/_amount/_percent — an
//                      admin-set per-person override of the company's video consulting fee,
//                      replacing VideoConsultingDuration's own base_rate/base_rate_percent for
//                      this specific person. See VideoConsultingDuration::effectiveBaseRate().
// v1.27 — 2026-11-22 | Add video_consulting_holiday_blackouts — nullable JSON array of
//                      App\Support\FederalHolidays keys this reader has blacked out for video
//                      calls. Null (never saved) means every federal holiday, not none — see
//                      VideoConsultingAvailabilityService::generateSlots().
// v1.26 — 2026-11-22 | Add video_consulting_available — reader self-serve pause toggle,
//                      distinct from the admin-only video_consulting_enabled override. See
//                      App\Support\VideoConsultingAccess::bookableFor().
// v1.25 — 2026-11-19 | Dropped video_consulting_coupon_code/_type/_amount — the reader
//                      discount-code feature was removed; readers will instead note a sale in
//                      video_consulting_note and lower their own rate.
// v1.24 — 2026-11-19 | Add video_consulting_note (shown on the public listing even when the
//                      reader currently has no open slots) and video_consulting_call_mode
//                      ('video'|'audio') for their video consulting service.
// v1.23 — 2026-11-18 | Add video_consulting_reader_request_eligible — whether this
//                      reader/admin/editor can be counted as one of a customer's requested
//                      readers when they book a video call with them (the Reader Request fee
//                      waiver in the theme repo). A plain reader is always eligible
//                      (hardcoded); admin/editor default to false and must opt in — see
//                      App\Support\VideoConsultingAccess::eligibleForReaderRequestWaiver().
// v1.22 — 2026-11-14 | parseFavoritesInput() now takes the raw array straight from 5 separate
//                      input fields per list (not one comma-separated field the reader could
//                      cram anything into) — same trim/filter-empty/cap-at-5 behavior either way.
// v1.21 — 2026-11-14 | Add favorite_genres/favorite_films (json arrays, up to 5 each) — shown
//                      on the Script Consulting page's reader rows. Reader self-serve editable
//                      (ProfileController::updateFavorites()), admin-overridable
//                      (ReaderProfileController::update()), no approval queue.
// v1.20 — 2026-11-07 | Add video_consulting_enabled — admin-only per-reader kill switch for the
//                      video consulting feature. Defaults to true. See
//                      App\Support\VideoConsultingAccess::enabledFor() for the combined
//                      per-reader + sitewide check.
// v1.19 — 2026-11-02 | Add per-reader SR pay-rate overrides (rate_script_coverage,
//                      rate_notes_only, rate_deep_dive, rate_proofreading,
//                      rate_oversized_121_160, rate_rush, rate_request) — each nullable,
//                      blank = inherit the sitewide Ratebook default for that key.
//                      effectiveRate() is the single source of truth callers must use
//                      instead of reading the column directly (mirrors effectiveCap()).
// v1.18 — 2026-10-22 | Add watermark_enabled — per-reader admin toggle for whether this
//                      reader's viewed/downloaded scripts carry the forensic watermark.
//                      Defaults to true (watermarked); AssignmentController/GoogleDriveService
//                      read it instead of always watermarking readers.
// v1.17 — 2026-07-31 | Invert capacity precedence: capacity_override is now the global
//                      DEFAULT cap applied to every reader; max_concurrent_assignments is
//                      now nullable and, when set, is a per-reader OVERRIDE of that default
//                      (previously the reverse). Added effectiveCap() as the single source
//                      of truth for "what cap applies to this reader" — callers that used to
//                      duplicate the override-vs-per-reader arithmetic should use it instead.
// v1.16 — 2026-07-20 | Replace tier_0/tier_1/tier_2 booleans with a tiers() belongsToMany
//                      relation (reader_profile_tier pivot) against the new dynamic Tier model —
//                      see App\Support\TierAccess for how tier membership now gates visibility.
// v1.15 — 2026-07-11 | Add tier_0 (onboarding tier) — mutually exclusive with tier_1/tier_2,
//                      set/cleared by ReaderProfileController::update(). tiers() now includes 0.
// v1.14 — 2026-06-16 | isAtCapacity() accepts $isRushAssignment param; excludes exempt_from_capacity
//                      assignments from count; capacity_override_excludes_rush_requests applies to
//                      all caps (override and individual) — rush + reader-request assignments
//                      bypass the cap and are excluded from the active count when that setting is on.
// v1.13 — 2026-06-13 | Add notify_only_if_under_capacity flag — skip new-assignment
//                      notifications when the reader is at their assignment capacity.
// v1.12 — 2026-06-05 | Add tier_1/tier_2 fields; tiers() helper
// v1.11 — 2026-06-05 | Add about_photo fields to fillable
// v1.10 — 2026-06-03 | Add custom_message to fillable
// v1.9 — 2026-05-30 | Add followup notification fields to fillable
// v1.8 — 2026-05-30 | Add bio_pending and photo_pending to fillable
// v1.7 — 2026-05-30 | Add bio to fillable
// v1.6 — 2026-05-30 | Add title to fillable
// v1.5 — 2026-05-28 | Add timezone to fillable
// v1.4 — 2026-05-25 | Add requests_bypass_capacity flag; isAtCapacity() accepts $isRequestedAssignment param.
// v1.3 — 2026-05-24 | isAtCapacity() respects global capacity_override setting.
// v1.2 — 2026-05-24 | Add upload_warning field (customer-facing per-reader message on upload form)
// v1.1 — 2026-05-24 | Add availability + availability_message fields
// v1.33 — 2026-12-01 | Add video_consulting_call_guidelines — reader-authored rules of the
//                      road for their consulting calls, shown on the Script Consulting page and
//                      in the booking/reminder emails. Goes through the same
//                      video_consulting_listing_pending approval queue as blurb/blurb_header/note.
// v1.32 — 2026-11-27 | Add test_room_url/test_room_name/test_room_expires_at — a persistent
//                      Whereby camera/mic test room, separate from the per-booking Whereby
//                      rooms stored on Assignment. See VideoConsultingCallService::
//                      getOrCreateTestRoomUrl().
// v1.0 — 2026-05-16 | Initial scaffold: reader profile linked 1:1 to users

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Models\Setting;

class ReaderProfile extends Model
{
    protected $fillable = [
        'user_id',
        'initials',
        'first_name',
        'last_name',
        'title',
        'bio',
        'favorite_genres',
        'favorite_films',
        'custom_message',
        'bio_pending',
        'bio_rejection_note',
        'photo',
        'photo_pending',
        'photo_rejection_note',
        'max_concurrent_assignments',
        'rate_script_coverage',
        'rate_notes_only',
        'rate_deep_dive',
        'rate_proofreading',
        'rate_oversized_121_160',
        'rate_rush',
        'rate_request',
        'requests_bypass_capacity',
        'watermark_enabled',
        'video_consulting_enabled',
        'video_consulting_min_lead_hours',
        'video_consulting_available',
        'video_consulting_holiday_blackouts',
        'video_consulting_fee_override_enabled',
        'video_consulting_fee_override_amount',
        'video_consulting_fee_override_percent',
        'video_consulting_reader_request_eligible',
        'video_consulting_note',
        'video_consulting_call_mode',
        'video_consulting_blurb_header',
        'video_consulting_blurb',
        'video_consulting_call_guidelines',
        'video_consulting_listing_pending',
        'video_consulting_listing_rejection_note',
        'test_room_url',
        'test_room_name',
        'test_room_expires_at',
        'notify_only_if_under_capacity',
        'paypal_email',
        'is_1099',
        'phone',
        'sms_notifications',
        'sms_notify_any',
        'sms_notify_rush',
        'sms_notify_requests',
        'email_notifications',
        'email_notify_any',
        'email_notify_rush',
        'email_notify_requests',
        'email_notify_video_consulting',
        'email_notify_followup',
        'sms_notify_followup',
        'email_notify_qc_fail',
        'sms_notify_qc_fail',
        'availability',
        'availability_message',
        'upload_warning',
        'hide_when_unavailable',
        'timezone',
    ];

    protected $casts = [
        'rate_script_coverage'      => 'decimal:2',
        'rate_notes_only'           => 'decimal:2',
        'rate_deep_dive'            => 'decimal:2',
        'rate_proofreading'         => 'decimal:2',
        'rate_oversized_121_160'    => 'decimal:2',
        'rate_rush'                 => 'decimal:2',
        'rate_request'              => 'decimal:2',
        'is_1099'                  => 'boolean',
        'requests_bypass_capacity' => 'boolean',
        'watermark_enabled'        => 'boolean',
        'video_consulting_enabled' => 'boolean',
        'video_consulting_min_lead_hours' => 'integer',
        'video_consulting_available' => 'boolean',
        'video_consulting_holiday_blackouts' => 'array',
        'video_consulting_fee_override_enabled' => 'boolean',
        'video_consulting_fee_override_amount' => 'decimal:2',
        'video_consulting_fee_override_percent' => 'decimal:2',
        'video_consulting_reader_request_eligible' => 'boolean',
        'hide_when_unavailable' => 'boolean',
        'test_room_expires_at' => 'datetime',
        'notify_only_if_under_capacity' => 'boolean',
        'sms_notifications'    => 'boolean',
        'sms_notify_any'       => 'boolean',
        'sms_notify_rush'      => 'boolean',
        'sms_notify_requests'  => 'boolean',
        'email_notifications'  => 'boolean',
        'email_notify_any'     => 'boolean',
        'email_notify_rush'    => 'boolean',
        'email_notify_requests' => 'boolean',
        'email_notify_video_consulting' => 'boolean',
        'email_notify_followup' => 'boolean',
        'sms_notify_followup'   => 'boolean',
        'email_notify_qc_fail'  => 'boolean',
        'sms_notify_qc_fail'    => 'boolean',
        'favorite_genres'       => 'array',
        'favorite_films'        => 'array',
        'video_consulting_listing_pending' => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * ['Drama', '', 'Thriller', '', ''] -> ['Drama', 'Thriller'] — trims, drops empties, caps
     * at 5. Shared by the reader self-serve form and the admin override form (each rendered as
     * 5 separate fields, not one comma-separated field) so both enforce the limit identically.
     */
    public static function parseFavoritesInput(array $raw): array
    {
        return collect($raw)
            ->map(fn ($s) => trim((string) $s))
            ->filter()
            ->take(5)
            ->values()
            ->all();
    }

    /** Assignments currently held by this reader */
    public function activeAssignments(): HasMany
    {
        return $this->user->assignments()
                          ->whereIn('status', [Assignment::STATUS_ASSIGNED]);
    }

    /**
     * The global default cap applied to every reader unless they have an explicit
     * per-reader override set. Falls back to 3 if the setting has never been configured
     * (an admin left the "Default max concurrent assignments" field blank/0).
     */
    public static function globalDefaultCap(): int
    {
        $stored = (int) Setting::getValue('capacity_override', 0);

        return $stored > 0 ? $stored : 3;
    }

    /**
     * The concurrent-assignment cap that actually applies to this reader: their own
     * max_concurrent_assignments override if they have one set, otherwise the global default.
     */
    public function effectiveCap(): int
    {
        return $this->max_concurrent_assignments !== null
            ? (int) $this->max_concurrent_assignments
            : self::globalDefaultCap();
    }

    public function isAtCapacity(bool $isRequestedAssignment = false, bool $isRushAssignment = false): bool
    {
        $max = $this->effectiveCap();

        // Applies to all caps (global default and per-reader overrides).
        $excludeRushRequests = (bool) Setting::getValue('capacity_override_excludes_rush_requests', true);

        // Rush/request assignments always bypass the cap when the setting is on.
        if ($excludeRushRequests && ($isRushAssignment || $isRequestedAssignment)) {
            return false;
        }

        // Per-reader fallback: bypass reader-requested assignments even when the global setting is off.
        if ($isRequestedAssignment && $this->requests_bypass_capacity) {
            return false;
        }

        $query = $this->user->assignments()
            ->where('status', Assignment::STATUS_ASSIGNED)
            ->where('exempt_from_capacity', false);

        // When the override excludes rush/requests, also exclude them from the active count.
        if ($excludeRushRequests) {
            $query->where('rush', false)
                  ->where(function ($q) {
                      $q->whereNull('requested_reader_id')
                        ->orWhere('requested_reader_id', '!=', $this->user_id);
                  });
        }

        return $query->count() >= $max;
    }

    /**
     * Maps each per-reader rate override column to the sitewide Ratebook default key
     * (Setting::RATE_DEFAULTS) it falls back to when the reader has no override set.
     * Scoped to the 7 SR service types that support a per-reader custom rate — the
     * WD vendor rates and the SR short/budget rates are not customizable per-reader.
     */
    public const RATE_KEYS = [
        'rate_script_coverage'   => 'rate_sr_script_coverage',
        'rate_notes_only'        => 'rate_sr_notes_only',
        'rate_deep_dive'         => 'rate_sr_deep_dive',
        'rate_proofreading'      => 'rate_sr_proofreading',
        'rate_oversized_121_160' => 'rate_sr_oversized_121_160',
        'rate_rush'              => 'rate_sr_rush',
        'rate_request'           => 'rate_sr_request',
    ];

    /**
     * This reader's effective rate for $column: their own override if set, otherwise
     * the sitewide Ratebook default for the mapped Setting key. $column must be one
     * of the keys in RATE_KEYS.
     */
    public function effectiveRate(string $column): float
    {
        $value = $this->{$column};
        if ($value !== null) {
            return (float) $value;
        }

        $settingKey = self::RATE_KEYS[$column] ?? null;
        if ($settingKey === null) {
            return 0.0;
        }

        return (float) (Setting::ratesForForms()[$settingKey] ?? 0);
    }

    /**
     * Setting::ratesForForms(), with the SR per-reader overrides (RATE_KEYS) merged in
     * for $readerUserId's own rates wherever they're set. $readerUserId may be null
     * (reader not yet known — e.g. an open, unassigned slot) in which case this is
     * just the sitewide defaults. Callers pass the result straight into
     * Assignment::calculatePayRate() in place of the flat global rates array.
     */
    public static function effectiveRateMap(?int $readerUserId): array
    {
        $rates = Setting::ratesForForms();

        if ($readerUserId === null) {
            return $rates;
        }

        $profile = static::where('user_id', $readerUserId)->first();
        if (! $profile) {
            return $rates;
        }

        foreach (self::RATE_KEYS as $column => $settingKey) {
            $rates[$settingKey] = $profile->effectiveRate($column);
        }

        return $rates;
    }

    /** The dynamic tiers (0 or more) this reader belongs to — see App\Support\TierAccess. */
    public function tiers(): BelongsToMany
    {
        return $this->belongsToMany(Tier::class, 'reader_profile_tier')->withTimestamps();
    }

    public function displayName(): string
    {
        return $this->first_name . ' ' . $this->last_name;
    }

    /**
     * Field set shared with EditorProfile, used by ReaderProfileController::update()
     * when converting a reader to an editor (role_change) — carries bio/photo/
     * availability/etc. across the role boundary. $profile may be null (e.g. a
     * reader who never had a profile row); falls back to name-derived defaults.
     */
    public static function sharedArrayFrom(?self $profile, User $user): array
    {
        $nameParts = explode(' ', $user->name, 2);

        return [
            'initials'                   => $profile?->initials ?? strtoupper(substr($user->name, 0, 2)),
            'first_name'                 => $profile?->first_name ?? ($nameParts[0] ?? ''),
            'last_name'                  => $profile?->last_name ?? ($nameParts[1] ?? ''),
            'title'                      => $profile?->title,
            'bio'                        => $profile?->bio,
            'bio_pending'                => $profile?->bio_pending,
            'bio_rejection_note'         => $profile?->bio_rejection_note,
            'custom_message'             => $profile?->custom_message,
            'photo'                      => $profile?->photo,
            'photo_pending'              => $profile?->photo_pending,
            'photo_rejection_note'       => $profile?->photo_rejection_note,
            'paypal_email'               => $profile?->paypal_email,
            'availability'               => $profile?->availability ?? 'available',
            'availability_message'       => $profile?->availability_message,
            'upload_warning'             => $profile?->upload_warning,
            'timezone'                   => $profile?->timezone,
        ];
    }

    /**
     * True if $initials is already in use by a DIFFERENT user, across either
     * reader_profiles or editor_profiles — initials are the single display
     * identifier shared by both roles, so uniqueness has to span both tables, not
     * just the one being saved to. $excludeUserId lets an update keep its own value.
     */
    public static function initialsTaken(string $initials, ?int $excludeUserId = null): bool
    {
        $readerTaken = static::where('initials', $initials)
            ->when($excludeUserId, fn ($q) => $q->where('user_id', '!=', $excludeUserId))
            ->exists();

        if ($readerTaken) {
            return true;
        }

        return EditorProfile::where('initials', $initials)
            ->when($excludeUserId, fn ($q) => $q->where('user_id', '!=', $excludeUserId))
            ->exists();
    }
}
