<?php

namespace Tests\Feature;

use App\Models\CalonSiswa;
use App\Models\TahunAjaran;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PendaftaranValidationAlertTest extends TestCase
{
    private function createFreshOrtuWithUnlockedCasis(): array
    {
        $suffix = time() . rand(100, 999);
        $tahunAjar = TahunAjaran::where('status', 'Berlangsung')->first() ?? TahunAjaran::first();

        $user = User::create([
            'nama' => 'Ortu Test Alert',
            'username' => 'ortu_alert_' . $suffix,
            'email' => 'ortu_alert_' . $suffix . '@example.test',
            'password' => Hash::make('password123'),
            'role' => 'Orang Tua',
        ]);

        $casis = CalonSiswa::create([
            'id_user' => $user->id_user,
            'id_tahun_ajaran' => $tahunAjar->id_tahun_ajaran,
            'no_registrasi' => 'REG-ALRT-' . $suffix,
            'nama_calon_siswa' => 'Casis Alert Test',
            'jenis_kelamin' => 'Laki-Laki',
            'tgl_lahir' => '2019-01-01',
            'status_pendaftaran' => 'Menunggu',
        ]);

        return [$user, $casis];
    }

    public function test_empty_required_fields_render_only_one_error_box_without_global_alerts(): void
    {
        [$ortu, $casis] = $this->createFreshOrtuWithUnlockedCasis();

        try {
            $response = $this->actingAs($ortu)
                ->from(route('daftarcasis'))
                ->post(route('prosescasis'), []);

            $response->assertRedirect(route('daftarcasis'));
            $response->assertSessionHasErrors(['nik', 'nama', 'tempat_lahir', 'tanggal_lahir', 'jenis_kelamin', 'jml_saudara', 'alamat', 'nama_ayah', 'nama_ibu', 'no_hp']);
            $response->assertSessionMissing('error');

            $page = $this->actingAs($ortu)->get(route('daftarcasis'));
            $page->assertOk();
            $page->assertSee('Mohon periksa kembali input Anda:');
            $page->assertDontSee('Terjadi Kesalahan!');
            $page->assertDontSee('Periksa kembali data Anda:');
        } finally {
            $casis->forceDelete();
            $ortu->delete();
        }
    }

    public function test_failed_kps_upload_shows_friendly_indonesian_message_once(): void
    {
        [$ortu, $casis] = $this->createFreshOrtuWithUnlockedCasis();
        $tmp = tempnam(sys_get_temp_dir(), 'ppdb_kps_');
        file_put_contents($tmp, '%PDF-1.4 test');

        try {
            $failedFile = new UploadedFile($tmp, 'kps.pdf', 'application/pdf', UPLOAD_ERR_INI_SIZE, false);

            $response = $this->actingAs($ortu)
                ->from(route('daftarcasis'))
                ->post(route('prosescasis'), [
                    'nik' => '3201010101010001',
                    'nama' => 'Test Siswa',
                    'tempat_lahir' => 'Jakarta',
                    'tanggal_lahir' => '2019-01-01',
                    'jenis_kelamin' => 'Laki-Laki',
                    'jml_saudara' => 1,
                    'alamat' => 'Jl. Mawar No. 1',
                    'nama_ayah' => 'Bapak Siswa',
                    'nama_ibu' => 'Ibu Siswa',
                    'no_hp' => '081234567890',
                    'kps' => $failedFile,
                ]);

            $response->assertRedirect(route('daftarcasis'));
            $response->assertSessionHasErrors('kps');
            $response->assertSessionMissing('error');

            $page = $this->actingAs($ortu)->get(route('daftarcasis'));
            $page->assertOk();
            $page->assertSee('File Kartu KPS / KIP gagal diunggah.');
            $page->assertSee('Pilih ulang file.');
            $page->assertDontSee('The kps failed to upload.');
            $page->assertDontSee('Terjadi Kesalahan!');
            $page->assertDontSee('Periksa kembali data Anda:');
        } finally {
            if (file_exists($tmp)) {
                @unlink($tmp);
            }
            $casis->forceDelete();
            $ortu->delete();
        }
    }

    public function test_admin_form_tambah_siswa_renders_single_alert_per_event(): void
    {
        $admin = User::where('role', 'Admin')->first();
        $this->assertNotNull($admin);

        // 1. Validation failed -> 1 summary box, no global error alert
        $resVal = $this->actingAs($admin)
            ->from(route('formpendaftaran'))
            ->post(route('prosespendaftaran'), []);
        $resVal->assertRedirect(route('formpendaftaran'));

        $pageVal = $this->actingAs($admin)->get(route('formpendaftaran'));
        $pageVal->assertOk();
        $pageVal->assertSee('Harap periksa kembali beberapa inputan berikut:');
        $pageVal->assertDontSee('Terjadi Kesalahan!');
        $pageVal->assertDontSee('Periksa kembali data Anda:');

        // 2. System error flash -> 1 global alert only
        $pageErr = $this->actingAs($admin)
            ->withSession(['error' => 'Gagal sistem uji'])
            ->get(route('formpendaftaran'));
        $pageErr->assertOk();
        $this->assertSame(1, substr_count($pageErr->getContent(), 'Gagal sistem uji'));
    }

    public function test_admin_landing_page_settings_renders_single_alert_per_event(): void
    {
        $admin = User::where('role', 'Admin')->first();
        $this->assertNotNull($admin);

        // 1. Success flash -> rendered once (not twice)
        $pageSuccess = $this->actingAs($admin)
            ->withSession(['success' => 'Foto berhasil diuji'])
            ->get(route('photo.pengaturan'));
        $pageSuccess->assertOk();
        $this->assertSame(1, substr_count($pageSuccess->getContent(), 'Foto berhasil diuji'));

        // 2. Error flash -> rendered once (no "Gagal Mengunggah!" duplicate)
        $pageErr = $this->actingAs($admin)
            ->withSession(['error' => 'Error unggah uji'])
            ->get(route('photo.pengaturan'));
        $pageErr->assertOk();
        $this->assertSame(1, substr_count($pageErr->getContent(), 'Error unggah uji'));
        $pageErr->assertDontSee('Gagal Mengunggah!');

        // 3. Validation failed -> 1 summary box only
        $resVal = $this->actingAs($admin)
            ->from(route('photo.pengaturan'))
            ->post(route('photo.upload'), []);
        $resVal->assertRedirect(route('photo.pengaturan'));
        $pageVal = $this->actingAs($admin)->get(route('photo.pengaturan'));
        $pageVal->assertOk();
        $pageVal->assertSee('Harap perhatikan persyaratan file foto berikut:');
        $pageVal->assertDontSee('Periksa kembali data Anda:');
    }

    public function test_profil_casis_renders_single_success_alert(): void
    {
        $ortu = User::where('role', 'Orang Tua')->first();
        $this->assertNotNull($ortu);

        $page = $this->actingAs($ortu)
            ->withSession(['success' => 'Profil berhasil diperbarui uji'])
            ->get(route('casis'));
        $page->assertOk();
        $this->assertSame(1, substr_count($page->getContent(), 'Profil berhasil diperbarui uji'));
    }
}
