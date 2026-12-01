<?php

// v1.16 — 2026-12-01 | Add status() — the plain sitewide video_consulting_enabled flag, so the
//                      theme's Script Consulting sales page can show a maintenance message
//                      instead of the reader grid when it's off, even though readers() itself
//                      still returns any reader with an explicit per-reader "enabled" override.
// v1.15 — 2026-11-23 | readers() now also includes blurb_header/blurb (ReaderProfile.
//                      video_consulting_blurb_header/video_consulting_blurb) — the theme's
//                      Script Consulting page shows these instead of the reader's generic bio.
// v1.14 — 2026-11-22 | readers()/readerRates() now pass the reader's readerProfile into
//                      effectiveBaseRate() so a per-person fee override
//                      (video_consulting_fee_override_enabled/_amount/_percent) is respected
//                      in the price/base_rate this API reports — the theme never recomputes
//                      the fee itself, it just uses these numbers directly.
// v1.14 — 2026-11-30 | readers() no longer includes about_photo_url — about_photo column
//                       dropped, Reader Image is now a single photo (photo_url only).
// v1.13 — 2026-11-22 | readers()/readerRates()/availableSlots()/createHold() now use
//                       VideoConsultingAccess::bookableFor() instead of enabledFor() — also
//                       excludes a reader who's paused themselves via the new self-serve
//                       "Available for video calls" toggle, not just an admin-disabled one.
// v1.12 — 2026-11-20 | readers() now also includes about_photo_url (ReaderProfile.about_photo) —
//                       the theme's video-consulting shortcode/checkout widget were displaying
//                       the reader's "icon" photo (photo_url) instead of their public-facing
//                       "about" photo; about_photo_url is the correct field for that use.
// v1.11 — 2026-11-20 | readers()/readerRates() now use VideoConsultingDuration::effectiveBaseRate()
//                       instead of the flat base_rate — the company's cut can scale with the
//                       reader's own rate (base_rate stays the floor) now that reader rates can go
//                       as high as $5000.
// v1.10 — 2026-11-19 | Removed the reader discount-code feature from readers()/createBooking()
//                       (coupon_code query param, coupon_applied/coupon_label, and the
//                       video_consulting_coupon_code_used/_discount_amount Assignment fields) —
//                       readers will instead note a sale in their own note field and lower
//                       their own rate.
// v1.9 — 2026-11-19 | readers() now includes note/call_mode (shown even when a reader has no
//                      open slots right now — unchanged: still fully excluded if
//                      VideoConsultingAccess::enabledFor() is false).
// v1.8 — 2026-11-18 | readers() now includes reader_request_eligible
//                      (VideoConsultingAccess::eligibleForReaderRequestWaiver()) — lets the
//                      theme's checkout widget skip offering the Reader Request fee waiver
//                      for an admin/editor who hasn't opted into it (a plain reader always
//                      qualifies).
// v1.7 — 2026-11-18 | readers() now includes initials (ReaderProfile.initials) — lets the theme
//                      map a video-consulting booking back to the matching entry in its own
//                      reader-initials list for the /upload/ Reader Request dropdowns (see
//                      sr_script_coverage_waive_req1_reader_request() in the theme repo).
// v1.6 — 2026-11-15 | readers()/readerRates() now also admit admin/editor — any role can offer
//                      video consulting (App\Support\VideoConsultingAccess), not just readers.
// v1.5 — 2026-11-15 | createBooking() now accepts focus_categories/focus_notes/
//                      focus_exclude_notes (the customer's optional "what to focus on"
//                      answers from the theme's /upload/ slot picker) and stores them on the
//                      new Assignment — same convention as IncomingAssignmentController::store().
// v1.4 — 2026-11-13 | readers() now includes photo_url (ReaderProfile.photo) so the theme can
//                      show the booked reader's photo in place of the generic product image on
//                      cart/checkout/order-detail line items.
// v1.3 — 2026-11-11 | createBooking() now accepts the customer's real script_title + an uploaded
//                      script file (previously hardcoded script_title to "{duration} Script
//                      Consultation" and carried no script at all) — stored and dispatched to
//                      Drive the same way IncomingAssignmentController::store() does, so the
//                      existing type-agnostic script-download UI on assignments/show.blade.php
//                      picks it up automatically once drive_script_file_id is set.
// v1.2 — 2026-11-09 | readers() now includes min_lead_hours (ReaderProfile.
//                      video_consulting_min_lead_hours) — the theme stamps it onto the order
//                      line item at checkout purely for display ("requires N hours notice") on
//                      the /upload/ slot picker; the actual slot filtering is enforced
//                      authoritatively in VideoConsultingAvailabilityService::generateSlots().
// v1.1 — 2026-11-09 | Video consulting Phase 6 — add readers() (the checkout upgrade's reader
//                      picker: who offers video consulting + their weekly availability pattern)
//                      and createBooking() (converts a paid-for hold into the real Assignment,
//                      called from the theme's /upload/ slot picker once the customer confirms
//                      a time — see routes/api.php).
// v1.0 — 2026-11-07 | Video consulting Phase 1 — public-facing durations/rates/availability/
//                      hold endpoints. PORTAL INTEGRATION: called by the theme's (Phase 5)
//                      booking widget, server-side from the theme's own PHP — the theme
//                      computes the final Woo price from base_rate + reader_rate itself,
//                      never trusting client input, same as every other add-to-cart flow.

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\UploadScriptToDrive;
use App\Models\Assignment;
use App\Models\ReaderVideoConsultingRate;
use App\Models\Tier;
use App\Models\User;
use App\Models\VideoConsultingDuration;
use App\Models\VideoConsultingHold;
use App\Services\ReaderNotificationService;
use App\Services\VideoConsultingAvailabilityService;
use App\Services\VideoConsultingNotificationService;
use App\Support\VideoConsultingAccess;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class VideoConsultingBookingController extends Controller
{
    private const HOLD_TTL_MINUTES = 20;

    public function durations(): JsonResponse
    {
        return response()->json(
            VideoConsultingDuration::active()->get(['id', 'minutes', 'label', 'base_rate', 'base_rate_percent'])
        );
    }

    /**
     * The plain sitewide on/off switch (Settings > Services > Video Consulting), independent of
     * any individual reader's video_consulting_enabled override — readers() intentionally still
     * returns a reader whose own override is explicitly "enabled" even while this is off (see
     * VideoConsultingAccess::enabledFor()), so the theme's sales page needs this separate flag
     * to know when to show a maintenance message instead of that reader list.
     */
    public function status(): JsonResponse
    {
        return response()->json(['enabled' => VideoConsultingAccess::enabledGlobally()]);
    }

    /**
     * Readers who actually offer video consulting today (access enabled + at least one
     * configured rate), with their weekly availability pattern — the checkout upgrade's
     * reader picker shows this, not a list of real bookable slots (see available-slots).
     */
    public function readers(Request $request, VideoConsultingAvailabilityService $availability): JsonResponse
    {
        // Any role can offer video consulting (App\Support\VideoConsultingAccess) — admin/editor
        // are opt-in only, so the bookableFor() filter below is what actually keeps an
        // uninterested admin/editor (or a reader who's paused themselves) off this list, not
        // the role itself.
        $readers = User::whereIn('role', ['reader', 'admin', 'editor'])
            ->whereHas('videoConsultingRates')
            ->with(['videoConsultingRates.duration', 'readerProfile'])
            ->get()
            ->filter(fn (User $reader) => VideoConsultingAccess::bookableFor($reader))
            ->map(function (User $reader) use ($availability) {
                $durations = $reader->videoConsultingRates
                    ->filter(fn (ReaderVideoConsultingRate $rate) => $rate->duration && $rate->duration->enabled)
                    ->map(fn (ReaderVideoConsultingRate $rate) => [
                        'duration_id' => $rate->duration_id,
                        'minutes'     => $rate->duration->minutes,
                        'label'       => $rate->duration->label,
                        'price'       => $rate->duration->effectiveBaseRate((float) $rate->rate, $reader->readerProfile) + (float) $rate->rate,
                    ])
                    ->values();

                if ($durations->isEmpty()) {
                    return null;
                }

                // photo/initials live on the role's REAL profile (editorProfile for an
                // admin/editor), not the readerProfile shadow row VideoConsultingAccess::
                // updateReaderProfileShell() seeds for cross-role video-consulting fields —
                // that shadow's photo/initials are a one-time snapshot from shell-creation
                // time and go stale (even pointing at a since-deleted file) the moment the
                // admin/editor updates their real profile afterward.
                $photoProfile = $reader->isReader() ? $reader->readerProfile : $reader->editorProfile;
                $photo = $photoProfile?->photo;

                return [
                    'id'                      => $reader->id,
                    'name'                    => $reader->name,
                    'initials'                => $photoProfile?->initials,
                    'reader_request_eligible' => VideoConsultingAccess::eligibleForReaderRequestWaiver($reader),
                    'photo_url'               => $photo ? asset('storage/' . $photo) : null,
                    'availability_summary' => $availability->availabilitySummaryFor($reader->id),
                    'min_lead_hours'       => (int) ($reader->readerProfile?->video_consulting_min_lead_hours ?? 0),
                    'favorite_genres'      => $reader->readerProfile?->favorite_genres ?? [],
                    'favorite_films'       => $reader->readerProfile?->favorite_films ?? [],
                    'note'                 => $reader->readerProfile?->video_consulting_note,
                    'call_mode'            => $reader->readerProfile?->video_consulting_call_mode ?? 'video',
                    'blurb_header'         => $reader->readerProfile?->video_consulting_blurb_header,
                    'blurb'                => $reader->readerProfile?->video_consulting_blurb,
                    'call_guidelines'      => $reader->readerProfile?->video_consulting_call_guidelines,
                    'durations'            => $durations,
                ];
            })
            ->filter()
            ->values();

        return response()->json($readers);
    }

    public function readerRates(User $reader): JsonResponse
    {
        abort_unless($reader->isReader() || $reader->isAdminOrEditor(), 404);

        if (! VideoConsultingAccess::bookableFor($reader)) {
            return response()->json([]);
        }

        $rates = ReaderVideoConsultingRate::where('reader_id', $reader->id)
            ->with('duration')
            ->get()
            ->filter(fn (ReaderVideoConsultingRate $rate) => $rate->duration && $rate->duration->enabled)
            ->map(fn (ReaderVideoConsultingRate $rate) => [
                'duration_id' => $rate->duration_id,
                'minutes'     => $rate->duration->minutes,
                'label'       => $rate->duration->label,
                'base_rate'   => $rate->duration->effectiveBaseRate((float) $rate->rate, $reader->readerProfile),
                'reader_rate' => (float) $rate->rate,
                'price'       => $rate->duration->effectiveBaseRate((float) $rate->rate, $reader->readerProfile) + (float) $rate->rate,
            ])
            ->values();

        return response()->json($rates);
    }

    public function availableSlots(Request $request, VideoConsultingAvailabilityService $availability): JsonResponse
    {
        $data = $request->validate([
            'reader_id'   => ['required', 'integer', 'exists:users,id'],
            'duration_id' => ['required', 'integer', 'exists:video_consulting_durations,id'],
            'from'        => ['required', 'date'],
            'to'          => ['required', 'date', 'after:from'],
        ]);

        $reader = User::find($data['reader_id']);
        if (! VideoConsultingAccess::bookableFor($reader)) {
            return response()->json([]);
        }

        $slots = $availability->generateSlots(
            (int) $data['reader_id'],
            (int) $data['duration_id'],
            Carbon::parse($data['from']),
            Carbon::parse($data['to'])
        );

        return response()->json(array_map(
            fn (array $slot) => ['start' => $slot['start']->toIso8601String(), 'end' => $slot['end']->toIso8601String()],
            $slots
        ));
    }

    public function createHold(Request $request, VideoConsultingAvailabilityService $availability): JsonResponse
    {
        $data = $request->validate([
            'reader_id'   => ['required', 'integer', 'exists:users,id'],
            'duration_id' => ['required', 'integer', 'exists:video_consulting_durations,id'],
            'slot_start'  => ['required', 'date'],
        ]);

        $duration = VideoConsultingDuration::active()->find($data['duration_id']);
        if (! $duration) {
            return response()->json(['message' => 'Duration is not available.'], 422);
        }

        if (! VideoConsultingAccess::bookableFor(User::find($data['reader_id']))) {
            return response()->json(['message' => 'This reader is not currently accepting video consulting bookings.'], 422);
        }

        $hasRate = ReaderVideoConsultingRate::where('reader_id', $data['reader_id'])
            ->where('duration_id', $data['duration_id'])
            ->exists();
        if (! $hasRate) {
            return response()->json(['message' => 'This reader does not offer that duration.'], 422);
        }

        $slotStart = Carbon::parse($data['slot_start']);

        // Never trust that the client called availableSlots() first — re-validate here.
        if (! $availability->isSlotAvailable((int) $data['reader_id'], (int) $data['duration_id'], $slotStart)) {
            return response()->json(['message' => 'That slot is no longer available.'], 409);
        }

        try {
            $hold = VideoConsultingHold::create([
                'reader_id'   => $data['reader_id'],
                'duration_id' => $data['duration_id'],
                'slot_start'  => $slotStart,
                'slot_end'    => $slotStart->copy()->addMinutes($duration->minutes),
                'hold_token'  => Str::random(64),
                'status'      => VideoConsultingHold::STATUS_HELD,
                'expires_at'  => now()->addMinutes(self::HOLD_TTL_MINUTES),
            ]);
        } catch (QueryException $e) {
            // Race: a concurrent request already holds this reader/slot_start — the unique
            // index (migration 2026_11_07_000005) is what actually caught it.
            if ((int) ($e->errorInfo[1] ?? 0) === 1062 || str_contains($e->getMessage(), 'Unique')) {
                return response()->json(['message' => 'That slot is no longer available.'], 409);
            }

            throw $e;
        }

        return response()->json([
            'hold_token' => $hold->hold_token,
            'expires_at' => $hold->expires_at->toIso8601String(),
        ], 201);
    }

    public function releaseHold(string $holdToken): JsonResponse
    {
        VideoConsultingHold::where('hold_token', $holdToken)
            ->where('status', VideoConsultingHold::STATUS_HELD)
            ->delete();

        return response()->json(['status' => 'released']);
    }

    /**
     * Converts a held slot into the real Assignment, once the theme's /upload/ slot picker
     * has already placed the hold (createHold() above) and the customer confirmed it.
     * Payment already happened before this call — this endpoint only turns a hold the
     * customer paid for into a bookable Assignment, mirroring BudgetWebhookController's
     * exists()-then-create() idempotency shape (see migration
     * 2026_11_09_000003_add_unique_index_to_assignments_video_consulting_hold_id).
     */
    public function createBooking(Request $request): JsonResponse
    {
        $data = $request->validate([
            'hold_token'     => ['required', 'string'],
            'order_number'   => ['required', 'string', 'max:64'],
            'customer_name'  => ['nullable', 'string', 'max:255'],
            'customer_email' => ['required', 'email', 'max:255'],
            'script_title'   => ['required', 'string', 'max:255'],
            'focus_categories'    => ['nullable', 'string', 'max:500'],
            'focus_notes'         => ['nullable', 'string', 'max:2000'],
            'focus_exclude_notes' => ['nullable', 'string', 'max:2000'],
            'script'         => ['required', 'file', 'mimes:pdf,docx', 'max:5120'],
        ]);

        // Focus categories arrive as the already-resolved, human-readable label strings
        // (comma-joined), not keys — see IncomingAssignmentController::store() for the same
        // convention and why (the theme's Tools → SR Focus Notes owns the wording).
        $focusCategories = array_values(array_filter(array_map('trim', explode(',', (string) ($data['focus_categories'] ?? '')))));

        $hold = VideoConsultingHold::with('duration')->where('hold_token', $data['hold_token'])->first();
        if (! $hold) {
            return response()->json(['message' => 'Hold not found.'], 404);
        }

        // Idempotency fast path — the real guarantee is the unique index on
        // assignments.video_consulting_hold_id, caught below; this is just the fast path
        // for an obvious repeat (a retried request, a double-click).
        if ($hold->status === VideoConsultingHold::STATUS_CONVERTED) {
            return response()->json(['status' => 'already_exists', 'assignment_id' => $hold->converted_assignment_id], 200);
        }

        if (! $hold->isActive()) {
            return response()->json(['message' => 'This hold has expired. Please pick another time.'], 409);
        }

        $rate = ReaderVideoConsultingRate::where('reader_id', $hold->reader_id)
            ->where('duration_id', $hold->duration_id)
            ->first();
        if (! $rate) {
            return response()->json(['message' => 'This reader no longer offers that duration.'], 422);
        }

        $payRate = (float) $rate->rate;

        try {
            $assignment = Assignment::create([
                'order_number'                    => $data['order_number'],
                'vendor'                          => 'sr',
                'assignment_type'                 => Assignment::TYPE_VIDEO_CONSULTING,
                'script_title'                     => $data['script_title'],
                'writer_name'                     => $data['customer_name'] ?? 'N/A (video consulting)',
                'pay_rate'                        => $payRate,
                'status'                          => Assignment::STATUS_UNASSIGNED,
                'requested_reader_id'             => $hold->reader_id,
                'video_consulting_hold_id'        => $hold->id,
                'video_consulting_customer_email' => $data['customer_email'],
                'customer_focus_categories'       => $focusCategories ?: null,
                'customer_focus_notes'            => $data['focus_notes'] ?? null,
                'customer_focus_exclude_notes'    => $data['focus_exclude_notes'] ?? null,
                'unassigned_at'                   => now(),
            ]);
        } catch (QueryException $e) {
            // Race: a concurrent request for this same hold already converted it between
            // our status check above and this create() — the unique index is what actually
            // caught it.
            if ((int) ($e->errorInfo[1] ?? 0) === 1062 || str_contains($e->getMessage(), 'Unique')) {
                $hold->refresh();

                return response()->json(['status' => 'already_exists', 'assignment_id' => $hold->converted_assignment_id], 200);
            }

            throw $e;
        }

        $hold->update(['status' => VideoConsultingHold::STATUS_CONVERTED, 'converted_assignment_id' => $assignment->id]);

        // Stash the script and dispatch an async Drive upload — same convention as
        // IncomingAssignmentController::store() (storeAs() with the client's original
        // extension, since store() guesses a MIME-based one like 'zip' for .fadein).
        $clientExt   = strtolower($request->file('script')->getClientOriginalExtension());
        $storageName = Str::random(40) . ($clientExt !== '' ? '.' . $clientExt : '');
        $storagePath = $request->file('script')->storeAs('incoming-scripts', $storageName, 'local');
        if ($storagePath !== false) {
            UploadScriptToDrive::dispatch($assignment->id, $storagePath);
        } else {
            Log::error('VideoConsultingBooking: file store failed', ['assignment_id' => $assignment->id]);
        }

        // Every acceptable assignment needs at least one Tier attached (AssignmentPolicy::
        // accept()'s tierMatch() requires it) — mirrors TestDataController's/
        // IncomingAssignmentController's default-tier convention.
        $tierOne = Tier::where('is_onboarding', false)->orderBy('position')->first();
        if ($tierOne) {
            $assignment->tiers()->sync([$tierOne->id]);
        }

        app(ReaderNotificationService::class)->notifyNewAssignment($assignment->fresh());
        app(VideoConsultingNotificationService::class)->notifyCustomerBookingConfirmed($assignment->fresh());

        return response()->json(['status' => 'accepted', 'assignment_id' => $assignment->id], 201);
    }
}
