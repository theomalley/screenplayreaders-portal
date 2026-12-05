<?php

// v1.3 — 2026-12-05 | Added three checkboxes letting the agent add/remove the contact
//                     from specific MailerLite groups (Screenplay Readers, Signup
//                     Form, First-Time Customers — hardcoded IDs below, chosen by the
//                     user). The form posts back to this same URL rather than through
//                     HelpScout's signed GET (HelpScout only signs its own iframe
//                     load, not a form submission inside the page), so the form
//                     instead carries its own short-lived HMAC token binding the
//                     customer id + email, generated when the panel is rendered and
//                     re-checked on submit. GET /api/subscribers/{email}?include=groups
//                     confirmed empirically to return full group objects for groups
//                     the subscriber belongs to (docs were ambiguous on this). Group
//                     names resolved via GET /api/groups (no single-group-by-id
//                     endpoint exists) and cached 24h since they rarely change.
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
    /** Group IDs the panel shows a checkbox for, chosen by the user — id => short label. */
    private const GROUPS = [
        '96620704996263522' => null,
        '96784516846191923' => null,
        '96784444129544092' => null,
    ];

    private const FORM_TOKEN_TTL = 900; // 15 minutes — plenty for one panel view + submit.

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

        return $this->renderPanel($customerId, $email);
    }

    public function update(Request $request): Response
    {
        $customerId = (int) $request->input('customer_id');
        $email      = (string) $request->input('email');
        $expiry     = (int) $request->input('expiry');
        $token      = (string) $request->input('token');

        if (! $customerId || ! $email || ! $this->validFormToken($customerId, $email, $expiry, $token)) {
            return response('Invalid or expired form.', 401);
        }

        $checkedGroupIds = array_values(array_intersect(
            (array) $request->input('groups', []),
            array_keys(self::GROUPS)
        ));

        Log::info('MailerLite panel: update() received', [
            'content_type'      => $request->header('Content-Type'),
            'all_input'         => $request->all(),
            'raw_groups_input'  => $request->input('groups', []),
            'checked_group_ids' => $checkedGroupIds,
        ]);

        $this->applyGroupMembership($email, $checkedGroupIds);

        // Render from the state we just submitted rather than re-fetching from
        // MailerLite immediately: the GET right after those group POST/DELETE
        // calls can still return the pre-update membership (eventual consistency),
        // which is what was making every checkbox appear to revert.
        return $this->renderPanel($customerId, $email, $checkedGroupIds);
    }

    private function renderPanel(int $customerId, string $email, ?array $overrideGroupIds = null): Response
    {
        $subscriber = $this->fetchSubscriber($email);

        $statusLine = $subscriber === null
            ? '<p class="muted">Not in MailerLite.</p>'
            : sprintf(
                '<p><strong>MailerLite:</strong> <span style="color:%s;">%s</span></p>',
                $subscriber['status'] === 'active' ? '#2e7d32' : '#999999',
                $subscriber['status'] === 'active' ? 'Subscribed' : 'Not subscribed'
            );

        $currentGroupIds = array_map('strval', $overrideGroupIds ?? ($subscriber['group_ids'] ?? []));
        $groupNames      = $this->groupNames();
        $expiry          = time() + self::FORM_TOKEN_TTL;
        $token           = $this->formToken($customerId, $email, $expiry);

        $checkboxes = '';
        foreach (self::GROUPS as $groupId => $_) {
            $checked = in_array($groupId, $currentGroupIds, true) ? ' checked' : '';
            $label   = htmlspecialchars($groupNames[$groupId] ?? $groupId, ENT_QUOTES);
            $checkboxes .= sprintf(
                '<label class="group-row"><input type="checkbox" name="groups[]" value="%s"%s> %s</label>',
                htmlspecialchars($groupId, ENT_QUOTES),
                $checked,
                $label
            );
        }

        $body = $statusLine . sprintf(
            '<div id="mlpanel">
                <input type="hidden" id="ml_customer_id" value="%s">
                <input type="hidden" id="ml_email" value="%s">
                <input type="hidden" id="ml_expiry" value="%s">
                <input type="hidden" id="ml_token" value="%s">
                %s
                <button type="button" id="ml_update_btn">Update</button>
            </div>
            <script>
                // HelpScout embeds this page in a sandboxed iframe that blocks form
                // submission entirely (not just navigation) — a <form>\'s "submit" event
                // never even fires there. A plain button + manual fetch() sidesteps form
                // semantics altogether, so it still works inside the sandbox.
                document.getElementById("ml_update_btn").addEventListener("click", function () {
                    this.textContent = "Updating...";
                    this.disabled = true;
                    var body = new URLSearchParams();
                    body.set("customer_id", document.getElementById("ml_customer_id").value);
                    body.set("email", document.getElementById("ml_email").value);
                    body.set("expiry", document.getElementById("ml_expiry").value);
                    body.set("token", document.getElementById("ml_token").value);
                    document.querySelectorAll(\'input[name="groups[]"]:checked\').forEach(function (cb) {
                        body.append("groups[]", cb.value);
                    });
                    fetch("/api/helpscout/mailerlite-status", {
                        method: "POST",
                        headers: { "Content-Type": "application/x-www-form-urlencoded" },
                        body: body.toString(),
                    })
                        .then(function (r) { return r.text(); })
                        .then(function (html) {
                            document.open();
                            document.write(html);
                            document.close();
                        })
                        .catch(function (err) {
                            document.getElementById("ml_update_btn").textContent = "Error — " + err.message;
                        });
                });
            </script>',
            htmlspecialchars((string) $customerId, ENT_QUOTES),
            htmlspecialchars($email, ENT_QUOTES),
            htmlspecialchars((string) $expiry, ENT_QUOTES),
            htmlspecialchars($token, ENT_QUOTES),
            $checkboxes
        );

        return $this->htmlPage($body);
    }

    private function formToken(int $customerId, string $email, int $expiry): string
    {
        $secret = (string) config('services.helpscout.app_secret');
        return hash_hmac('sha256', "{$customerId}|{$email}|{$expiry}", $secret);
    }

    private function validFormToken(int $customerId, string $email, int $expiry, string $token): bool
    {
        if ($expiry < time()) {
            return false;
        }

        return hash_equals($this->formToken($customerId, $email, $expiry), $token);
    }

    /**
     * Fetches a subscriber by email including their group memberships. Returns null
     * if they don't exist in MailerLite at all yet.
     */
    private function fetchSubscriber(string $email): ?array
    {
        $apiKey = config('services.mailerlite.api_key');
        if (empty($apiKey)) {
            return null;
        }

        $response = Http::withToken($apiKey)
            ->acceptJson()
            ->get('https://connect.mailerlite.com/api/subscribers/' . rawurlencode($email), [
                'include' => 'groups',
            ]);

        if (! $response->successful()) {
            if ($response->status() !== 404) {
                Log::warning('MailerLite subscriber lookup failed', ['status' => $response->status()]);
            }
            return null;
        }

        return [
            'id'        => $response->json('data.id'),
            'status'    => $response->json('data.status'),
            'group_ids' => array_column($response->json('data.groups') ?? [], 'id'),
        ];
    }

    /**
     * Adds/removes the subscriber from our three known groups to match
     * $checkedGroupIds. Creates the subscriber (upsert) if they don't exist yet.
     */
    private function applyGroupMembership(string $email, array $checkedGroupIds): void
    {
        $apiKey = config('services.mailerlite.api_key');
        if (empty($apiKey)) {
            return;
        }

        $subscriber = $this->fetchSubscriber($email);

        Log::info('MailerLite panel: applyGroupMembership() subscriber lookup', [
            'email'              => $email,
            'checked_group_ids'  => $checkedGroupIds,
            'subscriber'         => $subscriber,
        ]);

        if ($subscriber === null) {
            if (empty($checkedGroupIds)) {
                return;
            }

            $r = Http::withToken($apiKey)->acceptJson()->post('https://connect.mailerlite.com/api/subscribers', [
                'email'  => $email,
                'groups' => $checkedGroupIds,
            ]);
            Log::info('MailerLite panel: upsert subscriber', ['status' => $r->status(), 'body' => $r->body()]);
            return;
        }

        $subscriberId = $subscriber['id'];
        $currentIds   = array_intersect($subscriber['group_ids'], array_keys(self::GROUPS));
        $toAdd        = array_diff($checkedGroupIds, $currentIds);
        $toRemove     = array_diff($currentIds, $checkedGroupIds);

        Log::info('MailerLite panel: group diff', [
            'subscriber_id' => $subscriberId,
            'current_ids'   => $currentIds,
            'to_add'        => $toAdd,
            'to_remove'     => $toRemove,
        ]);

        foreach ($toAdd as $groupId) {
            $r = Http::withToken($apiKey)->acceptJson()
                ->post("https://connect.mailerlite.com/api/subscribers/{$subscriberId}/groups/{$groupId}");
            Log::info('MailerLite panel: add group', ['group_id' => $groupId, 'status' => $r->status(), 'body' => $r->body()]);
        }

        foreach ($toRemove as $groupId) {
            $r = Http::withToken($apiKey)->acceptJson()
                ->delete("https://connect.mailerlite.com/api/subscribers/{$subscriberId}/groups/{$groupId}");
            Log::info('MailerLite panel: remove group', ['group_id' => $groupId, 'status' => $r->status(), 'body' => $r->body()]);
        }
    }

    /** id => name for our three known groups. There's no single-group-by-id endpoint, so this lists all groups and filters. Cached 24h. */
    private function groupNames(): array
    {
        return Cache::remember('mailerlite_group_names', 86400, function () {
            $apiKey = config('services.mailerlite.api_key');
            if (empty($apiKey)) {
                return [];
            }

            $response = Http::withToken($apiKey)->acceptJson()
                ->get('https://connect.mailerlite.com/api/groups', ['limit' => 100]);

            if (! $response->successful()) {
                return [];
            }

            $names = [];
            foreach ($response->json('data') ?? [] as $group) {
                if (array_key_exists($group['id'], self::GROUPS)) {
                    $names[$group['id']] = $group['name'];
                }
            }

            return $names;
        });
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
  p { margin: 0 0 8px; }
  .muted { color: #999; }
  .group-row { display: block; margin: 2px 0; }
  button { margin-top: 8px; font-size: 12px; }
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
}
