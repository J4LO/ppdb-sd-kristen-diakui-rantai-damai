<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class DaftarUlang extends Model
{
    use HasFactory;

    protected $table = 'tb_daftar_ulang';
    protected $primaryKey = 'id_daftar_ulang';
    public $timestamps = false;

    protected $fillable = [
        'id_daftar_ulang',
        'id_seleksi',
        'tgl_daftar_ulang',
        'status_daftar_ulang',
        'status_berkas',
        'jenis_berkas',
        'tgl_berkas_diterima',
        'penerima_berkas',
        'catatan_berkas',
        'tgl_jatuh_tempo_du',
    ];

    protected $casts = [
        'tgl_daftar_ulang' => 'date',
        'tgl_berkas_diterima' => 'datetime',
        'tgl_jatuh_tempo_du' => 'datetime',
    ];

    public function seleksi()
    {
        return $this->belongsTo(Seleksi::class, 'id_seleksi', 'id_seleksi');
    }

    public function pembayaranDaftarUlang()
    {
        return $this->hasMany(PembayaranDaftarUlang::class, 'id_daftar_ulang', 'id_daftar_ulang');
    }

    public function pembayaranTerakhir()
    {
        return $this->hasOne(PembayaranDaftarUlang::class, 'id_daftar_ulang', 'id_daftar_ulang')
            ->latestOfMany('id_bayar_daftar_ulang');
    }

    public function cicilanDaftarUlang()
    {
        return $this->hasMany(CicilanDaftarUlang::class, 'id_daftar_ulang', 'id_daftar_ulang')
            ->orderBy('urutan');
    }

    // Helper untuk mengambil data calon siswa melalui seleksi
    public function getCalonSiswaAttribute()
    {
        return $this->seleksi ? $this->seleksi->calonSiswa : null;
    }

    public function getCasisAttribute()
    {
        return $this->calonSiswa;
    }

    // Kompatibilitas untuk view lama yang memanggil $daftarUlang->pendaftaran
    public function getPendaftaranAttribute()
    {
        return $this->calonSiswa;
    }

    // Accessor kompatibilitas nilai pembayaran
    public function getJumlahBayarAttribute()
    {
        return $this->pembayaranTerakhir ? $this->pembayaranTerakhir->jml_bayar_du : 0;
    }

    public function getStatusBayarAttribute()
    {
        if ($this->status_daftar_ulang === 'Selesai') {
            return 'Berhasil';
        }
        $last = $this->pembayaranTerakhir;
        if (!$last) {
            return 'Menunggu Konfirmasi';
        }
        if (in_array($last->status_du, ['Lunas', 'Diterima'])) {
            return 'Berhasil';
        }
        if (in_array($last->status_du, ['Ditolak', 'Gagal'])) {
            return 'Gagal';
        }
        return 'Menunggu Konfirmasi';
    }

    public function getBuktiPembayaranAttribute()
    {
        return $this->pembayaranTerakhir ? $this->pembayaranTerakhir->bukti_bayar_du : null;
    }

    public function getMetodePembayaranAttribute()
    {
        $last = $this->pembayaranTerakhir;
        if (!$last) {
            return 'Transfer Bank';
        }
        return $last->jenis_bayar_du === 'Cicil' ? 'Cicilan (DP)' : 'Lunas';
    }

    public function getTotalBiayaAttribute()
    {
        return $this->calonSiswa?->tahunAjaran?->biaya_daftar_ulang ?? 5000000;
    }

    /**
     * Hitung nominal minimum pembayaran awal (DP/termin 1 atau penuh jika cicilan nonaktif).
     */
    public function resolveMinimumPembayaranAwal(?float $totalBiayaOverride = null): float
    {
        $tahunAjar = $this->calonSiswa?->tahunAjaran;
        $totalBiaya = $totalBiayaOverride ?? (float) ($tahunAjar?->biaya_daftar_ulang ?? 1000000);
        if ($totalBiaya <= 0) {
            return 0.0;
        }

        // Gunakan nominal termin pertama tersimpan jika jadwal cicilan sudah terbentuk
        $terminPertama = $this->relationLoaded('cicilanDaftarUlang')
            ? $this->cicilanDaftarUlang->sortBy('urutan')->first()
            : $this->cicilanDaftarUlang()->orderBy('urutan')->first();

        if ($terminPertama && (float) $terminPertama->nominal > 0) {
            return min($totalBiaya, (float) $terminPertama->nominal);
        }

        if ($tahunAjar) {
            return (float) $tahunAjar->hitungNominalDp($totalBiaya);
        }

        return round($totalBiaya * 0.5);
    }

    /**
     * Total nominal pembayaran daftar ulang yang berstatus Lunas atau Diterima.
     */
    public function getTotalTerbayarLunas(): float
    {
        if ($this->relationLoaded('pembayaranDaftarUlang')) {
            return (float) $this->pembayaranDaftarUlang
                ->whereIn('status_du', ['Lunas', 'Diterima'])
                ->sum('jml_bayar_du');
        }

        return (float) $this->pembayaranDaftarUlang()
            ->whereIn('status_du', ['Lunas', 'Diterima'])
            ->sum('jml_bayar_du');
    }

    /**
     * Cek apakah syarat pembayaran awal (lunas atau minimal DP/termin 1) sudah terpenuhi.
     */
    public function isPembayaranAwalTerpenuhi(?float $totalBiayaOverride = null, ?float $totalTerbayarOverride = null): bool
    {
        $totalTerbayar = $totalTerbayarOverride ?? $this->getTotalTerbayarLunas();
        $minAwal = $this->resolveMinimumPembayaranAwal($totalBiayaOverride);

        return $totalTerbayar > 0 && ($totalTerbayar + 0.01 >= $minAwal);
    }

    /**
     * Daftar ulang hanya selesai jika pembayaran awal/lunas terpenuhi DAN berkas fisik dikonfirmasi Diterima admin.
     */
    public function isAdministrasiSelesai(?float $totalBiayaOverride = null, ?float $totalTerbayarOverride = null): bool
    {
        if ($this->status_daftar_ulang === 'Batal') {
            return false;
        }

        return $this->status_berkas === 'Diterima'
            && $this->isPembayaranAwalTerpenuhi($totalBiayaOverride, $totalTerbayarOverride);
    }

    /**
     * Sinkronkan status_daftar_ulang dan tgl_jatuh_tempo_du berdasarkan pembayaran lunas dan konfirmasi berkas.
     */
    public function sinkronisasiStatusPenyelesaian(
        ?float $totalBiayaOverride = null,
        ?\Carbon\CarbonInterface $waktuPembayaran = null
    ): string {
        if ($this->status_daftar_ulang === 'Batal') {
            return 'Batal';
        }

        $tahunAjar = $this->calonSiswa?->tahunAjaran;
        $totalBiaya = $totalBiayaOverride ?? (float) ($tahunAjar?->biaya_daftar_ulang ?? 1000000);
        $totalLunas = (float) $this->pembayaranDaftarUlang()
            ->whereIn('status_du', ['Lunas', 'Diterima'])
            ->sum('jml_bayar_du');

        $minAwal = $this->resolveMinimumPembayaranAwal($totalBiaya);
        $pembayaranAwalTerpenuhi = $totalLunas > 0 && ($totalLunas + 0.01 >= $minAwal);

        if ($pembayaranAwalTerpenuhi && !$this->tgl_jatuh_tempo_du && $totalLunas < $totalBiaya) {
            $hariJatuhTempo = max(1, (int) ($tahunAjar?->jatuh_tempo_hari ?? 30));
            $basisWaktu = $waktuPembayaran ?? now();
            $this->tgl_jatuh_tempo_du = \Carbon\Carbon::parse($basisWaktu)->addDays($hariJatuhTempo);
        }

        if ($pembayaranAwalTerpenuhi && $this->status_berkas === 'Diterima') {
            $this->status_daftar_ulang = 'Selesai';
        } elseif ($pembayaranAwalTerpenuhi) {
            $this->status_daftar_ulang = 'Menunggu Berkas';
        } else {
            $this->status_daftar_ulang = 'Menunggu';
        }

        $this->save();

        return $this->status_daftar_ulang;
    }
}
