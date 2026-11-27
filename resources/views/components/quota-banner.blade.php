@props(['tahunAjar' => null])

@php
    $lulus = $tahunAjar ? $tahunAjar->jumlahLulus() : 0;
    $terbatas = $tahunAjar && $tahunAjar->kuotaTerbatas();
    $kuota = $terbatas ? (int) $tahunAjar->kuota : null;
    $sisa = $tahunAjar ? $tahunAjar->sisaKuota() : null;
@endphp

<div class="rounded-2xl px-4 py-3 border text-xs sm:text-sm flex flex-wrap items-center justify-between gap-2 {{ ($terbatas && $sisa === 0) ? 'bg-amber-50 border-amber-200 text-amber-900' : 'bg-slate-50 border-slate-200 text-slate-700' }}">
    @if($terbatas)
        <div class="flex flex-wrap items-center gap-2 font-semibold">
            <i class="fas fa-chair {{ $sisa === 0 ? 'text-amber-600' : 'text-emerald-600' }}" aria-hidden="true"></i>
            <span>Kuota: {{ $kuota }}</span>
            <span class="text-slate-400">|</span>
            <span>Lulus: {{ $lulus }}</span>
            <span class="text-slate-400">|</span>
            <span>Sisa: {{ $sisa }}</span>
        </div>
        @if($sisa === 0)
            <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-bold bg-amber-100 text-amber-800 border border-amber-300">
                <i class="fas fa-exclamation-triangle" aria-hidden="true"></i>
                Kuota penuh (sisa 0 kursi)
            </span>
        @endif
    @else
        <div class="flex flex-wrap items-center gap-2 font-medium">
            <i class="fas fa-infinity text-slate-500" aria-hidden="true"></i>
            <span>Kuota belum diatur, penerimaan tanpa batas.</span>
            <span class="text-slate-400">|</span>
            <span>Lulus: {{ $lulus }}</span>
            <span class="text-slate-400">|</span>
            <span>Sisa: Tanpa batas</span>
        </div>
    @endif
</div>
