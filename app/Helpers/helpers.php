<?php

use Carbon\Carbon;
use Illuminate\Support\Str;

if (!function_exists('school_timezone')) {
    /**
     * Mendapatkan identifier zona waktu sekolah (default Asia/Makassar).
     */
    function school_timezone(): string
    {
        return config('app.display_timezone', 'Asia/Makassar');
    }
}

if (!function_exists('school_timezone_label')) {
    /**
     * Mendapatkan label zona waktu sekolah (default WITA).
     */
    function school_timezone_label(): string
    {
        return config('app.display_timezone_label', 'WITA');
    }
}

if (!function_exists('to_school_time')) {
    /**
     * Mengonversi datetime UTC ke Carbon instance dalam zona waktu sekolah.
     */
    function to_school_time($datetime): ?Carbon
    {
        if (empty($datetime)) {
            return null;
        }

        if (is_string($datetime)) {
            $trimmed = trim($datetime);
            if ($trimmed === '' || str_starts_with($trimmed, '0000-00-00') || str_starts_with($trimmed, '00/00/0000')) {
                return null;
            }
        }

        try {
            if ($datetime instanceof \DateTimeInterface) {
                $carbon = Carbon::instance($datetime);
            } elseif (is_int($datetime) || is_float($datetime)) {
                $carbon = Carbon::createFromTimestamp((int) $datetime, 'UTC');
            } else {
                $trimmed = trim((string) $datetime);
                if (preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{4})(?:\s+(\d{1,2}):(\d{2})(?::(\d{2}))?)?$/', $trimmed, $m)) {
                    $day = (int) $m[1];
                    $month = (int) $m[2];
                    $year = (int) $m[3];
                    $hour = isset($m[4]) ? (int) $m[4] : 0;
                    $minute = isset($m[5]) ? (int) $m[5] : 0;
                    $second = isset($m[6]) ? (int) $m[6] : 0;

                    if (!checkdate($month, $day, $year) || $hour > 23 || $minute > 59 || $second > 59) {
                        return null;
                    }

                    return Carbon::create($year, $month, $day, $hour, $minute, $second, school_timezone());
                }

                // Jika string membawa zona waktu eksplisit (mis. ...Z atau +07:00), hormati offset aslinya lalu konversi
                $hasExplicitTz = (bool) preg_match('/(Z|[+-]\d{2}:?\d{2}|GMT|UTC)$/i', $trimmed);
                $carbon = $hasExplicitTz ? Carbon::parse($trimmed) : Carbon::parse($trimmed, 'UTC');
            }

            return $carbon->setTimezone(school_timezone());
        } catch (\Throwable $e) {
            return null;
        }
    }
}

if (!function_exists('parseDate')) {
    /**
     * Mengurai input tanggal (dd/mm/yyyy, ISO yyyy-mm-dd, DateTime, atau Unix timestamp) menjadi ISO Y-m-d.
     * Mengembalikan null jika kosong atau tidak valid secara kalender (mis. 31/02/2008).
     */
    function parseDate(mixed $value): ?string
    {
        if ($value === null || $value === '' || $value === false) {
            return null;
        }

        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        if (is_int($value) || is_float($value)) {
            return Carbon::createFromTimestamp((int) $value, school_timezone())->format('Y-m-d');
        }

        if (!is_string($value)) {
            return null;
        }

        $trimmed = trim($value);
        if ($trimmed === '' || str_starts_with($trimmed, '0000-00-00') || str_starts_with($trimmed, '00/00/0000')) {
            return null;
        }

        // Format user: dd/mm/yyyy (atau d/m/yyyy)
        if (preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/', $trimmed, $m)) {
            $day = (int) $m[1];
            $month = (int) $m[2];
            $year = (int) $m[3];
            if (!checkdate($month, $day, $year)) {
                return null;
            }
            return sprintf('%04d-%02d-%02d', $year, $month, $day);
        }

        // Format ISO date-only: yyyy-mm-dd
        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $trimmed, $m)) {
            $year = (int) $m[1];
            $month = (int) $m[2];
            $day = (int) $m[3];
            if (!checkdate($month, $day, $year)) {
                return null;
            }
            return sprintf('%04d-%02d-%02d', $year, $month, $day);
        }

        // Format ISO datetime dengan jam
        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})[T\s](\d{2}):(\d{2})/', $trimmed, $m)) {
            $year = (int) $m[1];
            $month = (int) $m[2];
            $day = (int) $m[3];
            if (!checkdate($month, $day, $year)) {
                return null;
            }
            $schoolTime = to_school_time($trimmed);
            return $schoolTime ? $schoolTime->format('Y-m-d') : null;
        }

        return null;
    }
}

if (!function_exists('parseDateTime')) {
    /**
     * Mengurai input tanggal+jam (dd/mm/yyyy HH:mm atau ISO yyyy-mm-ddTHH:mm) menjadi string UTC Y-m-d H:i:s.
     */
    function parseDateTime(mixed $value, ?string $sourceTimezone = null): ?string
    {
        if ($value === null || $value === '' || $value === false) {
            return null;
        }

        $tz = $sourceTimezone ?: school_timezone();

        if ($value instanceof \DateTimeInterface) {
            return Carbon::instance($value)->setTimezone('UTC')->format('Y-m-d H:i:s');
        }

        if (!is_string($value)) {
            return null;
        }

        $trimmed = trim($value);
        if ($trimmed === '' || str_starts_with($trimmed, '0000-00-00') || str_starts_with($trimmed, '00/00/0000')) {
            return null;
        }

        if (preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{4})\s+(\d{1,2}):(\d{2})(?::(\d{2}))?$/', $trimmed, $m)) {
            $day = (int) $m[1];
            $month = (int) $m[2];
            $year = (int) $m[3];
            $hour = (int) $m[4];
            $minute = (int) $m[5];
            $second = isset($m[6]) ? (int) $m[6] : 0;

            if (!checkdate($month, $day, $year) || $hour > 23 || $minute > 59 || $second > 59) {
                return null;
            }

            return Carbon::create($year, $month, $day, $hour, $minute, $second, $tz)
                ->setTimezone('UTC')
                ->format('Y-m-d H:i:s');
        }

        $isoDate = parseDate($trimmed);
        if ($isoDate !== null && preg_match('/^\d{1,2}\/\d{1,2}\/\d{4}$/', $trimmed)) {
            return Carbon::createFromFormat('Y-m-d', $isoDate, $tz)->startOfDay()->setTimezone('UTC')->format('Y-m-d H:i:s');
        }

        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})[T\s](\d{1,2}):(\d{2})(?::(\d{2}))?$/', $trimmed, $m)) {
            $year = (int) $m[1];
            $month = (int) $m[2];
            $day = (int) $m[3];
            $hour = (int) $m[4];
            $minute = (int) $m[5];
            $second = isset($m[6]) ? (int) $m[6] : 0;

            if (!checkdate($month, $day, $year) || $hour > 23 || $minute > 59 || $second > 59) {
                return null;
            }

            return Carbon::create($year, $month, $day, $hour, $minute, $second, $tz)
                ->setTimezone('UTC')
                ->format('Y-m-d H:i:s');
        }

        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $trimmed, $m)) {
            $year = (int) $m[1];
            $month = (int) $m[2];
            $day = (int) $m[3];
            if (!checkdate($month, $day, $year)) {
                return null;
            }
            return sprintf('%04d-%02d-%02d 00:00:00', $year, $month, $day);
        }

        try {
            return Carbon::parse($trimmed, $tz)->setTimezone('UTC')->format('Y-m-d H:i:s');
        } catch (\Throwable $e) {
            return null;
        }
    }
}

if (!function_exists('normalizeDateInput')) {
    /**
     * Ubah input tanggal valid (dd/mm/yyyy atau Y-m-d) menjadi ISO Y-m-d, atau pertahankan string invalid agar ditolak validator.
     */
    function normalizeDateInput(mixed $value): mixed
    {
        if ($value === null) {
            return null;
        }
        if (is_string($value) && trim($value) === '') {
            return null;
        }
        $parsed = parseDate($value);
        return $parsed !== null ? $parsed : $value;
    }
}

if (!function_exists('normalizeDateTimeInput')) {
    /**
     * Ubah input datetime valid (dd/mm/yyyy HH:mm atau ISO) menjadi string UTC/ISO, atau pertahankan input invalid agar ditolak validator.
     */
    function normalizeDateTimeInput(mixed $value): mixed
    {
        if ($value === null) {
            return null;
        }
        if (is_string($value) && trim($value) === '') {
            return null;
        }
        $parsed = parseDateTime($value);
        return $parsed !== null ? $parsed : $value;
    }
}

if (!function_exists('formatDate')) {
    /**
     * Memformat nilai tanggal (ISO string, DateTime/Carbon, dd/mm/yyyy, atau Unix timestamp) ke dd/mm/yyyy.
     * Menjaga tanggal kalender murni (yyyy-mm-dd / DATE 00:00:00) agar tidak bergeser 1 hari karena konversi UTC.
     */
    function formatDate(mixed $value, string $fallback = '-'): string
    {
        if ($value === null || $value === '' || $value === false) {
            return $fallback;
        }

        if ($value instanceof \DateTimeInterface) {
            // Kolom DATE (mis. tgl_lahir) dicast Carbon sebagai 00:00:00; format langsung tanpa geser timezone
            if ($value->format('H:i:s') === '00:00:00') {
                return $value->format('d/m/Y');
            }

            $schoolTime = to_school_time($value);
            return $schoolTime ? $schoolTime->format('d/m/Y') : $fallback;
        }

        if (is_int($value) || is_float($value)) {
            return Carbon::createFromTimestamp((int) $value, school_timezone())->format('d/m/Y');
        }

        if (!is_string($value)) {
            return $fallback;
        }

        $trimmed = trim($value);
        if ($trimmed === '' || str_starts_with($trimmed, '0000-00-00') || str_starts_with($trimmed, '00/00/0000')) {
            return $fallback;
        }

        // String tanggal kalender murni yyyy-mm-dd atau dd/mm/yyyy -> jangan digeser timezone
        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $trimmed) || preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/', $trimmed)) {
            $iso = parseDate($trimmed);
            if ($iso === null) {
                return $fallback;
            }
            [$y, $m, $d] = explode('-', $iso);
            return sprintf('%02d/%02d/%04d', (int) $d, (int) $m, (int) $y);
        }

        // Timestamp dengan jam eksplisit (mis. "2026-11-29 18:36:00" atau "2026-11-29T18:36:00Z")
        $schoolTime = to_school_time($trimmed);
        return $schoolTime ? $schoolTime->format('d/m/Y') : $fallback;
    }
}

if (!function_exists('formatDateTime')) {
    /**
     * Memformat datetime UTC ke format standar dd/mm/yyyy HH:mm (24 jam) pada zona waktu sekolah.
     */
    function formatDateTime(mixed $value, bool $withTimezoneLabel = false, string $fallback = '-'): string
    {
        $schoolTime = to_school_time($value);
        if (!$schoolTime) {
            return $fallback;
        }

        $formatted = $schoolTime->format('d/m/Y H:i');

        if ($withTimezoneLabel) {
            $formatted .= ' ' . school_timezone_label();
        }

        return $formatted;
    }
}

if (!function_exists('format_school_time')) {
    /**
     * Memformat datetime dari UTC ke format tampilan lokal sekolah lengkap dengan label zona waktu.
     * Contoh hasil: "31/10/2026 13:35 WITA"
     */
    function format_school_time($datetime, string $format = 'd/m/Y H:i', bool $withLabel = true): string
    {
        $schoolTime = to_school_time($datetime);
        if (!$schoolTime) {
            return '-';
        }

        // Jika format memerlukan nama hari / bulan berbahasa Indonesia
        $hasTextFormat = preg_match('/[FMlD]/', $format);
        $formatted = $hasTextFormat
            ? $schoolTime->locale('id')->translatedFormat($format)
            : $schoolTime->format($format);

        if ($withLabel) {
            $formatted .= ' ' . school_timezone_label();
        }

        return $formatted;
    }
}

if (!function_exists('parse_midtrans_time')) {
    /**
     * Parsing timestamp dari callback Midtrans (Asia/Jakarta / WIB) dan ubah ke UTC untuk database.
     */
    function parse_midtrans_time(?string $timeString): ?Carbon
    {
        if (empty($timeString)) {
            return null;
        }

        try {
            return Carbon::createFromFormat('Y-m-d H:i:s', $timeString, 'Asia/Jakarta')->setTimezone('UTC');
        } catch (\Exception $e) {
            try {
                return Carbon::parse($timeString, 'Asia/Jakarta')->setTimezone('UTC');
            } catch (\Exception $e2) {
                return now('UTC');
            }
        }
    }
}

if (!function_exists('mask_nik')) {
    /**
     * Samarkan NIK agar tidak bocor di tampilan publik / log.
     * Contoh: 7322012345670001 -> 732201******0001
     */
    function mask_nik(?string $nik): string
    {
        if (empty($nik)) {
            return '-';
        }

        $length = strlen($nik);
        if ($length <= 8) {
            return str_repeat('*', $length);
        }

        $prefix = substr($nik, 0, 6);
        $suffix = substr($nik, -4);
        $maskLength = max(4, $length - 10);

        return $prefix . str_repeat('*', $maskLength) . $suffix;
    }
}

