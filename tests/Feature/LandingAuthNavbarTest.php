<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

class LandingAuthNavbarTest extends TestCase
{
    public function test_guest_sees_masuk_and_daftar_sekarang_and_no_store_cache_header(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('Masuk');
        $response->assertSee('Daftar Sekarang');
        $response->assertDontSee('Ke Dashboard');
        $response->assertSee('aria-label="Kembali ke beranda"', false);

        $cacheControl = strtolower((string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('no-store', $cacheControl);
    }

    public function test_dashboard_url_helper_maps_all_roles_and_unknown_fallback(): void
    {
        $cases = [
            'Admin' => '/admin/dashboard',
            'Kepala Sekolah' => '/admin/dashboard',
            'Panitia' => '/beranda/panitia',
            'Orang Tua' => '/beranda/casis',
            'Calon Siswa' => '/beranda/casis',
            'RoleTidakDikenal' => '/',
        ];

        foreach ($cases as $role => $expectedUrl) {
            $user = new User(['role' => $role]);
            $this->assertSame($expectedUrl, $user->dashboardUrl());
        }
    }

    public function test_authenticated_roles_see_ke_dashboard_on_landing_and_stay_logged_in(): void
    {
        $roleTargets = [
            ['role' => 'Admin', 'url' => '/admin/dashboard'],
            ['role' => 'Kepala Sekolah', 'url' => '/admin/dashboard'],
            ['role' => 'Panitia', 'url' => '/beranda/panitia'],
            ['role' => 'Orang Tua', 'url' => '/beranda/casis'],
            ['role' => 'Calon Siswa', 'url' => '/beranda/casis'],
        ];

        foreach ($roleTargets as $case) {
            $user = new User([
                'nama' => 'User ' . $case['role'],
                'username' => 'test_' . strtolower(str_replace(' ', '_', $case['role'])),
                'email' => strtolower(str_replace(' ', '_', $case['role'])) . '@example.test',
                'role' => $case['role'],
            ]);
            $user->id_user = 99999;

            $response = $this->actingAs($user)->get('/');
            $response->assertOk();
            $response->assertSee('Ke Dashboard');
            $response->assertSee('href="' . $case['url'] . '"', false);
            $response->assertDontSee('>Masuk</button>', false);
            $response->assertDontSee('>Daftar Sekarang</button>', false);
            $this->assertAuthenticated();
        }
    }

    public function test_logout_via_post_from_landing_logs_user_out(): void
    {
        $admin = User::where('role', 'Admin')->first();
        $this->assertNotNull($admin);

        $response = $this->actingAs($admin)->post(route('logout'));
        $response->assertRedirect('/');
        $this->assertGuest();
    }

    public function test_dashboard_sidebars_render_brand_logo_link_to_home(): void
    {
        $admin = User::where('role', 'Admin')->first();
        $panitia = User::where('role', 'Panitia')->first();
        $ortu = User::where('role', 'Orang Tua')->first();

        $this->assertNotNull($admin);
        $this->assertNotNull($panitia);
        $this->assertNotNull($ortu);

        $this->actingAs($admin)->get('/admin/dashboard')
            ->assertOk()
            ->assertSee('aria-label="Kembali ke beranda"', false);

        $this->actingAs($panitia)->get('/beranda/panitia')
            ->assertOk()
            ->assertSee('aria-label="Kembali ke beranda"', false);

        $this->actingAs($ortu)->get('/beranda/casis')
            ->assertOk()
            ->assertSee('aria-label="Kembali ke beranda"', false);
    }
}
