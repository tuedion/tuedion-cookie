<?php

declare(strict_types=1);

namespace Tuedion\CookieConsent\Scanner;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Type-safe Data Model for a Scanner Execution Run.
 */
final class ScanModel
{
    public const MODE_QUICK = 'quick';
    public const MODE_SMART = 'smart';
    public const MODE_FULL  = 'full';

    public const STATUS_PENDING   = 'pending';
    public const STATUS_RUNNING   = 'running';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_FAILED    = 'failed';

    /**
     * Allowed scan run identifier format: "scan_" followed by lowercase letters and digits.
     */
    public const ID_PATTERN = '/^scan_[a-z0-9]{6,32}$/';

    /**
     * Generate a new scan run identifier that matches ID_PATTERN.
     */
    public static function generateId(): string
    {
        return 'scan_' . strtolower(wp_generate_password(12, false, false));
    }

    /**
     * Return a valid identifier: the stored one if it matches ID_PATTERN, else a new one.
     * Older versions stored mixed-case identifiers, so the value is lowercased before the check.
     */
    public static function normalizeId(mixed $id): string
    {
        $candidate = is_string($id) ? strtolower(trim($id)) : '';
        return preg_match(self::ID_PATTERN, $candidate) === 1 ? $candidate : self::generateId();
    }

    /**
     * @param string $id Unique scan run identifier (e.g. 'scan_65f8a...')
     * @param string $mode One of ScanModel::MODE_*
     * @param string $status One of ScanModel::STATUS_*
     * @param string $startedAt ISO 8601 or formatted date string
     * @param string|null $completedAt Completion timestamp or null if running
     * @param int $durationSeconds Scan execution duration in seconds
     * @param list<string> $discoveredUrls List of all URLs discovered during planning
     * @param list<string> $scannedUrls List of URLs successfully crawled
     * @param list<string> $failedUrls List of URLs that encountered errors
     * @param array<string, mixed> $detectedServices Map of detected service records
     * @param list<array<string, mixed>> $detectedCookies List of discovered cookie records
     * @param list<array<string, mixed>> $unknownResources List of unidentified external resources
     * @param array<string, mixed> $diff Differences compared to the preceding scan run
     * @param array<string, mixed> $settings Configuration options used for this scan run
     */
    public function __construct(
        public readonly string $id,
        public readonly string $mode = self::MODE_QUICK,
        public string $status = self::STATUS_PENDING,
        public readonly string $startedAt = '',
        public ?string $completedAt = null,
        public int $durationSeconds = 0,
        public array $discoveredUrls = [],
        public array $scannedUrls = [],
        public array $failedUrls = [],
        public array $detectedServices = [],
        public array $detectedCookies = [],
        public array $unknownResources = [],
        public array $diff = [],
        public array $settings = []
    ) {
    }

    /**
     * Create a ScanModel instance from an array representation.
     *
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $rawDiscovered = (array) ($data['discovered_urls'] ?? []);
        $cleanDiscovered = [];
        foreach ($rawDiscovered as $u) {
            if (is_string($u)) {
                $clean = esc_url_raw(trim($u));
                if ($clean !== '') {
                    $cleanDiscovered[] = $clean;
                }
            }
        }

        $rawScanned = (array) ($data['scanned_urls'] ?? []);
        $cleanScanned = [];
        foreach ($rawScanned as $u) {
            if (is_string($u)) {
                $clean = esc_url_raw(trim($u));
                if ($clean !== '') {
                    $cleanScanned[] = $clean;
                }
            }
        }

        $rawSettings = (array) ($data['settings'] ?? []);
        $cleanSettings = [];
        foreach ($rawSettings as $k => $v) {
            $ck = sanitize_key((string) $k);
            if ($ck === '') {
                continue;
            }
            if (is_bool($v)) {
                $cleanSettings[$ck] = $v;
            } elseif (is_numeric($v)) {
                $cleanSettings[$ck] = (int) $v;
            } elseif (is_string($v)) {
                $cleanSettings[$ck] = sanitize_text_field($v);
            }
        }

        return new self(
            id: self::normalizeId($data['id'] ?? null),
            mode: sanitize_key((string) ($data['mode'] ?? self::MODE_QUICK)),
            status: sanitize_key((string) ($data['status'] ?? self::STATUS_COMPLETED)),
            startedAt: sanitize_text_field((string) ($data['started_at'] ?? current_time('mysql'))),
            completedAt: isset($data['completed_at']) ? sanitize_text_field((string) $data['completed_at']) : null,
            durationSeconds: max(0, (int) ($data['duration_seconds'] ?? 0)),
            discoveredUrls: $cleanDiscovered,
            scannedUrls: $cleanScanned,
            failedUrls: (array) ($data['failed_urls'] ?? []),
            detectedServices: (array) ($data['detected_services'] ?? []),
            detectedCookies: (array) ($data['detected_cookies'] ?? []),
            unknownResources: (array) ($data['unknown_resources'] ?? []),
            diff: (array) ($data['diff'] ?? []),
            settings: $cleanSettings
        );
    }

    /**
     * Serialize to array for storage in wp_options or JSON transport.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id'               => $this->id,
            'mode'             => $this->mode,
            'status'           => $this->status,
            'started_at'       => $this->startedAt,
            'completed_at'     => $this->completedAt,
            'duration_seconds' => $this->durationSeconds,
            'discovered_urls'  => $this->discoveredUrls,
            'scanned_urls'     => $this->scannedUrls,
            'failed_urls'      => $this->failedUrls,
            'detected_services'=> $this->detectedServices,
            'detected_cookies' => $this->detectedCookies,
            'unknown_resources'=> $this->unknownResources,
            'diff'             => $this->diff,
            'settings'         => $this->settings,
            'stats'            => [
                'urls_discovered'  => count($this->discoveredUrls),
                'urls_scanned'     => count($this->scannedUrls),
                'urls_failed'      => count($this->failedUrls),
                'service_count'    => count($this->detectedServices),
                'cookie_count'     => count($this->detectedCookies),
                'unknown_count'    => count($this->unknownResources),
                'new_count'        => count($this->diff['new_services'] ?? []) + count($this->diff['new_cookies'] ?? []),
            ],
        ];
    }
}
