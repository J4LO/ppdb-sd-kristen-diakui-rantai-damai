@php
    $cicilanAktifVal = old('cicilan_aktif', isset($data) ? (bool) ($data->cicilan_aktif ?? true) : true);
    $jumlahMaksVal = old('jumlah_cicilan_maks', isset($data) ? (int) ($data->jumlah_cicilan_maks ?? 2) : 2);
    $dpTipeVal = old('dp_tipe', isset($data) ? ($data->dp_tipe ?? 'persen') : 'persen');
    $dpNilaiVal = old('dp_nilai', isset($data) ? (float) ($data->dp_nilai ?? 50) : 50);
    $jatuhTempoVal = old('jatuh_tempo_hari', isset($data) ? $data->jatuh_tempo_hari : 30);
    $catatanCicilanVal = old('catatan_cicilan', isset($data) ? ($data->catatan_cicilan ?? 'Pelunasan sisa biaya dilakukan pada bulan berikutnya.') : 'Pelunasan sisa biaya dilakukan pada bulan berikutnya.');
@endphp

<div class="md:col-span-2 bg-slate-50/80 rounded-2xl p-5 border border-slate-200" id="pengaturan-cicilan-card">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 mb-4">
        <div class="flex items-center gap-3">
            <div class="w-9 h-9 rounded-xl bg-emerald-100 text-emerald-700 flex items-center justify-center shrink-0">
                <i class="fas fa-calendar-check text-base" aria-hidden="true"></i>
            </div>
            <div>
                <h3 class="text-base font-bold text-slate-800">Pengaturan Cicilan Daftar Ulang</h3>
                <p class="text-slate-600 text-xs">Atur kebijakan uang muka (DP), jumlah termin, dan batas pelunasan daftar ulang.</p>
            </div>
        </div>

        <label class="inline-flex items-center gap-2.5 cursor-pointer select-none bg-white px-3.5 py-2 rounded-xl border border-slate-200 shadow-xs min-h-[44px]">
            <input type="hidden" name="cicilan_aktif" value="0">
            <input type="checkbox" id="cicilan_aktif" name="cicilan_aktif" value="1"
                   {{ $cicilanAktifVal ? 'checked' : '' }}
                   class="w-4 h-4 rounded text-emerald-600 focus:ring-emerald-500 border-slate-300">
            <span class="text-sm font-semibold text-slate-800">Izinkan Cicilan</span>
        </label>
    </div>

    <div id="cicilan_fields_wrap" class="space-y-4">
        <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
            {{-- Jumlah Cicilan Maks --}}
            <div class="bg-white p-4 rounded-xl border border-slate-200 shadow-xs">
                <label for="jumlah_cicilan_maks" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">
                    Maks. Termin <span class="text-red-600">*</span>
                </label>
                <input type="number" id="jumlah_cicilan_maks" name="jumlah_cicilan_maks" min="1" max="12"
                       value="{{ $jumlahMaksVal }}"
                       class="w-full bg-slate-50 border border-slate-200 rounded-lg px-3 py-2 text-slate-800 font-bold focus:bg-white focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-600 transition-all text-sm">
                <p class="text-[11px] text-slate-500 mt-1">Antara 1 – 12 termin</p>
                @error('jumlah_cicilan_maks')
                    <p class="text-red-600 text-xs font-medium mt-1">{{ $message }}</p>
                @enderror
            </div>

            {{-- Tipe DP --}}
            <div class="bg-white p-4 rounded-xl border border-slate-200 shadow-xs">
                <label for="dp_tipe" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">
                    Tipe Uang Muka (DP) <span class="text-red-600">*</span>
                </label>
                <select id="dp_tipe" name="dp_tipe"
                        class="w-full bg-slate-50 border border-slate-200 rounded-lg px-3 py-2 text-slate-800 font-semibold focus:bg-white focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-600 transition-all text-sm">
                    <option value="persen" {{ $dpTipeVal === 'persen' ? 'selected' : '' }}>Persentase (%)</option>
                    <option value="nominal" {{ $dpTipeVal === 'nominal' ? 'selected' : '' }}>Nominal Tetap (Rp)</option>
                </select>
                <p class="text-[11px] text-slate-500 mt-1">Basis hitung cicilan 1</p>
                @error('dp_tipe')
                    <p class="text-red-600 text-xs font-medium mt-1">{{ $message }}</p>
                @enderror
            </div>

            {{-- Nilai DP --}}
            <div class="bg-white p-4 rounded-xl border border-slate-200 shadow-xs">
                <label for="dp_nilai" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">
                    Nilai DP (<span id="dp_unit_label">{{ $dpTipeVal === 'persen' ? '%' : 'Rp' }}</span>) <span class="text-red-600">*</span>
                </label>
                <input type="number" id="dp_nilai" name="dp_nilai" min="1" step="any"
                       value="{{ (int) $dpNilaiVal == $dpNilaiVal ? (int) $dpNilaiVal : $dpNilaiVal }}"
                       class="w-full bg-slate-50 border border-slate-200 rounded-lg px-3 py-2 text-slate-800 font-bold focus:bg-white focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-600 transition-all text-sm">
                <p id="dp_hint_text" class="text-[11px] text-slate-500 mt-1">
                    {{ $dpTipeVal === 'persen' ? 'Antara 1% – 100%' : 'Maksimal sebesar total biaya' }}
                </p>
                @error('dp_nilai')
                    <p class="text-red-600 text-xs font-medium mt-1">{{ $message }}</p>
                @enderror
            </div>

            {{-- Jatuh Tempo Hari --}}
            <div class="bg-white p-4 rounded-xl border border-slate-200 shadow-xs">
                <label for="jatuh_tempo_hari" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">
                    Jatuh Tempo (Hari)
                </label>
                <input type="number" id="jatuh_tempo_hari" name="jatuh_tempo_hari" min="1" max="365"
                       value="{{ $jatuhTempoVal }}"
                       placeholder="cth. 30"
                       class="w-full bg-slate-50 border border-slate-200 rounded-lg px-3 py-2 text-slate-800 font-bold focus:bg-white focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-600 transition-all text-sm">
                <p class="text-[11px] text-slate-500 mt-1">Opsional (hari setelah DP)</p>
                @error('jatuh_tempo_hari')
                    <p class="text-red-600 text-xs font-medium mt-1">{{ $message }}</p>
                @enderror
            </div>
        </div>

        {{-- Catatan Cicilan --}}
        <div>
            <label for="catatan_cicilan" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">
                Catatan Cicilan (Opsional)
            </label>
            <textarea id="catatan_cicilan" name="catatan_cicilan" rows="2" maxlength="500"
                      placeholder="cth. Pelunasan sisa biaya dilakukan pada bulan berikutnya."
                      class="w-full bg-white border border-slate-200 rounded-xl px-3.5 py-2.5 text-slate-700 text-sm focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-600 transition-all">{{ $catatanCicilanVal }}</textarea>
            @error('catatan_cicilan')
                <p class="text-red-600 text-xs font-medium mt-1">{{ $message }}</p>
            @enderror
        </div>
    </div>

    {{-- Pratinjau Perhitungan Realtime --}}
    <div class="mt-4 bg-emerald-50 border border-emerald-200 rounded-xl p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
        <div class="flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-emerald-800">
            <i class="fas fa-eye text-emerald-600" aria-hidden="true"></i>
            <span>Pratinjau Perhitungan:</span>
        </div>
        <div id="preview_cicilan_text" class="text-sm font-bold text-emerald-900">
            Cicilan 1: Rp 0, Sisa: Rp 0
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const chkAktif = document.getElementById('cicilan_aktif');
    const wrapFields = document.getElementById('cicilan_fields_wrap');
    const selTipe = document.getElementById('dp_tipe');
    const inpNilai = document.getElementById('dp_nilai');
    const unitLabel = document.getElementById('dp_unit_label');
    const hintText = document.getElementById('dp_hint_text');
    const previewEl = document.getElementById('preview_cicilan_text');
    const inpTotal = document.getElementById('biaya_daftar_ulang');

    function updateCicilanPreview() {
        const total = parseFloat(inpTotal ? inpTotal.value : 0) || 0;
        const aktif = chkAktif ? chkAktif.checked : true;
        const tipe = selTipe ? selTipe.value : 'persen';
        const nilai = parseFloat(inpNilai ? inpNilai.value : 0) || 0;

        if (wrapFields) {
            wrapFields.classList.toggle('opacity-50', !aktif);
        }
        if (unitLabel) {
            unitLabel.textContent = tipe === 'persen' ? '%' : 'Rp';
        }
        if (hintText) {
            hintText.textContent = tipe === 'persen' ? 'Antara 1% – 100%' : 'Maksimal sebesar total biaya';
        }

        if (!previewEl) return;

        if (!aktif) {
            previewEl.textContent = 'Cicilan dinonaktifkan — Dibayar lunas: Rp ' + Math.round(total).toLocaleString('id-ID');
            return;
        }

        let dp = tipe === 'persen'
            ? Math.round(total * (Math.min(100, Math.max(0, nilai)) / 100))
            : Math.round(Math.max(0, nilai));

        if (dp > total) dp = total;
        const sisa = Math.max(0, total - dp);

        previewEl.textContent = 'Cicilan 1: Rp ' + dp.toLocaleString('id-ID') + ', Sisa: Rp ' + sisa.toLocaleString('id-ID');
    }

    ['biaya_pembangunan', 'biaya_buku', 'biaya_seragam', 'cicilan_aktif', 'dp_tipe', 'dp_nilai', 'jumlah_cicilan_maks']
        .forEach(function (id) {
            const el = document.getElementById(id);
            if (el) {
                el.addEventListener('input', updateCicilanPreview);
                el.addEventListener('change', updateCicilanPreview);
            }
        });

    setTimeout(updateCicilanPreview, 50);
});
</script>
