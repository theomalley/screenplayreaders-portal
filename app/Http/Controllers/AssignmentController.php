<?php

// v2.38 — 2026-12-04 | index() (reader branch): chain Assignment::scopeNotDelayedFor() onto the
//                      available-assignments query — Assignment Delay feature, see
//                      App\Services\AssignmentDelayService.
// v2.37 — 2026-12-01 | BUG FIX: index()'s $pendingApprovals query (the "Profile Approvals
//                      Needed" panel) only checked bio_pending — a user with only a pending
//                      photo or video-consulting-listing change never appeared. Now also checks
//                      photo_pending (reader/editor) and video_consulting_listing_pending
//                      (reader, including the editor shell row). See the matching $paItems fix
//                      in resources/views/assignments/index.blade.php.
// v2.36 — 2026-11-28 | Add deleteSpacesRecording() (admin-only, mirrors deleteWherebyRecording()
//                      which is now also admin-only — see AssignmentPolicy v1.12). streamRecording()/
//                      downloadRecording() now 404 once the Spaces copy has been deleted.
// v2.35 — 2026-11-28 | Add downloadRecording() (presigned Spaces link with a forced
//                      Content-Disposition, instead of streamRecording()'s inline-only
//                      in-memory proxy) and deleteWherebyRecording() (DELETE off Whereby's own
//                      cloud storage via WherebyService — the Spaces archive copy is untouched).
// v2.34 — 2026-11-22 | BUG FIX: update() (the main edit-form save handler) had no
//                      DB::transaction()/lockForUpdate(), unlike its sibling
//                      updateStatus() which received exactly this fix in v2.32 for the
//                      same reason — two admins/editors saving the full edit form on
//                      the same assignment concurrently raced with silent
//                      last-write-wins. Now locks the row for the duration of the
//                      read-then-write, mirroring updateStatus()'s pattern.
// v2.33 — 2026-10-22 | streamScript()/downloadScriptForReader(): read the reader's
//                      ReaderProfile::watermark_enabled flag (admin-configurable per reader,
//                      defaults to true) instead of always watermarking. qpdf print/copy/
//                      modify/annotate restrictions still apply either way.
// v2.32 — 2026-09-09 | SECURITY audit fixes:
//                      - streamScript(): a reader hitting this route directly got the
//                        exact same clean, unrestricted PDF bytes the viewer renders
//                        inline — no watermark, no print/copy restriction — defeating
//                        the "view-only, no download/print" design. Now applies the
//                        same watermark+qpdf-restriction pipeline downloadScriptForReader()
//                        already uses, for readers only (admins/editors keep the raw stream).
//                      - index() (reader branch): $cancelledAssignments queried ALL
//                        cancelled assignments system-wide with no reader/tier scoping,
//                        leaking other readers'/tiers' script titles, author names, order
//                        numbers, and cancellation reasons to every reader. Scoped to
//                        assignments this reader was actually assigned to or requested for.
//                      - dismissCancelled() had no authorize() call at all — any
//                        authenticated user could dismiss any assignment's cancelled
//                        notice by ID. Added AssignmentPolicy::dismissCancelled().
//                      - updateStatus() had no row lock (unlike accept()) — two admins/
//                        editors editing the same assignment concurrently raced with
//                        silent last-write-wins. Now uses lockForUpdate() the same way.
//                      - accept(): AssignmentPolicy checks isReaderBlocked/
//                        isHiddenFromReader before the lock is acquired; now re-checked
//                        against the freshly locked row too.
//                      - streamScript()/downloadScript()/downloadScriptForReader() had no
//                        error handling around Drive API/watermark calls — a transient
//                        failure surfaced as a raw uncaught 500. Now logged and turned
//                        into a friendly, retryable error.
// v2.31 — 2026-08-24 | accept()/updateStatus()/update(): clear reader_declined ("No can do")
//                      whenever the reader re-accepts or is re-assigned to the same slot —
//                      previously only the transition through Unassigned cleared it, so the
//                      badge stuck around on a direct Assigned+reader re-pick.
// v2.30 — 2026-07-24 | store()/update(): accept hidden_from_reader_ids[] — an admin-only
//                      (not editor) per-reader "hide this assignment" override, unlike
//                      blocked_reader_ids this is per-assignment (not synced to sibling
//                      order rows) and hides the row entirely rather than showing a badge.
//                      Field is silently ignored/left untouched when the acting user isn't
//                      an admin, since the form only renders the control for admins.
// v2.29 — 2026-07-23 | Authorization on streamCoverage/dismissHelpscoutDraft/
//                      pageCountFlagDraft (over120/over160) moved to AssignmentPolicy
//                      (app/Policies), replacing inline abort_unless(...) calls — the
//                      three remaining spots in this controller not already using the
//                      policy. Covered by tests/Feature/AssignmentControllerExtraActionsTest.php.
// v2.28 — 2026-07-20 | Dynamic tiers: store()/update() now sync assignment_tier (multiple tiers
//                      or none) instead of a scalar tier column; index() admin branch groups
//                      into $tierSections (one per Tier row, ordered) + $unassignedTierAssignments
//                      instead of hardcoded tier1Assignments/tier2Assignments/sandboxAssignments;
//                      reader branch resolves visibility via App\Support\TierAccess.
// v2.27 — 2026-07-11 | Removed the tier-0 "Browse All Assignments" read-only tab/query per
//                      request — tier-0 readers keep the self-healing sandbox provisioning
//                      but no longer see an unfiltered assignment list.
// v2.26 — 2026-07-11 | Tier-0 onboarding: reader branch gains self-healing sandbox provisioning.
//                      Admin branch: tier2Assignments is now explicit (tier == 2, was != 1,
//                      which silently swallowed tier-0 rows) plus a new sandboxAssignments bucket.
// v2.25 — 2026-07-10 | Fix: update() now notifies the requested reader when an admin adds/changes
//                      requested_reader_id on an assignment that was already sitting in
//                      Available/unassigned — previously notifyNewAssignment() only fired on a
//                      status transition *into* unassigned, so a request added without a status
//                      change silently sent no email.
// v2.24 — 2026-06-17 | dismissCancelled(): per-user dismissal of cancelled assignments from board.
//                      Admin index(): filter out personally-dismissed cancelled rows.
//                      Reader index(): surface undismissed cancelled assignments in available view.
// v2.23 — 2026-06-16 | store()/update(): handle exempt_from_capacity; accept(): pass rush flag
//                      to isAtCapacity(); reader index(): pass capacityOverrideExcludesRushRequests.
// v2.22 — 2026-06-15 | helpscoutDraftsReady: dismissal is now shared across admins/editors
//                      (any one of them dismissing clears it for everyone), not per-user.
// v2.21 — 2026-06-15 | dismissHelpscoutDraft() also logs to Notification History.
// v2.20 — 2026-06-15 | Add duplicate() — admin/editor clones an assignment (script, writer,
//                      pay rate, type, etc.) into a fresh "incoming" draft for editing.
// v2.19 — 2026-06-13 | store()/update(): accept blocked_reader_ids[] (manual reader blocking
//                      for editors/admins); update() syncs the block list across all sibling
//                      assignments for the order.
// v2.18 — 2026-06-12 | create(): pass assignableUsers + appTimezone to view for Assigned Reader
//                      field and Upload Date/Time labels. store(): coerce empty-string FK fields
//                      to null (same fix as v2.16), authorize assigned_reader_id via canAssign(),
//                      set oversized_fee_included/exempt_from_word_counts from request, and wire
//                      date/time inputs to created_at (same pattern as update()'s $newCreatedAt).
// v2.17 — 2026-06-12 | Fix: update() auto-promotes status unassigned->assigned when admin picks
//                      an Assigned Reader without changing the Status dropdown — previously the
//                      unassigned branch silently nulled the reader selection on save.
// v2.16 — 2026-06-12 | Fix: update() coerces empty-string requested_reader_id/assigned_reader_id
//                      to null before save — MySQL strict mode rejected '' for these FK columns,
//                      causing the whole assignment update to fail.
// v2.15 — 2026-06-12 | Add regenerateDiscountCode() — admin/editor can regenerate the order's
//                      WooCommerce discount coupon from the edit view.
// v2.14 — 2026-06-11 | index(): pass helpscoutDraftsReady (completed orders w/ undismissed HelpScout
//                      draft) for top-of-page notification; add dismissHelpscoutDraft().
// v2.13 — 2026-06-11 | streamCoverage: filename matches Drive coverage PDF naming convention
//                      (FilenameGenerator::coveragePdf) instead of hardcoded "coverage.pdf".
// v2.12 — 2026-06-10 | downloadScriptForReader: build watermark text from admin-configurable
//                      Setting::getWatermarkSettings() field toggles + custom text.
// v2.11 — 2026-06-10 | downloadScript: readers can download a watermarked, restricted copy via
//                      signed/expiring/single-use links (ScriptDownload audit log).
// v2.10 — 2026-06-07 | removePages/unlockScript return JSON for AJAX requests (PDF in-place refresh)
// v2.9 — 2026-06-07 | Add unlockScript() — strips PDF encryption so page-removal can proceed on locked scripts
// v2.8 — 2026-06-05 | Admin: split assignments by tier; Reader: filter available by reader's tiers
// v2.7 — 2026-06-03 | Reader view: show all non-hidden admins/editors too; clickable peer cards via staff.reader-card.
// v2.6 — 2026-06-03 | Reader view: show all non-hidden readers in staff icon panel (not just online); suppress tooltip on peers.
// v2.5 — 2026-05-30 | Fire reader notifications on status→unassigned in update() and updateStatus().
// v2.4 — 2026-05-30 | Email readers on new unassigned assignment via ReaderNotificationService.
// v2.3 — 2026-05-28 | Reader view: pass onlineEditors + onlineReaders for staff icon panel.
// v2.2 — 2026-05-28 | Deep-Dive Dev Notes includes a free reader request — exclude request fee from pay rate.
// v2.1 — 2026-05-28 | Parse assignment date input in app timezone; pass $appTimezone to index/edit views.
// v2.0 — 2026-05-27 | Pass $ageThresholds from DB settings to view (per-type colour bands).
// v1.9 — 2026-05-27 | Admin/editor My Assignments section: own active assignments shown below main table.
// v1.8 — 2026-05-26 | Admin reader popup: show this-week and last-week completed counts + pay.
// v1.7 — 2026-05-26 | Reader view: Completed This Week (current pay period only) + Archived tab with pay-period grouping + search.
// v1.6 — 2026-05-26 | Invoice checkbox on create/edit forms; triggers InvoiceService on save.
// v1.4 — 2026-05-23 | coverage stream endpoint; show coverage PDF in viewer for admins.
// v1.3 — 2026-05-21 | script upload, page deletion, assignment show view.
// v1.2 — 2026-05-18 | multi-reader assignments; per-slot reader request dropdowns.

namespace App\Http\Controllers;

use App\Http\Requests\StoreAssignmentRequest;
use App\Http\Requests\UpdateAssignmentRequest;
use App\Models\Assignment;
use App\Models\Client;
use App\Models\AssignmentNote;
use App\Models\FollowupQuestion;
use App\Models\FollowupToken;
use App\Models\NotificationHistory;
use App\Models\ScriptDownload;
use App\Models\Setting;
use App\Models\User;
use App\Services\HelpScoutService;
use App\Services\InvoiceService;
use App\Services\GoogleDriveService;
use App\Services\ReaderNotificationService;
use App\Services\SpacesStorageService;
use App\Services\WherebyService;
use App\Services\WooCommerceService;
use App\Support\FilenameGenerator;
use App\Support\PayPeriod;
use App\Support\Permission;
use Illuminate\Http\Request;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class AssignmentController extends Controller
{
    public function index()
    {
        $this->authorize('viewAny', Assignment::class);

        $user = auth()->user();

        if ($user->canManageAssignments()) {
            $formattingTypes = ['formatting', 'proofreading'];

            $allAssignments = Assignment::with(['assignedReader.readerProfile', 'assignedReader.editorProfile', 'requestedReader.readerProfile', 'helpscoutConversation', 'editorNotes', 'tiers'])
                ->where('status', '!=', Assignment::STATUS_COMPLETED)
                ->where(function ($q) use ($formattingTypes) {
                    $q->whereNotIn('assignment_type', $formattingTypes)
                      ->orWhereNull('assignment_type');
                })
                ->orderBy('created_at', 'asc')
                ->get()
                ->filter(fn($a) => $a->status !== Assignment::STATUS_CANCELLED || ! $a->isCancelledDismissedBy($user->id))
                ->values();

            $tierSections = \App\Models\Tier::ordered()->get()->map(fn ($tier) => [
                'tier'        => $tier,
                'assignments' => $allAssignments->filter(fn ($a) => $a->tiers->contains('id', $tier->id))->values(),
            ]);
            $unassignedTierAssignments = $allAssignments->filter(fn ($a) => $a->tiers->isEmpty())->values();

            $formatting = Assignment::with(['helpscoutConversation', 'assignedReader.readerProfile', 'assignedReader.editorProfile'])
                ->where('status', '!=', Assignment::STATUS_COMPLETED)
                ->whereIn('assignment_type', $formattingTypes)
                ->orderBy('created_at', 'desc')
                ->get()
                ->filter(fn($a) => $a->status !== Assignment::STATUS_CANCELLED || ! $a->isCancelledDismissedBy($user->id))
                ->values();

            $editors = User::whereIn('role', ['admin', 'editor'])
                ->where('hidden_from_staff', false)
                ->with(['editorProfile', 'assignments' => fn($q) => $q->where('status', Assignment::STATUS_ASSIGNED)])
                ->orderBy('name')
                ->get();

            $readers = User::where('role', 'reader')
                ->where('hidden_from_staff', false)
                ->with(['readerProfile', 'assignments' => fn($q) => $q->where('status', Assignment::STATUS_ASSIGNED)])
                ->orderBy('name')
                ->get()
                ->sortBy(fn($r) => $r->readerProfile?->availability === 'unavailable' ? 1 : 0);

            [$thisPeriodStart, $thisPeriodEnd] = PayPeriod::current();
            $lastPeriodEnd   = $thisPeriodStart;
            $lastPeriodStart = PayPeriod::start($thisPeriodStart->copy()->subDay());

            $readerIds = $readers->pluck('id');

            $periodCompleted = Assignment::whereIn('assigned_reader_id', $readerIds)
                ->where('status', Assignment::STATUS_COMPLETED)
                ->whereNotNull('completed_at')
                ->where('completed_at', '>=', $lastPeriodStart)
                ->where('completed_at', '<', $thisPeriodEnd)
                ->get(['assigned_reader_id', 'completed_at', 'pay_rate']);

            $readerWeekStats = [];
            foreach ($readerIds as $rid) {
                $thisWeek = $periodCompleted->filter(
                    fn($a) => $a->assigned_reader_id === $rid
                        && $a->completed_at >= $thisPeriodStart
                        && $a->completed_at < $thisPeriodEnd
                );
                $lastWeek = $periodCompleted->filter(
                    fn($a) => $a->assigned_reader_id === $rid
                        && $a->completed_at >= $lastPeriodStart
                        && $a->completed_at < $lastPeriodEnd
                );
                $readerWeekStats[$rid] = [
                    'this_count' => $thisWeek->count(),
                    'this_pay'   => $thisWeek->sum(fn($a) => (float) $a->pay_rate),
                    'last_count' => $lastWeek->count(),
                    'last_pay'   => $lastWeek->sum(fn($a) => (float) $a->pay_rate),
                    'this_label' => PayPeriod::label($thisPeriodStart),
                    'last_label' => PayPeriod::label($lastPeriodStart),
                ];
            }

            $archivedAll = Assignment::with(['assignedReader.readerProfile'])
                ->where('status', Assignment::STATUS_COMPLETED)
                ->orderBy('completed_at', 'desc')
                ->get();

            $myAssignments = Assignment::where('assigned_reader_id', $user->id)
                ->whereIn('status', [
                    Assignment::STATUS_ASSIGNED,
                    Assignment::STATUS_QC,
                    Assignment::STATUS_NEEDS_ATTENTION,
                ])
                ->with(['coverageSubmission'])
                ->orderBy('accepted_at', 'desc')
                ->get();

            $followups = FollowupQuestion::with(['assignment.assignedReader.readerProfile', 'assignment.helpscoutConversation'])
                ->whereIn('status', [FollowupQuestion::STATUS_PENDING, FollowupQuestion::STATUS_UNANSWERED, FollowupQuestion::STATUS_ANSWERED])
                ->orderBy('created_at', 'desc')
                ->get();

            $pendingApprovals = User::where(function ($q) {
                    $q->whereHas('readerProfile', fn($rq) => $rq
                        ->whereNotNull('bio_pending')
                        ->orWhereNotNull('photo_pending')
                        ->orWhereNotNull('video_consulting_listing_pending'))
                      ->orWhereHas('editorProfile', fn($eq) => $eq
                        ->whereNotNull('bio_pending')
                        ->orWhereNotNull('photo_pending'));
                })
                ->with(['readerProfile', 'editorProfile'])
                ->get();

            $assignmentNotes = AssignmentNote::with(['assignment', 'author.readerProfile', 'author.editorProfile', 'replies.author'])
                ->orderBy('created_at', 'desc')
                ->get()
                ->filter(fn($n) => ! $n->isDismissedBy($user->id) && $n->replies->isEmpty())
                ->values();

            $helpscoutDraftsReady = Assignment::where('status', Assignment::STATUS_COMPLETED)
                ->whereNotNull('helpscout_draft_sent_at')
                ->whereNull('helpscout_draft_dismissed_by')
                ->with('helpscoutConversation')
                ->orderBy('helpscout_draft_sent_at', 'desc')
                ->get()
                ->unique('order_number')
                ->values();

            return view('assignments.index', [
                'canManage'        => true,
                'tierSections'     => $tierSections,
                'unassignedTierAssignments' => $unassignedTierAssignments,
                'formatting'       => $formatting,
                'editors'          => $editors,
                'readers'          => $readers,
                'assignableUsers'  => $this->assignableUsers(),
                'capacityOverride' => \App\Models\ReaderProfile::globalDefaultCap(),
                'readerWeekStats'  => $readerWeekStats,
                'archivedAll'      => $archivedAll,
                'myAssignments'    => $myAssignments,
                'ageThresholds'    => Setting::getAgeThresholds(),
                'appTimezone'      => Setting::getAppTimezone(),
                'followups'        => $followups,
                'assignmentNotes'  => $assignmentNotes,
                'pendingApprovals' => $pendingApprovals,
                'helpscoutDraftsReady' => $helpscoutDraftsReady,
            ]);
        }

        // Reader: available pool (rush first, oldest first) + their own active assignments
        $profile          = $user->readerProfile;
        $viewableGroups   = $profile ? \App\Support\TierAccess::reachableTierGroups($profile, forAccept: false) : [];

        // Tier 0 (onboarding): self-healing check that the shared sandbox assignment exists.
        if ($profile && $profile->tiers->contains('is_onboarding', true)) {
            Assignment::ensureSandboxAssignment();
        }

        $delayService = app(\App\Services\AssignmentDelayService::class);

        $available = Assignment::available($user->id, $viewableGroups)
            ->notDelayedFor($delayService->delayMinutesFor($user), $delayService->rushExempt())
            ->with(['requestedReader.readerProfile', 'videoConsultingHold'])
            ->orderByRaw('rush DESC')
            ->orderBy('unassigned_at', 'asc')
            ->get();

        // These are still genuinely unassigned (open to any eligible reader), so the
        // pay_rate stored on the row is just the sitewide-default estimate from when
        // the slot was created — not personalized to whoever's browsing. Show each
        // viewing reader what THEY would actually be paid by computing a live preview
        // off their own rates, without writing it back; the real pay_rate is only
        // ever finalized once someone actually accepts (Assignment's saving() hook).
        $myRates = \App\Models\ReaderProfile::effectiveRateMap($user->id);
        foreach ($available as $a) {
            $a->preview_pay_rate = Assignment::calculatePayRate(
                $myRates,
                $a->vendor,
                $a->assignment_type,
                (bool) $a->rush,
                (int) $a->page_count,
                0.0,
                $a->requested_reader_id,
                (bool) $a->request_fee_waived,
            );
        }

        $acceptedRequests = Assignment::acceptedRequests($user->id, $viewableGroups)
            ->with(['requestedReader.readerProfile', 'assignedReader.readerProfile'])
            ->get();

        $available = $available->concat($acceptedRequests);

        [$periodStart, $periodEnd] = PayPeriod::current();

        $mine = Assignment::forReader($user->id)
            ->with(['requestedReader.readerProfile', 'coverageSubmission', 'videoConsultingHold'])
            ->orderBy('accepted_at', 'desc')
            ->get();

        // Archived = completed before current period, OR paid by admin (even if still in current period)
        $archived = Assignment::where('assigned_reader_id', $user->id)
            ->where('status', Assignment::STATUS_COMPLETED)
            ->whereNotNull('completed_at')
            ->where(function ($q) use ($periodStart) {
                $q->where('completed_at', '<', $periodStart)
                  ->orWhereNotNull('reader_paid_at');
            })
            ->with(['coverageSubmission'])
            ->orderBy('completed_at', 'desc')
            ->get();

        $archivedByPeriod = $archived->groupBy(
            fn ($a) => PayPeriod::start($a->completed_at)->format('Y-m-d H:i:s')
        )->sortKeysDesc();

        $capacityOverride = \App\Models\ReaderProfile::globalDefaultCap();
        $readerMax        = $profile?->effectiveCap() ?? $capacityOverride;
        $capacityOverrideExcludesRushRequests = (bool) \App\Models\Setting::getValue('capacity_override_excludes_rush_requests', true);

        $staffEditors = User::whereIn('role', ['admin', 'editor'])
            ->where('hidden_from_staff', false)
            ->with(['editorProfile', 'assignments' => fn($q) => $q->where('status', Assignment::STATUS_ASSIGNED)])
            ->orderBy('name')
            ->get();

        $staffReaders = User::where('role', 'reader')
            ->where('hidden_from_staff', false)
            ->with(['readerProfile', 'assignments' => fn($q) => $q->where('status', Assignment::STATUS_ASSIGNED)])
            ->orderBy('name')
            ->get()
            ->sortBy(fn($r) => $r->readerProfile?->availability === 'unavailable' ? 1 : 0);

        $myFollowups = FollowupQuestion::with(['assignment'])
            ->whereHas('assignment', fn($q) => $q->where('assigned_reader_id', $user->id))
            ->whereIn('status', [FollowupQuestion::STATUS_UNANSWERED, FollowupQuestion::STATUS_ANSWERED])
            ->orderBy('unanswered_at', 'asc')
            ->get();

        // Undismissed replies to this reader's notes
        $myNoteReplies = AssignmentNote::with(['assignment', 'replies.author'])
            ->where('user_id', $user->id)
            ->whereHas('replies')
            ->get()
            ->map(fn($note) => [
                'note'    => $note,
                'replies' => $note->replies->filter(fn($r) => ! $r->isDismissedBy($user->id))->values(),
            ])
            ->filter(fn($item) => $item['replies']->isNotEmpty())
            ->values();

        // Notes the reader has sent (per assignment, for the "Add note" button state)
        $myNotesByAssignment = AssignmentNote::where('user_id', $user->id)
            ->select('assignment_id')
            ->selectRaw('COUNT(*) as note_count')
            ->groupBy('assignment_id')
            ->pluck('note_count', 'assignment_id');

        // Cancelled assignments this reader actually had a stake in (accepted, or
        // specifically requested for them) and hasn't dismissed yet — shown as notices
        // until cleared. SECURITY: previously queried ALL cancelled assignments
        // system-wide with no reader/tier scoping at all, leaking other readers'/tiers'
        // script titles, author names, order numbers, and cancellation reasons to every
        // reader. Scoped the same way scopeForReader()/scopeAcceptedRequests() scope
        // this reader's other assignment lists.
        $cancelledAssignments = Assignment::where('status', Assignment::STATUS_CANCELLED)
            ->where(function ($q) use ($user) {
                $q->where('assigned_reader_id', $user->id)
                  ->orWhere('requested_reader_id', $user->id);
            })
            ->orderByDesc('updated_at')
            ->get()
            ->filter(fn($a) => ! $a->isCancelledDismissedBy($user->id))
            ->values();

        return view('assignments.index', [
            'canManage'              => false,
            'available'              => $available,
            'mine'                   => $mine,
            'readerMax'              => $readerMax,
            'capacityOverrideExcludesRushRequests' => $capacityOverrideExcludesRushRequests,
            'periodStart'            => $periodStart,
            'periodEnd'              => $periodEnd,
            'archivedByPeriod'       => $archivedByPeriod,
            'ageThresholds'          => Setting::getAgeThresholds(),
            'appTimezone'            => Setting::getAppTimezone(),
            'staffEditors'           => $staffEditors,
            'staffReaders'           => $staffReaders,
            'myFollowups'            => $myFollowups,
            'myNoteReplies'          => $myNoteReplies,
            'myNotesByAssignment'    => $myNotesByAssignment,
            'cancelledAssignments'   => $cancelledAssignments,
        ]);
    }

    public function create()
    {
        $this->authorize('create', Assignment::class);

        $rates   = Setting::ratesForForms();
        $readers = User::where('role', 'reader')
            ->with('readerProfile')
            ->orderBy('name')
            ->get();
        $assignableUsers = $this->assignableUsers();
        $appTimezone     = Setting::getAppTimezone();

        return view('assignments.create', compact('rates', 'readers', 'assignableUsers', 'appTimezone'));
    }

    public function store(StoreAssignmentRequest $request)
    {
        $this->authorize('create', Assignment::class);

        $data         = $request->validated();
        if ($request->boolean('generate_order_number')) {
            $data['order_number'] = Assignment::generateManualOrderNumber();
        }
        unset($data['generate_order_number']);
        $data['rush']                    = $request->boolean('rush');
        $data['proofreading']            = $request->boolean('proofreading');
        $data['oversized_fee_included']  = $request->boolean('oversized_fee_included');
        $data['exempt_from_word_counts'] = $request->boolean('exempt_from_word_counts');
        $data['exempt_from_capacity']    = $request->boolean('exempt_from_capacity');
        $tierIds = $data['tiers'] ?? [];
        unset($data['tiers']);
        $data['blocked_reader_ids'] = !empty($data['blocked_reader_ids'])
            ? array_map('intval', $data['blocked_reader_ids'])
            : null;
        // Admin-only field — editors can't set it, even via a crafted request (the
        // form only renders the checkboxes for admins in the first place).
        if ($request->user()->isAdmin()) {
            $data['hidden_from_reader_ids'] = !empty($data['hidden_from_reader_ids'])
                ? array_map('intval', $data['hidden_from_reader_ids'])
                : null;
        } else {
            unset($data['hidden_from_reader_ids']);
        }
        $numReaders   = (int) $data['num_readers'];

        // Empty selects submit '' for these nullable FK columns, which MySQL's
        // strict mode rejects as an invalid integer — coerce to null.
        foreach (['requested_reader_id_1', 'requested_reader_id_2', 'requested_reader_id_3', 'assigned_reader_id'] as $fkField) {
            if (($data[$fkField] ?? null) === '') {
                $data[$fkField] = null;
            }
        }

        if (!empty($data['assigned_reader_id'])) {
            abort_unless($this->canAssign((int) $data['assigned_reader_id']), 403);
        }

        $newCreatedAt = null;
        if (!empty($data['date']) && !empty($data['time'])) {
            $newCreatedAt = Carbon::createFromFormat('Y-m-d H:i', $data['date'] . ' ' . $data['time'], Setting::getAppTimezone());
        }
        unset($data['date'], $data['time']);

        // Extract per-slot reader IDs then strip form-only keys from $data
        $readerIds = [
            $data['requested_reader_id_1'] ?? null,
            $data['requested_reader_id_2'] ?? null,
            $data['requested_reader_id_3'] ?? null,
        ];
        unset($data['num_readers'], $data['requested_reader_id_1'], $data['requested_reader_id_2'], $data['requested_reader_id_3']);

        $firstAssignment    = null;
        $createdAssignments = [];

        if ($numReaders === 1) {
            $data['requested_reader_id'] = $readerIds[0];
            $data['pay_rate']            = (float) ($data['pay_rate'] ?: 0);
            if ($data['status'] === Assignment::STATUS_UNASSIGNED) {
                $data['unassigned_at'] = now();
            }
            $firstAssignment      = Assignment::create($data);
            $createdAssignments[] = $firstAssignment;
        } else {
            $pageCount          = (int) ($data['page_count'] ?? 0);
            $customOversizedFee = (float) $request->input('custom_oversized_fee', 0);

            $types = $numReaders === 2
                ? ['script_coverage', 'notes_only']
                : ['script_coverage', 'notes_only', 'notes_only'];

            $base = $data;
            unset($base['assignment_type'], $base['pay_rate'], $base['requested_reader_id']);

            foreach ($types as $index => $type) {
                // Rates resolved per-slot: when a specific reader is already picked for this
                // slot, price it off their own rates; otherwise fall back to the sitewide default.
                $rates = \App\Models\ReaderProfile::effectiveRateMap($readerIds[$index] ?? null);

                $row = array_merge($base, [
                    'assignment_type'     => $type,
                    'requested_reader_id' => $readerIds[$index] ?? null,
                    'pay_rate'            => $this->computePayRate(
                        $rates,
                        $data['vendor'],
                        $type,
                        $data['rush'],
                        $pageCount,
                        $customOversizedFee,
                        $readerIds[$index] ?? null,
                    ),
                ]);
                if ($row['status'] === Assignment::STATUS_UNASSIGNED) {
                    $row['unassigned_at'] = now();
                }
                $created = Assignment::create($row);
                if ($firstAssignment === null) {
                    $firstAssignment = $created;
                }
                $createdAssignments[] = $created;
            }
        }

        foreach ($createdAssignments as $assignment) {
            $assignment->tiers()->sync($tierIds);
        }

        if ($newCreatedAt) {
            DB::table('assignments')
                ->whereIn('id', collect($createdAssignments)->pluck('id'))
                ->update(['created_at' => $newCreatedAt->format('Y-m-d H:i:s')]);
        }

        if ($firstAssignment && $request->hasFile('script')) {
            $drive    = app(\App\Services\GoogleDriveService::class);
            $file     = $request->file('script');
            $fileName = FilenameGenerator::script($firstAssignment);
            $fileId   = $drive->uploadScript($firstAssignment->order_number, $file->getPathname(), $fileName);
            Assignment::where('order_number', $firstAssignment->order_number)
                ->update([
                    'drive_script_file_id'  => $fileId,
                    'drive_script_filename' => $fileName,
                ]);
        }

        $invoiceMsg = '';
        if ($firstAssignment && $request->boolean('create_invoice') && $request->filled('invoice_client_id')) {
            $invoiceMsg = $this->maybeGenerateInvoice($request, $firstAssignment);
        }

        $notifier = app(ReaderNotificationService::class);
        foreach ($createdAssignments as $assignment) {
            $notifier->notifyNewAssignment($assignment);
        }

        $label = $numReaders === 1 ? 'Assignment created.' : "{$numReaders} assignments created.";
        $label .= $invoiceMsg;
        return redirect()->route('assignments.index')->with('success', $label);
    }

    /**
     * Thin wrapper kept so existing call sites don't change — the formula itself
     * now lives on Assignment::calculatePayRate() (shared with the saving() hook
     * that re-prices an assignment once its actual reader is known).
     */
    private function computePayRate(
        array $rates,
        string $vendor,
        string $type,
        bool $rush,
        int $pageCount,
        float $customOversizedFee,
        ?int $requestedReaderId,
        bool $requestFeeWaived = false,
    ): float {
        return Assignment::calculatePayRate($rates, $vendor, $type, $rush, $pageCount, $customOversizedFee, $requestedReaderId, $requestFeeWaived);
    }

    public function removePages(Request $request, Assignment $assignment)
    {
        $this->authorize('update', $assignment);

        abort_unless($assignment->hasCloudScript(), 422, 'No script on file.');

        $request->validate([
            'pages' => 'required|string|max:200',
        ]);

        $isLocal  = $assignment->drive_script_file_id === '__LOCAL_TEST__';
        $drive    = app(\App\Services\GoogleDriveService::class);
        $rawInput = trim($request->input('pages'));

        // "last" is a special token — resolve to actual last page number
        if ($rawInput === 'last') {
            try {
                $tmp = $isLocal
                    ? (function () { $p = storage_path('app/test-script.pdf'); abort_unless(file_exists($p), 404); return $p; })()
                    : $drive->downloadToTemp($assignment->drive_script_file_id);
                $pdf       = new \setasign\Fpdi\Fpdi();
                $pageCount = $pdf->setSourceFile($tmp);
                if (! $isLocal) @unlink($tmp);
                $pages = [$pageCount];
            } catch (\Throwable $e) {
                if ($request->ajax()) {
                    return response()->json(['success' => false, 'message' => 'Could not determine page count: ' . $e->getMessage()], 422);
                }
                return redirect()->back()->with('error', 'Could not determine page count: ' . $e->getMessage());
            }
        } else {
            $pages = array_values(array_filter(
                array_map('intval', explode(',', $rawInput)),
                fn($n) => $n > 0,
            ));
        }

        abort_if(empty($pages), 422, 'No valid page numbers provided.');

        try {
            if ($isLocal) {
                $localPath = storage_path('app/test-script.pdf');
                abort_unless(file_exists($localPath), 404, 'Test script file not found.');
                $drive->deletePagesLocal($localPath, $pages);
            } else {
                $drive->deletePages($assignment->drive_script_file_id, $pages);
            }
        } catch (\Throwable $e) {
            if ($request->ajax()) {
                return response()->json(['success' => false, 'message' => 'Could not remove page: ' . $e->getMessage()], 500);
            }
            return redirect()->back()->with('error', 'Could not remove page: ' . $e->getMessage());
        }

        $label = count($pages) === 1
            ? 'Page ' . $pages[0] . ' removed.'
            : count($pages) . ' pages removed.';

        if ($request->ajax()) {
            return response()->json(['success' => true, 'message' => $label]);
        }

        return redirect()->back()->with('success', $label);
    }

    public function unlockScript(Request $request, Assignment $assignment)
    {
        $this->authorize('update', $assignment);
        abort_unless($assignment->hasCloudScript(), 422, 'No script on file.');
        abort_if($assignment->drive_script_file_id === '__LOCAL_TEST__', 422, 'Cannot unlock test scripts.');

        try {
            app(\App\Services\GoogleDriveService::class)->unlockScript($assignment->drive_script_file_id);
        } catch (\Throwable $e) {
            if ($request->ajax()) {
                return response()->json(['success' => false, 'message' => 'Could not unlock PDF: ' . $e->getMessage()], 500);
            }
            return redirect()->back()->with('error', 'Could not unlock PDF: ' . $e->getMessage());
        }

        if ($request->ajax()) {
            return response()->json(['success' => true, 'message' => 'PDF unlocked — you can now remove pages.']);
        }

        return redirect()->back()->with('success', 'PDF unlocked — you can now remove pages.');
    }

    public function uploadScript(Request $request, Assignment $assignment)
    {
        $this->authorize('update', $assignment);

        $request->validate(['script' => 'required|file|mimes:pdf|max:5120']);

        $drive    = app(\App\Services\GoogleDriveService::class);
        $file     = $request->file('script');
        $path     = $file->getPathname();
        $fileName = FilenameGenerator::script($assignment);

        if ($assignment->drive_script_file_id) {
            $drive->replaceFile($assignment->drive_script_file_id, $path, $fileName);
            Assignment::where('order_number', $assignment->order_number)
                ->update(['drive_script_filename' => $fileName]);
        } else {
            $fileId = $drive->uploadScript($assignment->order_number, $path, $fileName);
            Assignment::where('order_number', $assignment->order_number)
                ->update([
                    'drive_script_file_id'  => $fileId,
                    'drive_script_filename' => $fileName,
                ]);
        }

        return redirect()->route('assignments.edit', $assignment)->with('success', 'Script uploaded.');
    }

    public function addReader(Assignment $assignment)
    {
        $this->authorize('update', $assignment);

        abort_unless($assignment->vendor === 'sr', 422, 'Only SR assignments support multiple readers.');
        abort_unless($assignment->order_number, 422, 'Assignment must have an order number.');

        $siblingCount = Assignment::where('order_number', $assignment->order_number)->count();
        abort_if($siblingCount >= 3, 422, 'This order already has 3 readers (maximum).');

        $rates   = Setting::ratesForForms();
        $payRate = $this->computePayRate(
            $rates,
            'sr',
            'notes_only',
            (bool) $assignment->rush,
            (int) $assignment->page_count,
            0,
            null,
        );

        $newStatus = $assignment->status === Assignment::STATUS_UNASSIGNED
            ? Assignment::STATUS_UNASSIGNED
            : Assignment::STATUS_INCOMING;

        Assignment::create([
            'order_number'         => $assignment->order_number,
            'vendor'               => 'sr',
            'assignment_type'      => 'notes_only',
            'script_title'         => $assignment->script_title,
            'writer_name'          => $assignment->writer_name,
            'page_count'           => $assignment->page_count,
            'rush'                 => $assignment->rush,
            'pay_rate'             => $payRate,
            'status'               => $newStatus,
            'unassigned_at'        => $newStatus === Assignment::STATUS_UNASSIGNED ? now() : null,
            'notes'                => $assignment->notes,
            'drive_script_file_id'  => $assignment->drive_script_file_id,
            'drive_script_filename' => $assignment->drive_script_filename,
        ]);

        return back()->with('success', 'Notes-Only assignment added to this order.');
    }

    /**
     * Clone an assignment (script details, pay rate, type, etc.) into a fresh
     * "incoming" draft so an admin/editor can quickly set up a similar
     * assignment without re-entering everything from scratch.
     */
    public function duplicate(Assignment $assignment)
    {
        $this->authorize('duplicate', $assignment);

        $copy = $assignment->replicate([
            'status',
            'assigned_reader_id',
            'requested_reader_id',
            'reader_declined',
            'accepted_at',
            'submitted_at',
            'completed_at',
            'reader_paid_at',
            'unassigned_at',
            'available_at',
            'drive_coverage_doc_id',
            'drive_coverage_pdf_id',
            'helpscout_draft_sent_at',
            'helpscout_draft_dismissed_by',
            'created_at',
            'updated_at',
        ]);

        $copy->status          = Assignment::STATUS_INCOMING;
        $copy->reader_declined = false;
        $copy->save();

        return redirect()->route('assignments.edit', $copy)
            ->with('success', 'Assignment duplicated — review and update the details below.');
    }

    public function show(Assignment $assignment)
    {
        $this->authorize('view', $assignment);

        $user   = auth()->user();
        $fileId = $assignment->drive_script_file_id;

        // Admins viewing a completed order get the N-up coverage layout.
        $isMultiReader = false;
        $siblings      = collect();
        if ($user->isAdminOrEditor() && $assignment->status === Assignment::STATUS_COMPLETED) {
            $siblings = Assignment::where('order_number', $assignment->order_number)
                ->with(['assignedReader.readerProfile'])
                ->orderBy('id')
                ->get();
            $isMultiReader = $siblings->count() > 1;
        }

        // Single-viewer fallback vars (used when isMultiReader is false).
        if ($user->isAdminOrEditor() && $assignment->drive_coverage_pdf_id) {
            $viewLink    = route('assignments.streamCoverage', $assignment);
            $viewerLabel = 'Coverage';
            $dlUrl       = "https://drive.google.com/uc?export=download&id={$assignment->drive_coverage_pdf_id}";
            $dlLabel     = 'Download Coverage';
        } else {
            $viewLink    = $fileId ? route('assignments.streamScript', $assignment) : null;
            $viewerLabel = 'Script';
            $dlUrl       = ($fileId && !$user->isReader() && Permission::check('script.download'))
                ? route('assignments.downloadScript', $assignment)
                : null;
            $dlLabel     = 'Download Script';
        }

        $canDownloadScript = $fileId && $user->isReader() && $assignment->assigned_reader_id === $user->id && Permission::check('script.download');

        // Spaces usage meter — only computed when the recording block it sits next to is
        // actually going to render, since it costs a paginated ListObjectsV2 call over the
        // whole bucket. Cached across requests; see SpacesStorageService::usageBytes().
        $spacesUsage = null;
        if ($user->isAdminOrEditor()
            && $assignment->assignment_type === Assignment::TYPE_VIDEO_CONSULTING
            && ($assignment->video_consulting_recording_path || $assignment->video_consulting_last_recording_id)) {
            $spacesUsage = app(SpacesStorageService::class)->usageSummary();
        }

        return view('assignments.show', compact(
            'assignment', 'viewLink', 'viewerLabel', 'dlUrl', 'dlLabel',
            'isMultiReader', 'siblings', 'canDownloadScript', 'spacesUsage'
        ));
    }

    public function streamScript(Assignment $assignment, GoogleDriveService $drive)
    {
        $this->authorize('view', $assignment);
        abort_unless($assignment->drive_script_file_id, 404);

        $filename = $assignment->drive_script_filename ?? 'script.pdf';

        // FIX: this route had no error handling around the Drive fetch/watermark calls —
        // a transient Drive API failure or a Ghostscript/qpdf hiccup surfaced as a raw,
        // uncaught 500 for the reader trying to view their assigned script. Now logged
        // and turned into a clean, friendly failure.
        try {
            if ($assignment->drive_script_file_id === '__LOCAL_TEST__') {
                $localPath = storage_path('app/test-script.pdf');
                abort_unless(file_exists($localPath), 404);
                $contents = file_get_contents($localPath);
            } elseif ($assignment->spaces_script_path) {
                $contents = app(SpacesStorageService::class)->get($assignment->spaces_script_path);
            } else {
                $contents = $drive->downloadContents($assignment->drive_script_file_id);
            }

            // SECURITY: a reader hitting this route directly (curl, devtools "Save As")
            // used to get the exact same clean, unrestricted bytes the PDF.js viewer
            // renders inline — the client-side viewer's missing download button is not
            // real access control. Readers are only meant to *view*, never obtain a clean
            // copy (see CLAUDE.md), so apply the same watermark + qpdf print/copy/modify
            // restrictions the sanctioned download flow (downloadScriptForReader())
            // already uses. Admins/editors — who are allowed to download the clean
            // original — keep the raw stream.
            if (auth()->user()->isReader()) {
                $tmp = tempnam(sys_get_temp_dir(), 'sr_view_') . '.pdf';
                file_put_contents($tmp, $contents);

                $drawWatermark = auth()->user()->readerProfile?->watermark_enabled ?? true;

                $wm    = Setting::getWatermarkSettings();
                $parts = [];
                if ($wm['watermark_custom_text'] !== '') {
                    $parts[] = $wm['watermark_custom_text'];
                }
                if ($wm['watermark_show_name']) {
                    $parts[] = auth()->user()->name;
                }
                if ($wm['watermark_show_order']) {
                    $parts[] = 'Order #' . $assignment->order_number;
                }
                if ($wm['watermark_show_datetime']) {
                    $parts[] = now()->setTimezone(Setting::getAppTimezone())->format('M j, Y g:ia');
                }
                $watermarkText = $parts !== [] ? implode(' · ', $parts) : 'Screenplay Readers';

                $output   = $drive->watermarkPdf($tmp, $watermarkText, $drawWatermark);
                $contents = file_get_contents($output);
                @unlink($output);
            }
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            throw $e; // abort_unless() above — not a Drive/watermark failure
        } catch (\Throwable $e) {
            Log::error('streamScript failed', [
                'assignment_id' => $assignment->id,
                'error'         => $e->getMessage(),
            ]);
            abort(503, 'Could not load the script right now. Please try again in a moment, or contact support if this persists.');
        }

        return response($contents, 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . addslashes($filename) . '"',
            'Cache-Control'       => 'private, no-store',
            'X-Frame-Options'     => 'SAMEORIGIN',
        ]);
    }

    public function downloadScript(Request $request, Assignment $assignment, GoogleDriveService $drive)
    {
        $this->authorize('view', $assignment);
        abort_unless($assignment->hasCloudScript(), 404);

        $filename = $assignment->drive_script_filename ?? 'script.pdf';

        if ($request->has('token')) {
            return $this->downloadScriptForReader($request, $assignment, $drive, $filename);
        }

        abort_if(auth()->user()->isReader(), 403);
        abort_unless(Permission::check('script.download'), 403);

        ScriptDownload::create([
            'assignment_id' => $assignment->id,
            'user_id'       => auth()->id(),
            'expires_at'    => null,
            'used_at'       => now(),
            'ip_address'    => $request->ip(),
            'user_agent'    => $request->userAgent(),
        ]);

        try {
            if ($assignment->drive_script_file_id === '__LOCAL_TEST__') {
                $localPath = storage_path('app/test-script.pdf');
                abort_unless(file_exists($localPath), 404);
                $contents = file_get_contents($localPath);
            } elseif ($assignment->spaces_script_path) {
                $contents = app(SpacesStorageService::class)->get($assignment->spaces_script_path);
            } else {
                $contents = $drive->downloadContents($assignment->drive_script_file_id);
            }
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            throw $e; // abort_unless() above — not a Drive failure
        } catch (\Throwable $e) {
            Log::error('downloadScript failed', [
                'assignment_id' => $assignment->id,
                'error'         => $e->getMessage(),
            ]);
            abort(503, 'Could not download the script right now. Please try again in a moment.');
        }

        return response($contents, 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . addslashes($filename) . '"',
            'Cache-Control'       => 'private, no-store',
        ]);
    }

    /**
     * Serve a watermarked, permission-restricted copy via a signed, expiring, single-use link.
     */
    private function downloadScriptForReader(Request $request, Assignment $assignment, GoogleDriveService $drive, string $filename)
    {
        abort_unless($request->hasValidSignature(), 403, 'This download link is invalid or has expired.');

        $scriptDownload = ScriptDownload::where('token', $request->query('token'))
            ->where('assignment_id', $assignment->id)
            ->firstOrFail();

        abort_if($scriptDownload->user_id !== auth()->id(), 403);
        abort_if($scriptDownload->used_at !== null, 410, 'This download link has already been used.');
        abort_if($scriptDownload->expires_at->isPast(), 410, 'This download link has expired.');

        try {
            if ($assignment->drive_script_file_id === '__LOCAL_TEST__') {
                $source = storage_path('app/test-script.pdf');
                abort_unless(file_exists($source), 404);
                $tmpSource = tempnam(sys_get_temp_dir(), 'sr_dl_') . '.pdf';
                copy($source, $tmpSource);
            } elseif ($assignment->spaces_script_path) {
                $tmpSource = tempnam(sys_get_temp_dir(), 'sr_dl_') . '.pdf';
                file_put_contents($tmpSource, app(SpacesStorageService::class)->get($assignment->spaces_script_path));
            } else {
                $tmpSource = $drive->downloadToTemp($assignment->drive_script_file_id);
            }

            $drawWatermark = auth()->user()->readerProfile?->watermark_enabled ?? true;

            $wm = Setting::getWatermarkSettings();

            $parts = [];
            if ($wm['watermark_custom_text'] !== '') {
                $parts[] = $wm['watermark_custom_text'];
            }
            if ($wm['watermark_show_name']) {
                $parts[] = auth()->user()->name;
            }
            if ($wm['watermark_show_order']) {
                $parts[] = 'Order #' . $assignment->order_number;
            }
            if ($wm['watermark_show_datetime']) {
                $parts[] = now()->setTimezone(Setting::getAppTimezone())->format('M j, Y g:ia');
            }
            if ($wm['watermark_show_ref']) {
                $parts[] = 'Ref DL-' . $scriptDownload->id;
            }

            $watermarkText = $parts !== [] ? implode(' · ', $parts) : 'Screenplay Readers';

            $output = $drive->watermarkPdf($tmpSource, $watermarkText, $drawWatermark);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            throw $e; // abort_unless() above — not a Drive/watermark failure
        } catch (\Throwable $e) {
            Log::error('downloadScriptForReader failed', [
                'assignment_id' => $assignment->id,
                'error'         => $e->getMessage(),
            ]);
            // used_at is only stamped below on success, so this single-use token
            // remains valid and the reader can safely retry the same link.
            abort(503, 'Could not prepare your download right now. Please try again in a moment.');
        }

        $scriptDownload->update(['used_at' => now()]);

        return response()->download($output, $filename, [
            'Content-Type'  => 'application/pdf',
            'Cache-Control' => 'private, no-store',
        ])->deleteFileAfterSend(true);
    }

    public function streamCoverage(Assignment $assignment, GoogleDriveService $drive)
    {
        $this->authorize('streamCoverage', $assignment);
        abort_unless($assignment->drive_coverage_pdf_id, 404);

        $contents = $assignment->spaces_coverage_pdf_path
            ? app(SpacesStorageService::class)->get($assignment->spaces_coverage_pdf_path)
            : $drive->downloadContents($assignment->drive_coverage_pdf_id);

        $assignment->loadMissing('assignedReader.readerProfile');
        $initials = $assignment->assignedReader?->readerProfile?->initials;
        $filename = FilenameGenerator::coveragePdf($assignment, $initials);

        return response($contents, 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . addslashes($filename) . '"',
            'Cache-Control'       => 'private, no-store',
            'X-Frame-Options'     => 'SAMEORIGIN',
        ]);
    }

    /** Proxies a video consulting call recording out of Spaces — never exposes the raw path. */
    public function streamRecording(Assignment $assignment)
    {
        $this->authorize('streamRecording', $assignment);
        abort_unless($assignment->video_consulting_recording_path, 404);
        abort_if($assignment->video_consulting_recording_deleted_from_spaces_at, 404);

        $contents = app(SpacesStorageService::class)->get($assignment->video_consulting_recording_path);
        $ext = pathinfo($assignment->video_consulting_recording_path, PATHINFO_EXTENSION) ?: 'mp4';

        return response($contents, 200, [
            'Content-Type'    => $ext === 'webm' ? 'video/webm' : 'video/mp4',
            'Cache-Control'   => 'private, no-store',
            'X-Frame-Options' => 'SAMEORIGIN',
        ]);
    }

    /** Redirects to a short-lived, save-as-able Spaces link — same recording as streamRecording(). */
    public function downloadRecording(Assignment $assignment)
    {
        $this->authorize('streamRecording', $assignment);
        abort_unless($assignment->video_consulting_recording_path, 404);
        abort_if($assignment->video_consulting_recording_deleted_from_spaces_at, 404);

        $filename = FilenameGenerator::videoConsultingRecording($assignment);
        $url = app(SpacesStorageService::class)->temporaryUrl(
            $assignment->video_consulting_recording_path,
            now()->addMinutes(5),
            ['ResponseContentDisposition' => 'attachment; filename="' . addslashes($filename) . '"']
        );

        return redirect()->away($url);
    }

    /**
     * Deletes the recording from Whereby's own cloud storage (frees up their storage quota).
     * The portal's Spaces archive copy — what streamRecording()/downloadRecording() actually
     * serve — is untouched; this only clears Whereby's side.
     */
    public function deleteWherebyRecording(Assignment $assignment)
    {
        $this->authorize('deleteWherebyRecording', $assignment);
        abort_unless($assignment->video_consulting_last_recording_id, 404);

        if (! $assignment->video_consulting_recording_deleted_from_whereby_at) {
            app(WherebyService::class)->deleteRecording($assignment->video_consulting_last_recording_id);
            $assignment->update(['video_consulting_recording_deleted_from_whereby_at' => now()]);
        }

        return back()->with('status', 'Recording deleted from Whereby. Your Spaces copy is unaffected.');
    }

    /**
     * Deletes the recording from the portal's own Spaces archive. video_consulting_recording_path
     * is deliberately left in place (a record of what the file was) — streamRecording()/
     * downloadRecording() instead check video_consulting_recording_deleted_from_spaces_at.
     * Does not touch Whereby's own copy; see deleteWherebyRecording() for that.
     */
    public function deleteSpacesRecording(Assignment $assignment)
    {
        $this->authorize('deleteSpacesRecording', $assignment);
        abort_unless($assignment->video_consulting_recording_path, 404);

        if (! $assignment->video_consulting_recording_deleted_from_spaces_at) {
            app(SpacesStorageService::class)->delete($assignment->video_consulting_recording_path);
            $assignment->update(['video_consulting_recording_deleted_from_spaces_at' => now()]);
        }

        return back()->with('status', 'Recording deleted from Spaces.');
    }

    /** Dismiss the "goback ready at HelpScout" notification for all admins/editors. */
    public function dismissHelpscoutDraft(Assignment $assignment)
    {
        $this->authorize('dismissHelpscoutDraft', $assignment);

        $assignment->dismissHelpscoutDraft(auth()->id());

        NotificationHistory::log(
            auth()->id(),
            "Dismissed HelpScout draft — Order #{$assignment->order_number}",
            $assignment->script_title,
            route('assignments.edit', $assignment)
        );

        return response()->json(['status' => 'ok']);
    }

    /**
     * Generate a fresh $10 WooCommerce discount coupon for this order, replacing
     * any previously generated code (the old coupon remains in WooCommerce but is
     * no longer referenced in the completion email).
     */
    public function regenerateDiscountCode(Assignment $assignment)
    {
        $this->authorize('update', $assignment);

        try {
            Assignment::generateWooDiscountCode($assignment->order_number);
        } catch (\Throwable $e) {
            return back()->with('error', 'Could not generate discount code: ' . $e->getMessage());
        }

        return back()->with('success', 'Discount code regenerated.');
    }

    /**
     * Generate a new customer upload link for this assignment's WooCommerce order via
     * the theme's sr/v1 REST endpoint — same destructive regenerate-token action as the
     * theme's own "Regenerate" button under Tools -> SR URL Builder. Invalidates any
     * previously-issued link for the order.
     */
    /**
     * Look up this assignment's order's current, already-valid upload link —
     * non-destructive, changes nothing on the theme side. Every order has a working
     * upload link from the moment it's placed, so this is the normal way to see it;
     * contrast with generateUploadLink() below, which invalidates the current link.
     */
    public function lookupUploadLink(Assignment $assignment)
    {
        $this->authorize('update', $assignment);

        abort_unless(
            $assignment->vendor === 'sr' && is_numeric($assignment->order_number),
            422,
            'This assignment has no WooCommerce order to look up an upload link for.'
        );

        try {
            $url = app(WooCommerceService::class)->getUploadLink((int) $assignment->order_number);
        } catch (\Throwable $e) {
            return back()->with('error', 'Could not look up upload link: ' . $e->getMessage());
        }

        // Deliberately does not touch upload_link_generated_at — that timestamp tracks
        // when a NEW (rotating) link was last issued via generateUploadLink(), not a lookup.
        $assignment->update(['upload_link_url' => $url]);

        return back()->with('success', 'Upload link looked up.');
    }

    public function generateUploadLink(Assignment $assignment)
    {
        $this->authorize('update', $assignment);

        abort_unless(
            $assignment->vendor === 'sr' && is_numeric($assignment->order_number),
            422,
            'This assignment has no WooCommerce order to generate an upload link for.'
        );

        try {
            $url = app(WooCommerceService::class)->generateUploadLink(
                (int) $assignment->order_number,
                auth()->user()->name . ' (portal)'
            );
        } catch (\Throwable $e) {
            return back()->with('error', 'Could not generate upload link: ' . $e->getMessage());
        }

        $assignment->update([
            'upload_link_url'          => $url,
            'upload_link_generated_at' => now(),
        ]);

        return back()->with('success', 'Upload link generated.');
    }

    public function edit(Assignment $assignment)
    {
        $this->authorize('update', $assignment);

        $assignment->loadMissing('invoices');

        $rates           = Setting::ratesForForms();
        $readers         = User::where('role', 'reader')->with('readerProfile')->orderBy('name')->get();
        $assignableUsers = $this->assignableUsers();
        $appTimezone     = Setting::getAppTimezone();

        $notes = AssignmentNote::with(['author.readerProfile', 'author.editorProfile', 'replies.author'])
            ->where('assignment_id', $assignment->id)
            ->orderBy('created_at', 'asc')
            ->get();

        $editorNotes = \App\Models\AssignmentEditorNote::with('author.editorProfile')
            ->where('assignment_id', $assignment->id)
            ->orderBy('created_at', 'asc')
            ->get();

        $scriptDownloads = $assignment->scriptDownloads()->with('user')->latest()->get();

        return view('assignments.edit', compact('assignment', 'rates', 'readers', 'assignableUsers', 'appTimezone', 'notes', 'editorNotes', 'scriptDownloads'));
    }

    public function update(UpdateAssignmentRequest $request, Assignment $assignment)
    {
        $this->authorize('update', $assignment);

        $data         = $request->validated();
        $data['rush']                    = $request->boolean('rush');
        $data['proofreading']            = $request->boolean('proofreading');
        $data['exempt_from_word_counts'] = $request->boolean('exempt_from_word_counts');
        $data['oversized_fee_included']  = $request->boolean('oversized_fee_included');
        $data['exempt_from_capacity']    = $request->boolean('exempt_from_capacity');
        $tierIds = $data['tiers'] ?? [];
        unset($data['tiers']);
        $data['blocked_reader_ids']     = !empty($data['blocked_reader_ids'])
            ? array_map('intval', $data['blocked_reader_ids'])
            : null;
        // Admin-only field — editors can't set or clear it, even via a crafted request
        // (the form only renders the checkboxes for admins), so leave the existing
        // value untouched when the acting user isn't an admin.
        if ($request->user()->isAdmin()) {
            $data['hidden_from_reader_ids'] = !empty($data['hidden_from_reader_ids'])
                ? array_map('intval', $data['hidden_from_reader_ids'])
                : null;
        } else {
            unset($data['hidden_from_reader_ids']);
        }

        // Empty selects submit '' for these nullable FK columns, which MySQL's
        // strict mode rejects as an invalid integer — coerce to null.
        foreach (['requested_reader_id', 'assigned_reader_id'] as $fkField) {
            if (($data[$fkField] ?? null) === '') {
                $data[$fkField] = null;
            }
        }

        // Admin picked a reader but left Status as "Available" (unassigned) — promote
        // to "Assigned" so the unassigned branch below doesn't immediately null out
        // the selection. Mirrors updateStatus()'s status=assigned + assigned_reader_id pairing.
        if ($data['status'] === Assignment::STATUS_UNASSIGNED && !empty($data['assigned_reader_id'])) {
            $data['status']          = Assignment::STATUS_ASSIGNED;
            $data['accepted_at']     = now();
            $data['reader_declined'] = false;
        }

        $newCreatedAt = null;
        if (!empty($data['date']) && !empty($data['time'])) {
            $newCreatedAt = Carbon::createFromFormat('Y-m-d H:i', $data['date'] . ' ' . $data['time'], Setting::getAppTimezone());
        }
        unset($data['date'], $data['time']);

        // Convert the datetime-local string to app timezone, or clear if empty
        if (! empty($data['available_at'])) {
            $data['available_at'] = Carbon::createFromFormat(
                'Y-m-d\TH:i',
                $data['available_at'],
                Setting::getAppTimezone()
            );
        } else {
            $data['available_at'] = null;
        }

        // If a short conversation number was entered, resolve it to the large
        // internal HelpScout ID so the URL link works correctly.
        if (! empty($data['helpscout_ticket_number'])
            && is_numeric($data['helpscout_ticket_number'])
            && (int) $data['helpscout_ticket_number'] < HelpScoutService::TICKET_NUMBER_MAX) {
            try {
                $resolved = app(HelpScoutService::class)
                    ->findConversationIdByTicketNumber($data['helpscout_ticket_number']);
                if ($resolved) {
                    $data['helpscout_ticket_number'] = $resolved;
                }
            } catch (\Throwable) {
                // Keep whatever the admin entered if the lookup fails
            }
        }

        $transitioningToUnassigned = false;
        $requestedReaderAdded      = false;

        // FIX: lock the row for the duration of this read-then-write — previously two
        // admins/editors saving the full edit form concurrently raced with silent
        // last-write-wins and no conflict surfaced to either, the same race class
        // already fixed in updateStatus() above. Every read of the assignment's
        // CURRENT (pre-update) status/reader below now comes from this locked $fresh
        // instance rather than the possibly-stale route-bound $assignment.
        $assignment = DB::transaction(function () use ($data, $tierIds, $assignment, &$transitioningToUnassigned, &$requestedReaderAdded) {
            $fresh = Assignment::lockForUpdate()->findOrFail($assignment->id);

            $transitioningToUnassigned = $data['status'] === Assignment::STATUS_UNASSIGNED
                && $fresh->status !== Assignment::STATUS_UNASSIGNED;

            // A request can also be added/changed on an assignment that's already
            // sitting in Available/unassigned, with no status transition to key off of.
            $requestedReaderAdded = $data['status'] === Assignment::STATUS_UNASSIGNED
                && !empty($data['requested_reader_id'])
                && $data['requested_reader_id'] != $fresh->requested_reader_id;

            if ($transitioningToUnassigned) {
                $data['unassigned_at'] = now();
            }

            if ($data['status'] === Assignment::STATUS_COMPLETED
                && $fresh->status !== Assignment::STATUS_COMPLETED) {
                $data['completed_at'] = now();
            }

            if ($data['status'] === Assignment::STATUS_UNASSIGNED) {
                $data['assigned_reader_id'] = null;
                $data['accepted_at']        = null;
                $data['reader_declined']    = false;
                $data['available_at']       = null; // clear any pending auto-release when manually set to Available
            }

            if (!empty($data['assigned_reader_id'])) {
                abort_unless($this->canAssign((int) $data['assigned_reader_id']), 403);

                // Re-picking a reader (even one who previously declined) clears the
                // stale "No can do" flag admins would otherwise still see.
                if ((int) $data['assigned_reader_id'] !== (int) $fresh->assigned_reader_id) {
                    $data['reader_declined'] = false;
                }
            }

            $fresh->update($data);
            $fresh->tiers()->sync($tierIds);

            return $fresh;
        });

        // Blocked readers apply to the whole order, not just this slot — keep
        // every sibling assignment for this order_number in sync.
        if ($assignment->order_number) {
            Assignment::where('order_number', $assignment->order_number)
                ->where('id', '!=', $assignment->id)
                ->update(['blocked_reader_ids' => json_encode($data['blocked_reader_ids'])]);
        }

        if ($transitioningToUnassigned || $requestedReaderAdded) {
            app(ReaderNotificationService::class)->notifyNewAssignment($assignment->fresh());
        }

        if ($newCreatedAt) {
            DB::table('assignments')
                ->where('id', $assignment->id)
                ->update(['created_at' => $newCreatedAt->format('Y-m-d H:i:s')]);
        }

        $invoiceMsg = '';
        if ($request->boolean('create_invoice') && $request->filled('invoice_client_id')) {
            $invoiceMsg = $this->maybeGenerateInvoice($request, $assignment);
        }

        return redirect()->route('assignments.index')->with('success', 'Assignment updated.' . $invoiceMsg);
    }

    public function updateStatus(Request $request, Assignment $assignment)
    {
        $this->authorize('update', $assignment);

        $request->validate([
            'status'              => ['required', 'in:incoming,unassigned,assigned,completed,qc,cancelled,on_hold_customer,on_hold_sr,needs_attention'],
            'assigned_reader_id'  => ['nullable', 'exists:users,id'],
            'cancellation_reason' => ['nullable', 'string', 'max:1000'],
        ]);

        $transitioningToUnassigned = false;

        // FIX: lock the row for the duration of this read-then-write — previously two
        // admins/editors changing the same assignment concurrently (e.g. one setting
        // status->assigned with Reader X while another sets status->cancelled) raced
        // with silent last-write-wins and no conflict surfaced to either. Mirrors
        // accept()'s existing lockForUpdate() pattern below.
        $assignment = DB::transaction(function () use ($request, $assignment, &$transitioningToUnassigned) {
            $fresh = Assignment::lockForUpdate()->findOrFail($assignment->id);

            $data = ['status' => $request->status];

            if ($request->status === Assignment::STATUS_CANCELLED) {
                $data['cancellation_reason'] = $request->input('cancellation_reason');
            }

            $transitioningToUnassigned = $request->status === Assignment::STATUS_UNASSIGNED
                && $fresh->status !== Assignment::STATUS_UNASSIGNED;

            if ($transitioningToUnassigned) {
                $data['unassigned_at'] = now();
            }

            if ($request->status === Assignment::STATUS_UNASSIGNED) {
                $data['assigned_reader_id'] = null;
                $data['accepted_at']        = null;
                $data['reader_declined']    = false;
            }

            if ($request->status === Assignment::STATUS_ASSIGNED && $request->filled('assigned_reader_id')) {
                abort_unless($this->canAssign((int) $request->assigned_reader_id), 403);
                $data['assigned_reader_id'] = $request->assigned_reader_id;
                $data['accepted_at']        = now();
                $data['take_me_enabled']    = false;
                $data['reader_declined']    = false;
            }

            if ($request->status === Assignment::STATUS_COMPLETED
                && $fresh->status !== Assignment::STATUS_COMPLETED) {
                $data['completed_at'] = now();
            }

            $fresh->update($data);

            return $fresh;
        });

        if ($transitioningToUnassigned) {
            app(ReaderNotificationService::class)->notifyNewAssignment($assignment->fresh());
        }

        return back()->with('success', 'Status updated.');
    }

    public function accept(Assignment $assignment)
    {
        $this->authorize('accept', $assignment);

        $user  = auth()->user();
        $error = null;

        DB::transaction(function () use ($assignment, $user, &$error) {
            $fresh = Assignment::lockForUpdate()->findOrFail($assignment->id);

            if ($fresh->status !== Assignment::STATUS_UNASSIGNED) {
                $error = 'This assignment is no longer available.';
                return;
            }

            // FIX: AssignmentPolicy::accept() checks isReaderBlocked/isHiddenFromReader
            // against the route-bound $assignment instance *before* this lock is
            // acquired. Re-check against the freshly locked row too — an admin could
            // otherwise add this reader to the block/hide list in the narrow window
            // between the policy check and the lock, and the accept would still go
            // through.
            if ($fresh->isReaderBlocked($user->id) || $fresh->isHiddenFromReader($user->id)) {
                $error = 'This assignment is no longer available.';
                return;
            }

            if ($fresh->requested_reader_id && $fresh->requested_reader_id !== $user->id) {
                $error = 'This assignment is requested for another reader.';
                return;
            }

            // Prevent accepting more than one sibling on a multi-reader order
            $alreadyOnOrder = Assignment::where('order_number', $fresh->order_number)
                ->where('assigned_reader_id', $user->id)
                ->where('id', '!=', $fresh->id)
                ->exists();

            if ($alreadyOnOrder) {
                $error = 'You are already assigned to a coverage on this order.';
                return;
            }

            $profile = $user->readerProfile;
            $isRequestedForMe = $fresh->requested_reader_id === $user->id;
            if ($profile && $profile->isAtCapacity(isRequestedAssignment: $isRequestedForMe, isRushAssignment: (bool) $fresh->rush)) {
                $error = 'You have reached your maximum concurrent assignments.';
                return;
            }

            $fresh->update([
                'status'             => Assignment::STATUS_ASSIGNED,
                'assigned_reader_id' => $user->id,
                'accepted_at'        => now(),
                'take_me_enabled'    => false,
                'reader_declined'    => false,
            ]);
        });

        if ($error) {
            return request()->expectsJson()
                ? response()->json(['message' => $error], 422)
                : back()->with('error', $error);
        }

        $fresh = $assignment->fresh();
        if ($fresh->assignment_type === Assignment::TYPE_VIDEO_CONSULTING) {
            try {
                app(\App\Services\VideoConsultingCallService::class)->createRoomFor($fresh);
            } catch (\Throwable $e) {
                // Acceptance itself already committed above — don't leave the reader staring at a
                // raw 500 believing nothing happened. The assignment stays assigned; room creation
                // can be retried from the assignment page (retryCallRoom()) without re-accepting.
                Log::error('AssignmentController::accept: Whereby room creation failed after acceptance', [
                    'assignment_id' => $fresh->id,
                    'error'         => $e->getMessage(),
                ]);

                $warning = 'Assignment accepted, but we could not set up the call room automatically. Our team has been notified and will finish setting it up shortly.';

                return request()->expectsJson()
                    ? response()->json(['success' => true, 'warning' => $warning])
                    : back()->with('warning', $warning);
            }
        }

        return request()->expectsJson()
            ? response()->json(['success' => true])
            : back()->with('success', 'Assignment accepted.');
    }

    /**
     * Retries Whereby room creation for a video-consulting assignment that was accepted but
     * whose room creation failed (see the try/catch in accept() above). Admin/editor only —
     * idempotent via createRoomFor()'s own whereby_room_url guard, so safe to click more than once.
     */
    public function retryCallRoom(Assignment $assignment)
    {
        $this->authorize('update', $assignment);

        abort_unless($assignment->assignment_type === Assignment::TYPE_VIDEO_CONSULTING, 404);
        abort_unless($assignment->status === Assignment::STATUS_ASSIGNED, 422, 'Assignment must be accepted first.');

        if ($assignment->whereby_room_url) {
            return back()->with('success', 'Call room already exists for this assignment.');
        }

        try {
            app(\App\Services\VideoConsultingCallService::class)->createRoomFor($assignment);
        } catch (\Throwable $e) {
            Log::error('AssignmentController::retryCallRoom failed', [
                'assignment_id' => $assignment->id,
                'error'         => $e->getMessage(),
            ]);

            return back()->with('error', 'Still could not create the call room: ' . $e->getMessage());
        }

        return back()->with('success', 'Call room created successfully.');
    }

    /** Admin/editor toggle the playful "Take Me" attention-grabber (outline + text shown to everyone). */
    public function takeMe(Request $request, Assignment $assignment)
    {
        $this->authorize('takeMe', $assignment);

        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'style'   => ['required_if:enabled,1', 'nullable', 'in:' . implode(',', Assignment::TAKE_ME_STYLES)],
            'text'    => ['nullable', 'string', 'max:80'],
        ]);

        $assignment->update([
            'take_me_enabled' => (bool) $data['enabled'],
            'take_me_style'   => $data['enabled'] ? $data['style'] : $assignment->take_me_style,
            'take_me_text'    => $data['enabled'] ? trim((string) ($data['text'] ?? '')) : $assignment->take_me_text,
        ]);

        return response()->json(['success' => true]);
    }

    public function decline(Assignment $assignment)
    {
        $this->authorize('accept', $assignment);

        $user = auth()->user();

        if ($assignment->requested_reader_id !== $user->id) {
            return response()->json(['message' => 'You were not requested for this assignment.'], 403);
        }

        if ($assignment->status !== Assignment::STATUS_UNASSIGNED) {
            return response()->json(['message' => 'This assignment is no longer available.'], 409);
        }

        $assignment->update([
            'status'          => Assignment::STATUS_INCOMING,
            'reader_declined' => true,
        ]);

        return response()->json(['success' => true]);
    }

    /**
     * Generate (or return existing) a followup token URL for an order.
     * Finds all assignment slots sharing the same order_number and builds one token covering them all.
     */
    public function generateFollowupToken(Request $request, Assignment $assignment)
    {
        $this->authorize('update', $assignment);

        $orderNumber  = $assignment->order_number;
        $assignments  = Assignment::where('order_number', $orderNumber)
            ->whereNotNull('assigned_reader_id')
            ->get();

        abort_if($assignments->isEmpty(), 422, 'No assigned reader slots found for this order.');

        $existing = FollowupToken::where('order_number', $orderNumber)
            ->where('expires_at', '>', now())
            ->latest()
            ->first();

        if (! $existing) {
            $existing = FollowupToken::create([
                'token'          => bin2hex(random_bytes(32)),
                'order_number'   => $orderNumber,
                'assignment_ids' => $assignments->pluck('id')->values()->all(),
                'customer_email' => null,
                'expires_at'     => now()->addDays(30),
            ]);
        }

        $url = route('followup.show', $existing->token);

        if ($request->expectsJson()) {
            return response()->json(['url' => $url]);
        }

        return back()->with('followup_url', $url);
    }

    /**
     * Always create a fresh followup token for an order (or a single reader slot).
     * Pass only_assignment_id in the JSON body to scope the token to one reader.
     */
    public function resetFollowupToken(Request $request, Assignment $assignment)
    {
        $this->authorize('update', $assignment);

        $orderNumber = $assignment->order_number;
        $onlyId      = $request->input('only_assignment_id');

        if ($onlyId) {
            $target = Assignment::where('id', (int) $onlyId)
                ->where('order_number', $orderNumber)
                ->whereNotNull('assigned_reader_id')
                ->first();
            abort_if(! $target, 422, 'Assignment not found for this order.');
            $assignmentIds = [$target->id];
        } else {
            $assignmentIds = Assignment::where('order_number', $orderNumber)
                ->whereNotNull('assigned_reader_id')
                ->pluck('id')
                ->values()
                ->all();
            abort_if(empty($assignmentIds), 422, 'No assigned reader slots found for this order.');
        }

        $token = FollowupToken::create([
            'token'          => bin2hex(random_bytes(32)),
            'order_number'   => $orderNumber,
            'assignment_ids' => $assignmentIds,
            'customer_email' => null,
            'expires_at'     => now()->addDays(30),
        ]);

        $url = route('followup.show', $token->token);

        if ($request->expectsJson()) {
            return response()->json(['url' => $url]);
        }

        return back()->with('followup_url', $url);
    }

    public function destroy(Assignment $assignment)
    {
        $this->authorize('delete', $assignment);

        $drive   = new GoogleDriveService();
        $fileIds = array_filter([
            $assignment->drive_script_file_id,
            $assignment->drive_coverage_doc_id,
            $assignment->drive_coverage_pdf_id,
        ]);

        foreach ($fileIds as $fileId) {
            try {
                $drive->deleteFile($fileId);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Drive file deletion failed on assignment destroy', [
                    'assignment_id' => $assignment->id,
                    'file_id'       => $fileId,
                    'error'         => $e->getMessage(),
                ]);
            }
        }

        $assignment->delete();

        return redirect()->route('assignments.index')->with('success', 'Assignment deleted.');
    }

    private function assignableUsers(): \Illuminate\Database\Eloquent\Collection
    {
        $user = auth()->user();

        if ($user->isAdmin()) {
            return User::whereIn('role', ['admin', 'editor', 'reader'])
                ->with(['readerProfile', 'editorProfile'])
                ->orderBy('name')
                ->get();
        }

        // Editor: readers + self
        return User::where(function ($q) use ($user) {
            $q->where('role', 'reader')->orWhere('id', $user->id);
        })
            ->with(['readerProfile', 'editorProfile'])
            ->orderBy('name')
            ->get();
    }

    private function canAssign(int $userId): bool
    {
        $user   = auth()->user();
        $target = User::find($userId);
        if (!$target) return false;

        if ($user->isAdmin()) return true;

        // Editor: can assign readers or self
        if ($user->isEditor()) {
            return $target->isReader() || $target->id === $user->id;
        }

        return false;
    }

    public function updateNotes(Request $request, Assignment $assignment)
    {
        $this->authorize('update', $assignment);

        $request->validate(['notes' => ['nullable', 'string', 'max:2000']]);

        $assignment->update(['notes' => $request->input('notes')]);

        return response()->json(['success' => true]);
    }

    public function updateCustomerFocusNotes(Request $request, Assignment $assignment)
    {
        $this->authorize('update', $assignment);

        $request->validate(['customer_focus_notes' => ['nullable', 'string', 'max:2000']]);

        $assignment->update(['customer_focus_notes' => $request->input('customer_focus_notes')]);

        return response()->json(['success' => true]);
    }

    public function dismissCancelled(Assignment $assignment)
    {
        $this->authorize('dismissCancelled', $assignment);

        $assignment->dismissCancelledFor(auth()->id());

        return response()->json(['ok' => true]);
    }

    public function cancel(Assignment $assignment)
    {
        $this->authorize('cancel', $assignment);

        $assignment->update([
            'status'             => Assignment::STATUS_UNASSIGNED,
            'assigned_reader_id' => null,
            'accepted_at'        => null,
        ]);

        return back()->with('success', 'Assignment returned to the pool.');
    }

    private function maybeGenerateInvoice(Request $request, Assignment $assignment): string
    {
        $clientId = (int) $request->input('invoice_client_id');
        $amount   = (float) $request->input('invoice_amount', 0);

        if (! $clientId || $amount <= 0) {
            return '';
        }

        $client = Client::find($clientId);
        if (! $client) {
            return '';
        }

        // Link client to assignment
        $assignment->update(['client_id' => $clientId]);
        $assignment->refresh();

        // Don't double-invoice — check line items directly, since a batch client's
        // invoice never carries the assignment_id at the top level (only its line items do).
        // Voided invoices are ignored so a corrected invoice can be regenerated.
        $alreadyInvoiced = \App\Models\InvoiceLineItem::where('assignment_id', $assignment->id)
            ->whereHas('invoice', fn ($q) => $q->where('status', '!=', 'void'))
            ->exists();

        if ($alreadyInvoiced) {
            return '';
        }

        try {
            $invoice = app(InvoiceService::class)->generate(
                client:     $client,
                lineItems:  [['description' => $this->buildInvoiceDescription($assignment), 'amount' => $amount]],
                assignment: $assignment,
            );
            return " Invoice #{$invoice->invoice_number} generated.";
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Assignment invoice generation failed', [
                'assignment_id' => $assignment->id,
                'error'         => $e->getMessage(),
            ]);
            return " (Invoice generation failed: {$e->getMessage()})";
        }
    }

    private function buildInvoiceDescription(Assignment $assignment): string
    {
        $typeLabel = match ($assignment->assignment_type ?? '') {
            'notes_only' => 'Notes-Only Coverage',
            'deep_dive'  => 'Advanced Script Coverage',
            'budget'     => 'Budget Coverage',
            'short'      => 'Short Coverage',
            default      => 'Script Coverage',
        };

        if ($assignment->vendor === 'wd') {
            $typeLabel = "Writer's Digest Coverage";
        }

        return "{$typeLabel} — {$assignment->script_title} (Order #{$assignment->order_number})";
    }

    public function over120(Assignment $assignment, \App\Services\HelpScoutService $helpScout)
    {
        return $this->pageCountFlagDraft($assignment, $helpScout, Assignment::PAGE_FLAG_OVER_120);
    }

    public function over160(Assignment $assignment, \App\Services\HelpScoutService $helpScout)
    {
        return $this->pageCountFlagDraft($assignment, $helpScout, Assignment::PAGE_FLAG_OVER_160);
    }

    private function pageCountFlagDraft(Assignment $assignment, \App\Services\HelpScoutService $helpScout, string $flag)
    {
        $this->authorize('flagPageCountDraft', $assignment);
        abort_unless($assignment->status === Assignment::STATUS_INCOMING, 422);
        abort_unless($assignment->pageCountFlag() === $flag, 422);

        $conversationId = $assignment->helpscoutConversation?->helpscout_conversation_id;
        if (! $conversationId && $assignment->helpscout_ticket_number) {
            $conversationId = $helpScout->findConversationIdByTicketNumber($assignment->helpscout_ticket_number);
        }

        if (! $conversationId) {
            return response()->json(['error' => 'No HelpScout conversation found for this assignment.'], 422);
        }

        try {
            $body = $helpScout->getSavedReplyBody('1441347');
            $body = $helpScout->resolveBodyVariables($body, $conversationId);
            $helpScout->createDraftReply($conversationId, $body);
        } catch (\Throwable $e) {
            return response()->json(['error' => 'Draft creation failed: ' . $e->getMessage()], 500);
        }

        return response()->json([
            'url' => 'https://secure.helpscout.net/conversation/' . $conversationId . '/',
        ]);
    }
}
