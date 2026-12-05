<?php

use Carbon\Carbon;

if (!function_exists('nacoc_parse_date')) {
    /**
     * Parse a raw date/datetime input into a Carbon instance, explicitly honoring dd-mm-yyyy strings.
     */
    function nacoc_parse_date(mixed $value): ?Carbon
    {
        if ($value instanceof \DateTimeInterface) {
            return Carbon::instance($value);
        }

        $trimmed = trim((string) ($value ?? ''));
        if ($trimmed === '' || in_array(strtoupper($trimmed), ['N/A', 'NA', 'NULL', 'UNSPECIFIED', '-', '—', '–'], true)) {
            return null;
        }

        try {
            if (preg_match('/^(\d{2})-(\d{2})-(\d{4})(?:\s+(.+))?$/', $trimmed, $m)) {
                $base = Carbon::createFromFormat('!d-m-Y', "{$m[1]}-{$m[2]}-{$m[3]}");
                if (!empty($m[4])) {
                    $timeRef = Carbon::parse($m[4]);
                    return $base->setTime($timeRef->hour, $timeRef->minute, $timeRef->second);
                }
                return $base;
            }

            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $trimmed)) {
                return Carbon::createFromFormat('!Y-m-d', $trimmed);
            }

            return Carbon::parse($trimmed);
        } catch (\Throwable $e) {
            return null;
        }
    }
}

if (!function_exists('format_date_dmy')) {
    /**
     * Format any date or date string into dd-mm-yyyy (PHP 'd-m-Y'), returning $fallback for empty/placeholder inputs.
     */
    function format_date_dmy(mixed $value, string $fallback = 'N/A'): string
    {
        $trimmed = $value instanceof \DateTimeInterface ? null : trim((string) ($value ?? ''));
        if ($trimmed !== null && ($trimmed === '' || in_array(strtoupper($trimmed), ['N/A', 'NA', 'NULL', 'UNSPECIFIED', '-', '—', '–'], true))) {
            return $fallback;
        }

        $parsed = nacoc_parse_date($value);
        if ($parsed) {
            return $parsed->format('d-m-Y');
        }

        return $trimmed !== null && $trimmed !== '' ? $trimmed : $fallback;
    }
}

if (!function_exists('format_datetime_dmy')) {
    /**
     * Format a date/datetime value into dd-mm-yyyy followed by the given time format.
     */
    function format_datetime_dmy(mixed $value, string $timeFormat = 'g:i A', string $fallback = 'N/A'): string
    {
        $trimmed = $value instanceof \DateTimeInterface ? null : trim((string) ($value ?? ''));
        if ($trimmed !== null && ($trimmed === '' || in_array(strtoupper($trimmed), ['N/A', 'NA', 'NULL', 'UNSPECIFIED', '-', '—', '–'], true))) {
            return $fallback;
        }

        $parsed = nacoc_parse_date($value);
        if ($parsed) {
            return $parsed->format('d-m-Y ' . $timeFormat);
        }

        return $trimmed !== null && $trimmed !== '' ? $trimmed : $fallback;
    }
}

if (!function_exists('normalize_date_ymd')) {
    /**
     * Normalize any date value into ISO Y-m-d for database storage, range filtering, or HTML date inputs.
     */
    function normalize_date_ymd(mixed $value): ?string
    {
        $parsed = nacoc_parse_date($value);
        if ($parsed) {
            return $parsed->format('Y-m-d');
        }

        $trimmed = trim((string) ($value ?? ''));
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $trimmed) ? $trimmed : null;
    }
}

