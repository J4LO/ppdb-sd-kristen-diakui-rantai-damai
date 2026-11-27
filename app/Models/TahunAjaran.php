<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TahunAjaran extends Model
{
    use HasFactory;

    protected $table = 'tb_tahun_ajaran';
    protected $primaryKey = 'id_tahun_ajaran';
    public $timestamps = false;

    protected $fillable = [
        'id_tahun_ajaran',
        'tahun_ajaran',
        'mulai_pendaftaran',
        'batas_pendaftaran',
        'kuota',
        'biaya_pendaftaran',
        'biaya_pembangunan',
        'biaya_buku',
        'biaya_seragam',
        'biaya_daftar_ulang',
        'status',
        'tgl_seleksi',
        'nama_kepala_sekolah',
        'cicilan_aktif',
        'jumlah_cicilan_maks',
        'dp_tipe',
        'dp_nilai',
        'jatuh_tempo_hari',
        'catatan_cicilan',
    ];

    protected $casts = [
        'mulai_pendaftaran'   => 'date',
        'batas_pendaftaran'   => 'date',
        'tgl_seleksi'         => 'date',
        'kuota'               => 'integer',
        'biaya_pendaftaran'   => 'decimal:2',
        'biaya_pembangunan'   => 'decimal:2',
        'biaya_buku'          => 'decimal:2',
        'biaya_seragam'       => 'decimal:2',
        'biaya_daftar_ulang'  => 'decimal:2',
        'cicilan_aktif'       => 'boolean',
        'jumlah_cicilan_maks' => 'integer',
        'dp_nilai'            => 'decimal:2',
        'jatuh_tempo_hari'    => 'integer',
    ];

    public function calonSiswa()
    {
        return $this->hasMany(CalonSiswa::class, 'id_tahun_ajaran', 'id_tahun_ajaran');
    }

    public function casis()
    {
        return $this->calonSiswa();
    }

    /**
     * Mengambil 3 komponen rincian biaya masuk/daftar ulang secara terstruktur
     */
    public function getBiayaComponentsAttribute(): array
    {
        $total = (float) ($this->biaya_daftar_ulang ?? 0);
        $pembangunan = (float) ($this->biaya_pembangunan ?? 0);
        $buku = (float) ($this->biaya_buku ?? 0);
        $seragam = (float) ($this->biaya_seragam ?? 0);

        // Fallback jika belum terisi
        if ($pembangunan <= 0 && $buku <= 0 && $seragam <= 0 && $total > 0) {
            $pembangunan = round($total * 0.60, 2);
            $buku = round($total * 0.20, 2);
            $seragam = $total - $pembangunan - $buku;
        }

        return [
            (object) [
                'nama_biaya' => 'Uang Pembangunan & Sarana',
                'nominal' => $pembangunan,
                'keterangan' => 'Fasilitas & sarana pembelajaran sekolah',
            ],
            (object) [
                'nama_biaya' => 'Buku Paket Pelajaran & Modul',
                'nominal' => $buku,
                'keterangan' => 'Buku paket & modul belajar 1 tahun ajaran',
            ],
            (object) [
                'nama_biaya' => 'Seragam Sekolah & Atribut',
                'nominal' => $seragam,
                'keterangan' => 'Seragam lengkap beserta kelengkapan atribut',
            ],
        ];
    }

    // Accessors untuk kompatibilitas kode lama
    public function getTahunAjarAttribute()
    {
        return $this->tahun_ajaran;
    }

    public function getIdAjarAttribute()
    {
        return $this->id_tahun_ajaran;
    }

    /**
     * Total biaya daftar ulang yang selalu konsisten dengan jumlah rincian komponen.
     */
    public function getTotalBiayaDaftarUlangAttribute(): float
    {
        $komponen = (float) ($this->biaya_pembangunan ?? 0)
            + (float) ($this->biaya_buku ?? 0)
            + (float) ($this->biaya_seragam ?? 0);

        if ($komponen > 0) {
            return $komponen;
        }

        return (float) ($this->biaya_daftar_ulang ?? 0);
    }

    /**
     * Hitung jumlah calon siswa yang dinyatakan lulus/diterima pada tahun ajaran ini.
     * Menggunakan tb_calon_siswa.status_pendaftaran = 'Diterima' (soft-deleted otomatis dikecualikan).
     */
    public function jumlahLulus(): int
    {
        return CalonSiswa::where('id_tahun_ajaran', $this->id_tahun_ajaran)
            ->where('status_pendaftaran', 'Diterima')
            ->count();
    }

    /**
     * Cek apakah kuota pada tahun ajaran ini dibatasi (tidak null dan > 0).
     */
    public function kuotaTerbatas(): bool
    {
        return $this->kuota !== null && (int) $this->kuota > 0;
    }

    /**
     * Sisa kuota kursi; null jika kuota tanpa batas.
     */
    public function sisaKuota(): ?int
    {
        if (!$this->kuotaTerbatas()) {
            return null;
        }

        return max(0, (int) $this->kuota - $this->jumlahLulus());
    }

    /**
     * Cek apakah kuota penerimaan sudah penuh.
     */
    public function kuotaPenuh(): bool
    {
        return $this->kuotaTerbatas() && $this->jumlahLulus() >= (int) $this->kuota;
    }

    /**
     * Hitung nominal DP / cicilan pertama berdasarkan pengaturan tahun ajaran.
     */
    public function hitungNominalDp(?float $totalBiaya = null): float
    {
        $total = $totalBiaya ?? $this->total_biaya_daftar_ulang;
        if ($total <= 0) {
            return 0;
        }

        if (!$this->cicilan_aktif) {
            return $total;
        }

        $nilai = (float) ($this->dp_nilai ?? 50);
        if (($this->dp_tipe ?? 'persen') === 'persen') {
            $dp = round($total * (min(100, max(1, $nilai)) / 100));
        } else {
            $dp = round(max(1, $nilai));
        }

        return min($total, max(0, $dp));
    }

    /**
     * Hitung rincian cicilan (DP dan sisa) untuk tampilan landing page & pratinjau.
     */
    public function hitungRincianCicilan(?float $totalBiaya = null): array
    {
        $total = $totalBiaya ?? $this->total_biaya_daftar_ulang;
        $dp = $this->hitungNominalDp($total);
        $sisa = max(0, $total - $dp);

        return [
            'cicilan_aktif' => (bool) ($this->cicilan_aktif ?? true),
            'total'         => $total,
            'dp'            => $dp,
            'sisa'          => $sisa,
            'jumlah_maks'   => (int) ($this->jumlah_cicilan_maks ?? 2),
            'jatuh_tempo'   => $this->jatuh_tempo_hari ? (int) $this->jatuh_tempo_hari : null,
            'catatan'       => $this->catatan_cicilan,
        ];
    }
}

