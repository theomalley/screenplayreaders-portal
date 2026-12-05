<?php

// v1.23 — 2026-12-05 | Switch Assignment Delay's lookback window from hours to minutes — see
//                      database/migrations/2026_12_05_000001_convert_assignment_delay_to_minutes.php.
// v1.22 — 2026-12-04 | Add ASSIGNMENT_DELAY_DEFAULTS and getAssignmentDelaySettings() —
//                      admin-configurable on/off, lookback window (hours), and rush-exemption
//                      toggle for App\Services\AssignmentDelayService. Tier rows (completed-count
//                      threshold -> delay hours) live in their own assignment_delay_tiers table,
//                      not here, since they're list-shaped (mirrors video_consulting_durations).
// v1.21 — 2026-11-15 | Add VIDEO_CONSULTING_LEAD_HOURS_DEFAULTS and
//                      getVideoConsultingLeadHoursBounds() — admin-configurable min/max for how
//                      much lead time a reader can require before their first bookable slot.
// v1.20 — 2026-11-11 | Add CALL_PAGE_DEFAULTS and getCallPageSettings() — admin-editable
//                      heading/consent/not-ready text + logo for the video-consulting call page
//                      (customer-facing call-public.blade.php and the shared call-details
//                      partial), set via the theme's Tools -> SR Video Consulting page.
// v1.19 — 2026-07-17 | Add 'editor' to ORDER_LOG_COLUMNS and default_editor_id setting for
//                      multi-editor commission attribution.
// v1.18 — 2026-07-17 | Add retailPricesForForms()/setRetailPrice() — admin-editable retail price
//                      (what customers are charged) alongside each of the 14 core rate rows.
// v1.17 — 2026-07-12 | Add rateShortcodesForForms()/setRateShortcode() — admin-editable [[shortcode]]
//                      token names for the 14 core rate rows, decoupled from their stable DB keys.
// v1.16 — 2026-07-11 | Add TIER2_RELEASE_HOURS_DEFAULT and getTier2ReleaseHours() — admin-configurable
//                      hours before an unaccepted tier-1 assignment also opens to tier-2 readers.
// v1.15 — 2026-07-11 | Add RATE_LABELS and rateLabelsForForms()/setRateLabel() — admin-editable
//                      label text for the 14 core rate rows, alongside their existing values.
// v1.14 — 2026-06-23 | Add DISCOUNT_COUPON_DEFAULTS and getDiscountCouponSettings() — admin-configurable
//                      post-coverage discount coupon: type, amount, duration, product restrictions,
//                      usage limits, and description.
// v1.13 — 2026-06-23 | Add ORDER_LOG_COLUMNS and getOrderLogEditorSettings() for admin-configurable
//                      editor visibility: hide $0 / woo / invoice orders, block by product ID,
//                      and per-column visibility in the unified order log.
// v1.12 — 2026-06-15 | Add NOTIFICATION_HISTORY_RETENTION_DEFAULT and
//                      getNotificationHistoryRetentionDays() — admin-configurable expiry
//                      for Notification History rows (0 = never expire).
// v1.11 — 2026-06-15 | Add BLOCKED_READERS_DEFAULTS and getBlockedReaderLimits() — admin-configurable
//                      cap on how many readers a customer can block per order, exposed to the
//                      WordPress upload form via /api/upload-settings.
// v1.10 — 2026-06-12 | COMPLETION_DRAFT_DEFAULT: replace manual coupon placeholder with
//                      {{woodiscountcode}} — auto-filled by the portal-generated coupon.
// v1.9 — 2026-06-12 | Add getTestHelpscoutConversationId()/setTestHelpscoutConversationId() — admin-configurable sandbox ticket for draft testing
// v1.8 — 2026-06-12 | Add COMPLETION_DRAFT_DEFAULT and getCompletionDraftBody() for admin-editable QC completion email
// v1.7 — 2026-06-10 | Add WATERMARK_DEFAULTS and getWatermarkSettings() for admin-configurable reader download watermark
// v1.6 — 2026-06-07 | Add PAY_PERIOD_DEFAULTS and getPayPeriod() for explicit period start/end configuration
// v1.5 — 2026-06-03 | Add WORD_COUNT_DEFAULTS and getWordCounts() for admin-configurable coverage word count minimums
// v1.4 — 2026-06-02 | Add PAYOUT_SCHEDULE_DEFAULTS and getPayoutSchedule() for admin-configurable payout schedule
// v1.3 — 2026-05-30 | Add EMAIL_NOTIFICATION_DEFAULTS and getEmailNotificationTexts()
// v1.2 — 2026-05-28 | Add getAppTimezone() for admin-configurable display timezone
// v1.1 — 2026-05-27 | Add AGE_THRESHOLD_DEFAULTS and getAgeThresholds() for per-type age colours
// v1.0 — 2026-05-17 | Key/value settings store; ratesForForms() shapes rates for JS

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    protected $fillable = ['key', 'value'];

    /** All rate keys with their hardcoded defaults (fallback if row is missing). */
    public const RATE_DEFAULTS = [
        'rate_sr_script_coverage'   => 70.00,
        'rate_sr_notes_only'        => 55.00,
        'rate_sr_short'             => 55.00,
        'rate_sr_deep_dive'         => 215.00,
        'rate_sr_budget'            => 55.00,
        'rate_sr_oversized_121_160' => 15.00,
        'rate_sr_rush'              => 50.00,
        'rate_sr_request'           => 40.00,
        'rate_sr_proofreading'      => 100.00,
        'rate_wd_coverage'          => 60.00,
        'rate_wd_development_notes' => 120.00,
        'rate_wd_oversized_121_160' => 15.00,
        'rate_wd_rush'              => 25.00,
        'rate_wd_request'           => 15.00,
    ];

    /**
     * Returns all rates as floats, keyed by their DB key (rate_sr_*, rate_wd_*).
     * Falls back to RATE_DEFAULTS for any missing row.
     */
    public static function ratesForForms(): array
    {
        $stored = static::whereIn('key', array_keys(self::RATE_DEFAULTS))
            ->pluck('value', 'key')
            ->toArray();

        $rates = [];
        foreach (self::RATE_DEFAULTS as $key => $default) {
            $rates[$key] = isset($stored[$key]) ? (float) $stored[$key] : $default;
        }

        return $rates;
    }

    /** Default label text for each core rate row, keyed by the same DB key as RATE_DEFAULTS. */
    public const RATE_LABELS = [
        'rate_sr_script_coverage'   => 'Script Coverage',
        'rate_sr_notes_only'        => 'Notes-Only Coverage',
        'rate_sr_short'             => 'Short Coverage',
        'rate_sr_deep_dive'         => 'Advanced Script Coverage',
        'rate_sr_budget'            => 'Budget Script Coverage',
        'rate_sr_oversized_121_160' => 'Oversized (121–160 pages)',
        'rate_sr_rush'              => 'Rush (24h turnaround)',
        'rate_sr_request'           => 'Reader Request',
        'rate_sr_proofreading'      => 'Proofreading',
        'rate_wd_coverage'          => 'Coverage',
        'rate_wd_development_notes' => 'Development Notes',
        'rate_wd_oversized_121_160' => 'Oversized (121–160 pages)',
        'rate_wd_rush'              => 'Rush (24h turnaround)',
        'rate_wd_request'           => 'Reader Request',
    ];

    /**
     * Returns label text for all core rate rows, keyed by their DB key.
     * Falls back to RATE_LABELS for any missing row.
     */
    public static function rateLabelsForForms(): array
    {
        $stored = static::whereIn('key', array_map(fn ($k) => "rate_label_{$k}", array_keys(self::RATE_LABELS)))
            ->pluck('value', 'key');

        $labels = [];
        foreach (self::RATE_LABELS as $key => $default) {
            $labels[$key] = $stored["rate_label_{$key}"] ?? $default;
        }

        return $labels;
    }

    public static function setRateLabel(string $key, string $label): void
    {
        static::updateOrCreate(['key' => "rate_label_{$key}"], ['value' => $label]);
    }

    /**
     * Returns the [[shortcode]] token name used in the Reader Manual for each core rate row,
     * keyed by their DB key. Defaults to the key itself (matching legacy behavior) until an
     * admin renames it via the Ratebook page — kept separate from the DB key so renaming a
     * shortcode never touches the stable key used everywhere else (pay computation, storage).
     */
    public static function rateShortcodesForForms(): array
    {
        $stored = static::whereIn('key', array_map(fn ($k) => "rate_shortcode_{$k}", array_keys(self::RATE_DEFAULTS)))
            ->pluck('value', 'key');

        $shortcodes = [];
        foreach (array_keys(self::RATE_DEFAULTS) as $key) {
            $shortcodes[$key] = $stored["rate_shortcode_{$key}"] ?? $key;
        }

        return $shortcodes;
    }

    public static function setRateShortcode(string $key, string $shortcode): void
    {
        static::updateOrCreate(['key' => "rate_shortcode_{$key}"], ['value' => $shortcode]);
    }

    /**
     * Returns the admin-entered retail price (what customers are charged) for each of the 14
     * core rate rows, keyed by the same DB key as RATE_DEFAULTS. Free text, not a number — e.g.
     * "159" or "97/149/197" for a row priced by reader count. Null for any row never set, so
     * the form shows blank rather than a misleading default.
     */
    public static function retailPricesForForms(): array
    {
        $keys   = array_keys(self::RATE_DEFAULTS);
        $stored = static::whereIn('key', array_map(fn ($k) => "retail_price_{$k}", $keys))
            ->pluck('value', 'key');

        $prices = [];
        foreach ($keys as $key) {
            $value = $stored["retail_price_{$key}"] ?? null;
            $prices[$key] = ($value !== null && $value !== '') ? $value : null;
        }

        return $prices;
    }

    public static function setRetailPrice(string $key, ?string $value): void
    {
        static::updateOrCreate(['key' => "retail_price_{$key}"], ['value' => $value ?? '']);
    }

    /** Assignment types that have configurable age-colour thresholds. */
    public const AGE_THRESHOLD_TYPES = [
        'script_coverage' => 'Script Coverage',
        'notes_only'      => 'Notes-Only',
        'deep_dive'       => 'Advanced Script Coverage',
        'short'           => 'Short',
        'budget'          => 'Budget',
        'formatting'      => 'Formatting',
        'proofreading'    => 'Proofreading',
    ];

    /** Default thresholds (hours) — yellow / orange / red. */
    public const AGE_THRESHOLD_DEFAULTS = ['yellow' => 96, 'orange' => 192, 'red' => 336];

    /**
     * Returns age-colour thresholds keyed by assignment type.
     * Falls back to AGE_THRESHOLD_DEFAULTS for any missing setting.
     */
    public static function getAgeThresholds(): array
    {
        $keys = [];
        foreach (array_keys(self::AGE_THRESHOLD_TYPES) as $type) {
            foreach (['yellow', 'orange', 'red'] as $band) {
                $keys[] = "age_{$band}_{$type}";
            }
        }

        $stored = static::whereIn('key', $keys)->pluck('value', 'key');

        $result = [];
        foreach (array_keys(self::AGE_THRESHOLD_TYPES) as $type) {
            $result[$type] = [
                'yellow' => (int) ($stored["age_yellow_{$type}"] ?? self::AGE_THRESHOLD_DEFAULTS['yellow']),
                'orange' => (int) ($stored["age_orange_{$type}"] ?? self::AGE_THRESHOLD_DEFAULTS['orange']),
                'red'    => (int) ($stored["age_red_{$type}"]    ?? self::AGE_THRESHOLD_DEFAULTS['red']),
            ];
        }

        return $result;
    }

    public static function getAppTimezone(): string
    {
        return static::where('key', 'app_timezone')->value('value') ?? config('app.timezone', 'UTC');
    }

    public static function getValue(string $key, mixed $default = null): mixed
    {
        return static::where('key', $key)->value('value') ?? $default;
    }

    public static function setValue(string $key, mixed $value): void
    {
        static::updateOrCreate(['key' => $key], ['value' => (string) $value]);
    }

    /** Default QC saved replies seeded from the 23 reader rules. */
    public const QC_SAVED_REPLY_DEFAULTS = [
        ['name' => 'Missing actionable feedback',  'body' => 'Your feedback needs to be more actionable, insightful, and constructive. Please ensure every note gives the writer something specific they can do to improve the script.'],
        ['name' => 'Skimming detected',             'body' => 'It appears the script may not have been read carefully. Please re-read the script in full before revising your coverage.'],
        ['name' => 'No examples or suggestions',   'body' => 'When you criticize an element of the script, please cite a specific example from the script to illustrate your point, and provide a specific, actionable suggestion on how to fix it.'],
        ['name' => 'Too much formatting talk',      'body' => 'You wrote too many words discussing the script\'s presentation, format, spelling, grammar, or punctuation. Mention it briefly, cite one or two examples with page numbers, and move on.'],
        ['name' => 'Missing positives at top',      'body' => 'Please open your feedback with at least three specific examples of where the script goes right. This helps the writer more readily process the criticism that follows.'],
        ['name' => 'Feedback not actionable',       'body' => 'Please make sure your feedback includes specific, actionable things the writer can do to fix the script.'],
        ['name' => 'Padding or filler',             'body' => 'Your coverage contains padding or filler — words and phrases that don\'t help the writer. Please trim unnecessary language and use contractions where natural (they\'re, it\'ll, there\'s, etc.).'],
        ['name' => 'Bias showing',                  'body' => 'Please avoid expressing political, cultural, or religious bias. If a story element is problematic, frame it as a strategic note — e.g., that some readers or gatekeepers may take offense — rather than as a personal judgment.'],
        ['name' => 'Fact-nitpicking',               'body' => 'Please avoid nitpicking on facts and trivia. Focus on the craft elements that affect the story.'],
        ['name' => 'Needs more creativity',         'body' => 'Please be more creative in your suggestions. Analysis can feel cold without a few imaginative alternatives for the writer to consider.'],
        ['name' => 'Could reference more films',    'body' => 'Feel free to reference other films or draw on your knowledge of cinema. Framing your expertise helps the client better understand your feedback.'],
        ['name' => 'Recycled text suspected',       'body' => 'Please do not reuse or repurpose any text from other notes or coverage, even if the feedback seems applicable to this script.'],
        ['name' => 'Too much writer address',       'body' => 'You addressed the writer a bit too directly or frequently. Keep encouragement and educational asides to a minimum, and focus on specific, actionable craft notes.'],
        ['name' => 'Unprofessional tone',           'body' => 'Please avoid sarcasm, condescension, or any non-professional tone throughout your coverage.'],
        ['name' => 'Plot recap in feedback',        'body' => 'The feedback section should not rehash the plot summary. Please focus on craft notes rather than retelling the story.'],
        ['name' => 'Bold assumptions',              'body' => 'Please avoid making assumptions or bold judgment calls about marketability or commercial prospects (e.g., "There\'s no way Netflix will buy this.").'],
        ['name' => 'Loaded language',               'body' => 'Please avoid emotionally loaded words and phrases (e.g., messy, convoluted, boring, terrible, fails, muddled, lame). Keep your language neutral and professional.'],
        ['name' => 'Spelling/grammar errors',       'body' => 'Please review and correct your spelling, grammar, usage, and punctuation — it should be 100% correct before resubmitting.'],
        ['name' => 'Run-on paragraphs',             'body' => 'Please break up your paragraphs and run-on sentences so the coverage is easier to read.'],
        ['name' => 'Missing paragraph breaks',      'body' => 'Please hit Enter twice between paragraphs when using the online Reader Assignment Form.'],
        ['name' => 'All-caps emphasis',             'body' => 'Please avoid using all caps to emphasize words (e.g., "RIDICULOUSLY unbelievable"). Use other phrasing instead.'],
        ['name' => 'Unhelpful content',             'body' => 'Please review your coverage with the client in mind. If you can\'t imagine a word, phrase, or line helping the writer, please modify or remove it.'],
        ['name' => 'AI usage suspected',            'body' => 'Please do not use AI or LLM tools to compose any part of your coverage, including synopsis, logline, comments, or notes.'],
    ];

    public const EMAIL_NOTIFICATION_DEFAULTS = [
        'email_notif_subject_new'         => 'New Assignment Available',
        'email_notif_subject_rush'        => 'Rush Assignment Available',
        'email_notif_subject_request'     => 'Reader Request',
        'email_notif_subject_rush_request'=> 'Rush Reader Request',
        'email_notif_header_new'          => 'New Assignment Available',
        'email_notif_header_rush'         => 'Rush Assignment Available',
        'email_notif_header_request'      => 'Reader Request',
        'email_notif_header_rush_request' => 'Rush Reader Request',
        'email_notif_body_new'            => 'This assignment has been added to the assignments list. First reader to accept it gets it.',
        'email_notif_body_request'        => 'You have been specifically requested for this assignment. Head to the portal to accept it -- it may be opened to other readers if not claimed promptly.',
    ];

    public static function getEmailNotificationTexts(): array
    {
        $keys   = array_keys(self::EMAIL_NOTIFICATION_DEFAULTS);
        $stored = static::whereIn('key', $keys)->pluck('value', 'key');

        $result = [];
        foreach (self::EMAIL_NOTIFICATION_DEFAULTS as $key => $default) {
            $result[$key] = $stored[$key] ?? $default;
        }

        return $result;
    }

    /** Video-consulting call page content — consumed by VideoConsultingCallController's views. */
    public const CALL_PAGE_DEFAULTS = [
        'call_page_heading'        => 'Your Upcoming Call',
        'call_page_consent_text'   => "This call may be recorded for quality purposes with both parties' consent, obtained at booking.",
        'call_page_not_ready_text' => "Your room isn't set up yet — check back closer to your call time.",
        'call_page_logo_url'       => '',
    ];

    public static function getCallPageSettings(): array
    {
        $keys   = array_keys(self::CALL_PAGE_DEFAULTS);
        $stored = static::whereIn('key', $keys)->pluck('value', 'key');

        $result = [];
        foreach (self::CALL_PAGE_DEFAULTS as $key => $default) {
            $result[$key] = $stored[$key] ?? $default;
        }

        return $result;
    }

    /** Payout schedule defaults. day: 0=Sun … 6=Sat. time: HH:MM (America/Los_Angeles). */
    public const PAYOUT_SCHEDULE_DEFAULTS = [
        'payout_frequency' => 'weekly',
        'payout_day'       => '6',
        'payout_time'      => '08:00',
    ];

    /**
     * Pay period window defaults. start = when a new period opens; end = when it closes.
     * Default: opens Saturday 8:00 AM, closes Saturday 7:00 AM (one hour before next opening).
     * day values: 0=Sun … 6=Sat. time: HH:MM (America/Los_Angeles).
     */
    public const PAY_PERIOD_DEFAULTS = [
        'period_start_day'  => '6',
        'period_start_time' => '08:00',
        'period_end_day'    => '6',
        'period_end_time'   => '07:00',
    ];

    /**
     * Returns the full payout schedule config, merging stored values with defaults.
     * Also returns override date and biweekly anchor (both nullable).
     */
    public static function getPayoutSchedule(): array
    {
        $keys   = array_keys(self::PAYOUT_SCHEDULE_DEFAULTS);
        $keys[] = 'payout_next_override';
        $keys[] = 'payout_biweekly_anchor';

        $stored = static::whereIn('key', $keys)->pluck('value', 'key');

        return [
            'frequency' => $stored['payout_frequency'] ?? self::PAYOUT_SCHEDULE_DEFAULTS['payout_frequency'],
            'day'       => (int) ($stored['payout_day'] ?? self::PAYOUT_SCHEDULE_DEFAULTS['payout_day']),
            'time'      => $stored['payout_time']      ?? self::PAYOUT_SCHEDULE_DEFAULTS['payout_time'],
            'override'  => ($stored['payout_next_override']  ?? '') ?: null,
            'anchor'    => ($stored['payout_biweekly_anchor'] ?? '') ?: null,
        ];
    }

    /**
     * Returns the pay period window config (start day/time, end day/time).
     * Merges stored DB values with PAY_PERIOD_DEFAULTS.
     */
    public static function getPayPeriod(): array
    {
        $keys   = array_keys(self::PAY_PERIOD_DEFAULTS);
        $stored = static::whereIn('key', $keys)->pluck('value', 'key');

        return [
            'start_day'  => (int) ($stored['period_start_day']  ?? self::PAY_PERIOD_DEFAULTS['period_start_day']),
            'start_time' => $stored['period_start_time'] ?? self::PAY_PERIOD_DEFAULTS['period_start_time'],
            'end_day'    => (int) ($stored['period_end_day']    ?? self::PAY_PERIOD_DEFAULTS['period_end_day']),
            'end_time'   => $stored['period_end_time']   ?? self::PAY_PERIOD_DEFAULTS['period_end_time'],
        ];
    }

    /** Default minimum word counts for coverage fields. 0 = no minimum. */
    public const WORD_COUNT_DEFAULTS = [
        'wc_enabled'                     => 1,
        // SR fields
        'wc_sr_logline'                  => 0,
        'wc_sr_synopsis'                 => 600,
        'wc_sr_notes_script_coverage'    => 1200,
        'wc_sr_notes_notes_only'         => 0,
        'wc_sr_notes_short'              => 600,
        'wc_sr_notes_deep_dive'          => 4100,
        'wc_sr_notes_budget'             => 150,
        'wc_sr_notes_book'               => 4100,
        // WD fields
        'wc_wd_logline'                  => 0,
        'wc_wd_synopsis'                 => 450,
        'wc_wd_notes_coverage'           => 1200,
        'wc_wd_notes_development_notes'  => 3700,
    ];

    /**
     * Returns all word count settings as integers, keyed by their DB key.
     * Falls back to WORD_COUNT_DEFAULTS for any missing row.
     */
    public static function getWordCounts(): array
    {
        $keys   = array_keys(self::WORD_COUNT_DEFAULTS);
        $stored = static::whereIn('key', $keys)->pluck('value', 'key');

        $result = [];
        foreach (self::WORD_COUNT_DEFAULTS as $key => $default) {
            $result[$key] = isset($stored[$key]) ? (int) $stored[$key] : (int) $default;
        }

        return $result;
    }

    /** Reader-download watermark: which fields appear, plus an optional custom text. */
    public const WATERMARK_DEFAULTS = [
        'watermark_show_name'     => 1,
        'watermark_show_order'    => 1,
        'watermark_show_datetime' => 1,
        'watermark_show_ref'      => 1,
        'watermark_custom_text'   => '',
    ];

    /**
     * Returns watermark field toggles (booleans) plus the custom text string.
     * Falls back to WATERMARK_DEFAULTS for any missing row.
     */
    public static function getWatermarkSettings(): array
    {
        $keys   = array_keys(self::WATERMARK_DEFAULTS);
        $stored = static::whereIn('key', $keys)->pluck('value', 'key');

        $result = [];
        foreach (self::WATERMARK_DEFAULTS as $key => $default) {
            $result[$key] = $key === 'watermark_custom_text'
                ? ($stored[$key] ?? $default)
                : (bool) ($stored[$key] ?? $default);
        }

        return $result;
    }

    public static function getSavedReplies(): array
    {
        $raw = static::where('key', 'qc_saved_replies')->value('value');
        if ($raw) {
            $decoded = json_decode($raw, true);
            if (is_array($decoded) && count($decoded) > 0) {
                return $decoded;
            }
        }
        return self::QC_SAVED_REPLY_DEFAULTS;
    }

    public static function setSavedReplies(array $replies): void
    {
        static::updateOrCreate(['key' => 'qc_saved_replies'], ['value' => json_encode(array_values($replies))]);
    }

    /** Default HelpScout conversation ID used for "send test draft" — a sandbox ticket, never a real customer. */
    public const TEST_HELPSCOUT_CONVERSATION_ID_DEFAULT = '3332476826';

    public static function getTestHelpscoutConversationId(): string
    {
        return static::where('key', 'test_helpscout_conversation_id')->value('value') ?: self::TEST_HELPSCOUT_CONVERSATION_ID_DEFAULT;
    }

    public static function setTestHelpscoutConversationId(string $conversationId): void
    {
        static::updateOrCreate(['key' => 'test_helpscout_conversation_id'], ['value' => $conversationId]);
    }

    /** Default body for the followup response draft sent to customers when a reader answers followup questions. */
    public const FOLLOWUP_RESPONSE_DRAFT_DEFAULT = <<<'HTML'
<p><strong>Your Reader {{reader_initials}} for {{script_title}} has responded to your followup questions:</strong></p>
<blockquote style="border-left:3px solid #ccc;padding-left:1em;margin:1em 0;color:#555;">{{reader_response}}</blockquote>
HTML;

    public static function getFollowupResponseDraftBody(): string
    {
        return static::where('key', 'followup_response_draft_body')->value('value') ?: self::FOLLOWUP_RESPONSE_DRAFT_DEFAULT;
    }

    public static function setFollowupResponseDraftBody(string $body): void
    {
        static::updateOrCreate(['key' => 'followup_response_draft_body'], ['value' => $body]);
    }

    /** Default body for the completion draft sent to customers when coverage is approved. */
    public const COMPLETION_DRAFT_DEFAULT = <<<'HTML'
<p style="margin: 0 0 1em 0;">Hi {%customer.firstName,fallback= %} —</p>
<p style="margin: 0 0 1em 0;">Attached, please find your script coverage.</p>
<p style="margin: 0 0 1em 0;">Thanks sincerely for the opportunity to read and provide feedback on your work. To ask followup questions of your reader, <a href="{{followup_url}}">click here</a>. We're here to help!</p>
<p style="margin: 0 0 1em 0;">Thanks again, {%customer.firstName,fallback= %}.</p>
<p style="margin: 0 0 1em 0;">P.S. If you feel we did a good job, could you take 30 seconds and give us a quick Google Review? We would super appreciate it!</p>
<p style="margin: 0;">P.P.S. Here's a discount code good for $10.00 off your next order: {{woodiscountcode}}. It's only good for 30 days from your order date but it can be stacked with most other discount codes we send if you're on our mailing list.</p>
HTML;

    public static function getCompletionDraftBody(): string
    {
        return static::where('key', 'completion_draft_body')->value('value') ?: self::COMPLETION_DRAFT_DEFAULT;
    }

    public static function setCompletionDraftBody(string $body): void
    {
        static::updateOrCreate(['key' => 'completion_draft_body'], ['value' => $body]);
    }

    /**
     * Max readers a customer can block on the upload form, by order reader-count tier.
     * '1r' applies to single-reader orders, 'multi' applies to 2-reader and 3-reader orders.
     */
    public const BLOCKED_READERS_DEFAULTS = [
        'max_blockable_1r'    => 2,
        'max_blockable_multi' => 1,
    ];

    /**
     * Returns the configured block-reader caps, falling back to BLOCKED_READERS_DEFAULTS
     * for any missing row. Consumed directly by the settings page and via
     * Api\UploadSettingsController for the WordPress upload form.
     */
    public static function getBlockedReaderLimits(): array
    {
        $keys   = array_keys(self::BLOCKED_READERS_DEFAULTS);
        $stored = static::whereIn('key', $keys)->pluck('value', 'key');

        $result = [];
        foreach (self::BLOCKED_READERS_DEFAULTS as $key => $default) {
            $result[$key] = isset($stored[$key]) ? (int) $stored[$key] : (int) $default;
        }

        return $result;
    }

    /** Days after which Notification History rows are pruned. 0 = never expire. */
    public const NOTIFICATION_HISTORY_RETENTION_DEFAULT = 90;

    public static function getNotificationHistoryRetentionDays(): int
    {
        $value = static::where('key', 'notification_history_retention_days')->value('value');

        return $value !== null ? (int) $value : self::NOTIFICATION_HISTORY_RETENTION_DEFAULT;
    }

    /**
     * Admin-configurable bounds for ReaderProfile.video_consulting_min_lead_hours — how much
     * notice a reader can require between a customer ordering a call and the reader's first
     * offered slot. Enforced wherever a reader (or an admin editing a reader) sets that value:
     * VideoConsultingAvailabilityController::update() and
     * ReaderProfileController::updateVideoConsultingAvailability().
     */
    public const VIDEO_CONSULTING_LEAD_HOURS_DEFAULTS = ['min' => 0, 'max' => 336];

    public static function getVideoConsultingLeadHoursBounds(): array
    {
        return [
            'min' => (int) (static::where('key', 'video_consulting_lead_hours_min')->value('value') ?? self::VIDEO_CONSULTING_LEAD_HOURS_DEFAULTS['min']),
            'max' => (int) (static::where('key', 'video_consulting_lead_hours_max')->value('value') ?? self::VIDEO_CONSULTING_LEAD_HOURS_DEFAULTS['max']),
        ];
    }

    /** All possible columns in the unified order log, keyed by slug. */
    public const ORDER_LOG_COLUMNS = [
        'customer_name'     => 'Customer',
        'date'              => 'Date',
        'order_number'      => 'Order #',
        'email'             => 'Email',
        'phone'             => 'Phone',
        'address'           => 'Address',
        'script_title'      => 'Script Title',
        'services'          => 'Services',
        'qty'               => 'Qty',
        'total'             => 'Total',
        'discount'          => 'Discount',
        'cog_reader'        => 'COG Reader',
        'cog_processing'    => 'COG Processing',
        'cog_precommission' => 'Pre-Commission',
        'cog_commission'    => 'Commission',
        'editor'            => 'Editor',
        'cog_total'         => 'COG Total',
        'net_revenue'       => 'Net Revenue',
        'payment_method'    => 'Payment',
        'coupon'            => 'Coupon',
    ];

    /** Post-coverage discount coupon defaults — mirrors the previously hardcoded values. */
    public const DISCOUNT_COUPON_DEFAULTS = [
        'discount_coupon_prefix'             => 'SRZ',
        'discount_coupon_type'               => 'fixed_cart',
        'discount_coupon_amount'             => '10.00',
        'discount_coupon_duration_days'      => 30,
        'discount_coupon_product_ids'        => '',
        'discount_coupon_individual_use'     => 0,
        'discount_coupon_free_shipping'      => 0,
        'discount_coupon_usage_limit'        => 1,
        'discount_coupon_usage_limit_per_user' => 1,
        'discount_coupon_description'        => '$10.00 off your next order',
    ];

    public static function getDiscountCouponSettings(): array
    {
        $keys   = array_keys(self::DISCOUNT_COUPON_DEFAULTS);
        $stored = static::whereIn('key', $keys)->pluck('value', 'key');

        return [
            'discount_coupon_prefix'               => $stored['discount_coupon_prefix'] ?? self::DISCOUNT_COUPON_DEFAULTS['discount_coupon_prefix'],
            'discount_coupon_type'                 => $stored['discount_coupon_type'] ?? self::DISCOUNT_COUPON_DEFAULTS['discount_coupon_type'],
            'discount_coupon_amount'               => $stored['discount_coupon_amount'] ?? self::DISCOUNT_COUPON_DEFAULTS['discount_coupon_amount'],
            'discount_coupon_duration_days'        => (int) ($stored['discount_coupon_duration_days'] ?? self::DISCOUNT_COUPON_DEFAULTS['discount_coupon_duration_days']),
            'discount_coupon_product_ids'          => $stored['discount_coupon_product_ids'] ?? self::DISCOUNT_COUPON_DEFAULTS['discount_coupon_product_ids'],
            'discount_coupon_individual_use'       => (bool) ($stored['discount_coupon_individual_use'] ?? self::DISCOUNT_COUPON_DEFAULTS['discount_coupon_individual_use']),
            'discount_coupon_free_shipping'        => (bool) ($stored['discount_coupon_free_shipping'] ?? self::DISCOUNT_COUPON_DEFAULTS['discount_coupon_free_shipping']),
            'discount_coupon_usage_limit'          => (int) ($stored['discount_coupon_usage_limit'] ?? self::DISCOUNT_COUPON_DEFAULTS['discount_coupon_usage_limit']),
            'discount_coupon_usage_limit_per_user' => (int) ($stored['discount_coupon_usage_limit_per_user'] ?? self::DISCOUNT_COUPON_DEFAULTS['discount_coupon_usage_limit_per_user']),
            'discount_coupon_description'          => $stored['discount_coupon_description'] ?? self::DISCOUNT_COUPON_DEFAULTS['discount_coupon_description'],
        ];
    }

    public const PARTNER_FORM_DEFAULTS = [
        'partner_form_discount_percent'      => '10',
        'partner_form_uptime_threshold'      => '75',
        'partner_form_check_interval_minutes'=> '1440',
        'partner_form_heading'          => 'Link to Screenplay Readers...',
        'partner_form_subheading'       => '...and get a permanent private discount code for {{percent}}% off.',
        'partner_form_copy_url'         => 'https://screenplayreaders.com',
        'partner_form_dofollow_note'    => 'Please make sure your link to screenplayreaders.com is a standard <strong>dofollow</strong> link. Links with <code>rel="nofollow"</code> or <code>rel="sponsored"</code> aren\'t eligible for the partner program.',
        'partner_form_name_label'       => 'Your name or company',
        'partner_form_name_placeholder' => 'e.g. ScriptWriters Weekly',
        'partner_form_url_label'        => 'Page URL containing your link to Screenplay Readers',
        'partner_form_url_placeholder'  => 'https://yoursite.com/resources',
        'partner_form_url_hint'         => 'The specific page where your link to screenplayreaders.com appears.',
        'partner_form_email_label'      => 'Contact Email',
        'partner_form_email_placeholder'=> 'you@yoursite.com',
        'partner_form_notes_label'      => 'Notes',
        'partner_form_notes_placeholder'=> 'Anything you\'d like us to know — where the link is placed, your audience, etc.',
        'partner_form_submit_button'    => 'Get My Coupon Code',
        'partner_form_success_heading'  => 'You\'re all set!',
        'partner_form_success_body'     => 'We\'ll verify your link and activate your coupon shortly.',
        'partner_form_success_coupon'   => 'This code will be good for {{percent}}% off any order at screenplayreaders.com. Share it with your audience!',
    ];

    public static function getPartnerFormSettings(): array
    {
        $keys   = array_keys(self::PARTNER_FORM_DEFAULTS);
        $stored = static::whereIn('key', $keys)->pluck('value', 'key');

        $result = [];
        foreach (self::PARTNER_FORM_DEFAULTS as $key => $default) {
            $result[$key] = $stored[$key] ?? $default;
        }
        return $result;
    }

    public static function getOrderLogEditorSettings(): array
    {
        return [
            'hide_zero_dollar'    => (bool) self::getValue('order_log_editor_hide_zero_dollar', true),
            'hide_woo_orders'     => (bool) self::getValue('order_log_editor_hide_woo_orders', false),
            'hide_invoice_orders' => (bool) self::getValue('order_log_editor_hide_invoice_orders', false),
            'blocked_product_ids' => array_filter(array_map('trim', explode(',', self::getValue('order_log_editor_blocked_product_ids', '')))),
            'hidden_columns'      => json_decode(self::getValue('order_log_editor_hidden_columns', '[]'), true) ?: [],
        ];
    }

    /**
     * Assignment Delay feature defaults — see App\Services\AssignmentDelayService. Tier rows
     * (completed-count threshold -> delay minutes) are not scalar settings; they live in their
     * own assignment_delay_tiers table (App\Models\AssignmentDelayTier).
     */
    public const ASSIGNMENT_DELAY_DEFAULTS = [
        'enabled'          => false,
        'lookback_minutes' => 1440,
        'rush_exempt'      => true,
    ];

    public static function getAssignmentDelaySettings(): array
    {
        return [
            'enabled'          => (bool) self::getValue('assignment_delay_enabled', self::ASSIGNMENT_DELAY_DEFAULTS['enabled']),
            'lookback_minutes' => (int) self::getValue('assignment_delay_lookback_minutes', self::ASSIGNMENT_DELAY_DEFAULTS['lookback_minutes']),
            'rush_exempt'      => (bool) self::getValue('assignment_delay_rush_exempt', self::ASSIGNMENT_DELAY_DEFAULTS['rush_exempt']),
        ];
    }
}
