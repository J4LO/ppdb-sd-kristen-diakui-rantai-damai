<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tb_tahun_ajaran', function (Blueprint $table) {
            if (!Schema::hasColumn('tb_tahun_ajaran', 'cicilan_aktif')) {
                $table->boolean('cicilan_aktif')->default(true)->after('biaya_daftar_ulang');
            }
            if (!Schema::hasColumn('tb_tahun_ajaran', 'jumlah_cicilan_maks')) {
                $table->unsignedTinyInteger('jumlah_cicilan_maks')->default(2)->after('cicilan_aktif');
            }
            if (!Schema::hasColumn('tb_tahun_ajaran', 'dp_tipe')) {
                $table->enum('dp_tipe', ['nominal', 'persen'])->default('persen')->after('jumlah_cicilan_maks');
            }
            if (!Schema::hasColumn('tb_tahun_ajaran', 'dp_nilai')) {
                $table->decimal('dp_nilai', 12, 2)->default(50.00)->after('dp_tipe');
            }
            if (!Schema::hasColumn('tb_tahun_ajaran', 'jatuh_tempo_hari')) {
                $table->unsignedSmallInteger('jatuh_tempo_hari')->nullable()->default(30)->after('dp_nilai');
            }
            if (!Schema::hasColumn('tb_tahun_ajaran', 'catatan_cicilan')) {
                $table->text('catatan_cicilan')->nullable()->after('jatuh_tempo_hari');
            }
        });

        // Seed nilai awal yang aman untuk data tahun ajaran yang sudah ada
        DB::table('tb_tahun_ajaran')->whereNull('catatan_cicilan')->update([
            'cicilan_aktif'       => true,
            'jumlah_cicilan_maks' => 2,
            'dp_tipe'             => 'persen',
            'dp_nilai'            => 50.00,
            'jatuh_tempo_hari'    => 30,
            'catatan_cicilan'     => 'Pelunasan sisa biaya dilakukan pada bulan berikutnya.',
        ]);

        if (!Schema::hasTable('cicilan_daftar_ulang')) {
            Schema::create('cicilan_daftar_ulang', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('id_daftar_ulang')->index();
                $table->unsignedBigInteger('id_calon_siswa')->index();
                $table->unsignedTinyInteger('urutan');
                $table->decimal('nominal', 12, 2);
                $table->date('jatuh_tempo')->nullable();
                $table->enum('status', ['Belum Bayar', 'Pending', 'Lunas'])->default('Belum Bayar');
                $table->timestamp('tanggal_bayar')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('cicilan_daftar_ulang');

        Schema::table('tb_tahun_ajaran', function (Blueprint $table) {
            $cols = ['cicilan_aktif', 'jumlah_cicilan_maks', 'dp_tipe', 'dp_nilai', 'jatuh_tempo_hari', 'catatan_cicilan'];
            $existing = array_filter($cols, fn ($col) => Schema::hasColumn('tb_tahun_ajaran', $col));
            if (!empty($existing)) {
                $table->dropColumn($existing);
            }
        });
    }
};
