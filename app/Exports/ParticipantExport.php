<?php

namespace App\Exports;

use App\Models\Participant;
use App\Services\LearningCompletion;
use Illuminate\Database\Eloquent\Collection;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use App\Support\TrainingParticipantInstitution;
use Generator;
use Maatwebsite\Excel\Concerns\FromGenerator;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ParticipantExport extends StringValueBinder implements FromGenerator, WithHeadings, ShouldAutoSize, WithStyles, WithCustomValueBinder, WithColumnFormatting, WithStrictNullComparison
{
    public function __construct(private int $trainingId)
    {
        $this->setNumericConversion(false);
    }

    public function headings(): array
    {
        return [
            'NIP/NIK', 'Nama Lengkap', 'Nomor WA', 'Gender', 'Status Kepegawaian', 'Jabatan',
            ...TrainingParticipantInstitution::HEADINGS,
            'Provinsi Domisili', 'Kabupaten/Kota Domisili', 'Kecamatan Domisili', 'Kelurahan Domisili', 'Progres Ruang Belajar',
        ];
    }

    public function generator(): Generator
    {
        $participants = Participant::with(TrainingParticipantInstitution::RELATIONS)
            ->where('training_id', $this->trainingId)->lazyById(500);

        $learningCompletion = app(LearningCompletion::class);
        foreach ($participants->chunk(500) as $chunk) {
            $batch = new Collection($chunk->all());
            $units = TrainingParticipantInstitution::units($batch);
            $completions = $learningCompletion->byParticipant($batch);
            foreach ($batch as $participant) {
                $user = $participant->user;
                yield [
                    $participant->nip_nik, $participant->name,
                    $user?->whatsapp ?: $participant->phone,
                    $user?->gender ?: $participant->gender,
                    $user?->status_kepegawaian ?: $participant->status_kepegawaian,
                    $user?->jabatan ?: $participant->jabatan,
                    ...array_values(TrainingParticipantInstitution::details($participant, $units)),
                    $user?->provinsi ?: $participant->provinsi,
                    $user?->kota ?: $participant->kabupaten_kota,
                    $user?->kecamatan ?: $participant->kecamatan,
                    $user?->kelurahan ?: $participant->kelurahan,
                    $completions->get($participant->id)['percent'] / 100,
                ];
            }
        }
    }

    public function columnFormats(): array
    {
        return [Coordinate::stringFromColumnIndex(count($this->headings())) => '0%'];
    }

    public function styles(Worksheet $sheet): array
    {
        $sheet->freezePane('C2');
        $sheet->setAutoFilter($sheet->calculateWorksheetDimension());

        return [1 => ['font' => ['bold' => true]]];
    }
}
