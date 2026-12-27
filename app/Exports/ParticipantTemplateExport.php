<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;

class ParticipantTemplateExport implements WithMultipleSheets
{
    public function sheets(): array
    {
        return [new ParticipantImportSheet(), new ParticipantImportGuideSheet()];
    }
}

class ParticipantImportSheet implements FromArray, WithTitle, WithEvents, ShouldAutoSize
{
    public function title(): string { return 'Import Peserta'; }
    public function array(): array
    {
        return [
            ['nip_nik', 'nama_lengkap', 'instansi', 'lingkup_instansi', 'kabupaten_kota_instansi', 'provinsi_instansi', 'unit_kerja', 'subunit_kerja'],
            ["'199503032024011001", 'Contoh Nama Peserta', 'BPSDM Provinsi Jawa Barat'],
        ];
    }
    public function registerEvents(): array
    {
        return [AfterSheet::class => function (AfterSheet $event) {
            $sheet = $event->sheet->getDelegate();
            $sheet->freezePane('A2');
            $sheet->getStyle('A1:H1')->getFont()->setBold(true)->getColor()->setARGB('FFFFFFFF');
            $sheet->getStyle('A1:H1')->getFill()->setFillType('solid')->getStartColor()->setARGB('FF5065D5');
            $sheet->getStyle('A2:A1000')->getNumberFormat()->setFormatCode('@');
            $sheet->setAutoFilter('A1:H1');
        }];
    }
}

class ParticipantImportGuideSheet implements FromArray, WithTitle, ShouldAutoSize
{
    public function title(): string { return 'Petunjuk'; }
    public function array(): array
    {
        return [
            ['PETUNJUK IMPORT PESERTA'],
            ['1', 'Jangan mengubah nama kolom pada sheet Import Peserta.'],
            ['2', 'NIP/NIK, nama lengkap, dan instansi wajib diisi.'],
            ['3', 'Format kolom NIP/NIK sebagai teks agar angka tidak berubah.'],
            ['4', 'Akun lama akan langsung ditambahkan sebagai peserta tanpa mengubah profilnya.'],
            ['5', 'Akun baru memperoleh password acak pada file hasil import dan wajib melengkapi profil saat login pertama.'],
            ['6', 'Peserta hasil import langsung berstatus disetujui pada pelatihan.'],
            ['7', 'Lingkup Instansi memakai nama persis seperti pada profil. Gunakan sheet Import Peserta saja untuk data.'],
            ['Pemerintah Provinsi Jawa Barat', 'Isi Instansi sesuai master, kemudian Unit Kerja dan Subunit Kerja jika tersedia. Untuk beberapa tingkat subunit, pisahkan dengan spasi, garis miring, dan spasi.'],
            ['Pemerintah Kabupaten/Kota Jawa Barat', 'Isi Kabupaten/Kota Instansi sesuai master dan ketik nama Instansi.'],
            ['Lingkup Kementerian', 'Isi Instansi dengan nama Kementerian sesuai master.'],
            ['Luar Jawa Barat', 'Isi Provinsi Instansi sesuai master dan ketik nama Instansi.'],
            ['Format lama', 'Kolom Lingkup Instansi boleh kosong jika hanya memakai tiga kolom lama. Data akan dilengkapi oleh peserta di profilnya.'],
        ];
    }
}