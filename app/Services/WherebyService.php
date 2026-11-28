<?php

// v1.3 — 2026-11-28 | Add deleteRecording() — DELETE /recordings/{recordingId}, used by the
//                      admin/editor "Delete from Whereby" control on the assignment page.
//                      Treats a 404 (already deleted/unknown id) as a no-op rather than an
//                      error, since Whereby's own bulk-delete endpoint is documented as
//                      idempotent in the same way.
// v1.2 — 2026-11-27 | createRoom() takes a $recording flag (default true, unchanged for every
//                      existing caller) — the new per-reader test room passes false so a solo
//                      camera/mic check never starts a cloud recording.
// v1.1 — 2026-11-11 | recording.startTrigger changed 'automatic' -> 'automatic-2nd-participant'
//                      so a reader previewing the room solo (e.g. ahead of the scheduled call)
//                      never starts a recording — Whereby only starts recording once a second
//                      participant (the customer) actually joins. Confirmed via Whereby's own
//                      OpenAPI spec enum: ["none","prompt","automatic","automatic-2nd-participant"].
// v1.0 — 2026-11-07 | Video consulting Phase 2 — thin wrapper over Whereby's REST API
//                      (https://api.whereby.dev/v1). Shapes confirmed against Whereby's own
//                      OpenAPI spec: createMeeting's recording.destination.provider must be
//                      "whereby" (not "s3") for getRecordingAccessLink() to work — that
//                      endpoint only serves Whereby-hosted recordings.

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\Http;

class WherebyService
{
    private const BASE_URL = 'https://api.whereby.dev/v1';

    /**
     * @return array{meetingId: string, roomName: string, roomUrl: string}
     */
    public function createRoom(Carbon $endDate, bool $recording = true): array
    {
        $payload = [
            'endDate' => $endDate->toIso8601String(),
        ];

        if ($recording) {
            $payload['recording'] = [
                'type' => 'cloud',
                'destination' => ['provider' => 'whereby'],
                'startTrigger' => 'automatic-2nd-participant',
            ];
        }

        $response = Http::withToken((string) config('services.whereby.api_key'))
            ->timeout(30)
            ->post(self::BASE_URL . '/meetings', $payload)
            ->throw();

        $data = $response->json();

        return [
            'meetingId' => $data['meetingId'],
            'roomName'  => $data['roomName'],
            'roomUrl'   => $data['roomUrl'],
        ];
    }

    /**
     * @return array{accessLink: string, expires: int} expires is epoch milliseconds
     */
    public function getRecordingAccessLink(string $recordingId, int $validForSeconds = 3600): array
    {
        $response = Http::withToken((string) config('services.whereby.api_key'))
            ->timeout(30)
            ->get(self::BASE_URL . "/recordings/{$recordingId}/access-link", [
                'validForSeconds' => $validForSeconds,
            ])
            ->throw();

        $data = $response->json();

        return [
            'accessLink' => $data['accessLink'],
            'expires'    => $data['expires'],
        ];
    }

    /** Deletes a recording from Whereby's own cloud storage. Does not touch any local copy. */
    public function deleteRecording(string $recordingId): void
    {
        $response = Http::withToken((string) config('services.whereby.api_key'))
            ->timeout(30)
            ->delete(self::BASE_URL . "/recordings/{$recordingId}");

        if ($response->status() === 404) {
            return;
        }

        $response->throw();
    }
}
