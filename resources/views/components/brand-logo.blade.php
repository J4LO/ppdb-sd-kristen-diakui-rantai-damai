@props([
    'variant' => 'navbar',
    'subtitle' => 'Diakui Rantai Damai',
    'subtitleClass' => 'text-green-300 text-xs',
])

@if($variant === 'navbar')
    <a href="{{ url('/') }}"
       aria-label="Kembali ke beranda"
       title="Kembali ke beranda"
       style="text-decoration: none; cursor: pointer;"
       class="flex items-center gap-3">
        <div class="w-10 h-10 flex items-center justify-center shrink-0">
            <img src="{{ asset('images/logo-sd-kristen-diakui-rantai-damai.webp') }}" alt="Logo SD Kristen" width="40" height="40" decoding="async" class="w-full h-full object-contain drop-shadow-sm">
        </div>
        <div>
            <h1 :class="scrolled ? 'text-green-800' : 'text-white'" class="font-heading font-bold text-lg leading-tight transition-colors">SD Kristen</h1>
            <p :class="scrolled ? 'text-green-600' : 'text-green-200'" class="text-xs font-medium transition-colors">{{ $subtitle }}</p>
        </div>
    </a>
@else
    <a href="{{ url('/') }}"
       aria-label="Kembali ke beranda"
       title="Kembali ke beranda"
       style="text-decoration: none; cursor: pointer;"
       class="flex items-center gap-2.5 min-w-0">
        <div class="w-9 h-9 flex items-center justify-center shrink-0">
            <img src="{{ asset('images/logo-sd-kristen-diakui-rantai-damai.webp') }}" alt="Logo SD Kristen Diakui Rantai Damai" width="36" height="36" decoding="async" class="w-full h-full object-contain drop-shadow-sm">
        </div>
        <div class="min-w-0">
            <p class="text-white font-bold text-sm leading-tight truncate">PPDB SD Kristen</p>
            <p class="{{ $subtitleClass }}">{{ $subtitle }}</p>
        </div>
    </a>
@endif
