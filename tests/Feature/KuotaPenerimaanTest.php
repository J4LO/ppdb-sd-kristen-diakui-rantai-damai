<?php

namespace Tests\Feature;

use App\Models\CalonSiswa;
use App\Models\Pembayaran;
use App\Models\Seleksi;
use App\Models\TahunAjaran;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class KuotaPenerimaanTest extends TestCase
{
    private array $createdUsers = [];
    private array $createdCasis = [];
    private array $createdPembayaran = [];
    private array $createdSeleksi = [];
    private array $createdTa = [];

    protected function tearDown(): void
    {
        foreach ($this->createdSeleksi as $s) {
            $s?->delete();
        }
        foreach ($this->createdPembayaran as $p) {
            $p?->delete();
        }
        foreach ($this->createdCasis as $c) {
            $c?->forceDelete();
        }
        foreach ($this->createdUsers as $u) {
            $u?->delete();
        }
        foreach ($this->createdTa as $ta) {
            $ta?->delete();
        }
        Cache::forget('aktiv_tahun_ajaran');
        parent::tearDown();
    }

    private function createTahunAjaran(?int $kuota, string $status = 'Berlangsung'): TahunAjaran
    {
        $ta = TahunAjaran::create([
            'tahun_ajaran' => '209' . rand(0, 9) . '/209' . rand(0, 9),
            'mulai_pendaftaran' => now()->subDays(5)->toDateString(),
            'batas_pendaftaran' => now()->addDays(30)->toDateString(),
            'status' => $status,
            'tgl_seleksi' => now()->addDays(10)->toDateString(),
            'kuota' => $kuota,
            'biaya_pendaftaran' => 20000,
            'biaya_pembangunan' => 200000,
            'biaya_buku' => 100000,
            'biaya_seragam' => 100000,
            'biaya_daftar_ulang' => 400000,
        ]);
        $this->createdTa[] = $ta;
        return $ta;
    }

    private function createStudent(TahunAjaran $ta, ?string $statusPendaftaran = 'Menunggu', bool $lunasBayar = false): array
    {
        $suffix = time() . rand(1000, 9999);
        $user = User::create([
            'nama' => 'Siswa ' . $suffix,
            'username' => 'kuota_' . $suffix,
            'email' => 'kuota_' . $suffix . '@example.test',
            'password' => Hash::make('password123'),
            'role' => 'Orang Tua',
        ]);
        $this->createdUsers[] = $user;

        $casis = CalonSiswa::create([
            'id_user' => $user->id_user,
            'id_tahun_ajaran' => $ta->id_tahun_ajaran,
            'no_registrasi' => 'REG-KT-' . $suffix,
            'nama_calon_siswa' => 'Casis ' . $suffix,
            'jenis_kelamin' => 'Laki-Laki',
            'tgl_lahir' => '2019-01-01',
            'status_pendaftaran' => $statusPendaftaran,
        ]);
        $this->createdCasis[] = $casis;

        $pembayaran = null;
        if ($lunasBayar) {
            $pembayaran = Pembayaran::create([
                'id_calon_siswa' => $casis->id_calon_siswa,
                'order_id' => 'PAY-KT-' . $suffix,
                'jml_bayar' => 20000,
                'status_pembayaran' => 'Lunas',
            ]);
            $this->createdPembayaran[] = $pembayaran;
        }

        return [$user, $casis, $pembayaran];
    }

    public function test_tahun_ajaran_quota_helpers_and_null_or_zero_unlimited(): void
    {
        $taLimited = $this->createTahunAjaran(3, 'Belum Dimulai');
        $taOther = $this->createTahunAjaran(2, 'Belum Dimulai');

        // Menunggu, null, Ditolak tidak menghabiskan kuota; tahun ajaran lain tidak dihitung
        $this->createStudent($taLimited, 'Menunggu');
        $this->createStudent($taLimited, null);
        $this->createStudent($taLimited, 'Ditolak');
        $this->createStudent($taOther, 'Diterima');

        $this->assertTrue($taLimited->kuotaTerbatas());
        $this->assertSame(0, $taLimited->jumlahLulus());
        $this->assertSame(3, $taLimited->sisaKuota());
        $this->assertFalse($taLimited->kuotaPenuh());

        // 2 Diterima -> sisa 1; lalu 1 diubah ke Ditolak -> sisa 2
        [, $c1] = $this->createStudent($taLimited, 'Diterima');
        [, $c2] = $this->createStudent($taLimited, 'Diterima');
        $this->assertSame(2, $taLimited->jumlahLulus());
        $this->assertSame(1, $taLimited->sisaKuota());

        $c2->update(['status_pendaftaran' => 'Ditolak']);
        $this->assertSame(1, $taLimited->jumlahLulus());
        $this->assertSame(2, $taLimited->sisaKuota());

        // Kuota null & 0 -> tanpa batas
        $taNull = $this->createTahunAjaran(null, 'Belum Dimulai');
        $taZero = $this->createTahunAjaran(0, 'Belum Dimulai');
        $this->createStudent($taNull, 'Diterima');
        $this->assertFalse($taNull->kuotaTerbatas());
        $this->assertNull($taNull->sisaKuota());
        $this->assertFalse($taNull->kuotaPenuh());

        $this->assertFalse($taZero->kuotaTerbatas());
        $this->assertNull($taZero->sisaKuota());
        $this->assertFalse($taZero->kuotaPenuh());
    }

    public function test_registration_is_not_blocked_even_when_10_menunggu_exceed_kuota_3(): void
    {
        $taAktif = TahunAjaran::where('status', 'Berlangsung')->first();
        $this->assertNotNull($taAktif);
        $origKuota = $taAktif->kuota;

        try {
            $taAktif->update(['kuota' => 3]);
            for ($i = 0; $i < 10; $i++) {
                $this->createStudent($taAktif, 'Menunggu');
            }

            $suffix = time() . rand(100, 999);
            $newUser = User::create([
                'nama' => 'Pendaftar Baru',
                'username' => 'baru_' . $suffix,
                'email' => 'baru_' . $suffix . '@example.test',
                'password' => Hash::make('password123'),
                'role' => 'Orang Tua',
            ]);
            $this->createdUsers[] = $newUser;

            $resForm = $this->actingAs($newUser)->get(route('formcasis'));
            $resForm->assertOk();
            $resForm->assertDontSee('sudah penuh');

            $resPost = $this->actingAs($newUser)->post(route('prosescasis'), [
                'nik' => '320101010101' . rand(1000, 9999),
                'nama' => 'Calon Baru Lolos Kuota',
                'tempat_lahir' => 'Jakarta',
                'tanggal_lahir' => '2019-03-03',
                'jenis_kelamin' => 'Laki-Laki',
                'jml_saudara' => 1,
                'alamat' => 'Jl. Merdeka 1',
                'nama_ayah' => 'Ayah Test Kuota',
                'nama_ibu' => 'Ibu Test Kuota',
                'no_hp' => '081234567890',
            ]);

            $resPost->assertRedirect(route('formcasis'));
            $resPost->assertSessionHas('success');
            $created = CalonSiswa::where('id_user', $newUser->id_user)->first();
            $this->assertNotNull($created);
            $this->createdCasis[] = $created;
        } finally {
            $taAktif->update(['kuota' => $origKuota]);
        }
    }

    public function test_all_graduation_paths_enforce_quota_and_rollback_batch_on_overflow(): void
    {
        $admin = User::where('role', 'Admin')->first();
        $panitia = User::where('role', 'Panitia')->first();
        $this->assertNotNull($admin);
        $this->assertNotNull($panitia);

        $taAktif = TahunAjaran::where('status', 'Berlangsung')->first();
        $this->assertNotNull($taAktif);
        $origKuota = $taAktif->kuota;

        try {
            $alreadyLulus = $taAktif->jumlahLulus();
            $taAktif->update(['kuota' => $alreadyLulus + 3]);

            // Buat 2 siswa sudah lulus (sisa 1 kursi)
            [, $lulus1] = $this->createStudent($taAktif, 'Diterima', true);
            [, $lulus2] = $this->createStudent($taAktif, 'Diterima', true);

            // Siswa ke-3 dan ke-4 (masih Menunggu)
            [, $kandidat3, $pay3] = $this->createStudent($taAktif, 'Menunggu', true);
            [, $kandidat4, $pay4] = $this->createStudent($taAktif, 'Menunggu', true);

            // 1. Panitia simpan evaluasi ke-3 (Lulus) -> berhasil karena sisa 1
            $this->actingAs($panitia);
            $resSimpan3 = $this->post(route('simpan', $kandidat3->id_calon_siswa), [
                'nilai_baca' => 90,
                'nilai_tulis' => 90,
                'nilai_hitung' => 90,
                'tgl_seleksi' => now()->toDateString(),
            ]);
            $resSimpan3->assertRedirect(route('nilai'));
            $resSimpan3->assertSessionHas('success');
            $s3 = Seleksi::where('id_pembayaran', $pay3->id_pembayaran)->first();
            $this->assertNotNull($s3);
            $this->createdSeleksi[] = $s3;

            // Buat nilai Lulus untuk kandidat 4 juga (draft) -> total draft Lulus = 2, sisa kuota = 1
            $s4 = Seleksi::create([
                'id_pembayaran' => $pay4->id_pembayaran,
                'nilai_baca' => 90,
                'nilai_tulis' => 90,
                'nilai_hitung' => 90,
                'total_nilai' => 270,
                'hasil_seleksi' => 'Lulus',
            ]);
            $this->createdSeleksi[] = $s4;

            // 2. Publikasi massal melebihi sisa (2 Lulus baru > sisa 1) -> seluruh batch ditolak
            $resPublish = $this->post(route('panitia.pengumuman.publikasikan'));
            $resPublish->assertSessionHas('error');
            $s3->refresh();
            $s4->refresh();
            $this->assertNull($s3->diumumkan_pada);
            $this->assertNull($s4->diumumkan_pada);

            // Route kompatibilitas updateStatusSeleksi juga menolak
            $resCompat = $this->post(route('panitia.pengumuman.updateStatusSeleksi'));
            $resCompat->assertSessionHas('error');

            // 3. Admin override kandidat 3 menjadi Diterima (sisa 1 -> 0) -> berhasil
            $this->actingAs($admin);
            $resOverride3 = $this->post(route('verifikasidokumen.override', $kandidat3->id_calon_siswa), [
                'status_pendaftaran' => 'Diterima',
                'alasan' => 'Diterima memenuhi kuota terakhir',
            ]);
            $resOverride3->assertSessionHas('success');
            $kandidat3->refresh();
            $this->assertSame('Diterima', $kandidat3->status_pendaftaran);

            // 4. Sekarang kuota penuh (sisa 0):
            //    - Override admin pada kandidat 4 ditolak
            $resOverride4 = $this->post(route('verifikasidokumen.override', $kandidat4->id_calon_siswa), [
                'status_pendaftaran' => 'Diterima',
                'alasan' => 'Coba melebihi kuota',
            ]);
            $resOverride4->assertSessionHas('error');
            $kandidat4->refresh();
            $this->assertSame('Menunggu', $kandidat4->status_pendaftaran);

            //    - Simpan evaluasi Lulus pada kandidat baru ditolak oleh PanitiaController@simpan
            [, $kandidat5] = $this->createStudent($taAktif, 'Menunggu', true);
            $this->actingAs($panitia);
            $resSimpan5 = $this->post(route('simpan', $kandidat5->id_calon_siswa), [
                'nilai_baca' => 95,
                'nilai_tulis' => 95,
                'nilai_hitung' => 95,
                'tgl_seleksi' => now()->toDateString(),
            ]);
            $resSimpan5->assertSessionHas('error');
        } finally {
            $taAktif->update(['kuota' => $origKuota]);
        }
    }

    public function test_partial_tahun_ajaran_update_does_not_overwrite_kuota(): void
    {
        $admin = User::where('role', 'Admin')->first();
        $this->assertNotNull($admin);

        $ta = $this->createTahunAjaran(42, 'Belum Dimulai');

        $this->actingAs($admin)->post(route('tahun.update', $ta->id_tahun_ajaran), [
            'tahun_ajaran' => $ta->tahun_ajaran,
            'status' => $ta->status,
            'biaya_pendaftaran' => 25000,
        ])->assertRedirect(route('beranda.tahun'));

        $ta->refresh();
        $this->assertSame(42, (int) $ta->kuota);
    }
}
