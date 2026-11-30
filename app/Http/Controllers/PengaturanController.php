<?php

namespace App\Http\Controllers;

use App\Models\foto;
use App\Models\User;
use App\Models\TahunAjaran;
use App\Models\CalonSiswa;
use App\Models\Seleksi;
use App\Models\Panitia;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use App\Mail\HasilSeleksiNotification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Hash;
use App\Services\ImageWebpConverter;

class PengaturanController extends Controller
{
    public function index()
    {
        $foto = foto::where('status', 'Mulai')->first();
        return response()
            ->view('welcome', compact('foto'))
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, private');
    }

    public function pengaturan()
    {
        $latestPhoto = foto::where('status', 'Mulai')->latest()->first();
        return view('pengaturan.landingpage', compact('latestPhoto'));
    }

    public function upload(Request $request, ImageWebpConverter $webpConverter)
    {
        try {
            // Validasi file
            $request->validate([
                'photo' => 'required|image|mimes:jpeg,png,jpg,gif,svg,webp|max:3048',
            ]);

            $baseName = (string) time();
            $ext = strtolower($request->photo->extension() ?: 'jpg');
            $rawName = $baseName . '.' . $ext;
            $imageName = $rawName;

            DB::beginTransaction();

            // Upload file sementara ke storage
            if (!$request->photo->storeAs('foto', $rawName, 'public')) {
                throw new \Exception('Gagal mengunggah file.');
            }

            // Konversi otomatis ke WebP (maks lebar 1600px, quality 80) kecuali SVG/WebP
            if (!in_array($ext, ['svg', 'webp'], true)) {
                $disk = Storage::disk('public');
                $rawPath = $disk->path('foto/' . $rawName);
                $webpName = $baseName . '.webp';
                $webpPath = $disk->path('foto/' . $webpName);

                if ($webpConverter->convert($rawPath, $webpPath, 1600, 80, false)) {
                    $disk->delete('foto/' . $rawName);
                    $imageName = $webpName;
                }
            }

            // Mengubah status semua foto lama menjadi 'Berakhir'
            foto::where('status', 'Mulai')->update(['status' => 'Berakhir']);

            // Simpan data foto baru ke dalam database
            $foto = new foto;
            $foto->foto = $imageName;
            $foto->status = 'Mulai';
            $foto->save();

            DB::commit();

            return redirect()->back()->with('success', 'Foto berhasil diunggah! File disimpan di storage/app/public/foto/' . $imageName);
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            DB::rollBack();

            // Log error
            \Log::error('Error uploading foto: ' . $e->getMessage());

            return redirect()->back()->with('error', 'Terjadi kesalahan saat mengunggah foto. Silakan periksa apakah file memenuhi persyaratan dan coba lagi.');
        }
    }

    public function datauser(Request $request)
    {
        $search = trim($request->input('search', ''));
        $role = trim($request->input('role', ''));

        $query = User::query();

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('nama', 'like', "%{$search}%")
                  ->orWhere('username', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhere('no_hp', 'like', "%{$search}%");
            });
        }

        if ($role !== '') {
            $query->where('role', $role);
        }

        $data = $query->orderByRaw("CASE 
            WHEN role = 'Admin' THEN 1 
            WHEN role = 'Panitia' THEN 2 
            ELSE 3 END")
            ->orderBy('nama', 'asc')
            ->get();

        $totalUsers = User::count();
        $totalAdmin = User::where('role', 'Admin')->count();
        $totalPanitia = User::where('role', 'Panitia')->count();
        $totalOrtu = User::where('role', 'Orang Tua')->count();

        return view('pengaturan.datauser', compact(
            'data',
            'search',
            'role',
            'totalUsers',
            'totalAdmin',
            'totalPanitia',
            'totalOrtu'
        ));
    }

    public function resetPasswordUser(Request $request, $id)
    {
        $request->validate([
            'password' => 'required|min:6|confirmed',
        ], [
            'password.required' => 'Password baru wajib diisi.',
            'password.min' => 'Password baru minimal 6 karakter.',
            'password.confirmed' => 'Konfirmasi password baru tidak cocok.',
        ]);

        $user = User::findOrFail($id);
        $user->password = Hash::make($request->password);
        $user->save();

        return redirect()->route('beranda.datauser')->with('success', "Password untuk akun {$user->nama} ({$user->email}) berhasil diubah.");
    }

    public function tahun()
    {
        $data = TahunAjaran::all();

        return view('pengaturan.tahun', compact('data'));
    }

    public function add()
    {
        return view('pengaturan.add');
    }

    public function simpan(Request $request)
    {
        $request->merge([
            'mulai_pendaftaran' => normalizeDateInput($request->input('mulai_pendaftaran')),
            'batas_pendaftaran' => normalizeDateInput($request->input('batas_pendaftaran')),
            'tgl_seleksi' => normalizeDateInput($request->input('tgl_seleksi')),
        ]);

        $request->validate([
            'mulai_pendaftaran' => 'required|date',
            'batas_pendaftaran' => 'required|date|after_or_equal:mulai_pendaftaran',
            'tgl_seleksi' => 'required|date',
        ], [
            'batas_pendaftaran.after_or_equal' => 'Tanggal batas pendaftaran tidak boleh sebelum tanggal mulai pendaftaran.',
        ]);

        $biayaPembangunan = (float) $request->input('biaya_pembangunan', 0);
        $biayaBuku = (float) $request->input('biaya_buku', 0);
        $biayaSeragam = (float) $request->input('biaya_seragam', 0);

        $totalBiayaMasuk = $biayaPembangunan + $biayaBuku + $biayaSeragam;
        if ($totalBiayaMasuk <= 0 && $request->filled('biaya_daftar_ulang')) {
            $totalBiayaMasuk = (float) $request->input('biaya_daftar_ulang');
        }
        $totalFinal = $totalBiayaMasuk > 0 ? $totalBiayaMasuk : 1000000;

        $cicilanData = $this->validateCicilanSettings($request, $totalFinal);

        $tahunajar = TahunAjaran::create(array_merge([
            'tahun_ajaran' => $request->tahun_ajar ?? $request->tahun_ajaran,
            'mulai_pendaftaran' => $request->mulai_pendaftaran,
            'batas_pendaftaran' => $request->batas_pendaftaran,
            'status' => $request->status,
            'tgl_seleksi' => $request->tgl_seleksi,
            'kuota' => $request->kuota,
            'nama_kepala_sekolah' => $request->input('nama_kepala_sekolah') ?? config('sekolah.kepala_sekolah', 'Serni, S.Pd.K'),
            'biaya_pendaftaran' => $request->biaya_pendaftaran ?? 150000,
            'biaya_pembangunan' => $biayaPembangunan,
            'biaya_buku' => $biayaBuku,
            'biaya_seragam' => $biayaSeragam,
            'biaya_daftar_ulang' => $totalFinal,
        ], $cicilanData));

        Cache::forget('aktiv_tahun_ajaran');

        return redirect()->route('beranda.tahun')->with('success', 'Data Berhasil Disimpan');
    }

    public function edit($id)
    {
        $data = TahunAjaran::where('id_tahun_ajaran', $id)->firstOrFail();
        return view('pengaturan.edit', compact('data'));
    }

    public function update(Request $request, $id)
    {
        $existing = TahunAjaran::where('id_tahun_ajaran', $id)->firstOrFail();

        $request->merge([
            'mulai_pendaftaran' => normalizeDateInput($request->input('mulai_pendaftaran')),
            'batas_pendaftaran' => normalizeDateInput($request->input('batas_pendaftaran')),
            'tgl_seleksi' => normalizeDateInput($request->input('tgl_seleksi')),
        ]);

        $rules = [
            'status' => 'nullable|in:Belum Dimulai,Berlangsung,Berakhir',
            'mulai_pendaftaran' => 'nullable|date',
            'batas_pendaftaran' => $request->filled('mulai_pendaftaran') ? 'nullable|date|after_or_equal:mulai_pendaftaran' : 'nullable|date',
            'tgl_seleksi' => 'nullable|date',
            'kuota' => 'nullable|integer|min:0',
        ];

        $request->validate($rules, [
            'batas_pendaftaran.after_or_equal' => 'Tanggal batas pendaftaran tidak boleh sebelum tanggal mulai pendaftaran.',
            'kuota.min' => 'Kuota tidak boleh kurang dari 0.',
        ]);

        $tahunAjaranInput = $request->filled('tahun_ajar')
            ? $request->input('tahun_ajar')
            : ($request->filled('tahun_ajaran') ? $request->input('tahun_ajaran') : $existing->tahun_ajaran);

        $data = [
            'tahun_ajaran' => $tahunAjaranInput,
            'mulai_pendaftaran' => $request->filled('mulai_pendaftaran') ? $request->input('mulai_pendaftaran') : $existing->mulai_pendaftaran,
            'batas_pendaftaran' => $request->filled('batas_pendaftaran') ? $request->input('batas_pendaftaran') : $existing->batas_pendaftaran,
            'status' => $request->filled('status') ? $request->input('status') : $existing->status,
            'tgl_seleksi' => $request->filled('tgl_seleksi') ? $request->input('tgl_seleksi') : $existing->tgl_seleksi,
            'nama_kepala_sekolah' => $request->has('nama_kepala_sekolah') ? $request->input('nama_kepala_sekolah') : $existing->nama_kepala_sekolah,
        ];

        if ($request->has('kuota')) {
            $kuotaRaw = $request->input('kuota');
            $data['kuota'] = ($kuotaRaw === '' || $kuotaRaw === null) ? null : (int) $kuotaRaw;
        }

        if ($request->filled('biaya_pendaftaran')) {
            $data['biaya_pendaftaran'] = $request->input('biaya_pendaftaran');
        }

        $biayaPembangunan = $request->input('biaya_pembangunan');
        $biayaBuku = $request->input('biaya_buku');
        $biayaSeragam = $request->input('biaya_seragam');

        if ($biayaPembangunan !== null) {
            $data['biaya_pembangunan'] = (float) $biayaPembangunan;
        }
        if ($biayaBuku !== null) {
            $data['biaya_buku'] = (float) $biayaBuku;
        }
        if ($biayaSeragam !== null) {
            $data['biaya_seragam'] = (float) $biayaSeragam;
        }

        if ($biayaPembangunan !== null || $biayaBuku !== null || $biayaSeragam !== null) {
            $data['biaya_daftar_ulang'] = (float) ($data['biaya_pembangunan'] ?? 0)
                                        + (float) ($data['biaya_buku'] ?? 0)
                                        + (float) ($data['biaya_seragam'] ?? 0);
        } elseif ($request->filled('biaya_daftar_ulang')) {
            $data['biaya_daftar_ulang'] = (float) $request->input('biaya_daftar_ulang');
        }

        $totalDaftarUlang = (float) ($data['biaya_daftar_ulang'] ?? $existing->total_biaya_daftar_ulang);

        if ($request->has('dp_tipe') || $request->has('jumlah_cicilan_maks') || $request->has('cicilan_aktif')) {
            $data = array_merge($data, $this->validateCicilanSettings($request, $totalDaftarUlang));
        }

        TahunAjaran::where('id_tahun_ajaran', $id)->update($data);
        Cache::forget('aktiv_tahun_ajaran');

        return redirect()->route('beranda.tahun')->with('success', 'Data Berhasil Diperbarui');
    }

    /**
     * Ubah status tahun ajaran secara cepat tanpa harus mengisi ulang seluruh form edit.
     */
    public function updateStatus(Request $request, $id)
    {
        $tahunAjar = TahunAjaran::where('id_tahun_ajaran', $id)->firstOrFail();

        $validated = $request->validate([
            'status' => 'required|in:Belum Dimulai,Berlangsung,Berakhir',
        ], [
            'status.required' => 'Status tahun ajaran wajib dipilih.',
            'status.in' => 'Status tahun ajaran tidak valid.',
        ]);

        $tahunAjar->update(['status' => $validated['status']]);
        Cache::forget('aktiv_tahun_ajaran');

        return redirect()->route('beranda.tahun')->with('success', "Status tahun ajaran {$tahunAjar->tahun_ajaran} berhasil diubah menjadi {$validated['status']}.");
    }

    public function delete(Request $request, $id)
    {
        TahunAjaran::where('id_tahun_ajaran', $id)->delete();
        Cache::forget('aktiv_tahun_ajaran');
        return redirect()->route('beranda.tahun')->with('success', 'Data Berhasil Dihapus');
    }

    /**
     * Validasi dan normalisasi pengaturan cicilan daftar ulang pada form tahun ajaran.
     */
    private function validateCicilanSettings(Request $request, float $totalBiaya): array
    {
        $cicilanAktif = $request->boolean('cicilan_aktif');
        $dpTipe = $request->input('dp_tipe', 'persen');

        $rules = [
            'jumlah_cicilan_maks' => ['required', 'integer', 'min:1', 'max:12'],
            'dp_tipe'             => ['required', 'in:nominal,persen'],
            'dp_nilai'            => [
                'required',
                'numeric',
                'min:1',
                function ($attribute, $value, $fail) use ($dpTipe, $totalBiaya, $cicilanAktif) {
                    if (!$cicilanAktif) {
                        return;
                    }
                    $num = (float) $value;
                    if ($dpTipe === 'persen' && $num > 100) {
                        $fail('Persentase uang muka (DP) harus antara 1% sampai 100%.');
                    } elseif ($dpTipe === 'nominal' && $totalBiaya > 0 && $num > $totalBiaya) {
                        $fail('Nominal DP tidak boleh melebihi total biaya daftar ulang (Rp ' . number_format($totalBiaya, 0, ',', '.') . ').');
                    }
                },
            ],
            'jatuh_tempo_hari' => ['nullable', 'integer', 'min:1', 'max:365'],
            'catatan_cicilan'  => ['nullable', 'string', 'max:500'],
        ];

        $messages = [
            'jumlah_cicilan_maks.min' => 'Jumlah cicilan maksimal minimal 1 termin.',
            'jumlah_cicilan_maks.max' => 'Jumlah cicilan maksimal paling banyak 12 termin.',
            'dp_nilai.min'            => 'Nilai uang muka (DP) minimal 1.',
            'jatuh_tempo_hari.min'    => 'Jatuh tempo minimal 1 hari.',
        ];

        $validated = $request->validate($rules, $messages);

        return [
            'cicilan_aktif'       => $cicilanAktif,
            'jumlah_cicilan_maks' => (int) $validated['jumlah_cicilan_maks'],
            'dp_tipe'             => $validated['dp_tipe'],
            'dp_nilai'            => (float) $validated['dp_nilai'],
            'jatuh_tempo_hari'    => isset($validated['jatuh_tempo_hari']) ? (int) $validated['jatuh_tempo_hari'] : null,
            'catatan_cicilan'     => $validated['catatan_cicilan'] ?? null,
        ];
    }

    public function pengseleksi(Request $request)
    {
        $search = $request->input('search');

        $tahunAjarBerlangsung = TahunAjaran::where('status', 'Berlangsung')->first()
            ?? TahunAjaran::orderBy('id_tahun_ajaran', 'desc')->first();

        $tahunAjarId = $tahunAjarBerlangsung ? $tahunAjarBerlangsung->id_tahun_ajaran : null;

        $query = CalonSiswa::layakSeleksi($tahunAjarId)
            ->with([
                'pembayaran.seleksi.panitia',
                'pembayaran.seleksi.panitiaPengumum',
                'tahunAjaran',
            ]);

        if (!empty($search)) {
            $query->where(function ($q) use ($search) {
                $q->where('nama_calon_siswa', 'like', '%' . $search . '%')
                  ->orWhere('nik_calon_siswa', 'like', '%' . $search . '%')
                  ->orWhere('no_registrasi', 'like', '%' . $search . '%');
            });
        }

        $data = $query->orderBy('nama_calon_siswa', 'asc')->get();
        $aktivTahunAjaran = $tahunAjarBerlangsung;

        // Statistik peserta seleksi
        $totalPeserta = $data->count();
        $sudahDinilai = $data->filter(fn($c) => $c->pembayaran?->seleksi !== null)->count();
        $belumDinilai = $totalPeserta - $sudahDinilai;
        $jumlahLulus = $data->filter(fn($c) => $c->pembayaran?->seleksi?->hasil_seleksi === 'Lulus')->count();
        $jumlahTidakLulus = $data->filter(fn($c) => $c->pembayaran?->seleksi?->hasil_seleksi === 'Tidak Lulus')->count();

        // Status publikasi
        $pesertaBelumDiumumkan = $data->filter(fn($c) => $c->pembayaran?->seleksi !== null && !$c->pembayaran?->seleksi?->isDiumumkan());
        $jumlahBelumDiumumkan = $pesertaBelumDiumumkan->count();

        $firstDiumumkan = $data->first(fn($c) => $c->pembayaran?->seleksi?->isDiumumkan())?->pembayaran?->seleksi;
        $waktuPublikasi = $firstDiumumkan?->diumumkan_pada;
        $panitiaPengumum = $firstDiumumkan?->panitiaPengumum;

        // Dinyatakan selesai dipublikasikan jika semua peserta sudah dinilai dan tidak ada lagi yang menunggu publikasi
        $isDiumumkan = ($totalPeserta > 0) && ($belumDinilai === 0) && ($jumlahBelumDiumumkan === 0);

        $isSemuaDinilai = ($totalPeserta > 0) && ($belumDinilai === 0);

        $user = auth()->user();
        if ($user && $user->role === 'Panitia') {
            return view('panitia.pengumuman_seleksi', compact(
                'data',
                'aktivTahunAjaran',
                'search',
                'totalPeserta',
                'sudahDinilai',
                'belumDinilai',
                'jumlahLulus',
                'jumlahTidakLulus',
                'isDiumumkan',
                'waktuPublikasi',
                'panitiaPengumum',
                'isSemuaDinilai'
            ));
        }

        return view('pengaturan.pengumuman', compact('data', 'aktivTahunAjaran', 'search'));
    }

    /**
     * Publikasikan hasil seleksi secara serentak dan kunci nilai
     */
    public function publikasikanHasil(Request $request)
    {
        $user = Auth::user();
        if (!$user || $user->role !== 'Panitia') {
            abort(403, 'Akses publikasi pengumuman seleksi hanya diizinkan untuk Panitia.');
        }

        $tahunAjarBerlangsung = TahunAjaran::where('status', 'Berlangsung')->first()
            ?? TahunAjaran::orderBy('id_tahun_ajaran', 'desc')->first();

        $tahunAjarId = $tahunAjarBerlangsung ? $tahunAjarBerlangsung->id_tahun_ajaran : null;

        return DB::transaction(function () use ($tahunAjarId, $user) {
            $tahunAjarLocked = $tahunAjarId
                ? TahunAjaran::where('id_tahun_ajaran', $tahunAjarId)->lockForUpdate()->first()
                : null;

            $casisList = CalonSiswa::layakSeleksi($tahunAjarId)
                ->with(['pembayaran.seleksi'])
                ->get();

            $totalPeserta = $casisList->count();
            if ($totalPeserta === 0) {
                return redirect()->back()->with('error', 'Tidak ada calon siswa yang layak mengikuti seleksi pada periode tahun ajaran ini.');
            }

            // Validasi kelengkapan: Semua peserta layak seleksi harus sudah dinilai
            $belumDinilai = $casisList->filter(fn($c) => $c->pembayaran?->seleksi === null);
            if ($belumDinilai->count() > 0) {
                return redirect()->back()->with('error', 'Publikasi gagal: Masih ada ' . $belumDinilai->count() . ' peserta seleksi yang belum dinilai. Silakan lengkapi seluruh penilaian sebelum mempublikasikan hasil.');
            }

            // Cek idempoten: apakah seluruhnya sudah dipublikasikan sebelumnya
            $sudahDipublikasikan = $casisList->every(fn($c) => $c->pembayaran?->seleksi?->isDiumumkan());
            if ($sudahDipublikasikan) {
                return redirect()->route('panitia.pengumuman.seleksi')->with('info', 'Hasil seleksi untuk tahun ajaran ini sudah dipublikasikan sebelumnya.');
            }

            // Cek kuota sebelum mempublikasikan seluruh batch
            if ($tahunAjarLocked && $tahunAjarLocked->kuotaTerbatas()) {
                $lulusBaruCount = $casisList->filter(function ($c) {
                    $seleksi = $c->pembayaran?->seleksi;
                    return $seleksi && in_array($seleksi->hasil_seleksi, ['Lulus', 'Lolos'], true) && $c->status_pendaftaran !== 'Diterima';
                })->count();

                $sisa = $tahunAjarLocked->sisaKuota();
                if ($lulusBaruCount > $sisa) {
                    if ($sisa === 0) {
                        return redirect()->back()->with('error', "Kuota penerimaan sudah penuh ({$tahunAjarLocked->kuota} dari {$tahunAjarLocked->kuota} kursi). Tidak dapat menyatakan siswa lulus.");
                    }
                    $kelebihan = $lulusBaruCount - $sisa;
                    return redirect()->back()->with('error', "Publikasi dibatalkan: jumlah siswa lulus ({$lulusBaruCount}) melebihi sisa kuota ({$sisa} kursi, kelebihan {$kelebihan} siswa).");
                }
            }

            $panitia = $user->panitia ?? Panitia::where('id_user', $user->id_user ?? $user->getKey())->first();
            $idPanitia = $panitia ? $panitia->id_panitia : null;
            $now = now();

            $pembayaranIds = $casisList->pluck('pembayaran.id_pembayaran')->filter();

            // 1. Kunci nilai dan catat waktu serta petugas publikasi
            Seleksi::whereIn('id_pembayaran', $pembayaranIds)
                ->whereNull('diumumkan_pada')
                ->update([
                    'diumumkan_pada' => $now,
                    'diumumkan_oleh' => $idPanitia,
                ]);

            // 2. Sinkronkan status pendaftaran calon siswa secara resmi
            $lulusPembayaranIds = Seleksi::whereIn('id_pembayaran', $pembayaranIds)
                ->where('hasil_seleksi', 'Lulus')
                ->pluck('id_pembayaran');

            CalonSiswa::whereHas('pembayaran', fn($q) => $q->whereIn('id_pembayaran', $lulusPembayaranIds))
                ->update(['status_pendaftaran' => 'Diterima']);

            $gagalPembayaranIds = Seleksi::whereIn('id_pembayaran', $pembayaranIds)
                ->where('hasil_seleksi', 'Tidak Lulus')
                ->pluck('id_pembayaran');

            CalonSiswa::whereHas('pembayaran', fn($q) => $q->whereIn('id_pembayaran', $gagalPembayaranIds))
                ->update(['status_pendaftaran' => 'Ditolak']);

            // Catat log terstruktur tanpa data pribadi/sensitif
            Log::info('Publikasi hasil seleksi PPDB berhasil', [
                'id_panitia' => $idPanitia,
                'id_tahun_ajaran' => $tahunAjarId,
                'total_peserta' => $totalPeserta,
                'total_lulus' => $lulusPembayaranIds->count(),
                'total_tidak_lulus' => $gagalPembayaranIds->count(),
                'waktu_publikasi' => $now->toDateTimeString(),
            ]);

            return redirect()->route('panitia.pengumuman.seleksi')->with('success', 'Hasil seleksi calon siswa berhasil dipublikasikan dan resmi diumumkan ke seluruh calon siswa!');
        });
    }

    /**
     * Fallback / Kompatibilitas route lama
     */
    public function updateStatusSeleksi(Request $request)
    {
        return $this->publikasikanHasil($request);
    }
}
