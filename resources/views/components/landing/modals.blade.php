{{-- Auth & Turnstile Script --}}
<script>
    window.__turnstileSiteKey = @json(config('services.turnstile.site_key'));
    window.__turnstileLoadingPromise = null;

    window.loadTurnstileApi = function () {
        if (window.turnstile) {
            return Promise.resolve(window.turnstile);
        }
        if (window.__turnstileLoadingPromise) {
            return window.__turnstileLoadingPromise;
        }
        window.__turnstileLoadingPromise = new Promise((resolve, reject) => {
            window.__onTurnstileLoad = function () {
                resolve(window.turnstile);
            };
            const script = document.createElement('script');
            script.src = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit&onload=__onTurnstileLoad';
            script.async = true;
            script.defer = true;
            script.onerror = () => reject(new Error('Gagal memuat Cloudflare Turnstile.'));
            document.head.appendChild(script);
        });
        return window.__turnstileLoadingPromise;
    };

    window.ensureTurnstileWidget = function (el, setId, existingId) {
        if (!el || !window.__turnstileSiteKey) return;
        window.loadTurnstileApi().then((turnstile) => {
            if (!turnstile) return;
            if (existingId !== null && existingId !== undefined) {
                try {
                    turnstile.reset(existingId);
                } catch (e) {}
                return;
            }
            if (el.dataset.rendered === '1') return;
            el.dataset.rendered = '1';
            const widgetId = turnstile.render(el, {
                sitekey: window.__turnstileSiteKey,
                theme: 'light',
                size: 'flexible',
            });
            setId(widgetId);
        }).catch(() => {});
    };

    document.addEventListener('alpine:init', () => {
        Alpine.data('authModal', () => ({
            num1: 0,
            num2: 0,
            userAnswer: '',
            
            init() {
                this.generateCaptcha();
            },
            
            generateCaptcha() {
                this.num1 = Math.floor(Math.random() * 9) + 1;
                this.num2 = Math.floor(Math.random() * 9) + 1;
                this.userAnswer = '';
            },
            
            validateCaptcha(e) {
                if (parseInt(this.userAnswer) !== (this.num1 + this.num2)) {
                    e.preventDefault();
                    alert('Jawaban captcha salah! Silakan hitung kembali.');
                    this.generateCaptcha();
                    return false;
                }
                return true;
            }
        }));

        Alpine.data('registerModal', () => ({
            name: @json(old('name', '')),
            username: @json(old('username', '')),
            email: @json(old('email', '')),
            password: '',
            passwordConfirmation: '',
            registerWidgetId: null,
            showPassword: false,
            showConfirmPassword: false,
            passwordFocused: false,
            isSubmitting: false,
            showServerErrors: {{ $errors->register->any() ? 'true' : 'false' }},
            touched: {
                name: {{ $errors->register->has('name') ? 'true' : 'false' }},
                username: {{ $errors->register->has('username') ? 'true' : 'false' }},
                email: {{ $errors->register->has('email') ? 'true' : 'false' }},
                password: {{ $errors->register->has('password') ? 'true' : 'false' }},
                passwordConfirmation: false,
            },

            get nameError() {
                if (!this.touched.name) return '';
                if (this.name.trim().length === 0) return 'Nama lengkap calon siswa wajib diisi.';
                return '';
            },

            get usernameError() {
                if (!this.touched.username) return '';
                const val = this.username.trim();
                if (val.length > 0 && !/^[a-zA-Z0-9_.-]+$/.test(val)) {
                    return 'Username hanya boleh berisi huruf, angka, titik (.), strip (-), atau garis bawah (_).';
                }
                return '';
            },

            get emailError() {
                if (!this.touched.email) return '';
                const val = this.email.trim();
                if (val.length === 0) return 'Email aktif wajib diisi.';
                if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(val)) return 'Format email tidak valid.';
                return '';
            },

            get passwordChecks() {
                const pw = this.password;
                return {
                    minLength: pw.length >= 8,
                    hasUpper: /[A-Z]/.test(pw),
                    hasNumber: /[0-9]/.test(pw),
                    hasSymbol: /[^a-zA-Z0-9]/.test(pw),
                };
            },

            get passwordStrength() {
                const pw = this.password;
                if (pw.length === 0) return { score: 0, label: '', textClass: '' };
                if (pw.length < 8) return { score: 1, label: 'Lemah', textClass: 'text-red-600' };

                const checks = this.passwordChecks;
                let variety = 0;
                if (/[a-z]/.test(pw)) variety++;
                if (checks.hasUpper) variety++;
                if (checks.hasNumber) variety++;
                if (checks.hasSymbol) variety++;

                if ((pw.length >= 10 && variety >= 3) || (pw.length >= 12 && variety >= 2)) {
                    return { score: 3, label: 'Kuat', textClass: 'text-green-700' };
                }
                if (variety >= 2 || pw.length >= 10) {
                    return { score: 2, label: 'Sedang', textClass: 'text-amber-700' };
                }
                return { score: 1, label: 'Lemah', textClass: 'text-red-600' };
            },

            get passwordError() {
                if (!this.touched.password) return '';
                if (this.password.length === 0) return 'Password wajib diisi.';
                if (this.password.length < 8) return 'Password minimal 8 karakter.';
                return '';
            },

            get passwordsMatch() {
                return this.passwordConfirmation.length > 0 && this.password === this.passwordConfirmation;
            },

            get passwordConfirmationError() {
                if (!this.touched.passwordConfirmation) return '';
                if (this.passwordConfirmation.length === 0) return 'Ulangi password wajib diisi.';
                if (this.password !== this.passwordConfirmation) return 'Konfirmasi password tidak cocok.';
                return '';
            },

            handleSubmit(e) {
                if (this.isSubmitting) {
                    e.preventDefault();
                    return false;
                }

                Object.keys(this.touched).forEach(k => this.touched[k] = true);

                if (
                    this.nameError ||
                    this.usernameError ||
                    this.emailError ||
                    this.passwordError ||
                    this.passwordConfirmationError
                ) {
                    e.preventDefault();
                    this.$nextTick(() => {
                        const firstInvalid = this.$el.querySelector('[aria-invalid="true"]');
                        if (firstInvalid) firstInvalid.focus();
                    });
                    return false;
                }

                this.isSubmitting = true;
                return true;
            }
        }));

        Alpine.data('loginModal', () => ({
            loginWidgetId: null,
            loginEmail: @json(old('email', '')),
            loginPassword: '',
            loginTouched: {
                email: {{ $errors->login->has('email') ? 'true' : 'false' }},
                password: {{ $errors->login->has('password') ? 'true' : 'false' }}
            },
            showLoginServerErrors: {{ $errors->login->any() ? 'true' : 'false' }},
            showLoginInfo: {{ session('login_info') ? 'true' : 'false' }},
            get loginEmailError() {
                if (!this.loginTouched.email) return '';
                return String(this.loginEmail ?? '').trim().length === 0 ? 'Email / Username wajib diisi.' : '';
            },
            get loginPasswordError() {
                if (!this.loginTouched.password) return '';
                return String(this.loginPassword ?? '').length === 0 ? 'Password wajib diisi.' : '';
            },
            handleLoginSubmit(e) {
                const emailEl = this.$refs.loginEmailInput;
                const passEl = this.$refs.loginPasswordInput;
                if (emailEl && typeof emailEl.value === 'string' && emailEl.value.length > 0) {
                    this.loginEmail = emailEl.value;
                }
                if (passEl && typeof passEl.value === 'string' && passEl.value.length > 0) {
                    this.loginPassword = passEl.value;
                }
                this.loginTouched.email = true;
                this.loginTouched.password = true;
                if (this.loginEmailError || this.loginPasswordError) {
                    e.preventDefault();
                    this.$nextTick(() => {
                        const firstInvalid = this.$el.querySelector('[aria-invalid="true"]');
                        if (firstInvalid) firstInvalid.focus();
                    });
                    return false;
                }
                return true;
            }
        }));
    });
</script>

{{-- Login Modal --}}
<div x-show="loginModalOpen" 
     class="fixed inset-0 z-[100] flex items-center justify-center p-3 sm:p-6 overflow-hidden" 
     aria-labelledby="modal-title" role="dialog" aria-modal="true" style="display: none;"
     @keydown.escape.window="if (loginModalOpen) loginModalOpen = false">
    
    {{-- Background overlay --}}
    <div x-show="loginModalOpen" 
         x-transition:enter="ease-out duration-300"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="ease-in duration-200"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0"
         class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm transition-opacity" 
         @click="loginModalOpen = false" aria-hidden="true"></div>

    {{-- Modal panel --}}
    <div x-show="loginModalOpen"
         x-transition:enter="ease-out duration-300"
         x-transition:enter-start="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
         x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
         x-transition:leave="ease-in duration-200"
         x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
         x-transition:leave-end="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
         x-data="loginModal"
         x-effect="if (loginModalOpen) { $nextTick(() => window.ensureTurnstileWidget($refs.loginTurnstile, (id) => loginWidgetId = id, loginWidgetId)); } else { showLoginServerErrors = false; showLoginInfo = false; }"
         class="relative z-10 mx-auto bg-white rounded-2xl text-left overflow-hidden shadow-2xl transform transition-all max-w-[1100px] w-[92%] max-h-[90vh] flex flex-col md:flex-row border border-slate-100/50">
        
        {{-- Left Side: Branding / Banner (Desktop) --}}
        <div class="hidden md:flex md:w-[38%] bg-green-700 relative flex-col justify-center overflow-hidden shrink-0">
            <div class="absolute inset-0 opacity-[0.09]">
                <svg class="h-full w-full" viewBox="0 0 100 100" preserveAspectRatio="none">
                    <defs>
                        <pattern id="grid" width="10" height="10" patternUnits="userSpaceOnUse">
                            <path d="M 10 0 L 0 0 0 10" fill="none" stroke="white" stroke-width="0.5"/>
                        </pattern>
                    </defs>
                    <rect width="100" height="100" fill="url(#grid)"/>
                </svg>
            </div>
            
            {{-- Decorative Blobs --}}
            <div class="absolute -top-24 -left-24 w-64 h-64 bg-green-500 rounded-full mix-blend-multiply filter blur-3xl opacity-70"></div>
            <div class="absolute -bottom-24 -right-24 w-64 h-64 bg-amber-500 rounded-full mix-blend-multiply filter blur-3xl opacity-50"></div>

            <div class="p-10 relative z-10 flex flex-col justify-center">
                <div class="w-16 h-16 bg-white rounded-2xl p-2 mb-6 shadow-lg flex items-center justify-center">
                    <img src="{{ asset('images/logo-sd-kristen-diakui-rantai-damai.webp') }}" alt="Logo SD Kristen Diakui Rantai Damai" width="48" height="48" loading="lazy" decoding="async" class="w-full h-full object-contain">
                </div>
                <h3 class="text-3xl font-bold text-white font-heading mb-4 leading-tight">Selamat Datang Kembali!</h3>
                <p class="text-green-50 text-base leading-relaxed opacity-95">
                    Silakan masuk untuk melanjutkan proses pendaftaran, melengkapi dokumen, atau memantau status putra-putri Anda.
                </p>
            </div>
        </div>

        {{-- Mobile Compact Header --}}
        <div class="md:hidden bg-green-700 px-5 py-3.5 text-white flex items-center justify-between gap-3 shrink-0">
            <div class="flex items-center gap-3 min-w-0">
                <div class="w-9 h-9 bg-white rounded-xl p-1 shadow-sm flex items-center justify-center shrink-0">
                    <img src="{{ asset('images/logo-sd-kristen-diakui-rantai-damai.webp') }}" alt="Logo" width="28" height="28" loading="lazy" decoding="async" class="w-full h-full object-contain">
                </div>
                <div class="min-w-0">
                    <h3 class="text-base font-bold font-heading leading-tight text-white truncate">Login ke Dashboard</h3>
                    <p class="text-xs text-green-100 truncate">PPDB SD Kristen Diakui Rantai Damai</p>
                </div>
            </div>
            <button type="button" @click="loginModalOpen = false"
                    class="w-11 h-11 rounded-full bg-white/15 hover:bg-white/25 text-white flex items-center justify-center transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white shrink-0"
                    aria-label="Tutup modal login">
                <i class="fas fa-times text-lg" aria-hidden="true"></i>
            </button>
        </div>

        {{-- Right Side: Form --}}
        <div class="w-full md:w-[62%] bg-white flex flex-col min-h-0 flex-1">
            {{-- Sticky Desktop Header & Close Button --}}
            <div class="hidden md:flex items-center justify-between px-[40px] py-4 border-b border-slate-100 shrink-0 bg-white">
                <div>
                    <h3 id="modal-title" class="text-2xl font-bold text-slate-900 font-heading leading-tight">Login ke Dashboard</h3>
                    <p class="text-sm text-slate-600 mt-0.5">Masukkan kredensial Anda untuk mengakses portal.</p>
                </div>
                <button type="button" @click="loginModalOpen = false"
                        class="w-11 h-11 rounded-full bg-slate-100 hover:bg-slate-200 text-slate-600 hover:text-slate-800 flex items-center justify-center transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-green-600 shrink-0"
                        aria-label="Tutup modal login">
                    <i class="fas fa-times text-lg" aria-hidden="true"></i>
                </button>
            </div>

            <div class="flex-1 overflow-y-auto px-5 py-4 md:px-[40px] md:py-[28px]">
                {{-- Info jika akun dibuat namun sesi otomatis gagal --}}
                @if(session('login_info'))
                    <div x-show="showLoginInfo" class="mb-4 bg-blue-50 border-l-4 border-blue-600 p-3.5 rounded-r-xl flex items-start gap-3" role="status">
                        <i class="fas fa-info-circle text-blue-600 mt-0.5 shrink-0" aria-hidden="true"></i>
                        <p class="text-xs text-blue-800 font-medium">{{ session('login_info') }}</p>
                    </div>
                @endif

                {{-- Alert Error jika gagal login / rate limit / honeypot (khusus bag 'login', tidak tampil di landing page) --}}
                @if($errors->login->has('auth') || $errors->login->has('rate_limit') || $errors->login->has('honeypot'))
                    <div x-show="showLoginServerErrors" class="mb-4 bg-red-50 border-l-4 border-red-600 p-3.5 rounded-r-xl flex items-start gap-3" role="alert">
                        <i class="fas fa-exclamation-circle text-red-600 mt-0.5 shrink-0" aria-hidden="true"></i>
                        <div>
                            <h4 class="text-sm font-bold text-red-800">Login Gagal</h4>
                            <p class="text-xs text-red-700 mt-0.5">{{ $errors->login->first('rate_limit') ?: ($errors->login->first('honeypot') ?: $errors->login->first('auth')) }}</p>
                        </div>
                    </div>
                @endif

                <form action="{{ route('loginproses') }}" method="post" @submit="handleLoginSubmit($event)" novalidate>
                    @csrf
                    <div aria-hidden="true" style="position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden;opacity:0;">
                        <label for="login_website_url">Website</label>
                        <input type="text" id="login_website_url" name="website_url" tabindex="-1" autocomplete="off">
                    </div>
                    <div class="space-y-4">
                        {{-- Email / Username Input --}}
                        <div>
                            <label for="loginEmail" class="block text-sm font-semibold text-slate-700 mb-1">Email / Username <span class="text-red-600">*</span></label>
                            <div class="relative">
                                <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-500">
                                    <i class="fas fa-user-circle text-sm" aria-hidden="true"></i>
                                </div>
                                <input type="text" name="email" id="loginEmail" x-ref="loginEmailInput" x-model="loginEmail"
                                       autocomplete="username"
                                       @blur="loginTouched.email = true"
                                       @input="loginTouched.email = true"
                                       :aria-invalid="Boolean(loginEmailError)"
                                       aria-describedby="loginEmail-error"
                                       :class="loginEmailError ? 'border-red-500 focus:ring-red-500/15 focus:border-red-600' : 'border-slate-300 focus:ring-green-500/15 focus:border-green-600'"
                                       class="pl-10 pr-4 w-full h-[44px] bg-slate-50 border rounded-xl py-2 text-slate-900 placeholder-slate-500 focus:bg-white focus:outline-none focus:ring-4 transition-all font-medium text-sm" 
                                       placeholder="nama@email.com atau username" required>
                            </div>
                            <p id="loginEmail-error" x-show="loginEmailError" x-text="loginEmailError" class="text-red-600 text-xs font-medium mt-1" role="alert"></p>
                            @error('email', 'login')
                                <p x-show="showLoginServerErrors && !loginEmailError" class="text-red-600 text-xs font-medium mt-1" role="alert"><i class="fas fa-info-circle mr-1" aria-hidden="true"></i>{{ $message }}</p>
                            @enderror
                        </div>
                        
                        {{-- Password Input --}}
                        <div>
                            <div class="flex justify-between items-center mb-1">
                                <label for="loginPassword" class="block text-sm font-semibold text-slate-700">Password <span class="text-red-600">*</span></label>
                                <button type="button" @click="loginModalOpen = false; setTimeout(() => forgotPasswordModalOpen = true, 200)"
                                        class="inline-flex items-center min-h-[44px] -my-2.5 px-1 text-xs font-semibold text-green-700 hover:text-green-800 hover:underline cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-green-600 rounded">
                                    Lupa password?
                                </button>
                            </div>
                            <div class="relative" x-data="{ show: false }">
                                <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-500">
                                    <i class="fas fa-lock text-sm" aria-hidden="true"></i>
                                </div>
                                <input :type="show ? 'text' : 'password'" name="password" id="loginPassword" x-ref="loginPasswordInput" x-model="loginPassword"
                                       autocomplete="current-password"
                                       @blur="loginTouched.password = true"
                                       @input="loginTouched.password = true"
                                       :aria-invalid="Boolean(loginPasswordError)"
                                       aria-describedby="loginPassword-error"
                                       :class="loginPasswordError ? 'border-red-500 focus:ring-red-500/15 focus:border-red-600' : 'border-slate-300 focus:ring-green-500/15 focus:border-green-600'"
                                       class="pl-10 pr-12 w-full h-[44px] bg-slate-50 border rounded-xl py-2 text-slate-900 placeholder-slate-500 focus:bg-white focus:outline-none focus:ring-4 transition-all font-medium text-sm" 
                                       placeholder="••••••••" required>
                                <button type="button" @click="show = !show"
                                        :aria-label="show ? 'Sembunyikan password' : 'Tampilkan password'"
                                        class="absolute inset-y-0 right-0 w-11 flex items-center justify-center text-slate-500 hover:text-green-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-green-600 rounded-r-xl">
                                    <i class="fas text-sm" :class="show ? 'fa-eye-slash' : 'fa-eye'" aria-hidden="true"></i>
                                </button>
                            </div>
                            <p id="loginPassword-error" x-show="loginPasswordError" x-text="loginPasswordError" class="text-red-600 text-xs font-medium mt-1" role="alert"></p>
                            @error('password', 'login')
                                <p x-show="showLoginServerErrors && !loginPasswordError" class="text-red-600 text-xs font-medium mt-1" role="alert"><i class="fas fa-info-circle mr-1" aria-hidden="true"></i>{{ $message }}</p>
                            @enderror
                        </div>

                        {{-- Cloudflare Turnstile --}}
                        <div>
                            <label class="block text-sm font-semibold text-slate-700 mb-1.5">Verifikasi Keamanan <span class="text-red-600">*</span></label>
                            <div x-ref="loginTurnstile" class="min-h-[65px]"></div>
                            @error('cf-turnstile-response', 'login')
                                <p x-show="showLoginServerErrors" class="text-red-600 text-xs font-medium mt-1" role="alert"><i class="fas fa-info-circle mr-1" aria-hidden="true"></i>{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="pt-0.5">
                            <button type="submit" class="w-full h-[46px] bg-green-600 hover:bg-green-700 text-white font-bold py-2.5 px-4 rounded-xl shadow-lg shadow-green-600/30 hover:shadow-green-600/40 transition-all flex items-center justify-center gap-2 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-green-600 focus-visible:ring-offset-2">
                                Masuk ke Dashboard <i class="fas fa-arrow-right text-sm" aria-hidden="true"></i>
                            </button>
                        </div>
                    </div>
                </form>
                
                <div class="mt-4 text-center border-t border-slate-100 pt-3.5">
                    <p class="text-sm font-medium text-slate-600">
                        Belum mendaftar? 
                        <button type="button" @click="loginModalOpen = false; setTimeout(() => registerModalOpen = true, 300)" class="text-green-700 font-bold hover:text-green-800 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-green-600 rounded px-1 py-0.5">
                            Buat Akun Sekarang
                        </button>
                    </p>
                </div>
            </div>
        </div>
    </div>
</div>

{{-- Register Modal --}}
<div x-show="registerModalOpen" 
     class="fixed inset-0 z-[100] flex items-center justify-center p-3 sm:p-6 overflow-hidden" 
     aria-labelledby="register-modal-title" role="dialog" aria-modal="true" style="display: none;"
     @keydown.escape.window="if (registerModalOpen) registerModalOpen = false">
    
    {{-- Background overlay --}}
    <div x-show="registerModalOpen" 
         x-transition:enter="ease-out duration-300"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="ease-in duration-200"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0"
         class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm transition-opacity" 
         @click="registerModalOpen = false" aria-hidden="true"></div>

    {{-- Modal panel --}}
    <div x-show="registerModalOpen"
         x-transition:enter="ease-out duration-300"
         x-transition:enter-start="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
         x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
         x-transition:leave="ease-in duration-200"
         x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
         x-transition:leave-end="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
         x-data="registerModal"
         x-effect="if (registerModalOpen) { $nextTick(() => window.ensureTurnstileWidget($refs.registerTurnstile, (id) => registerWidgetId = id, registerWidgetId)); } else { showServerErrors = false; }"
         class="relative z-10 mx-auto bg-white rounded-2xl text-left overflow-hidden shadow-2xl transform transition-all max-w-[1100px] w-[92%] max-h-[95vh] flex flex-col md:flex-row border border-slate-100/50">
        
        {{-- Left Side: Branding / Banner (Desktop) --}}
        <div class="hidden md:flex md:w-[38%] bg-amber-500 relative flex-col justify-between overflow-hidden shrink-0">
            <div class="absolute inset-0 opacity-20">
                <svg class="h-full w-full" viewBox="0 0 100 100" preserveAspectRatio="none">
                    <defs>
                        <pattern id="dots" width="20" height="20" patternUnits="userSpaceOnUse">
                            <circle cx="2" cy="2" r="2" fill="white"/>
                        </pattern>
                    </defs>
                    <rect width="100" height="100" fill="url(#dots)"/>
                </svg>
            </div>
            
            {{-- Decorative Blobs --}}
            <div class="absolute -top-24 -left-24 w-64 h-64 bg-amber-300 rounded-full mix-blend-multiply filter blur-3xl opacity-70"></div>
            <div class="absolute -bottom-24 -right-24 w-64 h-64 bg-red-400 rounded-full mix-blend-multiply filter blur-3xl opacity-40"></div>

            <div class="p-10 relative z-10 flex flex-col h-full justify-center">
                <div class="w-16 h-16 bg-white rounded-2xl p-2 mb-8 shadow-lg flex items-center justify-center">
                    <img src="{{ asset('images/logo-sd-kristen-diakui-rantai-damai.webp') }}" alt="Logo SD Kristen Diakui Rantai Damai" width="48" height="48" loading="lazy" decoding="async" class="w-full h-full object-contain">
                </div>
                <h3 class="text-3xl font-bold text-white font-heading mb-4 leading-tight">Mulai Pendaftaran Anda</h3>
                <div class="space-y-4 text-white">
                    <div class="flex items-start gap-3">
                        <i class="fas fa-check-circle mt-1 opacity-90" aria-hidden="true"></i>
                        <p class="text-sm font-medium">Buat akun dengan mudah dan cepat</p>
                    </div>
                    <div class="flex items-start gap-3">
                        <i class="fas fa-check-circle mt-1 opacity-90" aria-hidden="true"></i>
                        <p class="text-sm font-medium">Isi formulir pendaftaran online</p>
                    </div>
                    <div class="flex items-start gap-3">
                        <i class="fas fa-check-circle mt-1 opacity-90" aria-hidden="true"></i>
                        <p class="text-sm font-medium">Pantau hasil seleksi secara realtime</p>
                    </div>
                </div>
            </div>
        </div>

        {{-- Mobile Compact Header (Visible on < md) --}}
        <div class="md:hidden bg-amber-500 px-5 py-3.5 text-white flex items-center justify-between gap-3 shrink-0">
            <div class="flex items-center gap-3 min-w-0">
                <div class="w-9 h-9 bg-white rounded-xl p-1 shadow-sm flex items-center justify-center shrink-0">
                    <img src="{{ asset('images/logo-sd-kristen-diakui-rantai-damai.webp') }}" alt="Logo" width="28" height="28" loading="lazy" decoding="async" class="w-full h-full object-contain">
                </div>
                <div class="min-w-0">
                    <h3 class="text-base font-bold font-heading leading-tight text-white truncate">Registrasi Akun Baru</h3>
                    <p class="text-xs text-white/95 truncate">PPDB SD Kristen Diakui Rantai Damai</p>
                </div>
            </div>
            <button type="button" @click="registerModalOpen = false"
                    class="w-11 h-11 rounded-full bg-white/20 hover:bg-white/30 text-white flex items-center justify-center transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white shrink-0"
                    aria-label="Tutup modal registrasi">
                <i class="fas fa-times text-lg" aria-hidden="true"></i>
            </button>
        </div>

        {{-- Right Side: Sticky Header + Scrollable Form --}}
        <div class="w-full md:w-[62%] bg-white flex flex-col min-h-0 flex-1">
            {{-- Sticky Desktop Header & Close Button --}}
            <div class="hidden md:flex items-center justify-between px-[40px] py-4 border-b border-slate-100 shrink-0 bg-white">
                <div>
                    <h3 id="register-modal-title" class="text-2xl font-bold text-slate-900 font-heading leading-tight">Registrasi Akun Baru</h3>
                    <p class="text-sm text-slate-600 mt-0.5">Lengkapi data akun calon siswa untuk memulai pendaftaran.</p>
                </div>
                <button type="button" @click="registerModalOpen = false"
                        class="w-11 h-11 rounded-full bg-slate-100 hover:bg-slate-200 text-slate-600 hover:text-slate-800 flex items-center justify-center transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-amber-500 shrink-0"
                        aria-label="Tutup modal registrasi">
                    <i class="fas fa-times text-lg" aria-hidden="true"></i>
                </button>
            </div>

            {{-- Scrollable Form Area (fallback overflow-y-auto for small screens) --}}
            <div class="flex-1 overflow-y-auto px-5 py-4 md:px-[40px] md:py-[28px]">
                {{-- Alert Error Server Sistem (khusus bag 'register') --}}
                @if($errors->register->has('system'))
                    <div x-show="showServerErrors" class="mb-4 bg-red-50 border-l-4 border-red-600 p-3 rounded-r-xl flex items-start gap-3" role="alert">
                        <i class="fas fa-exclamation-circle text-red-600 mt-0.5 shrink-0" aria-hidden="true"></i>
                        <div class="text-sm text-red-800 font-medium leading-snug">
                            {{ $errors->register->first('system') }}
                        </div>
                    </div>
                @endif

                <form action="{{ route('registrasi') }}" method="post" @submit="handleSubmit($event)" novalidate>
                    @csrf
                    <div class="grid grid-cols-1 md:grid-cols-2 items-start gap-x-4 gap-y-3.5">
                        {{-- Baris 1: Nama Lengkap Calon Siswa (Full Width) --}}
                        <div class="md:col-span-2">
                            <label for="newName" class="block text-sm font-semibold text-slate-700 mb-1">
                                Nama Lengkap Calon Siswa <span class="text-red-600">*</span>
                            </label>
                            <div class="relative">
                                <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-500">
                                    <i class="fas fa-user text-sm" aria-hidden="true"></i>
                                </div>
                                <input type="text" name="name" id="newName" x-model="name"
                                       @blur="touched.name = true"
                                       @input="touched.name = true"
                                       :aria-invalid="Boolean(nameError)"
                                       aria-describedby="newName-error"
                                       class="pl-10 pr-4 w-full h-[44px] bg-slate-50 border rounded-xl py-2 text-slate-900 placeholder-slate-400 focus:bg-white focus:outline-none focus:ring-4 transition-all font-medium text-sm"
                                       :class="nameError ? 'border-red-500 focus:ring-red-500/15 focus:border-red-600' : 'border-slate-300 focus:ring-amber-500/15 focus:border-amber-600'"
                                       placeholder="Sesuai Akta Kelahiran" required>
                            </div>
                            <p id="newName-error" x-show="nameError" x-text="nameError" class="text-red-600 text-xs font-medium mt-1" role="alert"></p>
                            @error('name', 'register')
                                <p x-show="showServerErrors && !nameError" class="text-red-600 text-xs font-medium mt-1" role="alert">{{ $message }}</p>
                            @enderror
                        </div>

                        {{-- Baris 2 Kolom 1: Username (Opsional) --}}
                        <div>
                            <div class="flex items-center justify-between mb-1">
                                <label for="regUsername" class="block text-sm font-semibold text-slate-700">
                                    Username
                                </label>
                                <span class="inline-flex items-center gap-1 text-xs text-slate-500 font-medium">
                                    Opsional
                                    <span class="relative group inline-flex items-center" tabindex="0" aria-label="Kosongkan jika ingin dibuat otomatis dari alamat email">
                                        <i class="fas fa-info-circle text-slate-400 hover:text-amber-600 cursor-help text-[11px]" title="Kosongkan jika ingin dibuat otomatis dari alamat email." aria-hidden="true"></i>
                                    </span>
                                </span>
                            </div>
                            <div class="relative">
                                <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-500">
                                    <i class="fas fa-at text-sm" aria-hidden="true"></i>
                                </div>
                                <input type="text" name="username" id="regUsername" x-model="username"
                                       @blur="touched.username = true"
                                       @input="touched.username = true"
                                       :aria-invalid="Boolean(usernameError)"
                                       aria-describedby="regUsername-error"
                                       class="pl-10 pr-4 w-full h-[44px] bg-slate-50 border rounded-xl py-2 text-slate-900 placeholder-slate-400 focus:bg-white focus:outline-none focus:ring-4 transition-all font-medium text-sm"
                                       :class="usernameError ? 'border-red-500 focus:ring-red-500/15 focus:border-red-600' : 'border-slate-300 focus:ring-amber-500/15 focus:border-amber-600'"
                                       placeholder="Otomatis dari email jika kosong">
                            </div>
                            <p id="regUsername-error" x-show="usernameError" x-text="usernameError" class="text-red-600 text-xs font-medium mt-1" role="alert"></p>
                            @error('username', 'register')
                                <p x-show="showServerErrors && !usernameError" class="text-red-600 text-xs font-medium mt-1" role="alert">{{ $message }}</p>
                            @enderror
                        </div>

                        {{-- Baris 2 Kolom 2: Email Aktif --}}
                        <div>
                            <label for="newEmail" class="block text-sm font-semibold text-slate-700 mb-1">
                                Email Aktif <span class="text-red-600">*</span>
                            </label>
                            <div class="relative">
                                <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-500">
                                    <i class="fas fa-envelope text-sm" aria-hidden="true"></i>
                                </div>
                                <input type="email" name="email" id="newEmail" x-model="email"
                                       @blur="touched.email = true"
                                       @input="touched.email = true"
                                       :aria-invalid="Boolean(emailError)"
                                       aria-describedby="newEmail-error"
                                       class="pl-10 pr-4 w-full h-[44px] bg-slate-50 border rounded-xl py-2 text-slate-900 placeholder-slate-400 focus:bg-white focus:outline-none focus:ring-4 transition-all font-medium text-sm"
                                       :class="emailError ? 'border-red-500 focus:ring-red-500/15 focus:border-red-600' : 'border-slate-300 focus:ring-amber-500/15 focus:border-amber-600'"
                                       placeholder="nama@email.com" required>
                            </div>
                            <p id="newEmail-error" x-show="emailError" x-text="emailError" class="text-red-600 text-xs font-medium mt-1" role="alert"></p>
                            @error('email', 'register')
                                <p x-show="showServerErrors && !emailError" class="text-red-600 text-xs font-medium mt-1" role="alert">{{ $message }}</p>
                            @enderror
                        </div>
                        
                        {{-- Baris 3 Kolom 1: Password --}}
                        <div>
                            <label for="newPassword" class="block text-sm font-semibold text-slate-700 mb-1">
                                Password <span class="text-red-600">*</span>
                            </label>
                            <div class="relative">
                                <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-500">
                                    <i class="fas fa-lock text-sm" aria-hidden="true"></i>
                                </div>
                                <input :type="showPassword ? 'text' : 'password'" name="password" id="newPassword" x-model="password"
                                       @focus="passwordFocused = true"
                                       @blur="passwordFocused = false; touched.password = true"
                                       @input="touched.password = true"
                                       :aria-invalid="Boolean(passwordError)"
                                       aria-describedby="newPassword-hint newPassword-error"
                                       class="pl-10 pr-12 w-full h-[44px] bg-slate-50 border rounded-xl py-2 text-slate-900 placeholder-slate-400 focus:bg-white focus:outline-none focus:ring-4 transition-all text-sm font-medium"
                                       :class="passwordError ? 'border-red-500 focus:ring-red-500/15 focus:border-red-600' : 'border-slate-300 focus:ring-amber-500/15 focus:border-amber-600'"
                                       placeholder="Minimal 8 karakter" required minlength="8">
                                <button type="button" @click="showPassword = !showPassword"
                                        :aria-label="showPassword ? 'Sembunyikan password' : 'Tampilkan password'"
                                        class="absolute inset-y-0 right-0 w-11 flex items-center justify-center text-slate-500 hover:text-amber-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-amber-500 rounded-r-xl">
                                    <i class="fas text-sm" :class="showPassword ? 'fa-eye-slash' : 'fa-eye'" aria-hidden="true"></i>
                                </button>
                            </div>

                            {{-- Strength Bar & Checklist Vertikal (tampil saat fokus atau terisi) --}}
                            <div id="newPassword-hint" x-show="passwordFocused || password.length > 0" class="mt-2 space-y-1.5" style="display: none;">
                                {{-- a. Bar kekuatan password 3 segmen + label di sisi kanan --}}
                                <div class="flex items-center gap-2.5">
                                    <div class="flex-1 flex gap-1.5 h-1.5">
                                        <div class="flex-1 rounded-full transition-colors duration-300"
                                            :class="passwordStrength.score >= 1 ? (passwordStrength.score === 1 ? 'bg-red-500' : (passwordStrength.score === 2 ? 'bg-amber-500' : 'bg-green-600')) : 'bg-slate-200'"></div>
                                        <div class="flex-1 rounded-full transition-colors duration-300"
                                            :class="passwordStrength.score >= 2 ? (passwordStrength.score === 2 ? 'bg-amber-500' : 'bg-green-600') : 'bg-slate-200'"></div>
                                        <div class="flex-1 rounded-full transition-colors duration-300"
                                            :class="passwordStrength.score >= 3 ? 'bg-green-600' : 'bg-slate-200'"></div>
                                    </div>
                                    <span class="text-xs font-semibold whitespace-nowrap shrink-0"
                                          :class="password.length > 0 ? passwordStrength.textClass : 'text-slate-500'"
                                          x-text="password.length > 0 ? passwordStrength.label : 'Lemah'"></span>
                                </div>

                                {{-- b. Daftar checklist vertikal --}}
                                <ul class="list-none p-0 m-0 flex flex-col gap-[2px]">
                                    <li class="flex items-center gap-1.5 text-xs leading-[1.4] whitespace-nowrap"
                                        :class="passwordChecks.minLength ? 'text-green-700 font-medium' : 'text-slate-600'">
                                        <i class="fas w-3.5 text-center shrink-0"
                                           :class="passwordChecks.minLength ? 'fa-check-circle text-green-600 text-[11px]' : 'fa-circle text-slate-400 text-[8px]'" aria-hidden="true"></i>
                                        <span x-text="'Minimal 8 karakter (' + password.length + '/8)'">Minimal 8 karakter (0/8)</span>
                                    </li>
                                    <li class="flex items-center gap-1.5 text-xs leading-[1.4] whitespace-nowrap"
                                        :class="passwordChecks.hasUpper ? 'text-green-700 font-medium' : 'text-slate-600'">
                                        <i class="fas w-3.5 text-center shrink-0"
                                           :class="passwordChecks.hasUpper ? 'fa-check-circle text-green-600 text-[11px]' : 'fa-circle text-slate-400 text-[8px]'" aria-hidden="true"></i>
                                        <span>Mengandung huruf besar (A-Z)</span>
                                    </li>
                                    <li class="flex items-center gap-1.5 text-xs leading-[1.4] whitespace-nowrap"
                                        :class="passwordChecks.hasNumber ? 'text-green-700 font-medium' : 'text-slate-600'">
                                        <i class="fas w-3.5 text-center shrink-0"
                                           :class="passwordChecks.hasNumber ? 'fa-check-circle text-green-600 text-[11px]' : 'fa-circle text-slate-400 text-[8px]'" aria-hidden="true"></i>
                                        <span>Mengandung angka (0-9)</span>
                                    </li>
                                    <li class="flex items-center gap-1.5 text-xs leading-[1.4] whitespace-nowrap"
                                        :class="passwordChecks.hasSymbol ? 'text-green-700 font-medium' : 'text-slate-600'">
                                        <i class="fas w-3.5 text-center shrink-0"
                                           :class="passwordChecks.hasSymbol ? 'fa-check-circle text-green-600 text-[11px]' : 'fa-circle text-slate-400 text-[8px]'" aria-hidden="true"></i>
                                        <span>Mengandung simbol (opsional)</span>
                                    </li>
                                </ul>
                            </div>
                            <p id="newPassword-error" x-show="passwordError" x-text="passwordError" class="text-red-600 text-xs font-medium mt-1" role="alert"></p>
                            @error('password', 'register')
                                <p x-show="showServerErrors && !passwordError" class="text-red-600 text-xs font-medium mt-1" role="alert">{{ $message }}</p>
                            @enderror
                        </div>

                        {{-- Baris 3 Kolom 2: Ulangi Password --}}
                        <div>
                            <label for="confirmPassword" class="block text-sm font-semibold text-slate-700 mb-1">
                                Ulangi Password <span class="text-red-600">*</span>
                            </label>
                            <div class="relative">
                                <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-500">
                                    <i class="fas fa-check-circle text-sm" aria-hidden="true"></i>
                                </div>
                                <input :type="showConfirmPassword ? 'text' : 'password'" name="password_confirmation" id="confirmPassword" x-model="passwordConfirmation"
                                       @blur="touched.passwordConfirmation = true"
                                       @input="touched.passwordConfirmation = true"
                                       :aria-invalid="Boolean(passwordConfirmationError)"
                                       aria-describedby="confirmPassword-status confirmPassword-error"
                                       class="pl-10 pr-12 w-full h-[44px] bg-slate-50 border rounded-xl py-2 text-slate-900 placeholder-slate-400 focus:bg-white focus:outline-none focus:ring-4 transition-all text-sm font-medium"
                                       :class="passwordConfirmationError ? 'border-red-500 focus:ring-red-500/15 focus:border-red-600' : (passwordsMatch ? 'border-green-500 focus:ring-green-500/15 focus:border-green-600' : 'border-slate-300 focus:ring-amber-500/15 focus:border-amber-600')"
                                       placeholder="Ketik ulang password" required>
                                <button type="button" @click="showConfirmPassword = !showConfirmPassword"
                                        :aria-label="showConfirmPassword ? 'Sembunyikan konfirmasi password' : 'Tampilkan konfirmasi password'"
                                        class="absolute inset-y-0 right-0 w-11 flex items-center justify-center text-slate-500 hover:text-amber-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-amber-500 rounded-r-xl">
                                    <i class="fas text-sm" :class="showConfirmPassword ? 'fa-eye-slash' : 'fa-eye'" aria-hidden="true"></i>
                                </button>
                            </div>
                            <p id="confirmPassword-status" x-show="passwordsMatch" class="text-green-700 text-xs font-medium mt-1 flex items-center gap-1 leading-tight whitespace-nowrap">
                                <i class="fas fa-check-circle text-green-600" aria-hidden="true"></i> Password cocok.
                            </p>
                            <p id="confirmPassword-error" x-show="passwordConfirmationError" x-text="passwordConfirmationError" class="text-red-600 text-xs font-medium mt-1" role="alert"></p>
                            @error('password_confirmation', 'register')
                                <p x-show="showServerErrors && !passwordConfirmationError" class="text-red-600 text-xs font-medium mt-1" role="alert">{{ $message }}</p>
                            @enderror
                        </div>

                        {{-- Baris 4: Verifikasi Keamanan Cloudflare Turnstile (Full Width) --}}
                        <div class="md:col-span-2">
                            <div aria-hidden="true" style="position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden;opacity:0;">
                                <label for="register_website_url">Website</label>
                                <input type="text" id="register_website_url" name="website_url" tabindex="-1" autocomplete="off">
                            </div>
                            <label class="block text-sm font-semibold text-slate-700 mb-1.5">
                                Verifikasi Keamanan <span class="text-red-600">*</span>
                            </label>
                            <div x-ref="registerTurnstile" class="min-h-[65px]"></div>
                            @error('cf-turnstile-response', 'register')
                                <p x-show="showServerErrors" class="text-red-600 text-xs font-medium mt-1" role="alert">{{ $message }}</p>
                            @enderror
                            @error('rate_limit', 'register')
                                <p x-show="showServerErrors" class="text-red-600 text-xs font-medium mt-1" role="alert">{{ $message }}</p>
                            @enderror
                            @error('honeypot', 'register')
                                <p x-show="showServerErrors" class="text-red-600 text-xs font-medium mt-1" role="alert">{{ $message }}</p>
                            @enderror
                        </div>

                        {{-- Baris 5: Tombol Daftar (Full Width) --}}
                        <div class="md:col-span-2 pt-0.5">
                            <button type="submit" :disabled="isSubmitting"
                                    class="w-full h-[46px] bg-amber-500 hover:bg-amber-600 disabled:opacity-60 disabled:cursor-not-allowed text-white font-bold py-2.5 px-4 rounded-xl shadow-lg shadow-amber-500/30 hover:shadow-amber-500/40 transition-all flex items-center justify-center gap-2 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-amber-600 focus-visible:ring-offset-2">
                                <span x-show="!isSubmitting">Daftar Sekarang</span>
                                <span x-show="isSubmitting" class="inline-flex items-center gap-2" style="display: none;">
                                    <i class="fas fa-circle-notch animate-spin" aria-hidden="true"></i>
                                    Memproses Pendaftaran...
                                </span>
                            </button>
                        </div>
                    </div>
                </form>
                
                <div class="mt-4 text-center border-t border-slate-100 pt-3.5">
                    <p class="text-sm font-medium text-slate-600">
                        Sudah punya akun? 
                        <button type="button" @click="registerModalOpen = false; setTimeout(() => loginModalOpen = true, 300)" class="text-amber-700 font-bold hover:text-amber-800 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-amber-500 rounded px-1 py-0.5">
                            Masuk di sini
                        </button>
                    </p>
                </div>
            </div>
        </div>
    </div>
</div>

{{-- Forgot Password Modal --}}
<div x-show="forgotPasswordModalOpen" 
     class="fixed inset-0 z-[100] overflow-y-auto" 
     aria-labelledby="forgot-password-modal-title" role="dialog" aria-modal="true" style="display: none;"
     @keydown.escape.window="forgotPasswordModalOpen = false">
    
    <div class="flex items-center justify-center min-h-screen pt-4 px-4 pb-20 text-center sm:p-0">
        {{-- Background overlay --}}
        <div x-show="forgotPasswordModalOpen" 
             x-transition:enter="ease-out duration-300"
             x-transition:enter-start="opacity-0"
             x-transition:enter-end="opacity-100"
             x-transition:leave="ease-in duration-200"
             x-transition:leave-start="opacity-100"
             x-transition:leave-end="opacity-0"
             class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm transition-opacity" 
             @click="forgotPasswordModalOpen = false" aria-hidden="true"></div>

        <span class="hidden sm:inline-block sm:align-middle sm:h-screen" aria-hidden="true">&#8203;</span>

        {{-- Modal panel --}}
        <div x-show="forgotPasswordModalOpen"
             x-transition:enter="ease-out duration-300"
             x-transition:enter-start="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
             x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
             x-transition:leave="ease-in duration-200"
             x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
             x-transition:leave-end="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
             x-data="authModal"
             class="relative inline-block align-bottom bg-white rounded-2xl text-left overflow-hidden shadow-2xl transform transition-all sm:my-8 sm:align-middle max-w-4xl w-full border border-slate-100/50">
            
            <div class="flex flex-col md:flex-row h-full">
                {{-- Left Side: Branding / Banner (Hidden on Mobile) --}}
                <div class="hidden md:flex md:w-5/12 bg-emerald-800 relative flex-col justify-between overflow-hidden p-10 text-white" style="background: linear-gradient(145deg, #065f46 0%, #064e3b 60%, #022c22 100%);">
                    <div class="absolute inset-0 opacity-15">
                        <svg class="h-full w-full" viewBox="0 0 100 100" preserveAspectRatio="none">
                            <defs>
                                <pattern id="dots-forgot" width="20" height="20" patternUnits="userSpaceOnUse">
                                    <circle cx="2" cy="2" r="2" fill="white"/>
                                </pattern>
                            </defs>
                            <rect width="100" height="100" fill="url(#dots-forgot)"/>
                        </svg>
                    </div>

                    {{-- Decorative Blobs --}}
                    <div class="absolute -top-20 -left-20 w-60 h-60 bg-emerald-600 rounded-full mix-blend-screen filter blur-3xl opacity-30"></div>
                    <div class="absolute -bottom-20 -right-20 w-60 h-60 bg-amber-500 rounded-full mix-blend-screen filter blur-3xl opacity-20"></div>

                    <div class="relative z-10">
                        <div class="w-16 h-16 bg-white rounded-2xl p-2 mb-6 shadow-lg flex items-center justify-center">
                            <img src="{{ asset('images/logo-sd-kristen-diakui-rantai-damai.webp') }}" alt="Logo" width="48" height="48" loading="lazy" decoding="async" class="w-full h-full object-contain">
                        </div>
                        <span class="inline-block px-3 py-1 bg-white/15 backdrop-blur-md text-emerald-200 text-xs font-semibold rounded-full uppercase tracking-wider mb-3">
                            Pusat Bantuan Akun
                        </span>
                        <h3 class="text-2xl font-bold font-heading mb-3 leading-tight">Lupa Kata Sandi?</h3>
                        <p class="text-emerald-100/90 text-sm leading-relaxed mb-6">
                            Jangan khawatir, Anda dapat mereset kata sandi secara mandiri menggunakan nomor HP WhatsApp atau NIK calon siswa yang terdaftar.
                        </p>
                        
                        <div class="space-y-3 text-xs text-emerald-100/80">
                            <div class="flex items-start gap-2.5">
                                <i class="fas fa-shield-alt text-emerald-300 mt-1 shrink-0"></i>
                                <span>Verifikasi aman mencocokkan data akun Anda di sistem.</span>
                            </div>
                            <div class="flex items-start gap-2.5">
                                <i class="fas fa-check-circle text-emerald-300 mt-1 shrink-0"></i>
                                <span>Password baru langsung aktif untuk masuk ke portal.</span>
                            </div>
                        </div>
                    </div>

                    {{-- WhatsApp Quick Contact --}}
                    <div class="relative z-10 pt-6 border-t border-emerald-700/50 mt-6">
                        <p class="text-xs text-emerald-200 mb-2 font-medium">Masih butuh bantuan panitia?</p>
                        <a href="https://wa.me/6281234567890?text=Halo%20Panitia%20PPDB%20SD%20Kristen%20Rantai%20Damai,%20saya%20membutuhkan%20bantuan%20reset%20password%20akun%20PPDB" 
                           target="_blank" 
                           class="inline-flex items-center gap-2 px-3.5 py-2.5 rounded-xl bg-emerald-700/70 hover:bg-emerald-600/80 text-white text-xs font-semibold border border-emerald-500/30 transition-all shadow-sm">
                            <i class="fab fa-whatsapp text-green-300 text-sm"></i>
                            <span>Hubungi Panitia (0812-3456-7890)</span>
                        </a>
                    </div>
                </div>

                {{-- Right Side: Form --}}
                <div class="w-full md:w-7/12 p-8 sm:p-10 relative flex flex-col justify-between">
                    {{-- Close Button --}}
                    <button @click="forgotPasswordModalOpen = false" 
                            class="absolute top-6 right-6 text-slate-400 hover:text-slate-600 transition-colors p-2 rounded-lg hover:bg-slate-100 focus:outline-none"
                            aria-label="Tutup Modal">
                        <i class="fas fa-times text-xl"></i>
                    </button>

                    <div>
                        <div class="mb-6">
                            <h3 class="text-2xl font-bold text-slate-900 font-heading" id="forgot-password-modal-title">Reset Password</h3>
                            <p class="text-slate-500 text-sm mt-1">Masukkan email/username dan nomor HP atau NIK siswa terdaftar.</p>
                        </div>

                        {{-- Alert Error --}}
                        @if(session('forgot_error'))
                            <div class="mb-5 bg-red-50 border-l-4 border-red-500 p-4 rounded-r-lg flex items-start gap-3">
                                <i class="fas fa-exclamation-circle text-red-500 mt-0.5 shrink-0"></i>
                                <div>
                                    <h4 class="text-sm font-bold text-red-800">Verifikasi Gagal</h4>
                                    <p class="text-xs text-red-700 mt-1 leading-relaxed">{{ session('forgot_error') }}</p>
                                </div>
                            </div>
                        @endif

                        <form action="{{ route('password.reset.public') }}" method="post" @submit="validateCaptcha($event)">
                            @csrf
                            <div class="space-y-4">
                                {{-- Email / Username Input --}}
                                <div>
                                    <label for="forgotEmail" class="block text-sm font-semibold text-slate-700 mb-1.5">
                                        Email atau Username <span class="text-red-500">*</span>
                                    </label>
                                    <div class="relative">
                                        <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400">
                                            <i class="fas fa-user-circle"></i>
                                        </div>
                                        <input type="text" name="email_reset" id="forgotEmail" value="{{ old('email_reset') }}" 
                                               class="pl-10 w-full bg-slate-50 border border-slate-200 rounded-xl px-3.5 py-2.5 text-slate-900 placeholder-slate-400 focus:bg-white focus:outline-none focus:ring-4 focus:ring-green-500/10 focus:border-green-500 transition-all text-sm font-medium" 
                                               placeholder="nama@email.com atau username" required>
                                    </div>
                                    @error('email_reset')
                                        <p class="text-red-500 text-xs font-medium mt-1"><i class="fas fa-info-circle mr-1"></i>{{ $message }}</p>
                                    @enderror
                                </div>

                                {{-- Nomor HP / NIK Casis Input --}}
                                <div>
                                    <label for="forgotNoHp" class="block text-sm font-semibold text-slate-700 mb-1.5">
                                        Nomor HP Terdaftar / NIK Siswa <span class="text-red-500">*</span>
                                    </label>
                                    <div class="relative">
                                        <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400">
                                            <i class="fas fa-id-card"></i>
                                        </div>
                                        <input type="text" name="no_hp_reset" id="forgotNoHp" value="{{ old('no_hp_reset') }}" 
                                               class="pl-10 w-full bg-slate-50 border border-slate-200 rounded-xl px-3.5 py-2.5 text-slate-900 placeholder-slate-400 focus:bg-white focus:outline-none focus:ring-4 focus:ring-green-500/10 focus:border-green-500 transition-all text-sm font-medium" 
                                               placeholder="08xxxxxxxxxx atau 16 digit NIK" required>
                                    </div>
                                    <p class="text-[11px] text-slate-400 mt-1">
                                        <i class="fas fa-shield-alt text-emerald-600 mr-1"></i>Digunakan untuk memvalidasi kepemilikan akun Anda secara otomatis.
                                    </p>
                                    @error('no_hp_reset')
                                        <p class="text-red-500 text-xs font-medium mt-1"><i class="fas fa-info-circle mr-1"></i>{{ $message }}</p>
                                    @enderror
                                </div>

                                {{-- Password Baru & Konfirmasi (2 kolom pada layar lebih lebar) --}}
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-1">
                                    {{-- Password Baru --}}
                                    <div>
                                        <label for="forgotNewPw" class="block text-sm font-semibold text-slate-700 mb-1.5">Password Baru <span class="text-red-500">*</span></label>
                                        <div class="relative" x-data="{ show: false }">
                                            <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400">
                                                <i class="fas fa-lock text-sm"></i>
                                            </div>
                                            <input :type="show ? 'text' : 'password'" name="password" id="forgotNewPw" 
                                                   class="pl-9 pr-9 w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2.5 text-slate-900 placeholder-slate-400 focus:bg-white focus:outline-none focus:ring-4 focus:ring-green-500/10 focus:border-green-500 transition-all text-sm font-medium" 
                                                   placeholder="Min. 6 karakter" required>
                                            <button type="button" @click="show = !show" class="absolute inset-y-0 right-0 pr-3 flex items-center text-slate-400 hover:text-green-600 focus:outline-none">
                                                <i class="fas text-sm" :class="show ? 'fa-eye-slash' : 'fa-eye'"></i>
                                            </button>
                                        </div>
                                        @error('password')
                                            <p class="text-red-500 text-xs font-medium mt-1"><i class="fas fa-info-circle mr-1"></i>{{ $message }}</p>
                                        @enderror
                                    </div>

                                    {{-- Konfirmasi Password --}}
                                    <div>
                                        <label for="forgotConfirmPw" class="block text-sm font-semibold text-slate-700 mb-1.5">Ulangi Password <span class="text-red-500">*</span></label>
                                        <div class="relative" x-data="{ show: false }">
                                            <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400">
                                                <i class="fas fa-check-circle text-sm"></i>
                                            </div>
                                            <input :type="show ? 'text' : 'password'" name="password_confirmation" id="forgotConfirmPw" 
                                                   class="pl-9 pr-9 w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2.5 text-slate-900 placeholder-slate-400 focus:bg-white focus:outline-none focus:ring-4 focus:ring-green-500/10 focus:border-green-500 transition-all text-sm font-medium" 
                                                   placeholder="Ulangi password" required>
                                            <button type="button" @click="show = !show" class="absolute inset-y-0 right-0 pr-3 flex items-center text-slate-400 hover:text-green-600 focus:outline-none">
                                                <i class="fas text-sm" :class="show ? 'fa-eye-slash' : 'fa-eye'"></i>
                                            </button>
                                        </div>
                                    </div>
                                </div>

                                {{-- Captcha --}}
                                <div class="pt-1">
                                    <label class="block text-sm font-semibold text-slate-700 mb-1.5">Verifikasi Keamanan <span class="text-red-500">*</span></label>
                                    <div class="flex gap-3">
                                        <div class="shrink-0 flex items-center justify-center gap-2 bg-slate-100 border border-slate-200 px-3 py-2.5 rounded-xl font-bold text-base text-slate-700 shadow-inner min-w-[100px]">
                                            <span x-text="num1"></span>
                                            <span class="text-green-600">+</span>
                                            <span x-text="num2"></span>
                                            <span class="text-slate-400">=</span>
                                        </div>
                                        <input type="hidden" name="num1" :value="num1">
                                        <input type="hidden" name="num2" :value="num2">
                                        <input type="number" name="captcha" x-model="userAnswer" 
                                               class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-2.5 text-slate-900 focus:bg-white focus:outline-none focus:ring-4 focus:ring-green-500/10 focus:border-green-500 transition-all font-bold text-base placeholder-slate-300 text-center" 
                                               placeholder="?" required>
                                    </div>
                                    @error('captcha')
                                        <p class="text-red-500 text-xs font-medium mt-1"><i class="fas fa-info-circle mr-1"></i>{{ $message }}</p>
                                    @enderror
                                </div>

                                <button type="submit" class="w-full bg-green-600 hover:bg-green-700 text-white font-bold py-3 px-4 rounded-xl shadow-lg shadow-green-600/30 hover:shadow-green-600/40 hover:-translate-y-0.5 transition-all flex items-center justify-center gap-2 mt-2">
                                    <i class="fas fa-key text-sm"></i> Perbarui Kata Sandi
                                </button>
                            </div>
                        </form>
                    </div>
                    
                    <div class="mt-6 text-center border-t border-slate-100 pt-4 space-y-2">
                        <p class="text-xs text-slate-500 md:hidden">
                            Butuh bantuan? 
                            <a href="https://wa.me/6281234567890?text=Halo%20Panitia%20PPDB%20SD%20Kristen%20Rantai%20Damai,%20saya%20membutuhkan%20bantuan%20reset%20password%20akun%20PPDB" target="_blank" class="text-emerald-700 font-semibold hover:underline inline-flex items-center gap-1">
                                <i class="fab fa-whatsapp text-emerald-600"></i> WhatsApp Panitia
                            </a>
                        </p>
                        <p class="text-sm font-medium text-slate-600">
                            Sudah ingat password Anda? 
                            <button @click="forgotPasswordModalOpen = false; setTimeout(() => loginModalOpen = true, 200)" class="text-green-600 font-bold hover:text-green-700 hover:underline">
                                Masuk ke Akun
                            </button>
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
