{{-- Ringkasan Resmi Konfirmasi Berkas Fisik (Digunakan pada Kondisi 4 & 5) --}}
<div class="p-4 bg-emerald-50/60 border border-emerald-200 rounded-xl">
    <div class="flex items-center justify-between gap-2 mb-3">
        <h3 class="text-xs sm:text-sm font-bold text-emerald-950 flex items-center gap-2 m-0">
            <i class="fas fa-folder-check text-emerald-700" aria-hidden="true"></i>
            <span>Konfirmasi Berkas Fisik Sekolah</span>
        </h3>
        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-bold bg-emerald-100 text-emerald-900 border border-emerald-300">
            <i class="fas fa-check text-[10px]" aria-hidden="true"></i>
            <span>Diterima</span>
        </span>
    </div>
    <dl class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs sm:text-sm m-0">
        <div class="bg-white/90 rounded-lg p-3 border border-emerald-100">
            <dt class="text-[11px] font-semibold uppercase tracking-wider text-slate-500">Jenis Berkas</dt>
            <dd class="font-bold text-slate-900 mt-0.5 m-0">{{ $daftarUlang?->jenis_berkas ?: 'Asli' }}</dd>
        </div>
        <div class="bg-white/90 rounded-lg p-3 border border-emerald-100">
            <dt class="text-[11px] font-semibold uppercase tracking-wider text-slate-500">Tanggal Diterima</dt>
            <dd class="font-bold text-slate-900 mt-0.5 m-0">
                {{ $daftarUlang?->tgl_berkas_diterima ? format_school_time($daftarUlang->tgl_berkas_diterima, 'd M Y, H:i') : '-' }}
            </dd>
        </div>
        <div class="bg-white/90 rounded-lg p-3 border border-emerald-100">
            <dt class="text-[11px] font-semibold uppercase tracking-wider text-slate-500">Dikonfirmasi Oleh</dt>
            <dd class="font-bold text-slate-900 mt-0.5 m-0">{{ $daftarUlang?->penerima_berkas ?: 'Admin PPDB' }}</dd>
        </div>
    </dl>
</div>
