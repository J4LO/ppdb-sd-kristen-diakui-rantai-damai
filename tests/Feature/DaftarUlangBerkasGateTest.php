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
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DaftarUlangBerkasGateTest extends TestCase
{
    private array $createdUsers = [];
    private array $createdCasis = [];
    private array $createdPembayaran = [];
    private array $createdSeleksi = [];
    private array $createdDaftarUlang = [];
    private array $createdTa = [];

    protected function tearDown(): void
    {
        foreach ($this->createdDaftarUlang as $du) {
            CicilanDaftarUlang::where('id_daftar_ulang', $du->id_daftar_ulang)->delete();
            PembayaranDaftarUlang::where('id_daftar_ulang', $du->id_daftar_ulang)->delete();
            $du->delete();
        }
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
        parent::tearDown();
    }

    private function createAdmin(): User
    {
        $suffix = time() . rand(1000, 9999);
        $admin = User::create([
            'nama' => 'Admin DU Gate ' . $suffix,
            'username' => 'adm_du_' . $suffix,
            'email' => 'adm_du_' . $suffix . '@example.test',
            'password' => Hash::make('password123'),
            'role' => 'Admin',
        ]);
        $this->createdUsers[] = $admin;
        return $admin;
    }

    private function createPassedStudentWithPendingDu(float $totalBiaya, float $nominalBayar, string $jenisBayar): array
    {
        $ta = TahunAjaran::create([
            'tahun_ajaran' => '209' . rand(0, 9) . '/209' . rand(0, 9),
            'mulai_pendaftaran' => now()->subDays(10)->toDateString(),
            'batas_pendaftaran' => now()->addDays(20)->toDateString(),
            'status' => 'Belum Dimulai',
            'tgl_seleksi' => now()->subDays(2)->toDateString(),
            'biaya_pendaftaran' => 50000,
            'biaya_pembangunan' => $totalBiaya * 0.6,
            'biaya_buku' => $totalBiaya * 0.2,
            'biaya_seragam' => $totalBiaya * 0.2,
            'biaya_daftar_ulang' => $totalBiaya,
            'cicilan_aktif' => true,
            'dp_tipe' => 'persen',
            'dp_nilai' => 50,
            'jumlah_cicilan_maks' => 2,
            'jatuh_tempo_hari' => 30,
        ]);
        $this->createdTa[] = $ta;

        $suffix = time() . rand(1000, 9999);
        $user = User::create([
            'nama' => 'Ortu DU Gate ' . $suffix,
            'username' => 'ortu_du_' . $suffix,
            'email' => 'ortu_du_' . $suffix . '@example.test',
            'password' => Hash::make('password123'),
            'role' => 'Orang Tua',
        ]);
        $this->createdUsers[] = $user;

        $casis = CalonSiswa::create([
            'id_user' => $user->id_user,
            'id_tahun_ajaran' => $ta->id_tahun_ajaran,
            'no_registrasi' => 'REG-DU-' . $suffix,
            'nama_calon_siswa' => 'Casis DU ' . $suffix,
            'jenis_kelamin' => 'Laki-Laki',
            'tgl_lahir' => '2019-03-10',
            'status_pendaftaran' => 'Diterima',
        ]);
        $this->createdCasis[] = $casis;

        $pembayaran = Pembayaran::create([
            'id_calon_siswa' => $casis->id_calon_siswa,
            'order_id' => 'REG-PAY-' . $suffix,
            'jml_pembayaran' => 50000,
            'status_pembayaran' => 'Lunas',
        ]);
        $this->createdPembayaran[] = $pembayaran;

        $seleksi = Seleksi::create([
            'id_pembayaran' => $pembayaran->id_pembayaran,
            'hasil_seleksi' => 'Lulus',
            'diumumkan_pada' => now()->subDay(),
        ]);
        $this->createdSeleksi[] = $seleksi;

        $daftarUlang = DaftarUlang::create([
            'id_seleksi' => $seleksi->id_seleksi,
            'tgl_daftar_ulang' => now()->toDateString(),
            'status_daftar_ulang' => 'Menunggu',
            'status_berkas' => 'Menunggu Berkas',
        ]);
        $this->createdDaftarUlang[] = $daftarUlang;

        $orderIdDu = 'DU-GATE-' . $suffix;
        $pembayaranDu = PembayaranDaftarUlang::create([
            'id_daftar_ulang' => $daftarUlang->id_daftar_ulang,
            'order_id_du' => $orderIdDu,
            'tgl_bayar_du' => now(),
            'jml_bayar_du' => $nominalBayar,
            'jenis_bayar_du' => $jenisBayar,
            'status_du' => 'Pending',
        ]);

        return [$user, $casis, $daftarUlang, $pembayaranDu, $orderIdDu];
    }

    public function test_full_payment_via_webhook_requires_admin_berkas_confirmation_before_selesai(): void
    {
        $admin = $this->createAdmin();
        [$user, $casis, $daftarUlang, $pembayaranDu, $orderIdDu] = $this->createPassedStudentWithPendingDu(1000000, 1000000, 'Lunas');

        $this->mock(MidtransService::class, function ($mock) {
            $mock->shouldReceive('verifySignature')->andReturn(true);
            $mock->shouldReceive('getClientKey')->andReturn('Mid-client-test');
            $mock->shouldReceive('getSnapJsUrl')->andReturn('https://app.sandbox.midtrans.com/snap/snap.js');
        });

        // 1. Pembayaran lunas masuk via webhook, tapi berkas belum diserahkan ke sekolah
        $this->postJson(route('midtrans.notification'), [
            'order_id' => $orderIdDu,
            'status_code' => '200',
            'gross_amount' => '1000000.00',
            'signature_key' => 'mocked',
            'transaction_status' => 'settlement',
            'transaction_id' => 'TRX-FULL-' . time(),
            'payment_type' => 'qris',
        ])->assertOk();

        $daftarUlang->refresh();
        $this->assertSame('Menunggu Berkas', $daftarUlang->status_daftar_ulang);

        // 2. Halaman daftar ulang wajib berada di Langkah 2 (Serahkan Berkas ke Sekolah), belum Selesai, dan tidak ada tombol bayar Rp 0
        $showRes = $this->actingAs($user)->get(route('calon_siswa.daftar_ulang.show'));
        $showRes->assertOk();
        $showRes->assertSee('Serahkan Berkas ke Sekolah');
        $showRes->assertSee('Menunggu Penyerahan &amp; Konfirmasi Berkas', false);
        $showRes->assertSee('Lunas — Menunggu Konfirmasi Berkas');
        $showRes->assertSee('Kantor Tata Usaha / Panitia PPDB SD Kristen Diakui Rantai Damai');
        $showRes->assertDontSee('id="pay-button"', false);
        $showRes->assertDontSee('id="mobile-pay-button"', false);
        $showRes->assertDontSee('Daftar Ulang Selesai &amp; Lunas Penuh', false);

        // 3. Dashboard casis menampilkan tahap Serahkan Berkas ke Sekolah, belum Daftar Ulang Selesai
        $dashRes = $this->actingAs($user)->get(route('berandacasis'));
        $dashRes->assertOk();
        $dashRes->assertSee('Serahkan Berkas ke Sekolah');
        $dashRes->assertSee('Lihat Panduan Berkas');
        $dashRes->assertDontSee('Daftar Ulang Selesai');

        // 4. Cetak bukti daftar ulang resmi masih ditolak sebelum berkas dikonfirmasi admin
        $printRes = $this->actingAs($user)->get(route('calon_siswa.daftar_ulang.print'));
        $printRes->assertRedirect(route('calon_siswa.daftar_ulang.show'));
        $printRes->assertSessionHas('error');

        // 5. Admin menolak berkas terlebih dahulu -> tetap Menunggu Berkas dan tampil catatan
        $this->actingAs($admin)->post("/admin/verifikasi-daftar-ulang/{$casis->id_calon_siswa}/terima-berkas", [
            'status_berkas' => 'Ditolak',
            'catatan_berkas' => 'Fotokopi KK buram, harap bawa ulang.',
        ])->assertRedirect();

        $daftarUlang->refresh();
        $this->assertSame('Menunggu Berkas', $daftarUlang->status_daftar_ulang);
        $showRejected = $this->actingAs($user)->get(route('calon_siswa.daftar_ulang.show'));
        $showRejected->assertOk();
        $showRejected->assertSee('Serahkan Ulang Berkas ke Sekolah');
        $showRejected->assertSee('Berkas Perlu Diserahkan Ulang');
        $showRejected->assertSee('Pembayaran Lunas — Berkas Perlu Diserahkan Ulang');
        $showRejected->assertSee('Fotokopi KK buram, harap bawa ulang.');
        $showRejected->assertDontSee('id="pay-button"', false);

        // 6. Admin mengonfirmasi berkas Diterima -> baru Daftar Ulang menjadi Selesai dan bukti bisa dicetak
        $this->actingAs($admin)->post("/admin/verifikasi-daftar-ulang/{$casis->id_calon_siswa}/terima-berkas", [
            'status_berkas' => 'Diterima',
            'jenis_berkas' => 'Asli & Fotokopi',
        ])->assertRedirect()->assertSessionHas('success');

        $daftarUlang->refresh();
        $this->assertSame('Selesai', $daftarUlang->status_daftar_ulang);

        $showDone = $this->actingAs($user)->get(route('calon_siswa.daftar_ulang.show'));
        $showDone->assertOk();
        $showDone->assertSee('Daftar Ulang Selesai &amp; Lunas Penuh', false);
        $showDone->assertSee('Pembayaran daftar ulang');
        $showDone->assertSee('Konfirmasi Berkas Fisik Sekolah');
        $showDone->assertSee('Asli &amp; Fotokopi', false);
        $showDone->assertDontSee('Daftar ulang dianggap selesai setelah pembayaran lunas dan berkas fisik diterima');

        $dashDone = $this->actingAs($user)->get(route('berandacasis'));
        $dashDone->assertOk();
        $dashDone->assertSee('Daftar Ulang Selesai');
        $dashDone->assertSee('Selamat! Daftar ulang selesai, pembayaran lunas, dan berkas fisik telah dikonfirmasi sekolah.');

        $this->actingAs($user)->get(route('calon_siswa.daftar_ulang.print'))->assertOk();
    }

    public function test_installment_payment_waits_for_berkas_then_completes_when_admin_confirms(): void
    {
        $admin = $this->createAdmin();
        [$user, $casis, $daftarUlang, $pembayaranDu, $orderIdDu] = $this->createPassedStudentWithPendingDu(1000000, 500000, 'Cicil');

        CicilanDaftarUlang::create([
            'id_daftar_ulang' => $daftarUlang->id_daftar_ulang,
            'id_calon_siswa' => $casis->id_calon_siswa,
            'urutan' => 1,
            'nominal' => 500000,
            'jatuh_tempo' => now()->toDateString(),
            'status' => 'Pending',
        ]);
        CicilanDaftarUlang::create([
            'id_daftar_ulang' => $daftarUlang->id_daftar_ulang,
            'id_calon_siswa' => $casis->id_calon_siswa,
            'urutan' => 2,
            'nominal' => 500000,
            'jatuh_tempo' => now()->addDays(30)->toDateString(),
            'status' => 'Belum Bayar',
        ]);

        $this->mock(MidtransService::class, function ($mock) {
            $mock->shouldReceive('verifySignature')->andReturn(true);
            $mock->shouldReceive('getClientKey')->andReturn('Mid-client-test');
            $mock->shouldReceive('getSnapJsUrl')->andReturn('https://app.sandbox.midtrans.com/snap/snap.js');
        });

        // 1. Cicilan 1 berhasil dibayar via webhook
        $this->postJson(route('midtrans.notification'), [
            'order_id' => $orderIdDu,
            'status_code' => '200',
            'gross_amount' => '500000.00',
            'signature_key' => 'mocked',
            'transaction_status' => 'settlement',
            'transaction_id' => 'TRX-CICIL-' . time(),
            'payment_type' => 'bank_transfer',
        ])->assertOk();

        $daftarUlang->refresh();
        $this->assertSame('Menunggu Berkas', $daftarUlang->status_daftar_ulang);
        $this->assertNotNull($daftarUlang->tgl_jatuh_tempo_du);

        // 2. Sebelum berkas dikonfirmasi admin, status tetap di Langkah 2 (Serahkan Berkas)
        $showPending = $this->actingAs($user)->get(route('calon_siswa.daftar_ulang.show'));
        $showPending->assertOk();
        $showPending->assertSee('Serahkan Berkas ke Sekolah');
        $showPending->assertDontSee('Status Daftar Ulang: Selesai');

        // 3. Setelah admin konfirmasi berkas Diterima -> status Daftar Ulang menjadi Selesai walau termin 2 belum lunas
        $this->actingAs($admin)->post("/admin/verifikasi-daftar-ulang/{$casis->id_calon_siswa}/terima-berkas", [
            'status_berkas' => 'Diterima',
            'jenis_berkas' => 'Asli',
        ])->assertRedirect()->assertSessionHas('success');

        $daftarUlang->refresh();
        $this->assertSame('Selesai', $daftarUlang->status_daftar_ulang);

        $showSelesaiCicil = $this->actingAs($user)->get(route('calon_siswa.daftar_ulang.show'));
        $showSelesaiCicil->assertOk();
        $showSelesaiCicil->assertSee('Daftar Ulang Selesai (Berkas Diterima)');
        $showSelesaiCicil->assertSee('Konfirmasi Berkas Fisik Sekolah');
        $showSelesaiCicil->assertSee('Cetak Bukti Resmi');
        $showSelesaiCicil->assertSee('Daftar ulang telah selesai dan berkas fisik diterima sekolah.');
        $this->actingAs($user)->get(route('calon_siswa.daftar_ulang.print'))->assertOk();

        $dashCicilSelesai = $this->actingAs($user)->get(route('berandacasis'));
        $dashCicilSelesai->assertOk();
        $dashCicilSelesai->assertSee('Daftar Ulang Selesai');
        $dashCicilSelesai->assertSee('Sisa pembayaran dapat dilunasi sesuai jadwal jatuh tempo.');
    }

    public function test_auto_sync_on_beranda_and_daftar_ulang_does_not_skip_berkas_confirmation(): void
    {
        [$user, $casis, $daftarUlang, $pembayaranDu, $orderIdDu] = $this->createPassedStudentWithPendingDu(1000000, 1000000, 'Lunas');

        $this->mock(MidtransService::class, function ($mock) {
            $mock->shouldReceive('getClientKey')->andReturn('Mid-client-test');
            $mock->shouldReceive('getSnapJsUrl')->andReturn('https://app.sandbox.midtrans.com/snap/snap.js');
            $mock->shouldReceive('getTransactionStatus')->once()->andReturn([
                'transaction_status' => 'settlement',
                'fraud_status' => 'accept',
                'transaction_id' => 'TRX-SYNC-' . time(),
                'payment_type' => 'bank_transfer',
                'settlement_time' => now()->toDateTimeString(),
            ]);
        });

        // Auto-sync berjalan saat membuka beranda casis
        $dashRes = $this->actingAs($user)->get(route('berandacasis'));
        $dashRes->assertOk();
        $dashRes->assertSee('Serahkan Berkas ke Sekolah');
        $dashRes->assertDontSee('Daftar Ulang Selesai');

        $daftarUlang->refresh();
        $pembayaranDu->refresh();
        $this->assertSame('Lunas', $pembayaranDu->status_du);
        $this->assertSame('Menunggu Berkas', $daftarUlang->status_daftar_ulang);
    }
}
