<?php

// v1.1 — 2026-12-05 | Forge's default nginx site.conf also forces X-Frame-Options on
//                     every 2xx response (add_header without "always" — only fires on
//                     2xx/3xx, which is why a 401 test didn't show it) — same symptom
//                     as the Cloudways WAF this was built to escape, just a different
//                     cause, and not fixable without root/sudo on the box. Added a
//                     Content-Security-Policy: frame-ancestors header instead: per
//                     spec, a browser that understands frame-ancestors ignores
//                     X-Frame-Options entirely when both are present, so this doesn't
//                     need nginx's header removed, just outvoted.
// v1.0 — 2026-12-05 | Content URL for a HelpScout "Dynamic App" (classic Custom App,
//                     sidebar panel) showing whether a conversation's customer is a
//                     MailerLite subscriber. Originally built on the WordPress theme
//                     (wp-json/sr/v1/helpscout/mailerlite-status), moved here because
//                     screenplayreaders.com's Cloudways WAF forces X-Frame-Options on
//                     every response, which blocks HelpScout from framing it — this
//                     app isn't behind that WAF. Confirmed by hand that HelpScout
//                     actually calls this as a signed GET with query params (NOT a
//                     signed POST body as HelpScout's own "Dynamic Apps" doc page
//                     describes) — real captured query string: conversation-id,
//                     conversation-number, customer-id, mailbox-id, user-id,
//                     installation-ids, application-id, application-slug,
//                     X-HelpScout-Signature. Signature verified against a real
//                     captured request/signature pair: HMAC-SHA1 (base64) of
//                     json_encode() of every query param except the signature
//                     itself, in the order they arrive — per HelpScout's
//                     "Signature Validation" guide.

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\HelpScoutService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class HelpScoutMailerliteStatusController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $secret = config('services.helpscout.app_secret');

        if (empty($secret)) {
            return $this->jsonWithFrameAncestors(['html' => '<p class="muted">App not configured.</p>']);
        }

        $params    = $request->query();
        $signature = $params['X-HelpScout-Signature'] ?? '';
        unset($params['X-HelpScout-Signature']);

        $expected = base64_encode(hash_hmac('sha1', json_encode($params), (string) $secret, true));

        if (empty($signature) || ! hash_equals($expected, $signature)) {
            Log::warning('HelpScout MailerLite panel: signature verification failed');
            return response()->json(['error' => 'Invalid signature.'], 401);
        }

        $customerId = (int) ($params['customer-id'] ?? 0);

        if (! $customerId) {
            return $this->jsonWithFrameAncestors(['html' => '<p class="muted">No customer on this conversation.</p>']);
        }

        $email = app(HelpScoutService::class)->getCustomerEmail($customerId);

        if (empty($email)) {
            return $this->jsonWithFrameAncestors(['html' => '<p class="muted">No email address on this contact.</p>']);
        }

        $status = $this->mailerliteStatus($email);

        if ($status === null) {
            return $this->jsonWithFrameAncestors(['html' => '<p class="muted">MailerLite status unavailable right now.</p>']);
        }

        $subscribed = $status === 'active';
        $label      = $subscribed ? 'Subscribed' : 'Not subscribed';
        $color      = $subscribed ? '#2e7d32' : '#999999';

        return $this->jsonWithFrameAncestors([
            'html' => sprintf(
                '<p><strong>MailerLite:</strong> <span style="color:%s;">%s</span></p>',
                $color,
                $label
            ),
        ]);
    }

    /**
     * Forge's default nginx config forces X-Frame-Options: SAMEORIGIN on every 2xx
     * response (see v1.1 changelog note above) — adding this CSP header lets browsers
     * that support frame-ancestors ignore it and allow HelpScout's own domains to
     * frame this response.
     */
    private function jsonWithFrameAncestors(array $data): JsonResponse
    {
        return response()->json($data)->header(
            'Content-Security-Policy',
            "frame-ancestors 'self' https://secure.helpscout.net https://*.helpscout.net https://*.helpscoutapp.com;"
        );
    }

    /**
     * MailerLite subscriber "status" (active, unsubscribed, unconfirmed, bounced,
     * junk), 'not_found' if no subscriber exists for that email, or null on a
     * lookup failure (API not configured / request error). Cached briefly per
     * email to avoid hammering MailerLite on sidebar reloads.
     */
    private function mailerliteStatus(string $email): ?string
    {
        $apiKey = config('services.mailerlite.api_key');
        if (empty($apiKey)) {
            return null;
        }

        $cacheKey = 'mailerlite_status_' . md5($email);
        $cached   = Cache::get($cacheKey);
        if ($cached !== null) {
            return $cached;
        }

        $response = Http::withToken($apiKey)
            ->acceptJson()
            ->get('https://connect.mailerlite.com/api/subscribers/' . rawurlencode($email));

        if ($response->status() === 404) {
            Cache::put($cacheKey, 'not_found', 300);
            return 'not_found';
        }

        if (! $response->successful()) {
            Log::warning('MailerLite status lookup failed', [
                'status' => $response->status(),
            ]);
            return null;
        }

        $status = $response->json('data.status');
        Cache::put($cacheKey, $status, 300);

        return $status;
    }
}
