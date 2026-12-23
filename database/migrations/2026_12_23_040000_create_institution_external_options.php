<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('institution_external_options', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 20);
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['kind', 'name']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('institution_external_option_id')->nullable()->constrained('institution_external_options')->restrictOnDelete();
        });

        // Initial reference list, editable by superadmin.
        // https://setkab.go.id/profil-kabinet/
        // https://setkab.go.id/presiden-prabowo-lantik-menteri-dan-wakil-menteri-kabinet-merah-putih-di-istana-negara/
        $ministries = [
            'Koordinator Bidang Politik dan Keamanan',
            'Koordinator Bidang Hukum, Hak Asasi Manusia, Imigrasi, dan Pemasyarakatan',
            'Koordinator Bidang Perekonomian',
            'Koordinator Bidang Pembangunan Manusia dan Kebudayaan',
            'Koordinator Bidang Infrastruktur dan Pembangunan Kewilayahan',
            'Koordinator Bidang Pemberdayaan Masyarakat',
            'Koordinator Bidang Pangan',
            'Koordinator Bidang Hilirisasi dan Transisi Energi',
            'Sekretariat Negara', 'Dalam Negeri', 'Luar Negeri', 'Pertahanan', 'Agama',
            'Hukum', 'Hak Asasi Manusia', 'Imigrasi dan Pemasyarakatan', 'Keuangan',
            'Pendidikan Dasar dan Menengah', 'Pendidikan Tinggi, Sains, dan Teknologi',
            'Kebudayaan', 'Kesehatan', 'Sosial', 'Ketenagakerjaan',
            'Pelindungan Pekerja Migran Indonesia', 'Perindustrian', 'Perdagangan',
            'Energi dan Sumber Daya Mineral', 'Pekerjaan Umum', 'Perumahan dan Kawasan Permukiman',
            'Desa dan Pembangunan Daerah Tertinggal', 'Transmigrasi', 'Perhubungan',
            'Komunikasi dan Digital', 'Pertanian', 'Kehutanan', 'Kelautan dan Perikanan',
            'Agraria dan Tata Ruang', 'Perencanaan Pembangunan Nasional',
            'Pendayagunaan Aparatur Negara dan Reformasi Birokrasi',
            'Kependudukan dan Pembangunan Keluarga', 'Lingkungan Hidup', 'Investasi dan Hilirisasi',
            'Koperasi', 'Usaha Mikro, Kecil, dan Menengah', 'Pariwisata', 'Ekonomi Kreatif',
            'Pemberdayaan Perempuan dan Perlindungan Anak', 'Pemuda dan Olahraga', 'Haji dan Umrah',
        ];

        // BPS reference: provinces other than Jawa Barat.
        $provinces = [
            'Aceh', 'Sumatera Utara', 'Sumatera Barat', 'Riau', 'Jambi', 'Sumatera Selatan',
            'Bengkulu', 'Lampung', 'Kepulauan Bangka Belitung', 'Kepulauan Riau', 'DKI Jakarta',
            'Jawa Tengah', 'DI Yogyakarta', 'Jawa Timur', 'Banten', 'Bali', 'Nusa Tenggara Barat',
            'Nusa Tenggara Timur', 'Kalimantan Barat', 'Kalimantan Tengah', 'Kalimantan Selatan',
            'Kalimantan Timur', 'Kalimantan Utara', 'Sulawesi Utara', 'Sulawesi Tengah',
            'Sulawesi Selatan', 'Sulawesi Tenggara', 'Gorontalo', 'Sulawesi Barat', 'Maluku',
            'Maluku Utara', 'Papua Barat', 'Papua Barat Daya', 'Papua', 'Papua Tengah',
            'Papua Pegunungan', 'Papua Selatan',
        ];

        $now = now();
        DB::table('institution_external_options')->insert([
            ...array_map(fn ($name) => ['kind' => 'ministry', 'name' => 'Kementerian '.$name, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now], $ministries),
            ...array_map(fn ($name) => ['kind' => 'outside_province', 'name' => $name, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now], $provinces),
        ]);
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropConstrainedForeignId('institution_external_option_id'));
        Schema::dropIfExists('institution_external_options');
    }
};
