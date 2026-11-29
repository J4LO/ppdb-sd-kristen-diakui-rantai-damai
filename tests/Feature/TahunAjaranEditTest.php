<?php

namespace Tests\Feature;

use App\Models\TahunAjaran;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class TahunAjaranEditTest extends TestCase
{
    private array $createdUsers = [];
    private array $createdTa = [];

    protected function tearDown(): void
    {
        foreach ($this->createdTa as $ta) {
            $ta?->delete();
        }
        foreach ($this->createdUsers as $u) {
            $u?->delete();
        }
        Cache::forget('aktiv_tahun_ajaran');
        parent::tearDown();
    }

    private function createAdmin(): User
    {
        $suffix = time() . rand(1000, 9999);
        $admin = User::create([
            'nama' => 'Admin TA Test ' . $suffix,
            'username' => 'adm_ta_' . $suffix,
            'email' => 'adm_ta_' . $suffix . '@example.test',
            'password' => Hash::make('password123'),
            'role' => 'Admin',
        ]);
        $this->createdUsers[] = $admin;
        return $admin;
    }

    private function createSampleTa(string $status = 'Belum Dimulai', ?int $kuota = 30): TahunAjaran
    {
        $ta = TahunAjaran::create([
            'tahun_ajaran' => '209' . rand(0, 9) . '/209' . rand(0, 9),
            'mulai_pendaftaran' => '2026-11-01',
            'batas_pendaftaran' => '2026-12-15',
            'tgl_seleksi' => '2026-12-20',
            'kuota' => $kuota,
            'status' => $status,
            'biaya_pendaftaran' => 150000,
            'biaya_pembangunan' => 600000,
            'biaya_buku' => 200000,
            'biaya_seragam' => 200000,
            'biaya_daftar_ulang' => 1000000,
        ]);
        $this->createdTa[] = $ta;
        return $ta;
    }

    public function test_edit_form_renders_html5_yyyy_mm_dd_dates_and_optional_kuota(): void
    {
        $admin = $this->createAdmin();
        $ta = $this->createSampleTa('Belum Dimulai', null);

        $res = $this->actingAs($admin)->get(route('tahun.edit', $ta->id_tahun_ajaran));
        $res->assertOk();
        $res->assertSee('value="2026-11-01"', false);
        $res->assertSee('value="2026-12-15"', false);
        $res->assertSee('value="2026-12-20"', false);
        $res->assertDontSee('2026-11-01 00:00:00');
        $res->assertDontSee('2026-12-15 00:00:00');
        $res->assertDontSee('2026-12-20 00:00:00');
        $res->assertSee('min="0"', false);
        $res->assertDontSee('max-w-4xl mx-auto', false);
        $res->assertDontSee('fa-calendar-edit', false);
    }

    public function test_partial_update_status_only_preserves_existing_dates_and_kuota(): void
    {
        $admin = $this->createAdmin();
        $ta = $this->createSampleTa('Belum Dimulai', 45);

        $res = $this->actingAs($admin)->post(route('tahun.update', $ta->id_tahun_ajaran), [
            'status' => 'Berakhir',
        ]);
        $res->assertRedirect(route('beranda.tahun'));
        $res->assertSessionHas('success');

        $ta->refresh();
        $this->assertSame('Berakhir', $ta->status);
        $this->assertSame('2026-11-01', $ta->mulai_pendaftaran?->format('Y-m-d'));
        $this->assertSame('2026-12-15', $ta->batas_pendaftaran?->format('Y-m-d'));
        $this->assertSame('2026-12-20', $ta->tgl_seleksi?->format('Y-m-d'));
        $this->assertSame(45, $ta->kuota);
    }

    public function test_update_rejects_batas_pendaftaran_before_mulai_pendaftaran(): void
    {
        $admin = $this->createAdmin();
        $ta = $this->createSampleTa('Belum Dimulai', 45);

        $res = $this->actingAs($admin)->post(route('tahun.update', $ta->id_tahun_ajaran), [
            'mulai_pendaftaran' => '2026-12-20',
            'batas_pendaftaran' => '2026-12-01',
        ]);
        $res->assertSessionHasErrors('batas_pendaftaran');
    }

    public function test_quick_status_endpoint_changes_status_and_clears_cache(): void
    {
        $admin = $this->createAdmin();
        $ta = $this->createSampleTa('Belum Dimulai', 25);

        $indexRes = $this->actingAs($admin)->get(route('beranda.tahun'));
        $indexRes->assertOk();
        $indexRes->assertSee(route('tahun.status', $ta->id_tahun_ajaran), false);

        Cache::put('aktiv_tahun_ajaran', $ta, 60);

        $patchRes = $this->actingAs($admin)->patch(route('tahun.status', $ta->id_tahun_ajaran), [
            'status' => 'Berakhir',
        ]);
        $patchRes->assertRedirect(route('beranda.tahun'));
        $patchRes->assertSessionHas('success');

        $this->assertFalse(Cache::has('aktiv_tahun_ajaran'));

        $ta->refresh();
        $this->assertSame('Berakhir', $ta->status);
        $this->assertSame('2026-11-01', $ta->mulai_pendaftaran?->format('Y-m-d'));
        $this->assertSame('2026-12-15', $ta->batas_pendaftaran?->format('Y-m-d'));
        $this->assertSame('2026-12-20', $ta->tgl_seleksi?->format('Y-m-d'));
        $this->assertSame(25, $ta->kuota);
    }

    public function test_non_admin_cannot_quick_update_tahun_ajaran_status(): void
    {
        $ta = $this->createSampleTa('Belum Dimulai', 25);
        $panitia = User::where('role', 'Panitia')->first();
        $this->assertNotNull($panitia);

        $this->actingAs($panitia)
            ->patch(route('tahun.status', $ta->id_tahun_ajaran), ['status' => 'Berakhir'])
            ->assertStatus(403);
    }
}
