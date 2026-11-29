<?php

namespace Tests\Feature;

use App\Models\CalonSiswa;
use App\Models\Pembayaran;
use App\Models\TahunAjaran;
use App\Models\User;
use App\Services\MidtransService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PembayaranPendaftaranGateTest extends TestCase
{
    private array $createdUsers = [];
    private array $createdCasis = [];
    private array $createdTa = [];

    protected function tearDown(): void
    {
        $casisIds = array_map(fn ($c) => $c->id_calon_siswa, $this->createdCasis);
        if (!empty($casisIds)) {
            Pembayaran::whereIn('id_calon_siswa', $casisIds)->delete();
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

    private function createStudent(string $statusPendaftaran, ?string $catatan = null): array
    {
        $ta = TahunAjaran::where('status', 'Berlangsung')->first();
        if (!$ta) {
            $ta = TahunAjaran::create([
                'tahun_ajaran' => '209' . rand(0, 9) . '/209' . rand(0, 9),
                'mulai_pendaftaran' => now()->subDays(5)->toDateString(),
                'batas_pendaftaran' => now()->addDays(30)->toDateString(),
                'status' => 'Berlangsung',
                'tgl_seleksi' => now()->addDays(10)->toDateString(),
                'biaya_pendaftaran' => 50000,
                'biaya_daftar_ulang' => 500000,
            ]);
            $this->createdTa[] = $ta;
        }

        $suffix = time() . rand(1000, 9999);
        $user = User::create([
            'nama' => 'Ortu Gate ' . $suffix,
            'username' => 'gate_' . $suffix,
            'email' => 'gate_' . $suffix . '@example.test',
            'password' => Hash::make('password123'),
            'role' => 'Orang Tua',
        ]);
        $this->createdUsers[] = $user;

        $casis = CalonSiswa::create([
            'id_user' => $user->id_user,
            'id_tahun_ajaran' => $ta->id_tahun_ajaran,
            'no_registrasi' => 'REG-GT-' . $suffix,
            'nama_calon_siswa' => 'Casis Gate ' . $suffix,
            'jenis_kelamin' => 'Laki-Laki',
            'tgl_lahir' => '2019-05-05',
            'status_pendaftaran' => $statusPendaftaran,
            'catatan_pendaftaran' => $catatan,
        ]);
        $this->createdCasis[] = $casis;

        return [$user, $casis];
    }

    public function test_unconfirmed_menunggu_student_cannot_pay_and_sees_waiting_info(): void
    {
        [$user, $casis] = $this->createStudent('Menunggu');

        $page = $this->actingAs($user)->get(route('pembayaran'));
        $page->assertOk();
        $page->assertSee('Menunggu Konfirmasi Admin');
        $page->assertDontSee('id="pay-button"', false);
        $page->assertDontSee('id="pay-button-mobile"', false);

        $snapRes = $this->actingAs($user)->postJson(route('pembayaran.create_snap_token'));
        $snapRes->assertStatus(403)
            ->assertJson([
                'success' => false,
            ]);
        $this->assertNull(Pembayaran::where('id_calon_siswa', $casis->id_calon_siswa)->first());

        $fakePng = UploadedFile::fake()->createWithContent(
            'bukti.png',
            base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==')
        );
        $uploadRes = $this->actingAs($user)->post(route('pelunasan'), [
            'bukti_pembayaran' => $fakePng,
        ]);
        $uploadRes->assertRedirect(route('pembayaran'));
        $uploadRes->assertSessionHas('error');
        $this->assertNull(Pembayaran::where('id_calon_siswa', $casis->id_calon_siswa)->first());
    }

    public function test_rejected_ditolak_student_cannot_pay_and_sees_revision_notice(): void
    {
        [$user, $casis] = $this->createStudent('Ditolak', 'Kartu Keluarga kurang jelas.');

        $page = $this->actingAs($user)->get(route('pembayaran'));
        $page->assertOk();
        $page->assertSee('Perbaikan Data &amp; Berkas Diperlukan', false);
        $page->assertSee('Kartu Keluarga kurang jelas.');
        $page->assertDontSee('id="pay-button"', false);
        $page->assertDontSee('id="pay-button-mobile"', false);

        $snapRes = $this->actingAs($user)->postJson(route('pembayaran.create_snap_token'));
        $snapRes->assertStatus(403)
            ->assertJson([
                'success' => false,
            ]);
        $this->assertNull(Pembayaran::where('id_calon_siswa', $casis->id_calon_siswa)->first());
    }

    public function test_confirmed_diterima_student_can_access_payment_and_create_snap_token(): void
    {
        [$user, $casis] = $this->createStudent('Diterima');

        $this->mock(MidtransService::class, function ($mock) {
            $mock->shouldReceive('getClientKey')->andReturn('Mid-client-test');
            $mock->shouldReceive('getSnapJsUrl')->andReturn('https://app.sandbox.midtrans.com/snap/snap.js');
            $mock->shouldReceive('createSnapTransaction')->once()->andReturn([
                'token' => 'snap-token-confirmed-123',
                'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/test',
            ]);
        });

        $page = $this->actingAs($user)->get(route('pembayaran'));
        $page->assertOk();
        $page->assertSee('id="pay-button"', false);
        $page->assertSee('id="pay-button-mobile"', false);
        $page->assertDontSee('Menunggu Konfirmasi Admin');

        $snapRes = $this->actingAs($user)->postJson(route('pembayaran.create_snap_token'));
        $snapRes->assertOk()
            ->assertJson([
                'success' => true,
                'snap_token' => 'snap-token-confirmed-123',
            ]);
        $this->assertNotNull(Pembayaran::where('id_calon_siswa', $casis->id_calon_siswa)->first());
    }

    public function test_casis_dashboard_reflects_admin_confirmation_before_payment(): void
    {
        [$userMenunggu] = $this->createStudent('Menunggu');
        $resMenunggu = $this->actingAs($userMenunggu)->get(route('berandacasis'));
        $resMenunggu->assertOk();
        $resMenunggu->assertSee('Menunggu Konfirmasi Admin');
        $resMenunggu->assertSee('Cek Status Pendaftaran');
        $resMenunggu->assertDontSee('Bayar Biaya Pendaftaran');

        [$userDitolak] = $this->createStudent('Ditolak', 'Perlu perbaiki akta.');
        $resDitolak = $this->actingAs($userDitolak)->get(route('berandacasis'));
        $resDitolak->assertOk();
        $resDitolak->assertSee('Perbaikan Formulir &amp; Berkas', false);
        $resDitolak->assertSee('Perbaiki Berkas Pendaftaran');
        $resDitolak->assertDontSee('Bayar Biaya Pendaftaran');

        [$userDiterima] = $this->createStudent('Diterima');
        $resDiterima = $this->actingAs($userDiterima)->get(route('berandacasis'));
        $resDiterima->assertOk();
        $resDiterima->assertSee('Bayar Biaya Pendaftaran');
    }

    public function test_landing_page_copy_mentions_admin_confirmation_before_payment(): void
    {
        $res = $this->get('/');
        $res->assertOk();
        $res->assertSee('Bayar online lewat Midtrans setelah berkas dikonfirmasi admin.');
        $res->assertSee('dibayar setelah data dilengkapi dan dikonfirmasi admin.');
    }

    public function test_casis_pendaftaran_menu_shows_isi_data_diri_before_filling_and_ubah_after(): void
    {
        $suffix = time() . rand(1000, 9999);
        $newUser = User::create([
            'nama' => 'Ortu Baru ' . $suffix,
            'username' => 'ortubaru_' . $suffix,
            'email' => 'ortubaru_' . $suffix . '@example.test',
            'password' => Hash::make('password123'),
            'role' => 'Orang Tua',
        ]);
        $this->createdUsers[] = $newUser;

        $beforeRes = $this->actingAs($newUser)->get(route('formcasis'));
        $beforeRes->assertOk();
        $beforeRes->assertSee('Isi Data Diri');
        $beforeRes->assertDontSee('<span>Ubah</span>', false);

        [$filledUser] = $this->createStudent('Menunggu');
        $afterRes = $this->actingAs($filledUser)->get(route('formcasis'));
        $afterRes->assertOk();
        $afterRes->assertSee('<span>Ubah</span>', false);
        $afterRes->assertDontSee('<span>Isi Data Diri</span>', false);
    }
}
