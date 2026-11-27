<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\TahunAjaran;
use App\Models\CalonSiswa;
use App\Models\panitia;
use App\Rules\TurnstileRule;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;

class LoginController extends Controller
{
    public function registrasi(Request $request)
    {
        if ($request->filled('website_url')) {
            return redirect('/')
                ->withErrors(['honeypot' => 'Permintaan tidak dapat diproses. Silakan coba lagi.'], 'register')
                ->withInput($request->except('password', 'password_confirmation', 'cf-turnstile-response', 'website_url'))
                ->with('register_modal', true);
        }

        $throttleKey = 'register:' . $request->ip();
        if (RateLimiter::tooManyAttempts($throttleKey, 3)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            return redirect('/')
                ->withErrors(['rate_limit' => "Terlalu banyak percobaan, coba lagi dalam {$seconds} detik."], 'register')
                ->withInput($request->except('password', 'password_confirmation', 'cf-turnstile-response', 'website_url'))
                ->with('register_modal', true);
        }

        RateLimiter::hit($throttleKey, 60);

        $baseValidator = Validator::make($request->all(), [
            'name'     => 'required|string|max:225',
            'username' => 'nullable|string|max:50|regex:/^[a-zA-Z0-9_.-]+$/',
            'email'    => 'required|email|max:225',
            'password' => 'required|string|min:8|confirmed',
            'cf-turnstile-response' => ['required', 'string', new TurnstileRule()],
        ], [
            'name.required'      => 'Nama lengkap calon siswa wajib diisi.',
            'username.regex'     => 'Username hanya boleh berupa kombinasi huruf, angka, strip (-), titik (.), atau underscore (_).',
            'email.required'     => 'Email aktif wajib diisi.',
            'email.email'        => 'Format email tidak valid.',
            'password.required'  => 'Password wajib diisi.',
            'password.min'       => 'Password minimal 8 karakter.',
            'password.confirmed' => 'Konfirmasi password tidak cocok.',
            'cf-turnstile-response.required' => 'Verifikasi keamanan gagal, silakan coba lagi.',
        ]);

        if ($baseValidator->fails()) {
            return redirect('/')
                ->withErrors($baseValidator, 'register')
                ->withInput($request->except('password', 'password_confirmation', 'cf-turnstile-response', 'website_url'))
                ->with('register_modal', true);
        }

        // Validasi keunikan database hanya dijalankan setelah Turnstile terverifikasi
        $uniqueValidator = Validator::make($request->all(), [
            'username' => 'nullable|unique:tb_users,username',
            'email'    => 'unique:tb_users,email',
        ], [
            'username.unique' => 'Username ini sudah digunakan, silakan gunakan username lain.',
            'email.unique'    => 'Email ini sudah terdaftar dalam sistem.',
        ]);

        if ($uniqueValidator->fails()) {
            return redirect('/')
                ->withErrors($uniqueValidator, 'register')
                ->withInput($request->except('password', 'password_confirmation', 'cf-turnstile-response', 'website_url'))
                ->with('register_modal', true);
        }

        $user = null;

        try {
            $tahunAjarBerlangsung = TahunAjaran::where('status', 'Berlangsung')->first();

            if (!$tahunAjarBerlangsung) {
                return redirect('/')
                    ->withInput($request->except('password', 'password_confirmation', 'captcha'))
                    ->withErrors(['system' => 'Pendaftaran Siswa Baru saat ini sedang ditutup.'], 'register')
                    ->with('register_modal', true);
            }

            $name = trim($request->input('name'));
            $email = trim($request->input('email'));
            $customUsername = trim($request->input('username', ''));

            DB::beginTransaction();

            // Jika username diisi manual, gunakan username tersebut; jika tidak, buatkan otomatis dari email
            if (!empty($customUsername)) {
                $username = $customUsername;
            } else {
                $baseUsername = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', explode('@', $email)[0]));
                $username = $baseUsername ?: 'user_' . time();
                $counter = 1;
                while (User::where('username', $username)->exists()) {
                    $username = $baseUsername . $counter++;
                }
            }

            // Simpan data user dengan role 'Orang Tua'
            $user = User::create([
                'nama'     => $name,
                'username' => $username,
                'email'    => $email,
                'password' => Hash::make($request->input('password')),
                'role'     => 'Orang Tua',
            ]);

            DB::commit();

            // Buat session autentikasi dan regenerasi session untuk mencegah session fixation
            Auth::login($user);
            $request->session()->regenerate();
            $request->session()->put('user', $user);

            if (!Auth::check()) {
                throw new \RuntimeException('Session autentikasi gagal dibuat setelah registrasi.');
            }

            return redirect('/beranda/casis')
                ->with('success', 'Registrasi berhasil! Selamat datang, ' . $user->nama . '. Silakan lengkapi formulir pendaftaran Anda.');
        } catch (QueryException $e) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            Log::error('Database error saat registrasi: ' . $e->getMessage());

            return redirect('/')
                ->withInput($request->except('password', 'password_confirmation', 'captcha'))
                ->withErrors(['system' => 'Gagal terhubung ke database atau menyimpan data. Silakan coba beberapa saat lagi.'], 'register')
                ->with('register_modal', true);
        } catch (\Throwable $e) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            Log::error('Error saat registrasi: ' . $e->getMessage());

            // Jika akun terlanjur dibuat tetapi pembuatan session gagal, arahkan ke login modal
            if ($user && !Auth::check()) {
                return redirect('/')
                    ->with('login_info', 'Akun berhasil dibuat, namun sesi otomatis gagal dibuat. Silakan masuk secara manual.')
                    ->with('login_modal', true);
            }

            return redirect('/')
                ->withInput($request->except('password', 'password_confirmation', 'captcha'))
                ->withErrors(['system' => 'Registrasi gagal diproses. Silakan coba lagi.'], 'register')
                ->with('register_modal', true);
        }
    }

    public function loginproses(Request $request)
    {
        if ($request->filled('website_url')) {
            return redirect('/')
                ->withErrors(['honeypot' => 'Permintaan tidak dapat diproses. Silakan coba lagi.'], 'login')
                ->withInput($request->except('password', 'cf-turnstile-response', 'website_url'))
                ->with('login_modal', true);
        }

        $throttleKey = 'login:' . strtolower(trim((string) $request->input('email'))) . '|' . $request->ip();
        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            return redirect('/')
                ->withErrors(['rate_limit' => "Terlalu banyak percobaan, coba lagi dalam {$seconds} detik."], 'login')
                ->withInput($request->except('password', 'cf-turnstile-response', 'website_url'))
                ->with('login_modal', true);
        }

        $validator = Validator::make($request->all(), [
            'email' => 'required',
            'password' => 'required',
            'cf-turnstile-response' => ['required', 'string', new TurnstileRule()],
        ], [
            'email.required'    => 'Email / Username wajib diisi.',
            'password.required' => 'Password wajib diisi.',
            'cf-turnstile-response.required' => 'Verifikasi keamanan gagal, silakan coba lagi.',
        ]);

        if ($validator->fails()) {
            RateLimiter::hit($throttleKey, 60);
            return redirect('/')
                ->withErrors($validator, 'login')
                ->withInput($request->except('password', 'cf-turnstile-response', 'website_url'))
                ->with('login_modal', true);
        }

        // Mendukung login via Email maupun Username
        $loginInput = $request->input('email');
        $field = filter_var($loginInput, FILTER_VALIDATE_EMAIL) ? 'email' : 'username';

        $credentials = [
            $field => $loginInput,
            'password' => $request->input('password'),
        ];

        // Attempt login
        if (Auth::attempt($credentials)) {
            RateLimiter::clear($throttleKey);
            $user = Auth::user();

            // Simpan objek user di session
            $request->session()->put('user', $user);

            // Redirect berdasarkan role pengguna
            $dashboardUrl = $user->dashboardUrl();
            if ($dashboardUrl === '/') {
                Auth::logout();
                return redirect('/')
                    ->withErrors(['auth' => 'Akses ditolak. Hubungi administrator untuk informasi lebih lanjut.'], 'login')
                    ->with('login_modal', true);
            }

            return redirect($dashboardUrl)->with('success', 'Selamat datang, ' . ($user->nama ?: $user->name));
        }

        RateLimiter::hit($throttleKey, 60);

        // Login gagal — kirim satu sumber error ke named bag 'login'
        return redirect('/')
            ->withInput($request->except('password', 'cf-turnstile-response', 'website_url'))
            ->withErrors(['auth' => 'Email/Username atau password salah. Silakan coba lagi.'], 'login')
            ->with('login_modal', true);
    }

    public function resetPasswordPublic(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'email_reset' => 'required',
            'no_hp_reset' => 'required',
            'password'    => 'required|min:6|confirmed',
            'captcha'     => 'required|numeric',
        ], [
            'email_reset.required' => 'Email atau username wajib diisi.',
            'no_hp_reset.required' => 'Nomor HP terdaftar wajib diisi.',
            'password.required'    => 'Password baru wajib diisi.',
            'password.min'         => 'Password baru minimal 6 karakter.',
            'password.confirmed'   => 'Konfirmasi password baru tidak cocok.',
            'captcha.required'     => 'Verifikasi keamanan wajib diisi.',
            'captcha.numeric'      => 'Jawaban verifikasi keamanan harus berupa angka.',
        ]);

        $validator->after(function ($validator) use ($request) {
            $num1 = intval($request->input('num1'));
            $num2 = intval($request->input('num2'));
            $captcha = intval($request->input('captcha'));

            if ($captcha !== ($num1 + $num2)) {
                $validator->errors()->add('captcha', 'Jawaban verifikasi keamanan salah. Silakan coba lagi.');
            }
        });

        if ($validator->fails()) {
            return redirect('/')
                ->withErrors($validator)
                ->withInput($request->except('password', 'password_confirmation'))
                ->with('forgot_error', 'Harap periksa kembali beberapa inputan berikut.');
        }

        $identity = trim($request->input('email_reset'));
        $inputDigits = preg_replace('/\D/', '', $request->input('no_hp_reset'));

        // Cari user berdasarkan email atau username
        $user = User::where('email', $identity)
            ->orWhere('username', $identity)
            ->first();

        if (!$user) {
            return redirect('/')
                ->withInput($request->except('password', 'password_confirmation'))
                ->with('forgot_error', 'Akun dengan Email atau Username tersebut tidak ditemukan.');
        }

        // Verifikasi kecocokan nomor HP atau identitas
        $matched = false;

        // 1. Cek langsung di kolom no_hp pada tb_users
        if (!empty($user->no_hp)) {
            $userDigits = preg_replace('/\D/', '', $user->no_hp);
            if ($userDigits === $inputDigits || str_ends_with($userDigits, $inputDigits) || str_ends_with($inputDigits, $userDigits)) {
                $matched = true;
            }
        }

        // 2. Jika Orang Tua, cek di tb_calon_siswa (no_hp_orang_tua atau nik_calon_siswa)
        if (!$matched && $user->role === 'Orang Tua') {
            $casis = CalonSiswa::where('id_user', $user->id_user)
                ->where(function ($q) use ($inputDigits) {
                    $q->whereRaw("REPLACE(REPLACE(REPLACE(REPLACE(no_hp_orang_tua, ' ', ''), '-', ''), '+', ''), '.', '') LIKE ?", ["%{$inputDigits}%"])
                      ->orWhereRaw("REPLACE(REPLACE(REPLACE(REPLACE(nik_calon_siswa, ' ', ''), '-', ''), '+', ''), '.', '') LIKE ?", ["%{$inputDigits}%"]);
                })
                ->first();
            if ($casis) {
                $matched = true;
            }
        }

        // 3. Jika Panitia, cek di tb_panitia
        if (!$matched && $user->role === 'Panitia') {
            $panitiaUser = panitia::where('id_user', $user->id_user)
                ->where(function ($q) use ($inputDigits) {
                    $q->whereRaw("REPLACE(REPLACE(REPLACE(REPLACE(no_hp, ' ', ''), '-', ''), '+', ''), '.', '') LIKE ?", ["%{$inputDigits}%"]);
                })
                ->first();
            if ($panitiaUser) {
                $matched = true;
            }
        }

        // Jika nomor HP / NIK tidak cocok
        if (!$matched) {
            return redirect('/')
                ->withInput($request->except('password', 'password_confirmation'))
                ->with('forgot_error', 'Nomor HP atau identitas verifikasi tidak sesuai dengan data akun terdaftar. Silakan hubungi Panitia PPDB jika Anda membutuhkan bantuan.');
        }

        // Perbarui password
        $user->password = Hash::make($request->input('password'));
        $user->save();

        return redirect('/')
            ->with('success', 'Password akun Anda berhasil diperbarui! Silakan masuk menggunakan password baru.')
            ->with('login_modal', true);
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
