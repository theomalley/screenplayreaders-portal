<?php

// v1.1 — 2026-11-28 | Add usageBytes() (total bytes across the whole bucket, via the S3
//                      client's paginated ListObjectsV2 — Spaces has no dedicated "usage" API)
//                      and an $options param on temporaryUrl() so callers can force a download
//                      (ResponseContentDisposition) instead of inline viewing.
// v1.0 — bucket read/write wrapper over the do_spaces S3-compatible disk.

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

class SpacesStorageService
{
    public function store(string $path, string $contents, string $mimeType = 'application/pdf'): string
    {
        Storage::disk('do_spaces')->put($path, $contents, [
            'ContentType' => $mimeType,
        ]);

        return $path;
    }

    public function get(string $path): string
    {
        return Storage::disk('do_spaces')->get($path);
    }

    public function delete(string $path): void
    {
        Storage::disk('do_spaces')->delete($path);
    }

    public function exists(string $path): bool
    {
        return Storage::disk('do_spaces')->exists($path);
    }

    public function temporaryUrl(string $path, \DateTimeInterface $expiresAt, array $options = []): string
    {
        return Storage::disk('do_spaces')->temporaryUrl($path, $expiresAt, $options);
    }

    /** Total bytes currently stored in the bucket. Spaces has no summary endpoint for this. */
    public function usageBytes(): int
    {
        $client = Storage::disk('do_spaces')->getClient();
        $bucket = config('filesystems.disks.do_spaces.bucket');

        $total = 0;
        $paginator = $client->getPaginator('ListObjectsV2', ['Bucket' => $bucket]);
        foreach ($paginator as $page) {
            foreach ($page['Contents'] ?? [] as $object) {
                $total += $object['Size'];
            }
        }

        return $total;
    }

    /**
     * usageBytes(), cached (walking the whole bucket is too slow to do on every page load)
     * and pre-shaped for the storage-meter UI on the assignment/QC call-recording blocks.
     *
     * @return array{usedGb: float, limitGb: int, percent: float}
     */
    public function usageSummary(): array
    {
        $usedBytes  = Cache::remember('spaces_usage_bytes', now()->addHours(6), fn () => $this->usageBytes());
        $limitGb    = (int) config('filesystems.disks.do_spaces.limit_gb');
        $limitBytes = $limitGb * 1024 * 1024 * 1024;

        return [
            'usedGb'  => round($usedBytes / 1024 / 1024 / 1024, 1),
            'limitGb' => $limitGb,
            'percent' => $limitBytes > 0 ? min(100, round($usedBytes / $limitBytes * 100, 1)) : 0,
        ];
    }
}
