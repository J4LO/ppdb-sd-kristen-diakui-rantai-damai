<?php

namespace Tests\Feature;

use App\Models\CalonSiswa;
use App\Models\CicilanDaftarUlang;
use App\Models\DaftarUlang;
use App\Models\Pembayaran;
use App\Models\PembayaranDaftarUlang;
use App\Models\Seleksi;
use App\Models\TahunAjaran;
use App\Models\User;
use App\Services\MidtransService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CicilanDaftarUlangTest extends TestCase
{
    public function test_hitung_rincian_cicilan_persen_nominal_dan_nonaktif(): void
    {
        $ta = new TahunAjaran([
            'biaya_pembangunan' => 200000,
            'biaya_buku' => 100000,
            'biaya_seragam' => 100000,
            'biaya_daftar_ulang' => 400000,
            'cicilan_aktif' => true,
            'jumlah_cicilan_maks' => 2,
            'dp_tipe' => 'persen',
            'dp_nilai' => 50,
            'jatuh_tempo_hari' => 30,
        ]);

        $rincianPersen = $ta->hitungRincianCicilan(400000);
        $this->assertTrue($rincianPersen['cicilan_aktif']);
        $this->assertEquals(200000, $rincianPersen['dp']);
        $this->assertEquals(200000, $rincianPersen['sisa']);

        $ta->dp_tipe = 'nominal';
        $ta->dp_nilai = 150000;
        $rincianNominal = $ta->hitungRincianCicilan(400000);
        $this->assertEquals(150000, $rincianNominal['dp']);
        $this->assertEquals(250000, $rincianNominal['sisa']);

        $ta->cicilan_aktif = false;
        $rincianNonaktif = $ta->hitungRincianCicilan(400000);
        $this->assertFalse($rincianNonaktif['cicilan_aktif']);
        $this->assertEquals(400000, $rincianNonaktif['dp']);
        $this->assertEquals(0, $rincianNonaktif['sisa']);
    }

    public function test_admin_update_cicilan_validation_and_cache_invalidation(): void
    {
        $admin = User::where('role', 'admin')->first();
        $tahunAjar = TahunAjaran::where('status', 'Aktif')->first() ?? TahunAjaran::first();

        $this->assertNotNull($admin, 'Admin user must exist for test.');
        $this->assertNotNull($tahunAjar, 'TahunAjaran row must exist for test.');

        $original = $tahunAjar->only([
            'tahun_ajaran',
            'status',
            'biaya_pendaftaran',
            'biaya_daftar_ulang',
            'biaya_pembangunan',
            'biaya_buku',
            'biaya_seragam',
            'cicilan_aktif',
            'jumlah_cicilan_maks',
            'dp_tipe',
            'dp_nilai',
            'jatuh_tempo_hari',
            'catatan_cicilan',
        ]);

        $basePayload = [
            'tahun_ajaran' => $tahunAjar->tahun_ajaran,
            'status' => $tahunAjar->status,
            'biaya_pendaftaran' => (int) $tahunAjar->biaya_pendaftaran,
            'biaya_pembangunan' => (int) $tahunAjar->biaya_pembangunan,
            'biaya_buku' => (int) $tahunAjar->biaya_buku,
            'biaya_seragam' => (int) $tahunAjar->biaya_seragam,
            'cicilan_aktif' => '1',
            'jumlah_cicilan_maks' => 2,
            'dp_tipe' => 'persen',
            'dp_nilai' => 50,
            'jatuh_tempo_hari' => 30,
            'catatan_cicilan' => 'buku, seragam, dan uang muka pembangunan',
        ];

        try {
            $this->actingAs($admin);

            // 1. Reject jumlah_cicilan_maks > 12
            $resMax = $this->post(route('tahun.update', $tahunAjar->id_tahun_ajaran), array_merge($basePayload, [
                'jumlah_cicilan_maks' => 13,
            ]));
            $resMax->assertSessionHasErrors('jumlah_cicilan_maks');

            // 2. Reject dp_nilai > 100 when dp_tipe = persen
            $resPersen = $this->post(route('tahun.update', $tahunAjar->id_tahun_ajaran), array_merge($basePayload, [
                'dp_tipe' => 'persen',
                'dp_nilai' => 120,
            ]));
            $resPersen->assertSessionHasErrors('dp_nilai');

            // 3. Reject dp_nilai > totalBiaya when dp_tipe = nominal
            $totalBiaya = (int) $tahunAjar->biaya_pembangunan + (int) $tahunAjar->biaya_buku + (int) $tahunAjar->biaya_seragam;
            $resNominal = $this->post(route('tahun.update', $tahunAjar->id_tahun_ajaran), array_merge($basePayload, [
                'dp_tipe' => 'nominal',
                'dp_nilai' => $totalBiaya + 50000,
            ]));
            $resNominal->assertSessionHasErrors('dp_nilai');

            // 4. Valid update clears cache and persists new values
            Cache::put('aktiv_tahun_ajaran', $tahunAjar, 60);
            $resValid = $this->post(route('tahun.update', $tahunAjar->id_tahun_ajaran), array_merge($basePayload, [
                'dp_tipe' => 'nominal',
                'dp_nilai' => 150000,
                'jumlah_cicilan_maks' => 3,
            ]));
            $resValid->assertSessionHasNoErrors();
            $this->assertFalse(Cache::has('aktiv_tahun_ajaran'));

            $tahunAjar->refresh();
            $this->assertSame('nominal', $tahunAjar->dp_tipe);
            $this->assertSame(150000.0, (float) $tahunAjar->dp_nilai);
            $this->assertSame(3, (int) $tahunAjar->jumlah_cicilan_maks);
        } finally {
            $tahunAjar->update($original);
            Cache::forget('aktiv_tahun_ajaran');
        }
    }

    public function test_landing_page_renders_dynamic_cicilan_badge_and_text(): void
    {
        $tahunAjar = TahunAjaran::where('status', 'Aktif')->first() ?? TahunAjaran::first();
        $this->assertNotNull($tahunAjar);

        $original = $tahunAjar->only([
            'cicilan_aktif',
            'jumlah_cicilan_maks',
            'dp_tipe',
            'dp_nilai',
            'jatuh_tempo_hari',
            'catatan_cicilan',
        ]);

        try {
            $tahunAjar->update([
                'cicilan_aktif' => true,
                'jumlah_cicilan_maks' => 2,
                'dp_tipe' => 'persen',
                'dp_nilai' => 50,
                'jatuh_tempo_hari' => 30,
                'catatan_cicilan' => 'buku, seragam, uang muka pembangunan',
            ]);
            Cache::forget('aktiv_tahun_ajaran');

            $resOn = $this->get('/');
            $resOn->assertOk();
            $resOn->assertSee('Dapat Dicicil');
            $resOn->assertSeeInOrder(['Cicilan pertama', 'Rp 200.000', 'sisa', 'Rp 200.000']);
            $resOn->assertDontSee('Cicilan pertama Rp 500.000');

            $tahunAjar->update(['cicilan_aktif' => false]);
            Cache::forget('aktiv_tahun_ajaran');

            $resOff = $this->get('/');
            $resOff->assertOk();
            $resOff->assertDontSee('Dapat Dicicil');
            $resOff->assertSee('Dibayar lunas saat daftar ulang.');
        } finally {
            $tahunAjar->update($original);
            Cache::forget('aktiv_tahun_ajaran');
        }
    }

    public function test_cicilan_status_updates_to_lunas_on_midtrans_webhook_and_admin_verification(): void
    {
        $admin = User::where('role', 'admin')->first();
        $tahunAjar = TahunAjaran::where('status', 'Aktif')->first() ?? TahunAjaran::first();
        $this->assertNotNull($admin);
        $this->assertNotNull($tahunAjar);

        $suffix = time() . rand(100, 999);
        $user = null;
        $casis = null;
        $pembayaran = null;
        $seleksi = null;
        $daftarUlang = null;

        try {
            $user = User::create([
                'username' => 'test_du_' . $suffix,
                'email' => 'test_du_' . $suffix . '@example.test',
                'password' => Hash::make('password123'),
                'role' => 'Orang Tua',
            ]);

            $casis = CalonSiswa::create([
                'id_user' => $user->id_user,
                'id_tahun_ajaran' => $tahunAjar->id_tahun_ajaran,
                'no_registrasi' => 'REG-TEST-' . $suffix,
                'nama_calon_siswa' => 'Siswa Test Cicilan',
                'jenis_kelamin' => 'Laki-Laki',
                'tempat_lahir' => 'Jakarta',
                'tgl_lahir' => '2019-01-01',
                'alamat_tinggal' => 'Jl. Test',
                'status_pendaftaran' => 'Diterima',
            ]);

            $pembayaran = Pembayaran::create([
                'id_calon_siswa' => $casis->id_calon_siswa,
                'order_id' => 'REG-PAY-' . $suffix,
                'jml_bayar' => 20000,
                'status_pembayaran' => 'Lunas',
            ]);

            $seleksi = Seleksi::create([
                'id_pembayaran' => $pembayaran->id_pembayaran,
                'nilai_seleksi' => 90,
                'hasil_seleksi' => 'Lulus',
                'diumumkan_pada' => now(),
            ]);

            $daftarUlang = DaftarUlang::create([
                'id_seleksi' => $seleksi->id_seleksi,
                'tgl_daftar_ulang' => now()->toDateString(),
                'status_daftar_ulang' => 'Menunggu',
            ]);

            $termin1 = CicilanDaftarUlang::create([
                'id_daftar_ulang' => $daftarUlang->id_daftar_ulang,
                'id_calon_siswa' => $casis->id_calon_siswa,
                'urutan' => 1,
                'nominal' => 200000,
                'jatuh_tempo' => now()->toDateString(),
                'status' => 'Pending',
            ]);

            $termin2 = CicilanDaftarUlang::create([
                'id_daftar_ulang' => $daftarUlang->id_daftar_ulang,
                'id_calon_siswa' => $casis->id_calon_siswa,
                'urutan' => 2,
                'nominal' => 200000,
                'jatuh_tempo' => now()->addDays(30)->toDateString(),
                'status' => 'Belum Bayar',
            ]);

            $orderIdDu = 'DU-TEST-' . $suffix;
            $pembayaranDu = PembayaranDaftarUlang::create([
                'id_daftar_ulang' => $daftarUlang->id_daftar_ulang,
                'order_id_du' => $orderIdDu,
                'tgl_bayar_du' => now(),
                'jml_bayar_du' => 200000,
                'jenis_bayar_du' => 'Cicil',
                'status_du' => 'Pending',
            ]);

            // 1. Midtrans Webhook settlement -> Termin 1 menjadi Lunas, Termin 2 tetap Belum Bayar
            $this->mock(MidtransService::class, function ($mock) {
                $mock->shouldReceive('verifySignature')->andReturn(true);
            });

            $resWebhook = $this->postJson(route('midtrans.notification'), [
                'order_id' => $orderIdDu,
                'status_code' => '200',
                'gross_amount' => '200000.00',
                'signature_key' => 'mocked-signature',
                'transaction_status' => 'settlement',
                'transaction_id' => 'TRX-' . $suffix,
                'payment_type' => 'bank_transfer',
            ]);
            $resWebhook->assertOk();

            $termin1->refresh();
            $termin2->refresh();
            $this->assertSame('Lunas', $termin1->status);
            $this->assertNotNull($termin1->tanggal_bayar);
            $this->assertSame('Belum Bayar', $termin2->status);

            // 2. Verifikasi manual admin untuk pembayaran termin 2 -> Termin 2 menjadi Lunas
            $pembayaranDu2 = PembayaranDaftarUlang::create([
                'id_daftar_ulang' => $daftarUlang->id_daftar_ulang,
                'order_id_du' => 'DU-MANUAL-' . $suffix,
                'tgl_bayar_du' => now(),
                'jml_bayar_du' => 200000,
                'jenis_bayar_du' => 'Lunas',
                'status_du' => 'Menunggu',
            ]);

            $this->actingAs($admin);
            $resAdmin = $this->put(route('admin.daftar_ulang.update', $casis->id_calon_siswa), [
                'status_bayar' => 'Berhasil',
                'keterangan' => 'Terverifikasi manual',
            ]);
            $resAdmin->assertRedirect();

            $termin2->refresh();
            $this->assertSame('Lunas', $termin2->status);
            $this->assertNotNull($termin2->tanggal_bayar);
        } finally {
            if ($daftarUlang) {
                CicilanDaftarUlang::where('id_daftar_ulang', $daftarUlang->id_daftar_ulang)->delete();
                PembayaranDaftarUlang::where('id_daftar_ulang', $daftarUlang->id_daftar_ulang)->delete();
                $daftarUlang->delete();
            }
            if ($seleksi) {
                $seleksi->delete();
            }
            if ($pembayaran) {
                $pembayaran->delete();
            }
            if ($casis) {
                $casis->forceDelete();
            }
            if ($user) {
                $user->delete();
            }
        }
    }

    public function test_existing_student_schedule_is_unaffected_when_admin_changes_cicilan_settings(): void
    {
        $tahunAjar = TahunAjaran::where('status', 'Aktif')->first() ?? TahunAjaran::first();
        $this->assertNotNull($tahunAjar);

        $original = $tahunAjar->only([
            'cicilan_aktif',
            'jumlah_cicilan_maks',
            'dp_tipe',
            'dp_nilai',
            'jatuh_tempo_hari',
        ]);

        $suffix = time() . rand(100, 999);
        $user = null;
        $casis = null;
        $pembayaran = null;
        $seleksi = null;
        $daftarUlang = null;

        try {
            $user = User::create([
                'username' => 'test_sched_' . $suffix,
                'email' => 'test_sched_' . $suffix . '@example.test',
                'password' => Hash::make('password123'),
                'role' => 'Orang Tua',
            ]);

            $casis = CalonSiswa::create([
                'id_user' => $user->id_user,
                'id_tahun_ajaran' => $tahunAjar->id_tahun_ajaran,
                'no_registrasi' => 'REG-SCH-' . $suffix,
                'nama_calon_siswa' => 'Siswa Jadwal Tetap',
                'jenis_kelamin' => 'Perempuan',
                'tempat_lahir' => 'Jakarta',
                'tgl_lahir' => '2019-02-02',
                'alamat_tinggal' => 'Jl. Test',
                'status_pendaftaran' => 'Diterima',
            ]);

            $pembayaran = Pembayaran::create([
                'id_calon_siswa' => $casis->id_calon_siswa,
                'order_id' => 'REG-SCH-PAY-' . $suffix,
                'jml_bayar' => 20000,
                'status_pembayaran' => 'Lunas',
            ]);

            $seleksi = Seleksi::create([
                'id_pembayaran' => $pembayaran->id_pembayaran,
                'nilai_seleksi' => 92,
                'hasil_seleksi' => 'Lulus',
                'diumumkan_pada' => now(),
            ]);

            $daftarUlang = DaftarUlang::create([
                'id_seleksi' => $seleksi->id_seleksi,
                'tgl_daftar_ulang' => now()->toDateString(),
                'status_daftar_ulang' => 'Menunggu',
            ]);

            PembayaranDaftarUlang::create([
                'id_daftar_ulang' => $daftarUlang->id_daftar_ulang,
                'order_id_du' => 'DU-SCH-' . $suffix,
                'tgl_bayar_du' => now(),
                'jml_bayar_du' => 100000,
                'jenis_bayar_du' => 'Cicil',
                'status_du' => 'Lunas',
                'waktu_lunas' => now(),
            ]);

            // Jadwal tersimpan: 3 termin (100rb Lunas, 150rb Belum Bayar, 150rb Belum Bayar)
            CicilanDaftarUlang::create([
                'id_daftar_ulang' => $daftarUlang->id_daftar_ulang,
                'id_calon_siswa' => $casis->id_calon_siswa,
                'urutan' => 1,
                'nominal' => 100000,
                'jatuh_tempo' => now()->toDateString(),
                'status' => 'Lunas',
                'tanggal_bayar' => now(),
            ]);
            CicilanDaftarUlang::create([
                'id_daftar_ulang' => $daftarUlang->id_daftar_ulang,
                'id_calon_siswa' => $casis->id_calon_siswa,
                'urutan' => 2,
                'nominal' => 150000,
                'jatuh_tempo' => now()->addDays(15)->toDateString(),
                'status' => 'Belum Bayar',
            ]);
            CicilanDaftarUlang::create([
                'id_daftar_ulang' => $daftarUlang->id_daftar_ulang,
                'id_calon_siswa' => $casis->id_calon_siswa,
                'urutan' => 3,
                'nominal' => 150000,
                'jatuh_tempo' => now()->addDays(30)->toDateString(),
                'status' => 'Belum Bayar',
            ]);

            // Admin mengubah pengaturan: cicilan dimatikan & DP diubah
            $tahunAjar->update([
                'cicilan_aktif' => false,
                'jumlah_cicilan_maks' => 2,
                'dp_tipe' => 'nominal',
                'dp_nilai' => 350000,
                'jatuh_tempo_hari' => 60,
            ]);
            Cache::forget('aktiv_tahun_ajaran');

            $this->actingAs($user);
            $res = $this->get(route('calon_siswa.daftar_ulang.show'));
            $res->assertOk();
            // Tetap membaca nominal termin 2 dari cicilan_daftar_ulang (150.000), bukan 300.000 sisa atau 350.000 DP baru
            $res->assertSee('Rp 150.000');
            $res->assertSee('Termin 2');
            $res->assertSee('Termin 3');

            $this->assertSame(3, CicilanDaftarUlang::where('id_daftar_ulang', $daftarUlang->id_daftar_ulang)->count());
        } finally {
            $tahunAjar->update($original);
            Cache::forget('aktiv_tahun_ajaran');
            if ($daftarUlang) {
                CicilanDaftarUlang::where('id_daftar_ulang', $daftarUlang->id_daftar_ulang)->delete();
                PembayaranDaftarUlang::where('id_daftar_ulang', $daftarUlang->id_daftar_ulang)->delete();
                $daftarUlang->delete();
            }
            if ($seleksi) {
                $seleksi->delete();
            }
            if ($pembayaran) {
                $pembayaran->delete();
            }
            if ($casis) {
                $casis->forceDelete();
            }
            if ($user) {
                $user->delete();
            }
        }
    }

    public function test_simpan_update_and_delete_tahun_ajaran_clear_cache(): void
    {
        $admin = User::where('role', 'admin')->first();
        $this->assertNotNull($admin);
        $this->actingAs($admin);

        $created = null;
        try {
            // 1. simpan() clears cache
            Cache::put('aktiv_tahun_ajaran', 'stale', 60);
            $resCreate = $this->post(route('tahun.simpan'), [
                'tahun_ajaran' => '2099/2100',
                'status' => 'Belum Dimulai',
                'biaya_pendaftaran' => 20000,
                'biaya_pembangunan' => 200000,
                'biaya_buku' => 100000,
                'biaya_seragam' => 100000,
                'cicilan_aktif' => '1',
                'jumlah_cicilan_maks' => 2,
                'dp_tipe' => 'persen',
                'dp_nilai' => 50,
                'jatuh_tempo_hari' => 30,
            ]);
            $resCreate->assertRedirect(route('beranda.tahun'));
            $this->assertFalse(Cache::has('aktiv_tahun_ajaran'));

            $created = TahunAjaran::where('tahun_ajaran', '2099/2100')->first();
            $this->assertNotNull($created);

            // 2. delete() clears cache
            Cache::put('aktiv_tahun_ajaran', 'stale', 60);
            $resDelete = $this->delete(route('tahun.delete', $created->id_tahun_ajaran));
            $resDelete->assertRedirect(route('beranda.tahun'));
            $this->assertFalse(Cache::has('aktiv_tahun_ajaran'));
            $created = null;
        } finally {
            if ($created) {
                $created->delete();
            }
            Cache::forget('aktiv_tahun_ajaran');
        }
    }
}
