<?php

// v1.2 — 2026-12-05 | Response was a JSON {"html": ...} envelope (the classic Legacy
//                     Dynamic App contract), but this request shape (GET + query-param
//                     signature + installation-ids/application-id/application-slug) is
//                     actually HelpScout's newer App Developer Platform — confirmed via
//                     their docs that this Content URL is loaded directly as an iframe
//                     src, not called as a JSON API, so HelpScout was just displaying
//                     our raw JSON text in a pretty-print viewer instead of rendering
//                     it. Now returns a real text/html document instead.
// v1.1 — 2026-12-05 | Forge's default nginx site.conf also forces X-Frame-Options on
//                     every 2xx response (add_header without "always" — only fires on
//                     2xx/3xx, which is why a 401 test didn't show it) — same symptom
//                     as the Cloudways WAF this was built to escape, just a different
//                     cause, and not fixable without root/sudo on the box. Added a
//                     Content-Security-Policy: frame-ancestors header instead: per
//                     spec, a browser that understands frame-ancestors ignores
//                     X-Frame-Options entirely when both are present, so this doesn't
//                     need nginx's header removed, just outvoted.
// v1.0 — 2026-12-05 | Content URL for a HelpScout sidebar app showing whether a
//                     conversation's customer is a MailerLite subscriber. Originally
//                     built on the WordPress theme, moved here because
//                     screenplayreaders.com's Cloudways WAF forces X-Frame-Options on
//                     every response, which blocks HelpScout from framing it — this
//                     app isn't behind that WAF. Confirmed by hand that HelpScout
//                     actually calls this as a signed GET with query params — real
//                     captured query string: conversation-id, conversation-number,
//                     customer-id, mailbox-id, user-id, installation-ids,
//                     application-id, application-slug, X-HelpScout-Signature.
//                     Signature verified against a real captured request/signature
//                     pair: HMAC-SHA1 (base64) of json_encode() of every query param
//                     except the signature itself, in the order they arrive — per
//                     HelpScout's "Signature Validation" guide.

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\HelpScoutService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class HelpScoutMailerliteStatusController extends Controller
{
    public function show(Request $request): Response
    {
        $secret = config('services.helpscout.app_secret');

        if (empty($secret)) {
            return $this->htmlPage('<p class="muted">App not configured.</p>');
        }

        $params    = $request->query();
        $signature = $params['X-HelpScout-Signature'] ?? '';
        unset($params['X-HelpScout-Signature']);

        $expected = base64_encode(hash_hmac('sha1', json_encode($params), (string) $secret, true));

        if (empty($signature) || ! hash_equals($expected, $signature)) {
            Log::warning('HelpScout MailerLite panel: signature verification failed');
            return response('Invalid signature.', 401);
        }

        $customerId = (int) ($params['customer-id'] ?? 0);

        if (! $customerId) {
            return $this->htmlPage('<p class="muted">No customer on this conversation.</p>');
        }

        $email = app(HelpScoutService::class)->getCustomerEmail($customerId);

        if (empty($email)) {
            return $this->htmlPage('<p class="muted">No email address on this contact.</p>');
        }

        $status = $this->mailerliteStatus($email);

        if ($status === null) {
            return $this->htmlPage('<p class="muted">MailerLite status unavailable right now.</p>');
        }

        $subscribed = $status === 'active';
        $label      = $subscribed ? 'Subscribed' : 'Not subscribed';
        $color      = $subscribed ? '#2e7d32' : '#999999';

        return $this->htmlPage(sprintf(
            '<p><strong>MailerLite:</strong> <span style="color:%s;">%s</span></p>',
            $color,
            $label
        ));
    }

    /**
     * Wraps a body fragment in a minimal HTML document — this Content URL is loaded
     * directly as an iframe src by HelpScout, not called as a JSON API (see v1.2
     * changelog note above). Also carries the Content-Security-Policy frame-ancestors
     * header so browsers that support it ignore Forge's forced X-Frame-Options (see
     * v1.1 note) and allow HelpScout's own domains to frame this page.
     */
    private function htmlPage(string $bodyHtml): Response
    {
        $html = <<<HTML
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<style>
  body { margin: 0; padding: 8px 4px; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Helvetica, Arial, sans-serif; font-size: 13px; color: #223; }
  p { margin: 0; }
  .muted { color: #999; }
</style>
</head>
<body>{$bodyHtml}</body>
</html>
HTML;

        return response($html, 200)
            ->header('Content-Type', 'text/html')
            ->header(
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
