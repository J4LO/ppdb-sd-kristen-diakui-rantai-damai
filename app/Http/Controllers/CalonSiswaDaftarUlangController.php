<?php

namespace App\Http\Controllers;

use App\Models\CalonSiswa;
use App\Models\CicilanDaftarUlang;
use App\Models\DaftarUlang;
use App\Models\PembayaranDaftarUlang;
use App\Models\Seleksi;
use App\Models\TahunAjaran;
use App\Models\User;
use App\Services\MidtransService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class CalonSiswaDaftarUlangController extends Controller
{
    protected MidtransService $midtransService;

    public function __construct(MidtransService $midtransService)
    {
        $this->midtransService = $midtransService;
    }

    /**
     * Tampilan form daftar ulang dan rincian biaya untuk calon siswa
     */
    public function show()
    {
        $clientKey = $this->midtransService->getClientKey();
        $snapJsUrl = $this->midtransService->getSnapJsUrl();

        $user = Auth::user();
        $casis = $user->calonSiswa;
        $archivedCasis = $casis ? null : $user->calonSiswa()->onlyTrashed()->first();
        $isArchived = !empty($archivedCasis);

        $tahunAjar = $casis?->tahunAjaran ?? $archivedCasis?->tahunAjaran ?? TahunAjaran::where('status', 'Berlangsung')->first();
        $totalBiaya = (float) ($tahunAjar?->biaya_daftar_ulang ?? 5000000);
        if ($totalBiaya <= 0) {
            $totalBiaya = 5000000;
        }

        // Komponen rincian biaya resmi untuk tampilan (diambil dari pengaturan tahun ajaran)
        $biayaComponents = $tahunAjar?->biaya_components ?? [
            (object) ['nama_biaya' => 'Uang Pembangunan & Sarana', 'nominal' => $totalBiaya * 0.60, 'keterangan' => 'Fasilitas & sarana pembelajaran sekolah'],
            (object) ['nama_biaya' => 'Buku Paket Pelajaran & Modul', 'nominal' => $totalBiaya * 0.20, 'keterangan' => 'Buku paket & modul belajar 1 tahun ajaran'],
            (object) ['nama_biaya' => 'Seragam Sekolah & Atribut', 'nominal' => $totalBiaya * 0.20, 'keterangan' => 'Seragam lengkap beserta kelengkapan atribut'],
        ];

        if (!$casis) {
            $pesanError = $isArchived
                ? 'Data pendaftaran Anda sedang diarsipkan. Silakan hubungi panitia.'
                : 'Anda belum melakukan pendaftaran. Silakan lengkapi formulir pendaftaran terlebih dahulu.';

            return view('casis.daftar_ulang.show', compact('clientKey', 'snapJsUrl', 'totalBiaya', 'biayaComponents', 'tahunAjar', 'isArchived', 'archivedCasis') + [
                'error' => $pesanError,
                'pembayaranPending' => null,
                'daftarUlang' => null,
                'riwayatPembayaran' => collect(),
                'totalSudahDibayar' => 0,
                'sisaBiaya' => $totalBiaya,
                'sisaTagihan' => $totalBiaya,
                'minDp' => 0,
            ]);
        }

        $seleksi = $casis->seleksi;

        if (!$seleksi || !$seleksi->isDiumumkan() || !in_array($seleksi->hasil_seleksi, ['Lulus', 'Lolos'])) {
            $isTidakLulus = ($seleksi && $seleksi->isDiumumkan() && in_array($seleksi->hasil_seleksi, ['Tidak Lulus', 'Gagal']))
                || ($casis->status_pendaftaran === 'Ditolak');

            $pesan = $isTidakLulus
                ? 'Mohon maaf, Anda tidak dapat melakukan daftar ulang karena calon siswa dinyatakan Tidak Lulus seleksi.'
                : 'Maaf, Anda belum dapat melakukan daftar ulang. Daftar ulang hanya bisa dilakukan setelah Anda dinyatakan Lulus seleksi penerimaan siswa baru dan hasil seleksi telah resmi dipublikasikan.';

            return view('casis.daftar_ulang.show', compact('clientKey', 'snapJsUrl', 'seleksi', 'casis', 'totalBiaya', 'biayaComponents', 'tahunAjar') + [
                'error' => $pesan,
                'pembayaranPending' => null,
                'daftarUlang' => null,
                'riwayatPembayaran' => collect(),
                'totalSudahDibayar' => 0,
                'sisaBiaya' => $totalBiaya,
                'sisaTagihan' => $totalBiaya,
                'minDp' => 0,
            ]);
        }

        $daftarUlang = DaftarUlang::with('pembayaranDaftarUlang')
            ->where('id_seleksi', $seleksi->id_seleksi)
            ->first();

        // Hitung riwayat pembayaran jika sudah ada daftar ulang
        $riwayatPembayaran = $daftarUlang ? $daftarUlang->pembayaranDaftarUlang : collect();
        $pembayaranPending = $riwayatPembayaran->whereIn('status_du', ['Menunggu', 'Pending'])->first();

        // Auto-sync status pembayaran dengan Midtrans Status API jika ada transaksi pending
        if ($pembayaranPending && $pembayaranPending->order_id_du) {
            $this->syncPaymentStatusWithMidtrans($pembayaranPending, $daftarUlang, $totalBiaya);
            $daftarUlang->load('pembayaranDaftarUlang');
            $riwayatPembayaran = $daftarUlang->pembayaranDaftarUlang;
            $pembayaranPending = $riwayatPembayaran->whereIn('status_du', ['Menunggu', 'Pending'])->first();
        }

        $totalSudahDibayar = $riwayatPembayaran->whereIn('status_du', ['Lunas', 'Diterima'])->sum('jml_bayar_du');
        $sisaBiaya = max(0, $totalBiaya - $totalSudahDibayar);
        $sisaTagihan = $sisaBiaya;

        $jadwalCicilan = $daftarUlang
            ? $daftarUlang->cicilanDaftarUlang()->orderBy('urutan')->get()
            : collect();

        $jumlahCicilanMaks = max(2, (int) ($tahunAjar?->jumlah_cicilan_maks ?? 2));

        if ($jadwalCicilan->isNotEmpty()) {
            // Siswa sudah punya jadwal termin: baca dari cicilan_daftar_ulang, jangan hitung ulang dari pengaturan baru
            $cicilanAktif = $jadwalCicilan->count() > 1;
            $terminPertama = $jadwalCicilan->first();
            $terminBerikutnya = $jadwalCicilan->firstWhere('status', '!=', 'Lunas');
            $dpNominal = (float) ($terminPertama?->nominal ?? $totalBiaya);
            $nominalTerminBerikutnya = (float) ($terminBerikutnya?->nominal ?? $sisaTagihan);
            $minDp = min($dpNominal, $sisaTagihan > 0 ? $sisaTagihan : $dpNominal);
        } else {
            $cicilanAktif = (bool) ($tahunAjar?->cicilan_aktif ?? true);
            $dpNominal = $cicilanAktif
                ? ($tahunAjar ? $tahunAjar->hitungNominalDp($totalBiaya) : round($totalBiaya * 0.5))
                : $totalBiaya;
            $nominalTerminBerikutnya = $sisaTagihan;
            $minDp = min($dpNominal, $sisaTagihan > 0 ? $sisaTagihan : $dpNominal);
        }

        $clientKey = $this->midtransService->getClientKey();
        $snapJsUrl = $this->midtransService->getSnapJsUrl();

        return view('casis.daftar_ulang.show', compact(
            'casis',
            'seleksi',
            'daftarUlang',
            'biayaComponents',
            'totalBiaya',
            'riwayatPembayaran',
            'totalSudahDibayar',
            'sisaBiaya',
            'sisaTagihan',
            'minDp',
            'cicilanAktif',
            'jumlahCicilanMaks',
            'jadwalCicilan',
            'nominalTerminBerikutnya',
            'tahunAjar',
            'pembayaranPending',
            'clientKey',
            'snapJsUrl'
        ));
    }

    /**
     * Generate Midtrans Snap Token untuk Pembayaran Daftar Ulang
     */
    public function createSnapToken(Request $request)
    {
        $user = Auth::user();
        $casis = $user->calonSiswa;

        if (!$casis) {
            if ($user->calonSiswa()->onlyTrashed()->exists()) {
                return response()->json(['success' => false, 'message' => 'Data pendaftaran Anda sedang diarsipkan. Silakan hubungi panitia.'], 403);
            }
            return response()->json(['success' => false, 'message' => 'Data calon siswa tidak ditemukan.'], 404);
        }

        $seleksi = $casis->seleksi;
        if (!$seleksi || !$seleksi->isDiumumkan() || !in_array($seleksi->hasil_seleksi, ['Lulus', 'Lolos'])) {
            return response()->json(['success' => false, 'message' => 'Hasil seleksi belum diumumkan atau Anda belum dinyatakan lulus seleksi.'], 403);
        }

        $tahunAjar = $casis->tahunAjaran ?? TahunAjaran::where('status', 'Berlangsung')->first();
        $totalBiaya = (float) ($tahunAjar?->biaya_daftar_ulang ?? 5000000);
        if ($totalBiaya <= 0) {
            $totalBiaya = 5000000;
        }

        // Ambil atau buat record tb_daftar_ulang (relasi 1:1 ke tb_seleksi)
        $daftarUlang = DaftarUlang::firstOrCreate(
            ['id_seleksi' => $seleksi->id_seleksi],
            [
                'tgl_daftar_ulang' => now()->toDateString(),
                'status_daftar_ulang' => 'Menunggu',
            ]
        );

        $riwayatPembayaran = $daftarUlang->pembayaranDaftarUlang;
        $totalSudahDibayar = $riwayatPembayaran->whereIn('status_du', ['Lunas', 'Diterima'])->sum('jml_bayar_du');
        $sisaBiaya = max(0, $totalBiaya - $totalSudahDibayar);

        if ($sisaBiaya <= 0) {
            return response()->json(['success' => false, 'message' => 'Biaya daftar ulang sudah lunas penuh.'], 400);
        }

        $jadwalCicilan = $daftarUlang->cicilanDaftarUlang()->orderBy('urutan')->get();
        $cicilanAktif = (bool) ($tahunAjar?->cicilan_aktif ?? true);
        $jumlahCicilanMaks = max(2, (int) ($tahunAjar?->jumlah_cicilan_maks ?? 2));
        $metodePembayaran = $request->input('metode_pembayaran', 'Lunas'); // 'DP 50%' atau 'Lunas'
        $jumlahTerminInput = (int) $request->input('jumlah_termin', $jumlahCicilanMaks);
        $jumlahTermin = max(2, min($jumlahCicilanMaks, $jumlahTerminInput));

        if ($jadwalCicilan->isNotEmpty()) {
            // Siswa sudah punya jadwal di cicilan_daftar_ulang: gunakan jadwal tersimpan, abaikan perubahan setting admin
            $nextTermin = $jadwalCicilan->firstWhere('status', '!=', 'Lunas');
            $nominalBayar = (int) round((float) ($nextTermin?->nominal ?? $sisaBiaya));
            $nominalBayar = min($nominalBayar, (int) round($sisaBiaya));
            $jenisBayar = ($nominalBayar >= (int) round($sisaBiaya)) ? 'Lunas' : 'Cicil';
            $namaItem = ($nextTermin && $nextTermin->urutan > 1)
                ? ('Pembayaran Cicilan Termin ' . $nextTermin->urutan . ' Daftar Ulang')
                : 'Pembayaran Daftar Ulang PPDB';
        } else {
            if (!$cicilanAktif && $metodePembayaran === 'DP 50%') {
                return response()->json([
                    'success' => false,
                    'message' => 'Pembayaran cicilan sedang tidak aktif. Silakan pilih pembayaran lunas.',
                ], 422);
            }

            if ($metodePembayaran === 'DP 50%' && $totalSudahDibayar == 0) {
                $nominalBayar = (int) round($tahunAjar ? $tahunAjar->hitungNominalDp($totalBiaya) : ($totalBiaya * 0.5));
                $jenisBayar = 'Cicil';
                $namaItem = 'Cicilan Pertama Daftar Ulang PPDB';
            } else {
                $nominalBayar = (int) round($sisaBiaya);
                $jenisBayar = 'Lunas';
                $jumlahTermin = 1;
                $namaItem = ($totalSudahDibayar > 0) ? 'Pelunasan Sisa Biaya Daftar Ulang' : 'Pelunasan Penuh Biaya Daftar Ulang';
            }
        }

        try {
            DB::beginTransaction();

            $orderIdDu = 'DU-' . date('Ymd') . '-' . str_pad($daftarUlang->id_daftar_ulang, 4, '0', STR_PAD_LEFT) . '-' . time();

            $snapPayload = [
                'transaction_details' => [
                    'order_id' => $orderIdDu,
                    'gross_amount' => $nominalBayar,
                ],
                'customer_details' => [
                    'first_name' => $casis->nama_calon_siswa,
                    'email' => $user->email ?: ($user->username . '@ppdb.sch.id'),
                    'phone' => $casis->no_hp_calon_siswa ?: ($casis->no_hp_orang_tua ?: '081234567890'),
                ],
                'item_details' => [
                    [
                        'id' => 'BIAYA-DU-' . $daftarUlang->id_daftar_ulang,
                        'price' => $nominalBayar,
                        'quantity' => 1,
                        'name' => $namaItem,
                    ],
                ],
            ];

            $midtransRes = $this->midtransService->createSnapTransaction($snapPayload);
            $snapToken = $midtransRes['token'];
            $paymentUrl = $midtransRes['redirect_url'];

            // Cek apakah ada record pembayaran DU yang sedang pending/menunggu
            $existingPayment = PembayaranDaftarUlang::where('id_daftar_ulang', $daftarUlang->id_daftar_ulang)
                ->whereIn('status_du', ['Menunggu', 'Pending', 'Kadaluarsa'])
                ->first();

            if ($existingPayment) {
                $existingPayment->update([
                    'order_id_du' => $orderIdDu,
                    'tgl_bayar_du' => now(),
                    'jml_bayar_du' => $nominalBayar,
                    'jenis_bayar_du' => $jenisBayar,
                    'snap_token' => $snapToken,
                    'payment_url' => $paymentUrl,
                    'status_du' => 'Pending',
                    'waktu_kadaluarsa' => now()->addDay(),
                    'waktu_lunas' => null,
                ]);
            } else {
                PembayaranDaftarUlang::create([
                    'id_daftar_ulang' => $daftarUlang->id_daftar_ulang,
                    'order_id_du' => $orderIdDu,
                    'tgl_bayar_du' => now(),
                    'jml_bayar_du' => $nominalBayar,
                    'jenis_bayar_du' => $jenisBayar,
                    'snap_token' => $snapToken,
                    'payment_url' => $paymentUrl,
                    'status_du' => 'Pending',
                    'waktu_kadaluarsa' => now()->addDay(),
                ]);
            }

            $this->syncCicilanSchedule($daftarUlang, $casis, $tahunAjar, $totalBiaya, $jenisBayar, $nominalBayar, $jumlahTermin);

            DB::commit();

            return response()->json([
                'success' => true,
                'snap_token' => $snapToken,
                'order_id' => $orderIdDu,
                'gross_amount' => $nominalBayar,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error createSnapToken daftar ulang: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Gagal membuat sesi pembayaran Midtrans: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Konfirmasi pembayaran daftar ulang oleh calon siswa
     */
    public function store(Request $request)
    {
        $user = Auth::user();
        $casis = $user->calonSiswa;

        if (!$casis) {
            if ($user->calonSiswa()->onlyTrashed()->exists()) {
                return redirect()->back()->with('error', 'Data pendaftaran Anda sedang diarsipkan. Silakan hubungi panitia.');
            }
            return redirect()->back()->with('error', 'Data calon siswa tidak ditemukan.');
        }

        $seleksi = $casis->seleksi;
        if (!$seleksi || !$seleksi->isDiumumkan() || !in_array($seleksi->hasil_seleksi, ['Lulus', 'Lolos'])) {
            return redirect()->back()->with('error', 'Hasil seleksi belum diumumkan atau Anda belum dinyatakan lulus seleksi.');
        }

        $tahunAjar = $casis->tahunAjaran ?? TahunAjaran::where('status', 'Berlangsung')->first();
        $totalBiaya = (float) ($tahunAjar?->biaya_daftar_ulang ?? 5000000);
        if ($totalBiaya <= 0) {
            $totalBiaya = 5000000;
        }

        $cicilanAktif = (bool) ($tahunAjar?->cicilan_aktif ?? true);
        $minDp = $cicilanAktif
            ? ($tahunAjar ? $tahunAjar->hitungNominalDp($totalBiaya) : ($totalBiaya * 0.5))
            : $totalBiaya;

        // Hapus pemisah ribuan
        $jumlahBayar = (float) str_replace(['.', ','], ['', '.'], $request->jumlah_bayar);

        $request->validate([
            'metode_pembayaran' => $cicilanAktif ? 'required|in:DP 50%,Lunas' : 'required|in:Lunas',
            'jumlah_bayar' => [
                'required',
                function ($attribute, $value, $fail) use ($totalBiaya, $jumlahBayar, $minDp, $cicilanAktif) {
                    if (!$cicilanAktif && $jumlahBayar < $totalBiaya) {
                        $fail('Pembayaran cicilan tidak aktif. Nominal harus lunas sebesar Rp ' . number_format($totalBiaya, 0, ',', '.') . '.');
                    } elseif ($jumlahBayar < ($minDp * 0.99)) {
                        $fail('Pembayaran minimum untuk cicilan (DP) adalah Rp ' . number_format($minDp, 0, ',', '.') . '.');
                    } elseif ($jumlahBayar > $totalBiaya) {
                        $fail('Jumlah pembayaran tidak boleh melebihi total biaya daftar ulang (Rp ' . number_format($totalBiaya, 0, ',', '.') . ').');
                    }
                },
            ],
            'bukti_pembayaran' => 'required|image|mimes:jpeg,png,jpg|max:2048',
        ], [
            'bukti_pembayaran.required' => 'Bukti pembayaran wajib diunggah.',
            'bukti_pembayaran.image' => 'File bukti harus berupa gambar.',
            'bukti_pembayaran.max' => 'Ukuran file maksimal 2MB.',
        ]);

        try {
            DB::beginTransaction();

            // Ambil atau buat record tb_daftar_ulang (relasi 1:1 ke tb_seleksi)
            $daftarUlang = DaftarUlang::firstOrCreate(
                ['id_seleksi' => $seleksi->id_seleksi],
                [
                    'tgl_daftar_ulang' => now()->toDateString(),
                    'status_daftar_ulang' => 'Menunggu',
                ]
            );

            // Simpan file bukti transfer
            $file = $request->file('bukti_pembayaran');
            $fileName = 'du_' . $daftarUlang->id_daftar_ulang . '_' . time() . '.' . $file->getClientOriginalExtension();
            $file->storeAs('public/daftar_ulang', $fileName);

            $jenisBayar = ($request->metode_pembayaran === 'DP 50%') ? 'Cicil' : 'Lunas';
            $orderIdDu = 'DU-' . date('Ymd') . '-' . str_pad($daftarUlang->id_daftar_ulang, 4, '0', STR_PAD_LEFT) . '-' . time();

            // Cek apakah ada pembayaran daftar ulang sebelumnya yang berstatus 'Menunggu' / 'Ditolak'
            $existingPayment = PembayaranDaftarUlang::where('id_daftar_ulang', $daftarUlang->id_daftar_ulang)
                ->whereIn('status_du', ['Menunggu', 'Pending', 'Ditolak', 'Kadaluarsa'])
                ->first();

            if ($existingPayment) {
                // Hapus bukti lama
                if ($existingPayment->bukti_bayar_du && Storage::disk('public')->exists('daftar_ulang/' . $existingPayment->bukti_bayar_du)) {
                    Storage::disk('public')->delete('daftar_ulang/' . $existingPayment->bukti_bayar_du);
                }

                $existingPayment->update([
                    'order_id_du' => $orderIdDu,
                    'tgl_bayar_du' => now(),
                    'jml_bayar_du' => $jumlahBayar,
                    'jenis_bayar_du' => $jenisBayar,
                    'metode_pembayaran' => 'Transfer Bank',
                    'bukti_bayar_du' => $fileName,
                    'status_du' => 'Menunggu',
                    'waktu_kadaluarsa' => null,
                    'waktu_lunas' => null,
                ]);
            } else {
                PembayaranDaftarUlang::create([
                    'id_daftar_ulang' => $daftarUlang->id_daftar_ulang,
                    'order_id_du' => $orderIdDu,
                    'tgl_bayar_du' => now(),
                    'jml_bayar_du' => $jumlahBayar,
                    'jenis_bayar_du' => $jenisBayar,
                    'metode_pembayaran' => 'Transfer Bank',
                    'bukti_bayar_du' => $fileName,
                    'status_du' => 'Menunggu',
                ]);
            }

            $jumlahMaks = max(2, (int) ($tahunAjar?->jumlah_cicilan_maks ?? 2));
            $jumlahTermin = ($jenisBayar === 'Lunas')
                ? 1
                : max(2, min($jumlahMaks, (int) $request->input('jumlah_termin', $jumlahMaks)));

            $this->syncCicilanSchedule($daftarUlang, $casis, $tahunAjar, $totalBiaya, $jenisBayar, $jumlahBayar, $jumlahTermin);

            DB::commit();

            return redirect()->route('calon_siswa.daftar_ulang.show')->with('success', 'Bukti pembayaran daftar ulang berhasil diunggah. Mohon tunggu verifikasi dari panitia.');
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error daftar ulang: ' . $e->getMessage());
            return redirect()->back()->with('error', 'Terjadi kesalahan saat memproses data: ' . $e->getMessage());
        }
    }

    /**
     * Cetak bukti pendaftaran ulang resmi
     */
    public function print()
    {
        $user = auth()->user();
        $casis = $user?->calonSiswa;
        if (!$casis) {
            if ($user && $user->calonSiswa()->onlyTrashed()->exists()) {
                return redirect()->back()->with('error', 'Data pendaftaran Anda sedang diarsipkan. Silakan hubungi panitia.');
            }
            return redirect()->back()->with('error', 'Data calon siswa tidak ditemukan.');
        }

        $seleksi = $casis->seleksi;
        if (!$seleksi || !$seleksi->isDiumumkan()) {
            return redirect()->back()->with('error', 'Pengumuman seleksi belum resmi dipublikasikan.');
        }

        $daftarUlang = DaftarUlang::with(['pembayaranDaftarUlang', 'cicilanDaftarUlang'])
            ->where('id_seleksi', $seleksi->id_seleksi)
            ->firstOrFail();

        if (!$daftarUlang->isAdministrasiSelesai()) {
            return redirect()->route('calon_siswa.daftar_ulang.show')
                ->with('error', 'Bukti daftar ulang resmi baru dapat dicetak setelah pembayaran terverifikasi dan berkas fisik dikonfirmasi admin.');
        }

        $tahunAjar = $casis->tahunAjaran ?? TahunAjaran::where('status', 'Berlangsung')->first();

        $namaKepalaSekolah = $tahunAjar?->nama_kepala_sekolah 
            ?? (TahunAjaran::where('status', 'Berlangsung')->value('nama_kepala_sekolah') ?? config('sekolah.kepala_sekolah', 'Serni, S.Pd.K'));

        $adminUser = User::where('role', 'Admin')->first();
        $pembayaranTerakhirLunas = $daftarUlang->pembayaranDaftarUlang
            ->whereIn('status_du', ['Lunas', 'Diterima'])
            ->sortByDesc('tgl_bayar_du')
            ->first();

        $kandidatNama = collect([
            $daftarUlang->penerima_berkas,
            $pembayaranTerakhirLunas?->dicatat_oleh,
            $adminUser?->nama,
            $adminUser?->name,
        ])->first(fn ($val) => !empty($val) && !in_array(trim((string) $val), ['Administrator', 'Admin PPDB', 'Admin'], true));

        $namaAdmin = $kandidatNama ?: ($adminUser?->nama ?: ($adminUser?->name ?: 'Admin PPDB'));

        $bulanIndo = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'
        ];
        $now = \Carbon\Carbon::now();
        $tanggalCetak = $now->day . ' ' . $bulanIndo[$now->month] . ' ' . $now->year;
        $kotaSekolah = config('sekolah.kota', 'Rantai Damai');

        return view('casis.daftar_ulang.print', compact(
            'daftarUlang', 'casis', 'seleksi', 'tahunAjar',
            'namaKepalaSekolah', 'namaAdmin', 'tanggalCetak', 'kotaSekolah'
        ));
    }

    /**
     * Sinkronisasi status transaksi pembayaran daftar ulang dengan Midtrans Status API
     */
    protected function syncPaymentStatusWithMidtrans(PembayaranDaftarUlang $pembayaranDu, ?DaftarUlang $daftarUlang, float $totalBiaya): void
    {
        if (!$pembayaranDu->order_id_du) {
            return;
        }

        try {
            $midtransStatus = $this->midtransService->getTransactionStatus($pembayaranDu->order_id_du);
            $transactionStatus = $midtransStatus['transaction_status'] ?? null;
            $fraudStatus = $midtransStatus['fraud_status'] ?? 'accept';
            $transactionId = $midtransStatus['transaction_id'] ?? null;
            $paymentType = $midtransStatus['payment_type'] ?? 'midtrans';

            $vaNumber = null;
            if (!empty($midtransStatus['va_numbers'][0]['va_number'])) {
                $vaNumber = $midtransStatus['va_numbers'][0]['bank'] . ' - ' . $midtransStatus['va_numbers'][0]['va_number'];
            } elseif (!empty($midtransStatus['permata_va_number'])) {
                $vaNumber = 'permata - ' . $midtransStatus['permata_va_number'];
            } elseif (!empty($midtransStatus['bill_key'])) {
                $vaNumber = 'mandiri - ' . $midtransStatus['bill_key'];
            }

            $appStatus = match ($transactionStatus) {
                'capture' => ($fraudStatus === 'challenge') ? 'Pending' : 'Lunas',
                'settlement' => 'Lunas',
                'pending' => 'Pending',
                'deny', 'cancel' => 'Gagal',
                'expire' => 'Kadaluarsa',
                default => 'Pending',
            };

            $statusDu = match ($appStatus) {
                'Lunas' => 'Lunas',
                'Pending' => 'Pending',
                'Kadaluarsa' => 'Kadaluarsa',
                'Gagal' => 'Ditolak',
                default => 'Pending',
            };

            if ($statusDu !== $pembayaranDu->status_du) {
                $updateData = [
                    'transaction_id_du' => $transactionId ?: $pembayaranDu->transaction_id_du,
                    'status_du' => $statusDu,
                    'metode_pembayaran' => $paymentType,
                ];

                if ($vaNumber) {
                    $updateData['va_number'] = $vaNumber;
                }

                $rawMidtransTime = $midtransStatus['settlement_time'] ?? $midtransStatus['transaction_time'] ?? null;
                $utcSettlementTime = parse_midtrans_time($rawMidtransTime) ?? now('UTC');

                if ($statusDu === 'Lunas') {
                    $updateData['waktu_lunas'] = $pembayaranDu->waktu_lunas ?? $utcSettlementTime;
                    $updateData['tgl_bayar_du'] = $updateData['waktu_lunas'];
                } elseif ($statusDu === 'Kadaluarsa') {
                    $updateData['waktu_kadaluarsa'] = now('UTC');
                }

                $pembayaranDu->update($updateData);

                if ($daftarUlang) {
                    CicilanDaftarUlang::syncFromDaftarUlang(
                        $daftarUlang,
                        $statusDu === 'Lunas' ? \Carbon\Carbon::parse($utcSettlementTime) : null
                    );

                    $daftarUlang->sinkronisasiStatusPenyelesaian(
                        $totalBiaya,
                        $statusDu === 'Lunas' ? \Carbon\Carbon::parse($utcSettlementTime) : null
                    );
                }

                Log::info("[AutoSync Midtrans DU] Order ID: {$pembayaranDu->order_id_du} diupdate menjadi {$statusDu}");
            }
        } catch (\Exception $e) {
            Log::info("[AutoSync Midtrans DU] Gagal sinkron status: " . $e->getMessage());
        }
    }

    /**
     * Simpan jadwal termin cicilan pada tabel cicilan_daftar_ulang bila belum ada.
     */
    protected function syncCicilanSchedule(
        DaftarUlang $daftarUlang,
        CalonSiswa $casis,
        ?TahunAjaran $tahunAjar,
        float $totalBiaya,
        string $jenisBayar,
        float $nominalBayarPertama,
        ?int $jumlahTerminDipilih = null
    ): void {
        if (CicilanDaftarUlang::where('id_daftar_ulang', $daftarUlang->id_daftar_ulang)->exists()) {
            return;
        }

        $hariJatuhTempo = max(1, (int) ($tahunAjar?->jatuh_tempo_hari ?? 30));
        $currentDueDate = now();

        if ($jenisBayar === 'Lunas' || $nominalBayarPertama >= $totalBiaya) {
            CicilanDaftarUlang::create([
                'id_daftar_ulang' => $daftarUlang->id_daftar_ulang,
                'id_calon_siswa'  => $casis->id_calon_siswa,
                'urutan'          => 1,
                'nominal'         => $totalBiaya,
                'jatuh_tempo'     => $currentDueDate->toDateString(),
                'status'          => 'Pending',
            ]);
            return;
        }

        // Termin 1 (DP)
        CicilanDaftarUlang::create([
            'id_daftar_ulang' => $daftarUlang->id_daftar_ulang,
            'id_calon_siswa'  => $casis->id_calon_siswa,
            'urutan'          => 1,
            'nominal'         => $nominalBayarPertama,
            'jatuh_tempo'     => $currentDueDate->toDateString(),
            'status'          => 'Pending',
        ]);

        // Termin 2..N (Sisa dibagi rata sesuai jumlah termin pilihan siswa dalam batas jumlah_cicilan_maks)
        $sisa = max(0, $totalBiaya - $nominalBayarPertama);
        if ($sisa > 0) {
            $jumlahMaks = max(2, (int) ($tahunAjar?->jumlah_cicilan_maks ?? 2));
            $totalTermin = $jumlahTerminDipilih ? max(2, min($jumlahMaks, $jumlahTerminDipilih)) : $jumlahMaks;
            $jumlahSisaTermin = $totalTermin - 1;
            $nominalPerTermin = floor($sisa / $jumlahSisaTermin);
            $sisaPembulatan = $sisa - ($nominalPerTermin * $jumlahSisaTermin);

            for ($i = 1; $i <= $jumlahSisaTermin; $i++) {
                $currentDueDate = $currentDueDate->copy()->addDays($hariJatuhTempo);
                $nominal = ($i === $jumlahSisaTermin) ? ($nominalPerTermin + $sisaPembulatan) : $nominalPerTermin;
                CicilanDaftarUlang::create([
                    'id_daftar_ulang' => $daftarUlang->id_daftar_ulang,
                    'id_calon_siswa'  => $casis->id_calon_siswa,
                    'urutan'          => $i + 1,
                    'nominal'         => $nominal,
                    'jatuh_tempo'     => $currentDueDate->toDateString(),
                    'status'          => 'Belum Bayar',
                ]);
            }
        }
    }
}
