<?php

namespace App\Exports;

use App\Models\User;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ParticipantAccessExport extends StringValueBinder implements FromArray, ShouldAutoSize, WithColumnFormatting, WithCustomValueBinder, WithStrictNullComparison, WithStyles
{
    public function __construct(private User $user, private Collection $trainings)
    {
        $this->setNumericConversion(false);
    }

    public function array(): array
    {
        return [
            ['Nama Peserta', $this->user->name],
            ['Akses Aplikasi Terakhir (WIB)', $this->user->last_accessed_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i:s') ?? 'Belum tercatat'],
            ['Pelatihan yang Diikuti', 'Progres Ruang Belajar', 'Penyelenggara'],
            ...($this->trainings->isEmpty() ? [['Belum ada pelatihan tercatat']] : $this->trainings
                ->map(fn ($row) => [
                    $row['training']->nama_pelatihan,
                    $row['progress'] / 100,
                    $row['training']->learningOrganizer?->name ?? 'Integral',
                ])->all()),
        ];
    }

    public function columnFormats(): array
    {
        return ['B' => '0%'];
    }

    public function styles(Worksheet $sheet): array
    {
        return [1 => ['font' => ['bold' => true]], 3 => ['font' => ['bold' => true]]];
    }
}
