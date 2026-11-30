<?php

namespace Tests\Feature;

use App\Models\CalonSiswa;
use App\Models\Pembayaran;
use App\Models\Seleksi;
use App\Models\TahunAjaran;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DateStandardizationTest extends TestCase
{
    public function test_casis_date_input_displays_dd_mm_yyyy_saves_iso_and_rejects_invalid_or_future_dates(): void
    {
        $suffix = time() . rand(100, 999);
        $existingBerlangsung = TahunAjaran::where('status', 'Berlangsung')->first();
        $createdTempTa = null;

        if (!$existingBerlangsung) {
            $createdTempTa = TahunAjaran::create([
                'tahun_ajar' => '2098/2099',
                'mulai_pendaftaran' => now()->subDays(1)->toDateString(),
                'batas_pendaftaran' => now()->addDays(10)->toDateString(),
                'tgl_seleksi' => now()->addDays(12)->toDateString(),
                'biaya_pendaftaran' => 20000,
                'biaya_daftar_ulang' => 400000,
                'kuota' => 50,
                'status' => 'Berlangsung',
            ]);
        }

        $user = User::create([
            'nama' => 'Ortu Tanggal Test',
            'username' => 'ortu_tgl_' . $suffix,
            'email' => 'ortu_tgl_' . $suffix . '@example.test',
            'password' => Hash::make('password123'),
            'role' => 'Orang Tua',
        ]);

        $casis = null;

        try {
            // 1. Form isi data menampilkan placeholder dd/mm/yyyy, label Calon Siswa, dan tanpa kartu akun read-only
            $formPage = $this->actingAs($user)->get(route('daftarcasis'));
            $formPage->assertOk();
            $formPage->assertSee('placeholder="dd/mm/yyyy"', false);
            $formPage->assertSee('data-date-hidden', false);
            $formPage->assertDontSee('Informasi Akun Orang Tua (Read-Only)');
            $formPage->assertDontSee('Email Terdaftar');
            $formPage->assertDontSee($user->email);
            $formPage->assertSee('Mendaftar sebagai');
            $formPage->assertSee($user->nama);
            $formPage->assertSee('Nama Lengkap Calon Siswa');
            $formPage->assertSee('Alamat Domisili Calon Siswa');
            $formPage->assertSee('Sesuai Akta Kelahiran');
            $formPage->assertDontSee('Nama Lengkap Casis');
            $formPage->assertDontSee('Alamat Domisili Casis');

            $nik = '7302' . str_pad((string) rand(100000000000, 999999999999), 12, '0', STR_PAD_LEFT);
            $basePayload = [
                'nik' => $nik,
                'nama' => 'Siswa Tanggal Test',
                'tempat_lahir' => 'Makassar',
                'agama' => 'Kristen Protestan',
                'jenis_kelamin' => 'Perempuan',
                'status_anak' => 'Anak Kandung',
                'jml_saudara' => 1,
                'alamat' => 'Jl. Damai No. 1',
                'nama_ayah' => 'Budi Santoso',
                'nama_ibu' => 'Siti Aminah',
                'no_hp' => '081234567890',
            ];

            // 2. Tolak tanggal kalender invalid (31/02/2008)
            $invalidRes = $this->actingAs($user)
                ->from(route('daftarcasis'))
                ->post(route('prosescasis'), array_merge($basePayload, ['tanggal_lahir' => '31/02/2008']));
            $invalidRes->assertSessionHasErrors('tanggal_lahir');

            // 3. Tolak tanggal lahir di masa depan
            $futureDate = now()->addDays(3)->format('d/m/Y');
            $futureRes = $this->actingAs($user)
                ->from(route('daftarcasis'))
                ->post(route('prosescasis'), array_merge($basePayload, ['tanggal_lahir' => $futureDate]));
            $futureRes->assertSessionHasErrors('tanggal_lahir');

            // 4. Terima format dd/mm/yyyy dan simpan ISO Y-m-d ke DB
            $validRes = $this->actingAs($user)
                ->from(route('daftarcasis'))
                ->post(route('prosescasis'), array_merge($basePayload, ['tanggal_lahir' => '05/03/2008']));
            $validRes->assertSessionHasNoErrors();

            $casis = CalonSiswa::where('id_user', $user->id_user)->firstOrFail();
            $this->assertSame('2008-03-05', $casis->tgl_lahir?->format('Y-m-d'));

            // 5. Buka ulang form edit & halaman ringkasan casis -> tampil 05/03/2008
            $reopenForm = $this->actingAs($user)->get(route('daftarcasis'));
            $reopenForm->assertOk();
            $reopenForm->assertSee('value="05/03/2008"', false);
            $reopenForm->assertSee('value="2008-03-05"', false);

            $ringkasan = $this->actingAs($user)->get(route('formcasis'));
            $ringkasan->assertOk();
            $ringkasan->assertSee('05/03/2008');
        } finally {
            if ($casis) {
                $casis->dokumen()->delete();
                $casis->forceDelete();
            }
            $user->delete();
            if ($createdTempTa) {
                $createdTempTa->delete();
            }
        }
    }

    public function test_admin_and_panitia_views_and_exports_render_and_accept_dd_mm_yyyy(): void
    {
        $suffix = time() . rand(100, 999);
        $admin = User::where('role', 'Admin')->first();
        $panitiaUser = User::where('role', 'Panitia')->first();
        $ta = TahunAjaran::first();

        $ortu = User::create([
            'nama' => 'Ortu Admin Date Test',
            'username' => 'ortu_adm_dt_' . $suffix,
            'email' => 'ortu_adm_dt_' . $suffix . '@example.test',
            'password' => Hash::make('password123'),
            'role' => 'Orang Tua',
        ]);

        $casis = CalonSiswa::create([
            'id_user' => $ortu->id_user,
            'id_tahun_ajaran' => $ta->id_tahun_ajaran,
            'no_registrasi' => 'REG-DT-' . $suffix,
            'nama_calon_siswa' => 'Casis Date Flow',
            'tmpt_lahir' => 'Makassar',
            'tgl_lahir' => '2008-03-05',
            'jenis_kelamin' => 'Laki-Laki',
            'tgl_pendaftaran' => now()->toDateString(),
            'status_pendaftaran' => 'Diterima',
        ]);

        $pembayaran = Pembayaran::create([
            'id_calon_siswa' => $casis->id_calon_siswa,
            'order_id' => 'REG-DT-' . $suffix,
            'jml_pembayaran' => 20000,
            'status_pembayaran' => 'Lunas',
            'tgl_pembayaran' => now(),
            'waktu_lunas' => now(),
        ]);

        try {
            // Admin: detail & edit form tampilkan 05/03/2008
            $detailRes = $this->actingAs($admin)->get(route('detailcasis', $casis->id_calon_siswa));
            $detailRes->assertOk();
            $detailRes->assertSee('05/03/2008');

            $editRes = $this->actingAs($admin)->get(route('editdata', $casis->id_calon_siswa));
            $editRes->assertOk();
            $editRes->assertSee('value="05/03/2008"', false);

            // Admin update via dd/mm/yyyy menyimpan ISO ke DB
            $updateRes = $this->actingAs($admin)->post(route('updatedata', $casis->id_calon_siswa), [
                'tanggal_lahir' => '29/02/2008',
            ]);
            $updateRes->assertRedirect(route('indexcasis'));
            $casis->refresh();
            $this->assertSame('2008-02-29', $casis->tgl_lahir?->format('Y-m-d'));

            // Admin Tahun Ajaran index menampilkan dd/mm/yyyy
            $taPage = $this->actingAs($admin)->get(route('beranda.tahun'));
            $taPage->assertOk();
            if ($ta->mulai_pendaftaran) {
                $taPage->assertSee(formatDate($ta->mulai_pendaftaran));
            }

            // Admin laporan pendaftaran menerima filter dd/mm/yyyy dan template PDF menampilkan dd/mm/yyyy
            $todayFormatted = now()->format('d/m/Y');
            $laporanRes = $this->actingAs($admin)->get(route('admin.pendaftaran', [
                'start_date' => $todayFormatted,
                'end_date' => $todayFormatted,
            ]));
            $laporanRes->assertOk();
            $laporanRes->assertSee('29/02/2008');

            $pdfView = $this->actingAs($admin)->view('laporan.unduhpendaftaran', [
                'data' => collect([$casis]),
                'activeFilter' => ['start_date' => $todayFormatted, 'end_date' => $todayFormatted],
                'filterTahunAjaran' => null,
            ]);
            $pdfView->assertSee('29/02/2008');

            // Panitia: input nilai mendukung dd/mm/yyyy
            $actingPanitia = $panitiaUser ?? $admin;
            $inputPage = $this->actingAs($actingPanitia)->get(route('input', $casis->id_calon_siswa));
            $inputPage->assertOk();
            $inputPage->assertSee('placeholder="dd/mm/yyyy"', false);

            $simpanRes = $this->actingAs($actingPanitia)->post(route('simpan', $casis->id_calon_siswa), [
                'nilai_baca' => 80,
                'nilai_tulis' => 85,
                'nilai_hitung' => 90,
                'tgl_seleksi' => now()->format('d/m/Y'),
            ]);
            $simpanRes->assertSessionHasNoErrors();
            $seleksi = Seleksi::where('id_pembayaran', $pembayaran->id_pembayaran)->first();
            $this->assertNotNull($seleksi);
            $this->assertSame(now()->toDateString(), $seleksi->tgl_seleksi?->format('Y-m-d'));
        } finally {
            Seleksi::where('id_pembayaran', $pembayaran->id_pembayaran)->delete();
            $pembayaran->delete();
            $casis->forceDelete();
            $ortu->delete();
        }
    }
}
