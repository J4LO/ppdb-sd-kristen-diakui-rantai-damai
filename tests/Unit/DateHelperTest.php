<?php

namespace Tests\Unit;

use Carbon\Carbon;
use Tests\TestCase;

class DateHelperTest extends TestCase
{
    public function test_format_date_handles_null_empty_and_invalid_values(): void
    {
        $this->assertSame('-', formatDate(null));
        $this->assertSame('-', formatDate(''));
        $this->assertSame('', formatDate('', ''));
        $this->assertSame('-', formatDate('   '));
        $this->assertSame('-', formatDate('0000-00-00'));
        $this->assertSame('-', formatDate('00/00/0000'));
        $this->assertSame('-', formatDate('invalid-date'));
        $this->assertSame('-', formatDate('31/02/2008'));
        $this->assertSame('-', formatDate('2008-02-31'));
    }

    public function test_format_date_zero_pads_single_digits_and_supports_various_inputs(): void
    {
        $this->assertSame('05/03/2008', formatDate('2008-03-05'));
        $this->assertSame('05/03/2008', formatDate('2008-3-5'));
        $this->assertSame('05/03/2008', formatDate('5/3/2008'));
        $this->assertSame('05/03/2008', formatDate(Carbon::create(2008, 3, 5, 0, 0, 0, 'UTC')));

        $ts = Carbon::create(2008, 3, 5, 12, 0, 0, school_timezone())->timestamp;
        $this->assertSame('05/03/2008', formatDate($ts));
    }

    public function test_parse_date_validates_month_ends_and_leap_years_strictly(): void
    {
        $this->assertSame('2008-01-31', parseDate('31/01/2008'));
        $this->assertSame('2008-04-30', parseDate('30/04/2008'));
        $this->assertNull(parseDate('31/04/2008'));

        // Tahun kabisat 2008 valid, bukan kabisat 2007 invalid
        $this->assertSame('2008-02-29', parseDate('29/02/2008'));
        $this->assertNull(parseDate('29/02/2007'));
        $this->assertNull(parseDate('31/02/2008'));

        $this->assertSame('2008-03-05', parseDate('2008-03-05'));
        $this->assertNull(parseDate(null));
        $this->assertNull(parseDate(''));
    }

    public function test_timezone_boundaries_never_shift_birthdates_but_convert_timestamps(): void
    {
        // Tanggal kalender murni (DATE) di awal hari UTC tidak boleh bergeser menjadi 04/03 atau 06/03
        $birthdateUtc = Carbon::createFromFormat('Y-m-d H:i:s', '2008-03-05 00:00:00', 'UTC');
        $this->assertSame('05/03/2008', formatDate($birthdateUtc));
        $this->assertSame('05/03/2008', formatDate('2008-03-05'));

        // Timestamp UTC 29 Nov 2026 18:30 -> di Asia/Makassar (+8) menjadi 30 Nov 2026 02:30 WITA
        $this->assertSame('30/11/2026', formatDate('2026-11-29 18:30:00'));
        $this->assertSame('30/11/2026 02:30', formatDateTime('2026-11-29 18:30:00'));
        $this->assertSame('30/11/2026 02:30 ' . school_timezone_label(), formatDateTime('2026-11-29 18:30:00', true));

        // Roundtrip datetime dari input lokal dd/mm/yyyy HH:mm -> UTC -> tampil kembali lokal sama persis
        $utcStored = parseDateTime('30/11/2026 16:30', 'Asia/Makassar');
        $this->assertSame('2026-11-30 08:30:00', $utcStored);
        $this->assertSame('30/11/2026 16:30', formatDateTime($utcStored));
    }

    public function test_normalize_date_input_preserves_invalid_strings_for_validation(): void
    {
        $this->assertNull(normalizeDateInput(''));
        $this->assertNull(normalizeDateInput(null));
        $this->assertSame('2008-03-05', normalizeDateInput('05/03/2008'));
        $this->assertSame('2008-03-05', normalizeDateInput('2008-03-05'));
        $this->assertSame('31/02/2008', normalizeDateInput('31/02/2008'));
    }
}
