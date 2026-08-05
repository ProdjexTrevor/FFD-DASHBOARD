<?php

namespace App\Services\CampaignAudience\Support;

use Carbon\Carbon;
use Throwable;

class DateParser
{
    /**
     * Accept m/d/Y, m/d/Y h:i K (flatpickr), Y-m-d, or Carbon-parseable strings. Returns Y-m-d or null.
     */
    public static function toYmd(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $raw = trim((string) $value);

        // Strip time portion common from flatpickr: "07/21/2026 12:00 AM"
        if (preg_match('/^(\d{1,2}\/\d{1,2}\/\d{4})/', $raw, $m)) {
            try {
                return Carbon::createFromFormat('m/d/Y', $m[1])->format('Y-m-d');
            } catch (Throwable) {
                // fall through
            }
        }

        if (preg_match('/^(\d{4}-\d{2}-\d{2})/', $raw, $m)) {
            try {
                return Carbon::createFromFormat('Y-m-d', $m[1])->format('Y-m-d');
            } catch (Throwable) {
                // fall through
            }
        }

        foreach (['m/d/Y', 'Y-m-d', 'm-d-Y', 'Y/m/d'] as $format) {
            try {
                $dt = Carbon::createFromFormat($format, substr($raw, 0, 10));
                if ($dt !== false) {
                    return $dt->format('Y-m-d');
                }
            } catch (Throwable) {
                // try next
            }
        }

        try {
            return Carbon::parse($raw)->format('Y-m-d');
        } catch (Throwable) {
            return null;
        }
    }
}
