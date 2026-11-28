<?php

// v1.14 — 2026-09-09 | regeneratePdf()/draftAll() gained the same QC/needs_attention/
//                      completed status guard their sibling QC actions already had.
//                      Removed AssignmentPolicy::manageQc(), which was dead code — this
//                      controller has always authorized via Permission::check('qc') +
//                      explicit per-action status checks, never that policy method.
//                      (A coverageSubmission-required check was also tried in approve()
//                      per an audit finding, but reverted — see the comment there.)
// v1.13 — 2026-08-29 | sendBack() now always emails the reader — QC-fail notification is
//                      mandatory, not an opt-in preference (readerProfile.email_notify_qc_fail
//                      is no longer read here; see ProfileController/notifications form).
// v1.12 — 2026-08-29 | Add "Needs Attention" tab: index() also lists STATUS_NEEDS_ATTENTION
//                      assignments; show()/approve() accept that status too so admins/editors
//                      can view, edit, and directly approve/deliver a returned coverage instead
//                      of waiting on the reader to revise and resubmit through QC.
// v1.11 — 2026-06-19 | Extract buildHelpScoutDraft + openInNewTab to CompletionDraftService
// v1.10 — 2026-06-12 | regeneratePdf(): delete the previous Drive PDF after a replacement is
//                      generated successfully, so repeated regeneration doesn't leave orphans.
// v1.9 — 2026-06-12 | {{woodiscountcode}} replaced by a per-order WooCommerce coupon
//                     (generated via Assignment::generateWooDiscountCode if not already set).
// v1.8 — 2026-06-12 | Completion draft body now sourced from Setting::getCompletionDraftBody(),
//                     with {{followup_url}} replaced by a per-order FollowupToken URL.
// v1.8 — 2026-07-30 | approve() now stamps qc_completed_by_user_id and triggers
//                     EditorCommissionService::applyQcAdjustmentForOrder() — reduces the order's
//                     assigned editor's commission when they didn't personally do the QC.
// v1.7 — 2026-06-05 | sendBack() emails reader if email_notify_qc_fail is enabled.
// v1.6 — 2026-05-29 | Pass qcSavedReplies to show() for Send Back modal quick-insert checkboxes.
// v1.5 — 2026-05-25 | Add sendBack() — returns assignment to reader as needs_attention with optional notes
// v1.4 — 2026-05-24 | Standardize draftAll() auth to Permission::check('qc').
// v1.3 — 2026-05-24 | draftAll: create draft with all available coverage PDFs for an order
//                     (used from assignment show page for early sends on multi-reader orders).
// v1.2 — 2026-05-24 | Auto-draft fires when all sibling docs exist (generates missing PDFs inline);
//                     draftNow no longer requires PDF pre-existing; helpscout_draft_sent_at stamped
//                     on all siblings after successful draft; error messages surfaced to flash.
// v1.1 — 2026-05-23 | HelpScout draft reply on approval; draftNow escape hatch for early sends
// v1.15 — 2026-11-28 | show() now passes spacesUsage to qc.show so the recording block there
//                      can show the same download/delete-from-Whereby/storage-meter controls
//                      as assignments/show.blade.php.
// v1.0 — 2026-05-22 | QC tab — list, review, PDF regeneration, approval

namespace App\Http\Controllers;

use App\Jobs\CopyFileToSpaces;
use App\Models\Assignment;
use App\Models\Setting;
use App\Services\CompletionDraftService;
use App\Services\EditorCommissionService;
use App\Services\GoogleDocsService;
use App\Services\SpacesStorageService;
use App\Support\FilenameGenerator;
use App\Support\Permission;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class QcController extends Controller
{
    public function index()
    {
        abort_unless(Permission::check('qc'), 403);

        $canQcVideoConsulting = Permission::check('qc.video_consulting');

        $assignmentsQuery = Assignment::with(['assignedReader.readerProfile', 'coverageSubmission'])
            ->where('status', Assignment::STATUS_QC);
        $needsAttentionQuery = Assignment::with(['assignedReader.readerProfile', 'coverageSubmission'])
            ->where('status', Assignment::STATUS_NEEDS_ATTENTION);

        if (! $canQcVideoConsulting) {
            // assignment_type is nullable — plain coverage assignments are often NULL, and
            // SQL's `!=` is never true against NULL, so exclude only the video-consulting rows
            // explicitly rather than filtering everything else out by accident.
            $excludeVideoConsulting = fn ($q) => $q->where('assignment_type', '!=', Assignment::TYPE_VIDEO_CONSULTING)
                ->orWhereNull('assignment_type');
            $assignmentsQuery->where($excludeVideoConsulting);
            $needsAttentionQuery->where($excludeVideoConsulting);
        }

        $assignments = $assignmentsQuery->orderByDesc('submitted_at')->paginate(50, ['*'], 'page');
        $needsAttention = $needsAttentionQuery->orderByDesc('updated_at')->paginate(50, ['*'], 'attention_page');

        return view('qc.index', compact('assignments', 'needsAttention'));
    }

    public function show(Assignment $assignment)
    {
        abort_unless(Permission::check('qc'), 403);
        $this->abortUnlessCanQcVideoConsulting($assignment);
        abort_unless(
            in_array($assignment->status, [Assignment::STATUS_QC, Assignment::STATUS_NEEDS_ATTENTION], true),
            404
        );

        $assignment->load(['assignedReader.readerProfile', 'coverageSubmission']);

        $qcSavedReplies = Setting::getSavedReplies();

        $spacesUsage = ($assignment->assignment_type === Assignment::TYPE_VIDEO_CONSULTING
                && ($assignment->video_consulting_recording_path || $assignment->video_consulting_last_recording_id))
            ? app(SpacesStorageService::class)->usageSummary()
            : null;

        return view('qc.show', compact('assignment', 'qcSavedReplies', 'spacesUsage'));
    }

    public function regeneratePdf(Assignment $assignment)
    {
        abort_unless(Permission::check('qc'), 403);
        abort_unless(
            in_array($assignment->status, [Assignment::STATUS_QC, Assignment::STATUS_NEEDS_ATTENTION, Assignment::STATUS_COMPLETED], true),
            422
        );

        if (!$assignment->drive_coverage_doc_id) {
            return back()->with('error', 'No Google Doc found for this assignment.');
        }

        try {
            $assignment->loadMissing('assignedReader.readerProfile');
            $pdfId = $this->generatePdfForAssignment($assignment, $assignment->drive_coverage_pdf_id);
            $assignment->update([
                'drive_coverage_pdf_id' => $pdfId,
                'spaces_coverage_pdf_path' => null,
            ]);

            return back()->with('success', 'PDF regenerated.');
        } catch (\Throwable $e) {
            Log::error('QC PDF regeneration failed', [
                'assignment_id' => $assignment->id,
                'error'         => $e->getMessage(),
            ]);
            return back()->with('error', 'PDF regeneration failed — check the logs.');
        }
    }

    public function approve(Assignment $assignment)
    {
        abort_unless(Permission::check('qc'), 403);
        $this->abortUnlessCanQcVideoConsulting($assignment);
        abort_unless(
            in_array($assignment->status, [Assignment::STATUS_QC, Assignment::STATUS_NEEDS_ATTENTION], true),
            422
        );
        // NOTE: an audit flagged that approve() doesn't require a coverageSubmission to
        // exist, since status can be nudged straight to 'qc' via the admin index's inline
        // dropdown with no coverage ever submitted. A coverageSubmission-required check
        // was tried here and reverted — tests/Feature/QcCommissionPenaltyTest creates
        // assignments directly at STATUS_QC (is_test => true, no CoverageSubmission) and
        // asserts approve() succeeds on them, confirming this is an intentional, exercised
        // capability (test/demo assignments, and possibly coverage delivered through an
        // out-of-band channel), not an oversight. Flagged for the product owner rather
        // than silently changed against a passing test suite.

        DB::transaction(function () use ($assignment) {
            $assignment->update([
                'status'                  => Assignment::STATUS_COMPLETED,
                'completed_at'            => now(),
                'qc_completed_by_user_id' => auth()->id(),
            ]);

            app(EditorCommissionService::class)->applyQcAdjustmentForOrder($assignment->order_number);
        });

        // Auto-draft when every reader for this order is now complete and has a coverage doc.
        // PDFs are generated inline for any sibling that doesn't have one yet.
        $siblings = Assignment::where('order_number', $assignment->order_number)->get();
        $allDone  = $siblings->every(
            fn ($a) => $a->status === Assignment::STATUS_COMPLETED && $a->drive_coverage_doc_id
        );

        if ($allDone) {
            // Skip HelpScout draft entirely for test assignments
            if ($assignment->is_test) {
                return redirect()->route('qc.index')
                    ->with('success', "#{$assignment->order_number} — {$assignment->script_title} approved. (Test — no HelpScout draft created.)");
            }

            // Generate any missing PDFs before attempting the draft
            foreach ($siblings as $sibling) {
                if ($sibling->drive_coverage_doc_id && ! $sibling->drive_coverage_pdf_id) {
                    try {
                        $sibling->loadMissing('assignedReader.readerProfile');
                        $pdfId = $this->generatePdfForAssignment($sibling);
                        $sibling->update(['drive_coverage_pdf_id' => $pdfId]);
                    } catch (\Throwable $e) {
                        Log::error('Auto-PDF generation failed before draft', [
                            'assignment_id' => $sibling->id,
                            'error'         => $e->getMessage(),
                        ]);
                    }
                }
            }

            // Reload so PDF IDs are fresh
            $siblings = Assignment::where('order_number', $assignment->order_number)->get();

            // Queue finalized files for copy to DO Spaces
            foreach ($siblings as $sibling) {
                if ($sibling->drive_coverage_pdf_id && ! $sibling->spaces_coverage_pdf_path) {
                    CopyFileToSpaces::dispatch(
                        Assignment::class, $sibling->id,
                        'drive_coverage_pdf_id', 'spaces_coverage_pdf_path',
                        "coverage/{$sibling->order_number}/{$sibling->id}-coverage.pdf",
                    );
                }
                if ($sibling->drive_script_file_id && ! $sibling->spaces_script_path) {
                    CopyFileToSpaces::dispatch(
                        Assignment::class, $sibling->id,
                        'drive_script_file_id', 'spaces_script_path',
                        "scripts/{$sibling->order_number}/{$sibling->id}-script.pdf",
                    );
                }
            }

            try {
                $hsUrl = app(CompletionDraftService::class)->buildDraft($siblings->all());
                return CompletionDraftService::openInNewTab($hsUrl, route('qc.index'));
            } catch (\Throwable $e) {
                Log::error('HelpScout draft failed after QC approval', [
                    'order_number' => $assignment->order_number,
                    'error'        => $e->getMessage(),
                ]);
                return redirect()->route('qc.index')
                    ->with('success', "#{$assignment->order_number} — {$assignment->script_title} approved.")
                    ->with('warning', 'HelpScout draft could not be created: ' . $e->getMessage());
            }
        }

        $pending = $siblings->filter(fn ($a) => $a->status !== Assignment::STATUS_COMPLETED)->count();

        return redirect()->route('qc.index')
            ->with('success', "#{$assignment->order_number} — {$assignment->script_title} approved. Waiting on {$pending} more reader(s) before drafting.");
    }

    /**
     * Escape hatch: immediately create a HelpScout draft for this one assignment,
     * regardless of whether sibling assignments are complete.
     * Used for the ~5% of cases where coverage needs to be sent to the customer early.
     * Generates the PDF inline if it doesn't exist yet.
     */
    public function draftNow(Assignment $assignment)
    {
        abort_unless(Permission::check('qc'), 403);
        abort_unless($assignment->status === Assignment::STATUS_COMPLETED, 422);
        abort_unless($assignment->drive_coverage_doc_id, 422);

        // Generate PDF if not already done
        if (! $assignment->drive_coverage_pdf_id) {
            try {
                $assignment->loadMissing('assignedReader.readerProfile');
                $pdfId = $this->generatePdfForAssignment($assignment);
                $assignment->update(['drive_coverage_pdf_id' => $pdfId]);
                $assignment->refresh();
            } catch (\Throwable $e) {
                Log::error('draftNow PDF generation failed', [
                    'assignment_id' => $assignment->id,
                    'error'         => $e->getMessage(),
                ]);
                return back()->with('error', 'PDF generation failed — check the logs.');
            }
        }

        try {
            $hsUrl = app(CompletionDraftService::class)->buildDraft([$assignment]);
            return CompletionDraftService::openInNewTab($hsUrl, route('qc.index'));
        } catch (\Throwable $e) {
            Log::error('HelpScout draftNow failed', [
                'assignment_id' => $assignment->id,
                'error'         => $e->getMessage(),
            ]);
            return back()->with('error', 'HelpScout draft could not be created: ' . $e->getMessage());
        }
    }

    /**
     * Create a HelpScout draft with all available coverage PDFs for the order.
     * Generates any missing PDFs inline. Used from the assignment show page so admins
     * can send partial coverage (e.g. one of two readers) without waiting for all readers.
     */
    public function draftAll(Assignment $assignment)
    {
        abort_unless(Permission::check('qc'), 403);
        abort_unless(
            in_array($assignment->status, [Assignment::STATUS_QC, Assignment::STATUS_NEEDS_ATTENTION, Assignment::STATUS_COMPLETED], true),
            422
        );

        $siblings = Assignment::where('order_number', $assignment->order_number)
            ->with(['assignedReader.readerProfile'])
            ->whereNotNull('drive_coverage_doc_id')
            ->get();

        if ($siblings->isEmpty()) {
            return back()->with('error', 'No coverage docs found for this order.');
        }

        foreach ($siblings as $sibling) {
            if (! $sibling->drive_coverage_pdf_id) {
                try {
                    $pdfId = $this->generatePdfForAssignment($sibling);
                    $sibling->update(['drive_coverage_pdf_id' => $pdfId]);
                    $sibling->refresh();
                } catch (\Throwable $e) {
                    Log::error('draftAll PDF generation failed', [
                        'assignment_id' => $sibling->id,
                        'error'         => $e->getMessage(),
                    ]);
                }
            }
        }

        try {
            $hsUrl = app(CompletionDraftService::class)->buildDraft($siblings->all());
            return CompletionDraftService::openInNewTab($hsUrl, route('qc.index'));
        } catch (\Throwable $e) {
            Log::error('HelpScout draftAll failed', [
                'order_number' => $assignment->order_number,
                'error'        => $e->getMessage(),
            ]);
            return back()->with('error', 'HelpScout draft could not be created: ' . $e->getMessage());
        }
    }

    public function sendBack(Assignment $assignment)
    {
        abort_unless(Permission::check('qc'), 403);
        $this->abortUnlessCanQcVideoConsulting($assignment);
        abort_unless($assignment->status === Assignment::STATUS_QC, 422);

        $notes = trim(request()->input('notes', ''));

        $assignment->update([
            'status'                => Assignment::STATUS_NEEDS_ATTENTION,
            'needs_attention_notes' => $notes ?: null,
        ]);

        $reader = $assignment->assignedReader;
        if ($reader) {
            Mail::to($reader->email)->send(new \App\Mail\QcFailedMail($assignment->fresh(), $reader));
        }
        // SMS: pending Twilio integration

        return redirect()->route('qc.index')
            ->with('success', "#{$assignment->order_number} — {$assignment->script_title} sent back to reader.");
    }

    /**
     * Manual transcript entry for a video consulting call — stopgap until a transcription
     * vendor is wired up (Deepgram/AssemblyAI/Whisper, not yet chosen).
     */
    public function saveTranscript(\Illuminate\Http\Request $request, Assignment $assignment)
    {
        abort_unless(Permission::check('qc'), 403);
        $this->abortUnlessCanQcVideoConsulting($assignment);

        $data = $request->validate(['transcript' => 'nullable|string|max:100000']);

        $assignment->update(['video_consulting_transcript' => $data['transcript'] ?? null]);

        return back()->with('success', 'Transcript saved.');
    }

    // -------------------------------------------------------------------------

    /**
     * Separate from the base 'qc' permission — lets an admin allow a role (e.g. editor) into
     * the general QC queue while still excluding video-consulting calls specifically, via the
     * admin.permissions grid (Permission::FEATURES['qc.video_consulting']).
     */
    private function abortUnlessCanQcVideoConsulting(Assignment $assignment): void
    {
        if ($assignment->assignment_type === Assignment::TYPE_VIDEO_CONSULTING) {
            abort_unless(Permission::check('qc.video_consulting'), 403);
        }
    }

    private function generatePdfForAssignment(Assignment $assignment, ?string $existingPdfId = null): string
    {
        $initials = $assignment->assignedReader?->readerProfile?->initials;
        $docs     = new GoogleDocsService();
        return $docs->exportToPdf(
            $assignment->drive_coverage_doc_id,
            FilenameGenerator::coverageDoc($assignment, $initials),
            $existingPdfId
        );
    }

}
