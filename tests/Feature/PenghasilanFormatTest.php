<?php

namespace Tests\Feature;

use App\Models\CalonSiswa;
use App\Models\TahunAjaran;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PenghasilanFormatTest extends TestCase
{
    public function test_casis_daftar_form_renders_dotted_salary_placeholders_and_preformatted_values(): void
    {
        $suffix = time() . rand(100, 999);
        $ta = TahunAjaran::first();

        $user = User::create([
            'nama' => 'Ortu Gaji Format',
            'username' => 'ortu_gaji_' . $suffix,
            'email' => 'ortu_gaji_' . $suffix . '@example.test',
            'password' => Hash::make('password123'),
            'role' => 'Orang Tua',
        ]);

        $casis = CalonSiswa::create([
            'id_user' => $user->id_user,
            'id_tahun_ajaran' => $ta->id_tahun_ajaran,
            'no_registrasi' => 'REG-GAJI-' . $suffix,
            'nama_calon_siswa' => 'Casis Gaji Test',
            'jenis_kelamin' => 'Laki-Laki',
            'tgl_lahir' => '2019-01-01',
            'penghasilan_ayah' => 3500000,
            'penghasilan_ibu' => 2500000,
            'status_pendaftaran' => 'Menunggu',
        ]);

        try {
            $response = $this->actingAs($user)->get(route('daftarcasis'));

            $response->assertOk();
            $response->assertSee('data-rupiah-input', false);
            $response->assertSee('placeholder="Contoh: 3.500.000"', false);
            $response->assertSee('placeholder="Contoh: 2.500.000"', false);
            $response->assertSee('value="3.500.000"', false);
            $response->assertSee('value="2.500.000"', false);
        } finally {
            $casis->forceDelete();
            $user->delete();
        }
    }

    public function test_casis_proses_and_admin_update_sanitize_dotted_salary_values(): void
    {
        $suffix = time() . rand(100, 999);
        $admin = User::where('role', 'Admin')->first();
        $existingBerlangsung = TahunAjaran::where('status', 'Berlangsung')->first();
        $createdTempTa = null;

        if (!$existingBerlangsung) {
            $createdTempTa = TahunAjaran::create([
                'tahun_ajar' => '2099/2100',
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
            'nama' => 'Ortu Submit Gaji',
            'username' => 'ortu_sub_gaji_' . $suffix,
            'email' => 'ortu_sub_gaji_' . $suffix . '@example.test',
            'password' => Hash::make('password123'),
            'role' => 'Orang Tua',
        ]);

        $casis = null;

        try {
            $nik = '7302' . str_pad((string) rand(100000000000, 999999999999), 12, '0', STR_PAD_LEFT);
            $submitResponse = $this->actingAs($user)
                ->from(route('daftarcasis'))
                ->post(route('prosescasis'), [
                    'nik' => $nik,
                    'nama' => 'Anak Gaji Submit',
                    'tempat_lahir' => 'Klaten',
                    'tanggal_lahir' => '2019-06-15',
                    'agama' => 'Kristen Protestan',
                    'jenis_kelamin' => 'Laki-Laki',
                    'status_anak' => 'Anak Kandung',
                    'jml_saudara' => 1,
                    'alamat' => 'Jl. Damai No. 10',
                    'nama_ayah' => 'Budi Santoso',
                    'pendidikan_ayah' => 'S1',
                    'pekerjaan_ayah' => 'Karyawan Swasta',
                    'penghasilan_ayah' => '3.500.000',
                    'nama_ibu' => 'Siti Aminah',
                    'pendidikan_ibu' => 'S1',
                    'pekerjaan_ibu' => 'Guru',
                    'penghasilan_ibu' => '2.500.000',
                    'no_hp' => '081234567890',
                ]);

            $submitResponse->assertSessionHasNoErrors();

            $casis = CalonSiswa::where('id_user', $user->id_user)->firstOrFail();
            $this->assertSame(3500000, $casis->penghasilan_ayah);
            $this->assertSame(2500000, $casis->penghasilan_ibu);

            $editPage = $this->actingAs($admin)->get(route('editdata', $casis->id_calon_siswa));
            $editPage->assertOk();
            $editPage->assertSee('value="3.500.000"', false);
            $editPage->assertSee('value="2.500.000"', false);

            $updateResponse = $this->actingAs($admin)->post(route('updatedata', $casis->id_calon_siswa), [
                'penghasilan_ayah' => '4.750.000',
                'penghasilan_ibu' => '',
            ]);
            $updateResponse->assertRedirect(route('indexcasis'));

            $casis->refresh();
            $this->assertSame(4750000, $casis->penghasilan_ayah);
            $this->assertNull($casis->penghasilan_ibu);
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
}
