<?php

use App\Http\Controllers\AdminApprovalController;
use App\Http\Controllers\FollowupFormController;
use App\Http\Controllers\FollowupQuestionController;
use App\Http\Controllers\AnnouncementController;
use App\Http\Controllers\TeamController;
use App\Http\Controllers\ArchiveController;
use App\Http\Controllers\AssignmentController;
use App\Http\Controllers\AssignmentNoteController;
use App\Http\Controllers\AssignmentEditorNoteController;
use App\Http\Controllers\AvailabilityController;
use App\Http\Controllers\CoverageSubmissionController;
use App\Http\Controllers\EditorPayController;
use App\Http\Controllers\EditorPaymentsController;
use App\Http\Controllers\EditorProfileController;
use App\Http\Controllers\FilenamesController;
use App\Http\Controllers\HelpScoutWebhookLogController;
use App\Http\Controllers\OrderLogController;
use App\Http\Controllers\ManualController;
use App\Http\Controllers\NotificationHistoryController;
use App\Http\Controllers\PaymentsController;
use App\Http\Controllers\PermissionsController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\QcController;
use App\Http\Controllers\CoverageAttestationController;
use App\Http\Controllers\RatebookController;
use App\Http\Controllers\ReaderPayController;
use App\Http\Controllers\ReaderProfileController;
use App\Http\Controllers\ReaderEarningsController;
use App\Http\Controllers\EditorEarningsController;
use App\Http\Controllers\PayrollController;
use App\Http\Controllers\PayoutScheduleController;
use App\Http\Controllers\RevenueController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\StatisticsController;
use App\Http\Controllers\ClientController;
use App\Http\Controllers\KarenController;
use App\Http\Controllers\UrlBuilderController;
use App\Http\Controllers\VideoConsultingAvailabilityController;
use App\Http\Controllers\VideoConsultingRateController;
use App\Http\Controllers\VideoConsultingSettingsController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\ReadCreditController;
use App\Http\Controllers\BudgetOrderController;
use App\Http\Controllers\ScriptRegistrationController;
use App\Http\Controllers\WooOrderController;
use App\Http\Controllers\Marketing\PartnerApplicationController;
use App\Http\Controllers\Marketing\PartnerSiteController;
use Illuminate\Support\Facades\Route;

// Public followup form — no auth required
Route::get('/followup/{token}',  [FollowupFormController::class, 'show'])->name('followup.show');
Route::post('/followup/{token}', [FollowupFormController::class, 'submit'])->name('followup.submit');

// Public video consulting Join Call page — no auth required. The literal /preview route must
// stay registered before the {token} wildcard below, or "preview" would be swallowed as a token.
Route::get('/video-consulting-call/preview', [\App\Http\Controllers\VideoConsultingCallController::class, 'showPreview'])->name('video-consulting-call.preview');
Route::get('/video-consulting-call/{token}/status', [\App\Http\Controllers\VideoConsultingCallController::class, 'status'])->middleware('throttle:30,1')->name('video-consulting-call.status');
Route::get('/video-consulting-call/{token}', [\App\Http\Controllers\VideoConsultingCallController::class, 'showPublic'])->name('video-consulting-call.public');

// Public video consulting reschedule offer — no auth required
Route::get('/video-consulting-reschedule/{token}',           [\App\Http\Controllers\VideoConsultingRescheduleOfferController::class, 'show'])->name('video-consulting-reschedule-offer.show');
Route::post('/video-consulting-reschedule/{token}',          [\App\Http\Controllers\VideoConsultingRescheduleOfferController::class, 'submit'])->name('video-consulting-reschedule-offer.submit');
Route::get('/video-consulting-reschedule/{token}/confirmed', [\App\Http\Controllers\VideoConsultingRescheduleOfferController::class, 'confirmed'])->name('video-consulting-reschedule-offer.confirmed');

// Tokenized admin quick-login (public, rate-limited)
Route::get('/ql/{token}', [\App\Http\Controllers\QuickLoginController::class, 'login'])->name('quick-login');

// Public unlimited script registration — no auth required
Route::middleware('throttle:30,1')->get('/register/{token}', [\App\Http\Controllers\ScriptRegistrationPublicController::class, 'show'])
    ->where('token', '[a-zA-Z0-9]+')
    ->name('script-registration.public');
Route::middleware('throttle:5,1')->post('/register/{token}', [\App\Http\Controllers\ScriptRegistrationPublicController::class, 'submit'])
    ->where('token', '[a-zA-Z0-9]+')
    ->name('script-registration.public.submit');

// Public partner application form — no auth required
Route::middleware('throttle:30,1')->get('/partner', [PartnerApplicationController::class, 'show'])->name('partner-apply');
Route::middleware('throttle:5,1')->post('/partner', [PartnerApplicationController::class, 'submit'])->name('partner-apply.submit');

Route::get('/', function () {
    return redirect()->route('login');
});

Route::get('/dashboard', function () {
    return redirect()->route('assignments.index');
})->middleware(['auth', 'verified'])->name('dashboard');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/notification-history', [NotificationHistoryController::class, 'index'])->name('notification-history.index');
    Route::delete('/notification-history/{notification}', [NotificationHistoryController::class, 'destroy'])->name('notification-history.destroy');
    Route::delete('/notification-history', [NotificationHistoryController::class, 'destroyAll'])->name('notification-history.destroyAll');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::patch('/profile/notifications', [ProfileController::class, 'updateNotifications'])->name('profile.notifications');
    Route::patch('/profile/refresh-interval', [ProfileController::class, 'updateRefreshInterval'])->name('profile.refresh-interval');
    Route::patch('/profile/session-timeout', [ProfileController::class, 'updateSessionTimeoutOverride'])->name('profile.session-timeout');
    Route::post('/profile/photo', [ProfileController::class, 'uploadPhoto'])->name('profile.photo');
    Route::patch('/profile/bio', [ProfileController::class, 'updateBio'])->name('profile.bio');
    Route::patch('/profile/favorites', [ProfileController::class, 'updateFavorites'])->name('profile.favorites');
    Route::patch('/profile/custom-message', [ProfileController::class, 'updateCustomMessage'])->name('profile.custom-message');
    Route::patch('/profile/video-consulting-enabled', [ProfileController::class, 'updateVideoConsultingEnabled'])->name('profile.video-consulting-enabled');
    Route::patch('/profile/reader-request-eligible', [ProfileController::class, 'updateReaderRequestEligible'])->name('profile.reader-request-eligible');
    Route::patch('/profile/video-consulting-available', [ProfileController::class, 'updateVideoConsultingAvailable'])->name('profile.video-consulting-available');
    Route::get('/profile/test-room', [ProfileController::class, 'testRoom'])->name('profile.test-room');
    Route::patch('/profile/video-consulting-listing', [ProfileController::class, 'updateVideoConsultingListing'])->name('profile.video-consulting-listing');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('/availability', [AvailabilityController::class, 'edit'])->name('availability.edit');
    Route::patch('/availability', [AvailabilityController::class, 'update'])->name('availability.update');

    Route::get('/video-consulting', [VideoConsultingSettingsController::class, 'edit'])->name('video-consulting.edit');

    Route::get('/video-consulting-rate', [VideoConsultingRateController::class, 'edit'])->name('video-consulting-rate.edit');
    Route::patch('/video-consulting-rate', [VideoConsultingRateController::class, 'update'])->name('video-consulting-rate.update');

    Route::get('/video-consulting-availability', [VideoConsultingAvailabilityController::class, 'edit'])->name('video-consulting-availability.edit');
    Route::patch('/video-consulting-availability', [VideoConsultingAvailabilityController::class, 'update'])->name('video-consulting-availability.update');
    Route::post('/video-consulting-availability/blackouts', [VideoConsultingAvailabilityController::class, 'storeBlackout'])->name('video-consulting-availability.blackouts.store');
    Route::delete('/video-consulting-availability/blackouts/{blackout}', [VideoConsultingAvailabilityController::class, 'destroyBlackout'])->name('video-consulting-availability.blackouts.destroy');
    Route::patch('/video-consulting-availability/holidays', [VideoConsultingAvailabilityController::class, 'updateHolidayBlackouts'])->name('video-consulting-availability.holidays.update');

    Route::get('assignments', [AssignmentController::class, 'index'])->name('assignments.index');
    Route::get('assignments/create', [AssignmentController::class, 'create'])->name('assignments.create');
    Route::post('assignments', [AssignmentController::class, 'store'])->name('assignments.store');
    Route::get('assignments/{assignment}', [AssignmentController::class, 'show'])->name('assignments.show');
    Route::get('assignments/{assignment}/edit', [AssignmentController::class, 'edit'])->name('assignments.edit');
    Route::patch('assignments/{assignment}', [AssignmentController::class, 'update'])->name('assignments.update');
    Route::delete('assignments/{assignment}', [AssignmentController::class, 'destroy'])->name('assignments.destroy');
    Route::get('assignments/{assignment}/script', [AssignmentController::class, 'streamScript'])->name('assignments.streamScript');
    Route::get('assignments/{assignment}/script/download', [AssignmentController::class, 'downloadScript'])->name('assignments.downloadScript');
    Route::post('assignments/{assignment}/script/download-link', [\App\Http\Controllers\ScriptDownloadController::class, 'store'])->name('script-downloads.store');
    Route::post('script-downloads/{scriptDownload}/reset', [\App\Http\Controllers\ScriptDownloadController::class, 'reset'])->name('script-downloads.reset');
    Route::get('assignments/{assignment}/coverage-pdf', [AssignmentController::class, 'streamCoverage'])->name('assignments.streamCoverage');
    Route::get('assignments/{assignment}/recording', [AssignmentController::class, 'streamRecording'])->name('assignments.streamRecording');
    Route::get('assignments/{assignment}/recording/download', [AssignmentController::class, 'downloadRecording'])->name('assignments.downloadRecording');
    Route::delete('assignments/{assignment}/recording/whereby', [AssignmentController::class, 'deleteWherebyRecording'])->name('assignments.deleteWherebyRecording');
    Route::delete('assignments/{assignment}/recording/spaces', [AssignmentController::class, 'deleteSpacesRecording'])->name('assignments.deleteSpacesRecording');
    Route::post('assignments/{assignment}/script', [AssignmentController::class, 'uploadScript'])->name('assignments.uploadScript');
    Route::post('assignments/{assignment}/remove-pages', [AssignmentController::class, 'removePages'])->name('assignments.removePages');
    Route::post('assignments/{assignment}/script/unlock', [AssignmentController::class, 'unlockScript'])->name('assignments.unlockScript');
    Route::post('assignments/{assignment}/add-reader', [AssignmentController::class, 'addReader'])->name('assignments.addReader');
    Route::post('assignments/{assignment}/duplicate', [AssignmentController::class, 'duplicate'])->name('assignments.duplicate');
    Route::post('assignments/{assignment}/accept', [AssignmentController::class, 'accept'])->name('assignments.accept');
    Route::post('assignments/{assignment}/retry-call-room', [AssignmentController::class, 'retryCallRoom'])->name('assignments.retry-call-room');
    Route::post('assignments/{assignment}/over-120', [AssignmentController::class, 'over120'])->name('assignments.over-120');
    Route::post('assignments/{assignment}/over-160', [AssignmentController::class, 'over160'])->name('assignments.over-160');
    Route::post('assignments/{assignment}/followup-token', [AssignmentController::class, 'generateFollowupToken'])->name('assignments.followup-token');
    Route::post('assignments/{assignment}/followup-reset', [AssignmentController::class, 'resetFollowupToken'])->name('assignments.followup-reset');
    Route::post('assignments/{assignment}/decline', [AssignmentController::class, 'decline'])->name('assignments.decline');
    Route::post('assignments/{assignment}/cancel', [AssignmentController::class, 'cancel'])->name('assignments.cancel');
    Route::get('video-consulting-bookings/{assignment}/call', [\App\Http\Controllers\VideoConsultingCallController::class, 'showForReader'])->name('video-consulting-call.reader');
    Route::post('video-consulting-bookings/{assignment}/extend-call', [\App\Http\Controllers\VideoConsultingCallController::class, 'extendCall'])->middleware('throttle:10,1')->name('video-consulting-call.extend');
    Route::post('video-consulting-bookings/{assignment}/cancel', [\App\Http\Controllers\VideoConsultingCancellationController::class, 'store'])->name('video-consulting-booking.cancel');
    Route::post('video-consulting-bookings/{assignment}/no-show', [\App\Http\Controllers\VideoConsultingNoShowController::class, 'report'])->name('video-consulting-booking.no-show.report');
    Route::get('video-consulting-bookings/{assignment}/reschedule', [\App\Http\Controllers\VideoConsultingRescheduleController::class, 'create'])->name('video-consulting-reschedule.create');
    Route::post('video-consulting-bookings/{assignment}/reschedule', [\App\Http\Controllers\VideoConsultingRescheduleController::class, 'store'])->name('video-consulting-reschedule.store');
    Route::patch('assignments/{assignment}/status', [AssignmentController::class, 'updateStatus'])->name('assignments.updateStatus');
    Route::patch('assignments/{assignment}/notes', [AssignmentController::class, 'updateNotes'])->name('assignments.updateNotes');
    Route::patch('assignments/{assignment}/customer-focus-notes', [AssignmentController::class, 'updateCustomerFocusNotes'])->name('assignments.updateCustomerFocusNotes');
    Route::post('assignments/{assignment}/dismiss-helpscout-draft', [AssignmentController::class, 'dismissHelpscoutDraft'])->name('assignments.dismissHelpscoutDraft');
    Route::post('assignments/{assignment}/dismiss-cancelled', [AssignmentController::class, 'dismissCancelled'])->name('assignments.dismiss-cancelled');
    Route::post('assignments/{assignment}/regenerate-discount-code', [AssignmentController::class, 'regenerateDiscountCode'])->name('assignments.regenerateDiscountCode');
    Route::post('assignments/{assignment}/lookup-upload-link', [AssignmentController::class, 'lookupUploadLink'])->name('assignments.lookupUploadLink');
    Route::post('assignments/{assignment}/generate-upload-link', [AssignmentController::class, 'generateUploadLink'])->name('assignments.generateUploadLink');
    Route::post('assignments/{assignment}/take-me', [AssignmentController::class, 'takeMe'])->name('assignments.take-me');

    Route::get('assignments/{assignment}/coverage', [CoverageSubmissionController::class, 'show'])->name('coverage.show');
    Route::post('assignments/{assignment}/coverage', [CoverageSubmissionController::class, 'store'])->name('coverage.store');
    Route::post('assignments/{assignment}/coverage/draft', [CoverageSubmissionController::class, 'saveDraft'])->name('coverage.draft');
    Route::get('coverage/submitted', [CoverageSubmissionController::class, 'submitted'])->name('coverage.submitted');
    Route::get('assignments/{assignment}/coverage-preview', [CoverageSubmissionController::class, 'coveragePreview'])->name('coverage.preview');

    Route::get('/team', [TeamController::class, 'index'])->name('team.index');
    Route::post('/team/{user}/toggle-visibility', [TeamController::class, 'toggleVisibility'])->name('team.toggle-visibility');

    Route::get('/readers', [ReaderProfileController::class, 'index'])->name('readers.index');
    Route::get('/readers/create', [ReaderProfileController::class, 'create'])->name('readers.create');
    Route::post('/readers', [ReaderProfileController::class, 'store'])->name('readers.store');
    Route::get('/readers/{user}/edit', [ReaderProfileController::class, 'edit'])->name('readers.edit');
    Route::patch('/readers/{user}', [ReaderProfileController::class, 'update'])->name('readers.update');
    Route::patch('/readers/{user}/rates', [ReaderProfileController::class, 'updateRates'])->name('readers.updateRates');
    Route::patch('/readers/{user}/refresh-interval', [ReaderProfileController::class, 'updateRefreshInterval'])->name('readers.updateRefreshInterval');
    Route::patch('/readers/{user}/video-consulting-rates', [ReaderProfileController::class, 'updateVideoConsultingRates'])->name('readers.updateVideoConsultingRates');
    Route::patch('/readers/{user}/video-consulting-availability', [ReaderProfileController::class, 'updateVideoConsultingAvailability'])->name('readers.updateVideoConsultingAvailability');
    Route::post('/readers/{user}/video-consulting-availability/blackouts', [ReaderProfileController::class, 'storeVideoConsultingBlackout'])->name('readers.videoConsultingAvailability.blackouts.store');
    Route::patch('/readers/{user}/video-consulting-availability/holidays', [ReaderProfileController::class, 'updateVideoConsultingHolidays'])->name('readers.videoConsultingAvailability.holidays.update');
    Route::delete('/readers/{user}', [ReaderProfileController::class, 'destroy'])->name('readers.destroy');

    Route::get('/manual', [ManualController::class, 'show'])->name('manual.show');
    Route::get('/manual/frame', [ManualController::class, 'frame'])->name('manual.frame');
    Route::patch('/manual', [ManualController::class, 'update'])->name('manual.update')->middleware('role:admin');

    Route::get('/settings', [SettingController::class, 'index'])->name('settings.index');
    Route::get('/settings/appearance', [SettingController::class, 'appearance'])->name('settings.appearance');
    Route::get('/settings/services/coverage', [SettingController::class, 'servicesCoverage'])->name('settings.services.coverage');
    Route::get('/settings/services/video-consulting', [SettingController::class, 'servicesVideoConsulting'])->name('settings.services.video-consulting');
    Route::get('/settings/services/assignment-delay', [SettingController::class, 'servicesAssignmentDelay'])->name('settings.services.assignment-delay');
    Route::get('/settings/emails', [SettingController::class, 'emails'])->name('settings.emails');
    Route::get('/settings/orders', [SettingController::class, 'orders'])->name('settings.orders');
    Route::post('/settings/logo', [SettingController::class, 'uploadLogo'])->name('settings.logo');
    Route::post('/settings/login-logo', [SettingController::class, 'uploadLoginLogo'])->name('settings.login-logo');
    Route::post('/settings/favicon', [SettingController::class, 'uploadFavicon'])->name('settings.favicon');
    Route::get('/settings/coverage-success', [SettingController::class, 'editCoverageSuccess'])->name('settings.coverage-success');
    Route::patch('/settings/coverage-success', [SettingController::class, 'updateCoverageSuccess'])->name('settings.coverage-success.update');
    Route::patch('/settings/capacity-override', [SettingController::class, 'updateCapacityOverride'])->name('settings.capacity-override');
    Route::patch('/settings/video-consulting', [SettingController::class, 'updateVideoConsultingEnabled'])->name('settings.video-consulting');
    Route::patch('/settings/video-consulting-durations', [SettingController::class, 'updateVideoConsultingDurations'])->name('settings.video-consulting-durations');
    Route::patch('/settings/assignment-delay', [SettingController::class, 'updateAssignmentDelaySettings'])->name('settings.assignment-delay');
    Route::patch('/settings/assignment-delay-tiers', [SettingController::class, 'updateAssignmentDelayTiers'])->name('settings.assignment-delay-tiers');
    Route::patch('/settings/session-timeout', [SettingController::class, 'updateSessionTimeout'])->name('settings.session-timeout');
    Route::patch('/settings/invoice', [SettingController::class, 'updateInvoiceSettings'])->name('settings.invoice');
    Route::patch('/settings/theme', [SettingController::class, 'updateTheme'])->name('settings.theme');
    Route::patch('/settings/age-thresholds', [SettingController::class, 'updateAgeThresholds'])->name('settings.age-thresholds');
    Route::patch('/settings/timezone', [SettingController::class, 'updateTimezone'])->name('settings.timezone');
    Route::patch('/settings/dev-autofill', [SettingController::class, 'updateDevAutofill'])->name('settings.dev-autofill');
    Route::patch('/settings/watermark', [SettingController::class, 'updateWatermark'])->name('settings.watermark');
    Route::patch('/settings/qc-saved-replies', [SettingController::class, 'updateQcSavedReplies'])->name('settings.qc-saved-replies');
    Route::patch('/settings/email-notifications', [SettingController::class, 'updateEmailNotificationTexts'])->name('settings.email-notifications');
    Route::patch('/settings/followup-html', [SettingController::class, 'updateFollowupHtml'])->name('settings.followup-html');
    Route::patch('/settings/followup-response-draft', [SettingController::class, 'updateFollowupResponseDraft'])->name('settings.followup-response-draft');
    Route::post('/settings/followup-response-draft/test', [SettingController::class, 'testFollowupResponseDraft'])->name('settings.followup-response-draft.test');
    Route::patch('/settings/completion-draft', [SettingController::class, 'updateCompletionDraft'])->name('settings.completion-draft');
    Route::post('/settings/completion-draft/test', [SettingController::class, 'testCompletionDraft'])->name('settings.completion-draft.test');
    Route::patch('/settings/word-counts', [SettingController::class, 'updateWordCounts'])->name('settings.word-counts');
    Route::patch('/settings/blocked-reader-limits', [SettingController::class, 'updateBlockedReaderLimits'])->name('settings.blocked-reader-limits');
    Route::patch('/settings/notification-history-retention', [SettingController::class, 'updateNotificationHistoryRetention'])->name('settings.notification-history-retention');
    Route::middleware('role:admin')->group(function () {
        Route::get('/settings/team', [\App\Http\Controllers\TierController::class, 'index'])->name('settings.team');
        Route::post('/settings/tiers', [\App\Http\Controllers\TierController::class, 'store'])->name('tiers.store');
        Route::patch('/settings/tiers/{tier}', [\App\Http\Controllers\TierController::class, 'update'])->name('tiers.update');
        Route::delete('/settings/tiers/{tier}', [\App\Http\Controllers\TierController::class, 'destroy'])->name('tiers.destroy');
        Route::patch('/settings/tiers-visibility', [\App\Http\Controllers\TierController::class, 'updateCrossVisibility'])->name('tiers.visibility.update');
    });
    Route::patch('/settings/pay-period',  [SettingController::class, 'updatePayPeriod'])->name('settings.pay-period');
    Route::post('/settings/portal-photo', [SettingController::class, 'uploadPortalPhoto'])->name('settings.portal-photo');
    Route::patch('/settings/order-log-editor', [SettingController::class, 'updateOrderLogEditor'])->name('settings.order-log-editor');
    Route::patch('/settings/default-editor', [SettingController::class, 'updateDefaultEditor'])->name('settings.default-editor');
    Route::patch('/settings/qc-commission-penalty', [SettingController::class, 'updateQcCommissionPenalty'])->name('settings.qc-commission-penalty');
    Route::patch('/settings/discount-coupon', [SettingController::class, 'updateDiscountCoupon'])->name('settings.discount-coupon');

    Route::post('/settings/commission-products/add', [SettingController::class, 'addCommissionProduct'])->name('settings.commission-products.add');
    Route::post('/settings/commission-products/remove', [SettingController::class, 'removeCommissionProduct'])->name('settings.commission-products.remove');
    Route::post('/settings/reset-last-seen-all', [SettingController::class, 'resetAllLastSeen'])->name('settings.reset-last-seen-all');
    Route::post('/settings/reset-last-seen-me', [SettingController::class, 'resetMyLastSeen'])->name('settings.reset-last-seen-me');
    Route::post('/settings/quick-login/generate', [\App\Http\Controllers\QuickLoginController::class, 'generate'])->name('quick-login.generate')->middleware('role:admin');
    Route::post('/settings/quick-login/landing', [\App\Http\Controllers\QuickLoginController::class, 'saveLanding'])->name('quick-login.landing')->middleware('role:admin');
    Route::delete('/settings/quick-login', [\App\Http\Controllers\QuickLoginController::class, 'revoke'])->name('quick-login.revoke')->middleware('role:admin');
    Route::post('/settings/email-all-readers', [SettingController::class, 'emailAllReaders'])->name('settings.email-all-readers');

    // Assignment notes (reader → admin messaging)
    Route::post('/assignments/{assignment}/notes',          [AssignmentNoteController::class, 'store'])->name('assignment-notes.store');
    Route::post('/assignment-notes/{note}/reply',           [AssignmentNoteController::class, 'reply'])->name('assignment-notes.reply');
    Route::post('/assignment-notes/{note}/dismiss',         [AssignmentNoteController::class, 'dismiss'])->name('assignment-notes.dismiss');
    Route::post('/assignment-note-replies/{reply}/dismiss', [AssignmentNoteController::class, 'dismissReply'])->name('assignment-note-replies.dismiss');

    // Assignment editor notes (admin/editor internal — not visible to readers)
    Route::post('/assignments/{assignment}/editor-notes',        [AssignmentEditorNoteController::class, 'store'])->name('assignment-editor-notes.store');
    Route::delete('/assignment-editor-notes/{note}',             [AssignmentEditorNoteController::class, 'destroy'])->name('assignment-editor-notes.destroy');

    // Personal reading notes (private per-user — for note-taking while reading a script)
    Route::get('/assignments/{assignment}/reading-notes',   [\App\Http\Controllers\ReaderScriptNoteController::class, 'index'])->name('reading-notes.index');
    Route::post('/assignments/{assignment}/reading-notes',  [\App\Http\Controllers\ReaderScriptNoteController::class, 'store'])->name('reading-notes.store');
    Route::delete('/reading-notes/{note}',                  [\App\Http\Controllers\ReaderScriptNoteController::class, 'destroy'])->name('reading-notes.destroy');

    // Personal PDF text highlights (private per-user — for highlighting while reading a script)
    Route::get('/assignments/{assignment}/highlights',   [\App\Http\Controllers\ScriptHighlightController::class, 'index'])->name('script-highlights.index');
    Route::post('/assignments/{assignment}/highlights',  [\App\Http\Controllers\ScriptHighlightController::class, 'store'])->name('script-highlights.store');
    Route::delete('/highlights/{highlight}',             [\App\Http\Controllers\ScriptHighlightController::class, 'destroy'])->name('script-highlights.destroy');

    // Followup question management (admin/editor)
    Route::get('/followup-history/{orderNumber}',       [FollowupQuestionController::class, 'history'])->name('followups.history');
    Route::delete('/followup-tokens/{followupToken}',   [FollowupQuestionController::class, 'destroyToken'])->name('followupTokens.destroy');
    Route::patch('/followups/{followup}',          [FollowupQuestionController::class, 'update'])->name('followups.update');
    Route::delete('/followups/{followup}',         [FollowupQuestionController::class, 'destroy'])->name('followups.destroy');
    Route::post('/followups/{followup}/complete',  [FollowupQuestionController::class, 'complete'])->name('followups.complete');
    Route::post('/followups/{followup}/regenerate-draft', [FollowupQuestionController::class, 'regenerateDraft'])->name('followups.regenerate-draft');
    // Reader response
    Route::post('/followups/{followup}/respond',   [FollowupQuestionController::class, 'respond'])->name('followups.respond');

    Route::middleware('role:admin')->group(function () {
        Route::post('/admin/approvals/bio/{user}/approve',   [AdminApprovalController::class, 'approveBio'])->name('admin.approvals.bio.approve');
        Route::post('/admin/approvals/bio/{user}/reject',    [AdminApprovalController::class, 'rejectBio'])->name('admin.approvals.bio.reject');
        Route::post('/admin/approvals/photo/{user}/approve',       [AdminApprovalController::class, 'approvePhoto'])->name('admin.approvals.photo.approve');
        Route::post('/admin/approvals/photo/{user}/reject',        [AdminApprovalController::class, 'rejectPhoto'])->name('admin.approvals.photo.reject');
        Route::post('/admin/approvals/video-consulting-listing/{user}/approve', [AdminApprovalController::class, 'approveVideoConsultingListing'])->name('admin.approvals.video-consulting-listing.approve');
        Route::post('/admin/approvals/video-consulting-listing/{user}/reject',  [AdminApprovalController::class, 'rejectVideoConsultingListing'])->name('admin.approvals.video-consulting-listing.reject');
    });

    Route::get('/announcements/history', [AnnouncementController::class, 'history'])->name('announcements.history');
    Route::post('/announcements', [AnnouncementController::class, 'store'])->name('announcements.store');
    Route::put('/announcements/{announcement}', [AnnouncementController::class, 'update'])->name('announcements.update');
    Route::delete('/announcements/{announcement}', [AnnouncementController::class, 'destroy'])->name('announcements.destroy');
    Route::post('/announcements/{announcement}/read', [AnnouncementController::class, 'markRead'])->name('announcements.mark-read');
    Route::post('/announcements/{announcement}/dismiss', [AnnouncementController::class, 'dismiss'])->name('announcements.dismiss');

    Route::post('/admin/impersonate/{user}', [\App\Http\Controllers\ImpersonateController::class, 'start'])->name('impersonate.start')->middleware('role:admin');
    // NOTE: 'stop' is intentionally NOT admin-gated here — it's called by the impersonated
    // (non-admin) session to return to the real admin account; its own controller logic
    // verifies the impersonator_id session value instead.
    Route::post('/admin/impersonate-stop', [\App\Http\Controllers\ImpersonateController::class, 'stop'])->name('impersonate.stop');

    Route::middleware('role:admin')->group(function () {
        Route::get('/admin/test-data', [\App\Http\Controllers\TestDataController::class, 'index'])->name('test-data.index');
        Route::post('/admin/test-data/script', [\App\Http\Controllers\TestDataController::class, 'saveTestScript'])->name('test-data.script');
        Route::post('/admin/test-data/seed', [\App\Http\Controllers\TestDataController::class, 'seed'])->name('test-data.seed');
        Route::post('/admin/test-data/video-consulting-booking', [\App\Http\Controllers\TestDataController::class, 'createTestVideoConsultingBooking'])->name('test-data.video-consulting-booking');
        Route::get('/admin/video-consulting-call/preview-reader', [\App\Http\Controllers\VideoConsultingCallController::class, 'showPreviewReader'])->name('video-consulting-call.preview-reader');
        Route::post('/admin/test-data/reset', [\App\Http\Controllers\TestDataController::class, 'reset'])->name('test-data.reset');
        Route::delete('/admin/test-data', [\App\Http\Controllers\TestDataController::class, 'destroy'])->name('test-data.destroy');
        Route::post('/admin/test-data/auto-reset', [\App\Http\Controllers\TestDataController::class, 'toggleAutoReset'])->name('test-data.auto-reset');

        Route::get('/admin/coverage-attestations', [CoverageAttestationController::class, 'index'])->name('coverage-attestations.index');
        Route::post('/admin/coverage-attestations', [CoverageAttestationController::class, 'store'])->name('coverage-attestations.store');
        Route::patch('/admin/coverage-attestations/{coverageAttestation}', [CoverageAttestationController::class, 'update'])->name('coverage-attestations.update');
        Route::delete('/admin/coverage-attestations/{coverageAttestation}', [CoverageAttestationController::class, 'destroy'])->name('coverage-attestations.destroy');
        Route::post('/admin/coverage-attestations/{coverageAttestation}/move-up', [CoverageAttestationController::class, 'moveUp'])->name('coverage-attestations.move-up');
        Route::post('/admin/coverage-attestations/{coverageAttestation}/move-down', [CoverageAttestationController::class, 'moveDown'])->name('coverage-attestations.move-down');
    });

    Route::get('/staff/{user}/card', [\App\Http\Controllers\StaffCardController::class, 'card'])->name('staff.card');
    // NOTE: reader-card is intentionally open to any authenticated user (bio/photo/online
    // status only, no assignment or pay data) — see StaffCardController::readerCard() docblock.
    // card and draft-email above/below both require canManageAssignments().
    Route::get('/staff/{user}/reader-card', [\App\Http\Controllers\StaffCardController::class, 'readerCard'])->name('staff.reader-card');
    Route::get('/staff/{user}/draft-email', [\App\Http\Controllers\StaffCardController::class, 'draftEmail'])->name('staff.draft-email');

    Route::get('/ratebook', [RatebookController::class, 'index'])->name('ratebook.index');
    Route::patch('/ratebook', [RatebookController::class, 'update'])->name('ratebook.update');
    Route::post('/ratebook/items', [RatebookController::class, 'storeItem'])->name('ratebook.items.store');
    Route::patch('/ratebook/items/{rateItem}', [RatebookController::class, 'updateItem'])->name('ratebook.items.update');
    Route::delete('/ratebook/items/{rateItem}', [RatebookController::class, 'destroyItem'])->name('ratebook.items.destroy');
    Route::patch('/ratebook/video-consulting-commission', [RatebookController::class, 'updateVideoConsultingCommission'])->name('ratebook.video-consulting-commission');

    // Budget admin
    Route::get('/budget-admin', [\App\Http\Controllers\BudgetAdminController::class, 'index'])->name('budget-admin.index');
    Route::get('/budget-admin/crew-rates', [\App\Http\Controllers\BudgetAdminController::class, 'crewRates'])->name('budget-admin.crew-rates');
    Route::patch('/budget-admin/crew-rates', [\App\Http\Controllers\BudgetAdminController::class, 'updateCrewRates'])->name('budget-admin.crew-rates.update');
    Route::get('/budget-admin/fringes', [\App\Http\Controllers\BudgetAdminController::class, 'fringes'])->name('budget-admin.fringes');
    Route::patch('/budget-admin/fringes', [\App\Http\Controllers\BudgetAdminController::class, 'updateFringes'])->name('budget-admin.fringes.update');
    Route::get('/budget-admin/states', [\App\Http\Controllers\BudgetAdminController::class, 'states'])->name('budget-admin.states');
    Route::patch('/budget-admin/states', [\App\Http\Controllers\BudgetAdminController::class, 'updateStates'])->name('budget-admin.states.update');
    Route::get('/budget-admin/allocations', [\App\Http\Controllers\BudgetAdminController::class, 'allocations'])->name('budget-admin.allocations');
    Route::patch('/budget-admin/allocations', [\App\Http\Controllers\BudgetAdminController::class, 'updateAllocations'])->name('budget-admin.allocations.update');
    Route::get('/budget-admin/guild-mappings', [\App\Http\Controllers\BudgetAdminController::class, 'guildMappings'])->name('budget-admin.guild-mappings');
    Route::patch('/budget-admin/guild-mappings', [\App\Http\Controllers\BudgetAdminController::class, 'updateGuildMappings'])->name('budget-admin.guild-mappings.update');
    Route::get('/budget-admin/test', [\App\Http\Controllers\BudgetAdminController::class, 'testForm'])->name('budget-admin.test');
    Route::post('/budget-admin/test', [\App\Http\Controllers\BudgetAdminController::class, 'testRun'])->name('budget-admin.test.run');
    Route::post('/budget-admin/test/deliver', [\App\Http\Controllers\BudgetAdminController::class, 'testDeliver'])->name('budget-admin.test.deliver');
    Route::post('/budget-admin/test/batch', [\App\Http\Controllers\BudgetAdminController::class, 'testBatch'])->name('budget-admin.test.batch');

    Route::get('/qc', [QcController::class, 'index'])->name('qc.index');
    Route::get('/qc/{assignment}', [QcController::class, 'show'])->name('qc.show');
    Route::post('/qc/{assignment}/regenerate-pdf', [QcController::class, 'regeneratePdf'])->name('qc.regenerate-pdf');
    Route::post('/qc/{assignment}/approve', [QcController::class, 'approve'])->name('qc.approve');
    Route::post('/qc/{assignment}/send-back', [QcController::class, 'sendBack'])->name('qc.send-back');
    Route::post('/qc/{assignment}/transcript', [QcController::class, 'saveTranscript'])->name('qc.save-transcript');
    Route::post('/qc/{assignment}/video-consulting/no-show/confirm', [\App\Http\Controllers\VideoConsultingNoShowController::class, 'confirm'])->name('video-consulting-booking.no-show.confirm');
    Route::post('/qc/{assignment}/video-consulting/no-show/dismiss', [\App\Http\Controllers\VideoConsultingNoShowController::class, 'dismiss'])->name('video-consulting-booking.no-show.dismiss');
    Route::post('/qc/{assignment}/draft-now', [QcController::class, 'draftNow'])->name('qc.draft-now');
    Route::post('/qc/{assignment}/draft-all', [QcController::class, 'draftAll'])->name('qc.draft-all');


    Route::get('/archive', [ArchiveController::class, 'index'])->name('archive.index');
    Route::post('/archive/{assignment}/send-to-qc', [ArchiveController::class, 'sendToQc'])->name('archive.send-to-qc');
    Route::post('/archive/{assignment}/redraft-goback', [ArchiveController::class, 'redraftGoback'])->name('archive.redraft-goback');

    Route::get('/order-log', [OrderLogController::class, 'index'])->name('order-log.index');
    Route::get('/order-log/create', [OrderLogController::class, 'create'])->name('order-log.create');
    Route::post('/order-log', [OrderLogController::class, 'store'])->name('order-log.store');
    Route::get('/order-log/{orderLog}/edit', [OrderLogController::class, 'edit'])->name('order-log.edit');
    Route::get('/order-log/{orderLog}/invoice-pdf', [OrderLogController::class, 'invoicePdf'])->name('order-log.invoice-pdf');
    Route::patch('/order-log/{orderLog}', [OrderLogController::class, 'update'])->name('order-log.update');
    Route::delete('/order-log/{orderLog}', [OrderLogController::class, 'destroy'])->name('order-log.destroy');
    Route::post('/order-log/bulk-delete', [OrderLogController::class, 'bulkDestroy'])->name('order-log.bulk-destroy');

    // URL Builder
    Route::get('/url-builder', [UrlBuilderController::class, 'index'])->name('url-builder.index');
    Route::post('/url-builder/upload-lookup', [UrlBuilderController::class, 'uploadLookup'])->name('url-builder.upload-lookup');

    // Clients + Invoicing
    Route::get('/clients', [ClientController::class, 'index'])->name('clients.index');
    Route::get('/clients/create', [ClientController::class, 'create'])->name('clients.create');
    Route::post('/clients', [ClientController::class, 'store'])->name('clients.store');
    Route::get('/clients/{client}', [ClientController::class, 'show'])->name('clients.show');
    Route::get('/clients/{client}/edit', [ClientController::class, 'edit'])->name('clients.edit');
    Route::patch('/clients/{client}', [ClientController::class, 'update'])->name('clients.update');
    Route::delete('/clients/{client}', [ClientController::class, 'destroy'])->name('clients.destroy');

    // Karen List
    Route::get('/karens', [KarenController::class, 'index'])->name('karens.index');
    Route::post('/karens', [KarenController::class, 'store'])->name('karens.store');
    Route::patch('/karens/{karen}', [KarenController::class, 'update'])->name('karens.update');
    Route::delete('/karens/{karen}', [KarenController::class, 'destroy'])->name('karens.destroy');

    Route::get('/invoicing', [InvoiceController::class, 'index'])->name('invoicing.index');
    Route::get('/invoicing/create', [InvoiceController::class, 'create'])->name('invoicing.create');
    Route::post('/invoicing', [InvoiceController::class, 'store'])->name('invoicing.store');
    Route::get('/invoices/{invoice}/edit', [InvoiceController::class, 'edit'])->name('invoices.edit');
    Route::patch('/invoices/{invoice}', [InvoiceController::class, 'update'])->name('invoices.update');
    Route::get('/invoices/{invoice}/pdf', [InvoiceController::class, 'downloadPdf'])->name('invoices.pdf');
    Route::post('/invoices/{invoice}/resend', [InvoiceController::class, 'resend'])->name('invoices.resend');
    Route::post('/invoices/{invoice}/send', [InvoiceController::class, 'send'])->name('invoices.send');
    Route::post('/invoices/{invoice}/mark-paid', [InvoiceController::class, 'markPaid'])->name('invoices.mark-paid');
    Route::post('/invoices/{invoice}/mark-outstanding', [InvoiceController::class, 'markOutstanding'])->name('invoices.mark-outstanding');
    Route::post('/invoices/{invoice}/void', [InvoiceController::class, 'void'])->name('invoices.void');
    Route::delete('/invoices/{invoice}', [InvoiceController::class, 'destroy'])->name('invoices.destroy');

    Route::get('/woo-orders', fn () => redirect()->route('order-log.index'))->name('woo-orders.index');
    Route::get('/woo-orders/{id}', [WooOrderController::class, 'show'])->name('woo-orders.show')->whereNumber('id');
    Route::post('/woo-orders/{id}/refund', [WooOrderController::class, 'refund'])->name('woo-orders.refund')->whereNumber('id');
    Route::post('/woo-orders/{id}/resend-email', [WooOrderController::class, 'resendEmail'])->name('woo-orders.resend-email')->whereNumber('id');
    Route::get('/woo-orders/{id}/invoice-pdf', [WooOrderController::class, 'invoicePdf'])->name('woo-orders.invoice-pdf')->whereNumber('id');

    // Read Credits (Notes-Only packages)
    Route::get('/read-credits', [ReadCreditController::class, 'index'])->name('read-credits.index');
    Route::get('/read-credits/create', [ReadCreditController::class, 'create'])->name('read-credits.create');
    Route::post('/read-credits', [ReadCreditController::class, 'store'])->name('read-credits.store');
    Route::get('/read-credits/{package}/edit', [ReadCreditController::class, 'edit'])->name('read-credits.edit');
    Route::patch('/read-credits/{package}', [ReadCreditController::class, 'update'])->name('read-credits.update');

    // Budget orders (admin/editor)
    Route::get('/budget-orders', [BudgetOrderController::class, 'index'])->name('budget-orders.index');
    Route::get('/budget-orders/{budgetOrder}', [BudgetOrderController::class, 'show'])->name('budget-orders.show');
    Route::get('/budget-orders/{budgetOrder}/download-pdf', [BudgetOrderController::class, 'downloadPdf'])->name('budget-orders.download-pdf');
    Route::get('/budget-orders/{budgetOrder}/download-xlsx', [BudgetOrderController::class, 'downloadXlsx'])->name('budget-orders.download-xlsx');
    Route::post('/budget-orders/{budgetOrder}/regenerate', [BudgetOrderController::class, 'regenerate'])->name('budget-orders.regenerate');
    Route::post('/budget-orders/bulk-delete', [BudgetOrderController::class, 'bulkDestroy'])->name('budget-orders.bulk-destroy');

    // Script Registrations (admin/editor)
    Route::get('/script-registrations', [ScriptRegistrationController::class, 'index'])->name('script-registrations.index');
    Route::get('/script-registrations/{script_registration}', [ScriptRegistrationController::class, 'show'])->name('script-registrations.show');
    Route::post('/script-registrations/{script_registration}/regenerate', [ScriptRegistrationController::class, 'regenerateCertificate'])->name('script-registrations.regenerate');
    Route::get('/script-registrations/{script_registration}/download', [ScriptRegistrationController::class, 'downloadCertificate'])->name('script-registrations.download');
    Route::get('/script-registrations/{script_registration}/download-script', [ScriptRegistrationController::class, 'downloadScript'])->name('script-registrations.download-script');
    Route::post('/script-registrations/{script_registration}/regenerate-token', [ScriptRegistrationController::class, 'regenerateToken'])->name('script-registrations.regenerate-token');
    Route::delete('/script-registrations/{script_registration}', [ScriptRegistrationController::class, 'destroy'])->name('script-registrations.destroy');
    Route::post('/script-registrations/bulk-delete', [ScriptRegistrationController::class, 'bulkDestroy'])->name('script-registrations.bulk-destroy');
    Route::get('/script-registrations-test', [ScriptRegistrationController::class, 'testForm'])->name('script-registrations.test');
    Route::post('/script-registrations-test', [ScriptRegistrationController::class, 'testRun'])->name('script-registrations.test.run');

    Route::get('/revenue', [RevenueController::class, 'index'])->name('revenue.index')->middleware('role:admin');
    Route::get('/revenue/by-customer', [RevenueController::class, 'byCustomer'])->name('revenue.by-customer')->middleware('role:admin');
    Route::get('/payroll', [PayrollController::class, 'index'])->name('payroll.index')->middleware('role:admin');
    Route::get('/payroll/export-1099', [PayrollController::class, 'export1099'])->name('payroll.export-1099')->middleware('role:admin');
    Route::patch('/payroll/schedule', [PayoutScheduleController::class, 'update'])->name('payroll.schedule.update')->middleware('role:admin');
    Route::patch('/payroll/schedule/override', [PayoutScheduleController::class, 'setOverride'])->name('payroll.schedule.override')->middleware('role:admin');
    Route::get('/reader-earnings', [ReaderEarningsController::class, 'index'])->name('reader-earnings.index');
    Route::get('/editor-earnings', [EditorEarningsController::class, 'index'])->name('editor-earnings.index');
    Route::get('/statistics', [StatisticsController::class, 'index'])->name('statistics.index')->middleware('role:admin');
    Route::post('/reader-pay/{reader}/mark-paid', [ReaderPayController::class, 'markPaid'])->name('reader-pay.mark-paid');
    Route::post('/reader-pay/{reader}/clear-unpaid', [ReaderPayController::class, 'clearUnpaidBatch'])->name('reader-pay.clear-unpaid');
    Route::post('/reader-pay/{reader}/remove-batch', [ReaderPayController::class, 'removeHistoryBatch'])->name('reader-pay.remove-batch');
    Route::post('/reader-pay/{reader}/mark-unpaid', [ReaderPayController::class, 'markUnpaid'])->name('reader-pay.mark-unpaid');
    Route::post('/reader-pay/{reader}/adjustment', [ReaderPayController::class, 'addAdjustment'])->name('reader-pay.add-adjustment');
    Route::delete('/reader-pay/adjustment/{adjustment}', [ReaderPayController::class, 'deleteAdjustment'])->name('reader-pay.delete-adjustment');
    Route::delete('/reader-pay/assignment/{assignment}', [ReaderPayController::class, 'deleteAssignmentPay'])->name('reader-pay.delete-assignment-pay');

    Route::get('/payments', [PaymentsController::class, 'index'])->name('payments.index');

    Route::get('/admin/editors', [EditorProfileController::class, 'index'])->name('admin.editors.index');
    Route::get('/admin/editors/create', [EditorProfileController::class, 'create'])->name('admin.editors.create');
    Route::post('/admin/editors', [EditorProfileController::class, 'store'])->name('admin.editors.store');
    Route::get('/admin/editors/{user}/edit', [EditorProfileController::class, 'edit'])->name('admin.editors.edit');
    Route::patch('/admin/editors/{user}', [EditorProfileController::class, 'update'])->name('admin.editors.update');
    Route::patch('/admin/editors/{user}/rates', [EditorProfileController::class, 'updateRates'])->name('admin.editors.updateRates');
    Route::patch('/admin/editors/{user}/refresh-interval', [EditorProfileController::class, 'updateRefreshInterval'])->name('admin.editors.updateRefreshInterval');
    Route::patch('/admin/editors/{user}/commissions', [EditorProfileController::class, 'saveCommissions'])->name('admin.editors.commissions');
    Route::patch('/admin/editors/{user}/video-consulting-rates', [EditorProfileController::class, 'updateVideoConsultingRates'])->name('admin.editors.updateVideoConsultingRates');
    Route::patch('/admin/editors/{user}/video-consulting-availability', [EditorProfileController::class, 'updateVideoConsultingAvailability'])->name('admin.editors.updateVideoConsultingAvailability');
    Route::post('/admin/editors/{user}/video-consulting-availability/blackouts', [EditorProfileController::class, 'storeVideoConsultingBlackout'])->name('admin.editors.videoConsultingAvailability.blackouts.store');
    Route::patch('/admin/editors/{user}/video-consulting-availability/holidays', [EditorProfileController::class, 'updateVideoConsultingHolidays'])->name('admin.editors.videoConsultingAvailability.holidays.update');
    Route::delete('/admin/editors/{user}', [EditorProfileController::class, 'destroy'])->name('admin.editors.destroy');

    Route::post('/editor-pay/{editor}/mark-paid', [EditorPayController::class, 'markPaid'])->name('editor-pay.mark-paid');
    Route::post('/editor-pay/{editor}/clear-unpaid', [EditorPayController::class, 'clearUnpaidBatch'])->name('editor-pay.clear-unpaid');
    Route::post('/editor-pay/{editor}/mark-unpaid', [EditorPayController::class, 'markUnpaid'])->name('editor-pay.mark-unpaid');
    Route::post('/editor-pay/{editor}/adjustment', [EditorPayController::class, 'addAdjustment'])->name('editor-pay.add-adjustment');
    Route::delete('/editor-pay/adjustment/{adjustment}', [EditorPayController::class, 'deleteAdjustment'])->name('editor-pay.delete-adjustment');
    Route::patch('/editor-pay/order/{order}/commission', [EditorPayController::class, 'updateCommission'])->name('editor-pay.update-commission');
    Route::delete('/editor-pay/order/{order}/commission', [EditorPayController::class, 'deleteCommission'])->name('editor-pay.delete-commission');
    Route::delete('/editor-pay/{editor}/history/{date}', [EditorPayController::class, 'deleteHistoryBatch'])->name('editor-pay.delete-history-batch');
    Route::delete('/editor-pay/{editor}/history', [EditorPayController::class, 'deleteAllHistory'])->name('editor-pay.delete-all-history');

    Route::get('/editor-payments', [EditorPaymentsController::class, 'index'])->name('editor-payments.index');

    Route::middleware('role:admin')->group(function () {
        Route::get('/admin/permissions', [PermissionsController::class, 'index'])->name('admin.permissions');
        Route::post('/admin/permissions', [PermissionsController::class, 'update'])->name('admin.permissions.update');

        Route::get('/admin/filenames', [FilenamesController::class, 'index'])->name('admin.filenames');
        Route::patch('/admin/filenames', [FilenamesController::class, 'update'])->name('admin.filenames.update');

        Route::get('/admin/helpscout-webhook-logs', [HelpScoutWebhookLogController::class, 'index'])->name('admin.helpscout-webhook-logs');
    });

    // --- Admin Drive connection test (dev utility — admin/editor only) ---
    Route::get('/admin/drive-test', function () {
        abort_unless(auth()->user()->isAdminOrEditor(), 403);
        return view('admin.drive-test');
    })->name('admin.drive-test');

    Route::post('/admin/drive-test', function (\Illuminate\Http\Request $request, \App\Services\GoogleDriveService $drive) {
        abort_unless(auth()->user()->isAdminOrEditor(), 403);
        $request->validate(['script' => 'required|file|mimes:pdf|max:51200']);
        $fileId   = $drive->uploadScript('drive-test', $request->file('script')->getPathname());
        $viewLink = $drive->viewLink($fileId);
        $dlUrl    = $drive->downloadUrl($fileId);
        return back()->with(compact('fileId', 'viewLink', 'dlUrl'));
    })->name('admin.drive-test.post');

    // --- Marketing (admin only) ---
    Route::prefix('marketing')->name('marketing.')->group(function () {
        // Partner link monitor
        Route::get('/partner-sites',                               [PartnerSiteController::class, 'index'])->name('partner-sites.index');
        Route::post('/partner-sites',                              [PartnerSiteController::class, 'store'])->name('partner-sites.store');
        Route::patch('/partner-sites/form-settings',               [PartnerSiteController::class, 'updateFormSettings'])->name('partner-sites.form-settings');
        Route::patch('/partner-sites/{partnerSite}',               [PartnerSiteController::class, 'update'])->name('partner-sites.update');
        Route::delete('/partner-sites/{partnerSite}',              [PartnerSiteController::class, 'destroy'])->name('partner-sites.destroy');
        Route::post('/partner-sites/{partnerSite}/check-now',      [PartnerSiteController::class, 'checkNow'])->name('partner-sites.check-now');
        Route::post('/partner-sites/{partnerSite}/toggle-active',  [PartnerSiteController::class, 'toggleActive'])->name('partner-sites.toggle-active');
        Route::get('/partner-sites/{partnerSite}/history',         [PartnerSiteController::class, 'history'])->name('partner-sites.history');
    });
});

require __DIR__.'/auth.php';
