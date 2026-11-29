<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class RegistrasiUserTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        RateLimiter::clear('register:127.0.0.1');
        Config::set('services.turnstile.site_key', '1x00000000000000000000AA');
        Config::set('services.turnstile.secret_key', '1x0000000000000000000000000000000AA');
        Config::set('services.turnstile.fail_open', false);
    }

    private function fakeTurnstileSuccess(): void
    {
        Http::fake([
            'https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response(['success' => true], 200),
        ]);
    }

    private function fakeTurnstileFailure(): void
    {
        Http::fake([
            'https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response(['success' => false], 200),
        ]);
    }

    public function test_landing_page_renders_turnstile_lazy_loader_and_containers(): void
    {
        $response = $this->get('/');

        $response->assertStatus(200);
        $response->assertSee('Nama Lengkap Calon Siswa');
        $response->assertSee('Minimal 8 karakter');
        $response->assertSee('Ulangi Password');
        $response->assertSee('Verifikasi Keamanan');
        $response->assertSee('https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit', false);
        $response->assertSee('website_url', false);
    }

    public function test_registration_valid_with_custom_username_auto_logins_and_redirects_to_dashboard(): void
    {
        $this->fakeTurnstileSuccess();
        $suffix = time() . rand(10, 99);
        $testEmail = 'ortu_custom_' . $suffix . '@example.com';
        $testUsername = 'user_custom_' . $suffix;

        $response = $this->post(route('registrasi'), [
            'name'                  => 'Orang Tua Custom',
            'username'              => $testUsername,
            'email'                 => $testEmail,
            'password'              => 'Password123!',
            'password_confirmation' => 'Password123!',
            'cf-turnstile-response' => 'valid-token',
        ]);

        $response->assertRedirect('/beranda/casis');
        $response->assertSessionHas('success');

        $this->assertAuthenticated();
        $user = User::where('email', $testEmail)->first();
        $this->assertNotNull($user);
        $this->assertEquals($testUsername, $user->username);
        $this->assertEquals('Orang Tua', $user->role);
        $this->assertEquals($user->id_user, Auth::id());

        $dashboardResponse = $this->get('/beranda/casis');
        $dashboardResponse->assertStatus(200);

        Auth::logout();
        $user->delete();
    }

    public function test_registration_with_empty_username_auto_generates_from_email(): void
    {
        $this->fakeTurnstileSuccess();
        $uniqueSuffix = time() . rand(10, 99);
        $testEmail = 'ortu_auto_' . $uniqueSuffix . '@example.com';

        $response = $this->post(route('registrasi'), [
            'name'                  => 'Orang Tua Auto',
            'username'              => '',
            'email'                 => $testEmail,
            'password'              => 'Password123!',
            'password_confirmation' => 'Password123!',
            'cf-turnstile-response' => 'valid-token',
        ]);

        $response->assertRedirect('/beranda/casis');
        $response->assertSessionHas('success');
        $this->assertAuthenticated();

        $user = User::where('email', $testEmail)->first();
        $this->assertNotNull($user);
        $this->assertEquals('ortuauto' . $uniqueSuffix, $user->username);

        Auth::logout();
        $user->delete();
    }

    public function test_registration_fails_if_email_already_exists(): void
    {
        $this->fakeTurnstileSuccess();
        $existing = User::first();

        $response = $this->post(route('registrasi'), [
            'name'                  => 'Calon Siswa Duplikat',
            'username'              => 'unique_user_' . time(),
            'email'                 => $existing->email,
            'password'              => 'Password123!',
            'password_confirmation' => 'Password123!',
            'cf-turnstile-response' => 'valid-token',
        ]);

        $response->assertRedirect('/');
        $response->assertSessionHasErrors('email', null, 'register');
        $response->assertSessionMissing('error');
        $response->assertSessionHas('register_modal', true);
        $this->assertGuest();
    }

    public function test_registration_fails_if_custom_username_is_taken(): void
    {
        $this->fakeTurnstileSuccess();
        $existing = User::whereNotNull('username')->where('username', '!=', '')->first();
        $testEmail = 'new_ortu_' . time() . '@example.com';

        $response = $this->post(route('registrasi'), [
            'name'                  => 'Orang Tua Baru',
            'username'              => $existing->username,
            'email'                 => $testEmail,
            'password'              => 'Password123!',
            'password_confirmation' => 'Password123!',
            'cf-turnstile-response' => 'valid-token',
        ]);

        $response->assertRedirect('/');
        $response->assertSessionHasErrors('username', null, 'register');
        $response->assertSessionMissing('error');
        $this->assertGuest();
    }

    public function test_registration_fails_on_short_password_or_mismatch(): void
    {
        $this->fakeTurnstileSuccess();

        $resShort = $this->post(route('registrasi'), [
            'name'                  => 'Test Password Pendek',
            'email'                 => 'short_' . time() . '@example.com',
            'password'              => '1234567',
            'password_confirmation' => '1234567',
            'cf-turnstile-response' => 'valid-token',
        ]);
        $resShort->assertSessionHasErrors('password', null, 'register');
        $resShort->assertSessionMissing('error');
        $this->assertGuest();

        $resMismatch = $this->post(route('registrasi'), [
            'name'                  => 'Test Password Beda',
            'email'                 => 'mismatch_' . time() . '@example.com',
            'password'              => 'Password123!',
            'password_confirmation' => 'PasswordBerbeda!',
            'cf-turnstile-response' => 'valid-token',
        ]);
        $resMismatch->assertSessionHasErrors('password', null, 'register');
        $resMismatch->assertSessionMissing('error');
        $this->assertGuest();
    }

    public function test_turnstile_rejects_empty_and_invalid_token_and_respects_fail_open(): void
    {
        $testEmail = 'turnstile_' . time() . '@example.com';

        // 1. Token kosong
        $resEmpty = $this->post(route('registrasi'), [
            'name'                  => 'Test Empty Token',
            'email'                 => $testEmail,
            'password'              => 'Password123!',
            'password_confirmation' => 'Password123!',
            'cf-turnstile-response' => '',
        ]);
        $resEmpty->assertRedirect('/');
        $resEmpty->assertSessionHasErrors('cf-turnstile-response', null, 'register');
        $this->assertGuest();

        // 2. Token tidak valid
        $this->fakeTurnstileFailure();
        $resInvalid = $this->post(route('registrasi'), [
            'name'                  => 'Test Invalid Token',
            'email'                 => $testEmail,
            'password'              => 'Password123!',
            'password_confirmation' => 'Password123!',
            'cf-turnstile-response' => 'invalid-token',
        ]);
        $resInvalid->assertRedirect('/');
        $resInvalid->assertSessionHasErrors('cf-turnstile-response', null, 'register');
        $this->assertGuest();
    }

    public function test_turnstile_network_error_is_fail_closed_by_default(): void
    {
        Http::fake([
            'https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response([], 500),
        ]);
        Config::set('services.turnstile.fail_open', false);

        $resFailClosed = $this->withServerVariables(['REMOTE_ADDR' => '10.10.10.2'])
            ->post(route('registrasi'), [
                'name'                  => 'Test Fail Closed',
                'email'                 => 'fail_closed_' . time() . '@example.com',
                'password'              => 'Password123!',
                'password_confirmation' => 'Password123!',
                'cf-turnstile-response' => 'any-token',
            ]);
        $resFailClosed->assertRedirect('/');
        $resFailClosed->assertSessionHasErrors('cf-turnstile-response', null, 'register');
        $this->assertGuest();
    }

    public function test_turnstile_network_error_allows_request_when_fail_open_enabled(): void
    {
        Http::fake([
            'https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response([], 500),
        ]);
        Config::set('services.turnstile.fail_open', true);

        $emailOpen = 'fail_open_' . time() . '@example.com';
        $resFailOpen = $this->withServerVariables(['REMOTE_ADDR' => '10.10.10.3'])
            ->post(route('registrasi'), [
                'name'                  => 'Test Fail Open',
                'username'              => 'failopen_' . time(),
                'email'                 => $emailOpen,
                'password'              => 'Password123!',
                'password_confirmation' => 'Password123!',
                'cf-turnstile-response' => 'any-token',
            ]);
        $resFailOpen->assertRedirect('/beranda/casis');
        $this->assertAuthenticated();
        $user = User::where('email', $emailOpen)->first();
        Auth::logout();
        $user?->delete();
    }

    public function test_honeypot_rejects_login_and_registration(): void
    {
        $this->fakeTurnstileSuccess();

        $resReg = $this->withServerVariables(['REMOTE_ADDR' => '10.10.10.4'])
            ->post(route('registrasi'), [
                'name'                  => 'Bot Register',
                'email'                 => 'bot_' . time() . '@example.com',
                'password'              => 'Password123!',
                'password_confirmation' => 'Password123!',
                'cf-turnstile-response' => 'valid-token',
                'website_url'           => 'https://spam.example.com',
            ]);
        $resReg->assertRedirect('/');
        $resReg->assertSessionHasErrors('honeypot', null, 'register');
        $resReg->assertSessionHas('register_modal', true);
        $this->assertGuest();

        $resLogin = $this->withServerVariables(['REMOTE_ADDR' => '10.10.10.4'])
            ->post(route('loginproses'), [
                'email'                 => 'admin@gmail.com',
                'password'              => 'password',
                'cf-turnstile-response' => 'valid-token',
                'website_url'           => 'https://spam.example.com',
            ]);
        $resLogin->assertRedirect('/');
        $resLogin->assertSessionHasErrors('honeypot', null, 'login');
        $resLogin->assertSessionHas('login_modal', true);
        $this->assertGuest();
    }

    public function test_rate_limiting_for_login_and_registration(): void
    {
        $this->fakeTurnstileFailure();

        // Login: 5 percobaan per menit per IP+email, ke-6 ditolak rate_limit
        $loginIp = '10.10.20.5';
        $loginEmail = 'throttle_login@example.com';
        RateLimiter::clear('login:' . $loginEmail . '|' . $loginIp);

        for ($i = 0; $i < 5; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => $loginIp])
                ->post(route('loginproses'), [
                    'email'                 => $loginEmail,
                    'password'              => 'wrong',
                    'cf-turnstile-response' => 'bad',
                ]);
        }

        $resLoginLimited = $this->withServerVariables(['REMOTE_ADDR' => $loginIp])
            ->post(route('loginproses'), [
                'email'                 => $loginEmail,
                'password'              => 'wrong',
                'cf-turnstile-response' => 'bad',
            ]);
        $resLoginLimited->assertRedirect('/');
        $resLoginLimited->assertSessionHasErrors('rate_limit', null, 'login');
        $resLoginLimited->assertSessionHas('login_modal', true);

        // Registrasi: 3 percobaan per menit per IP, ke-4 ditolak rate_limit
        $regIp = '10.10.20.6';
        RateLimiter::clear('register:' . $regIp);

        for ($i = 0; $i < 3; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => $regIp])
                ->post(route('registrasi'), [
                    'name'                  => 'Test Throttle',
                    'email'                 => 'throttle_' . $i . '@example.com',
                    'password'              => 'Password123!',
                    'password_confirmation' => 'Password123!',
                    'cf-turnstile-response' => 'bad',
                ]);
        }

        $resRegLimited = $this->withServerVariables(['REMOTE_ADDR' => $regIp])
            ->post(route('registrasi'), [
                'name'                  => 'Test Throttle',
                'email'                 => 'throttle_4@example.com',
                'password'              => 'Password123!',
                'password_confirmation' => 'Password123!',
                'cf-turnstile-response' => 'bad',
            ]);
        $resRegLimited->assertRedirect('/');
        $resRegLimited->assertSessionHasErrors('rate_limit', null, 'register');
        $resRegLimited->assertSessionHas('register_modal', true);
    }

    public function test_login_errors_use_login_bag_only_and_never_trigger_global_alert(): void
    {
        $this->fakeTurnstileSuccess();

        $wrongPass = $this->withServerVariables(['REMOTE_ADDR' => '10.10.30.1'])
            ->post(route('loginproses'), [
                'email'                 => 'admin@gmail.com',
                'password'              => 'wrongpassword',
                'cf-turnstile-response' => 'valid-token',
            ]);
        $wrongPass->assertRedirect('/');
        $wrongPass->assertSessionHasErrors('auth', null, 'login');
        $wrongPass->assertSessionMissing('error');
        $wrongPass->assertSessionHas('login_modal', true);

        $pageAfterWrongPass = $this->get('/');
        $pageAfterWrongPass->assertDontSee('Terjadi Kesalahan!');

        $emptyLogin = $this->withServerVariables(['REMOTE_ADDR' => '10.10.30.2'])
            ->post(route('loginproses'), [
                'email'                 => '',
                'password'              => '',
                'cf-turnstile-response' => '',
            ]);
        $emptyLogin->assertRedirect('/');
        $emptyLogin->assertSessionHasErrors(['email', 'password', 'cf-turnstile-response'], null, 'login');
        $emptyLogin->assertSessionMissing('error');
    }

    public function test_user_can_logout_and_login_again_after_registration(): void
    {
        $this->fakeTurnstileSuccess();
        $suffix = time() . rand(100, 999);
        $testEmail = 'ortu_relogin_' . $suffix . '@example.com';
        $password = 'Rahasia123!';

        $this->withServerVariables(['REMOTE_ADDR' => '10.10.40.1'])
            ->post(route('registrasi'), [
                'name'                  => 'Orang Tua Relogin',
                'username'              => 'relogin_' . $suffix,
                'email'                 => $testEmail,
                'password'              => $password,
                'password_confirmation' => $password,
                'cf-turnstile-response' => 'valid-token',
            ])->assertRedirect('/beranda/casis');

        $this->assertAuthenticated();
        $user = User::where('email', $testEmail)->first();

        $this->get(route('logout'))->assertRedirect('/');
        $this->assertGuest();

        $loginRes = $this->withServerVariables(['REMOTE_ADDR' => '10.10.40.1'])
            ->post(route('loginproses'), [
                'email'                 => $testEmail,
                'password'              => $password,
                'cf-turnstile-response' => 'valid-token',
            ]);

        $loginRes->assertRedirect('/beranda/casis');
        $this->assertAuthenticatedAs($user);

        Auth::logout();
        $user->delete();
    }

    public function test_turnstile_verify_ssl_disabled_still_checks_siteverify_response(): void
    {
        Config::set('services.turnstile.verify_ssl', false);
        Config::set('services.turnstile.fail_open', false);

        Http::fakeSequence('https://challenges.cloudflare.com/turnstile/v0/siteverify*')
            ->push(['success' => true], 200)
            ->push(['success' => false], 200);

        $service = app(\App\Services\TurnstileService::class);
        $this->assertTrue($service->verify('valid-token', '127.0.0.1'));
        $this->assertFalse($service->verify('invalid-token', '127.0.0.1'));
    }
}
