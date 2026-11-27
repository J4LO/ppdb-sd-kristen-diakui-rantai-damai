<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CicilanDaftarUlang extends Model
{
    protected $table = 'cicilan_daftar_ulang';

    protected $fillable = [
        'id_daftar_ulang',
        'id_calon_siswa',
        'urutan',
        'nominal',
        'jatuh_tempo',
        'status',
        'tanggal_bayar',
    ];

    protected $casts = [
        'urutan'        => 'integer',
        'nominal'       => 'decimal:2',
        'jatuh_tempo'   => 'date',
        'tanggal_bayar' => 'datetime',
    ];

    public function daftarUlang()
    {
        return $this->belongsTo(DaftarUlang::class, 'id_daftar_ulang', 'id_daftar_ulang');
    }

    public function calonSiswa()
    {
        return $this->belongsTo(CalonSiswa::class, 'id_calon_siswa', 'id_calon_siswa');
    }

    /**
     * Sinkronkan status setiap termin berdasarkan total pembayaran yang sudah lunas.
     */
    public static function syncFromDaftarUlang(DaftarUlang $daftarUlang, ?\Carbon\CarbonInterface $tanggalBayar = null): void
    {
        $termins = static::where('id_daftar_ulang', $daftarUlang->id_daftar_ulang)
            ->orderBy('urutan')
            ->get();

        if ($termins->isEmpty()) {
            return;
        }

        $totalLunas = (float) $daftarUlang->pembayaranDaftarUlang()
            ->whereIn('status_du', ['Lunas', 'Diterima'])
            ->sum('jml_bayar_du');

        $hasPending = $daftarUlang->pembayaranDaftarUlang()
            ->whereIn('status_du', ['Menunggu', 'Pending'])
            ->exists();

        $sisaTerbayar = $totalLunas;
        $pendingMarked = false;

        foreach ($termins as $termin) {
            $nominal = (float) $termin->nominal;
            if ($sisaTerbayar + 0.01 >= $nominal && $nominal > 0) {
                $termin->update([
                    'status' => 'Lunas',
                    'tanggal_bayar' => $termin->tanggal_bayar ?? ($tanggalBayar ?? now()),
                ]);
                $sisaTerbayar = max(0, $sisaTerbayar - $nominal);
            } elseif ($hasPending && !$pendingMarked) {
                $termin->update([
                    'status' => 'Pending',
                    'tanggal_bayar' => null,
                ]);
                $pendingMarked = true;
            } else {
                $termin->update([
                    'status' => 'Belum Bayar',
                    'tanggal_bayar' => null,
                ]);
            }
        }
    }
}
