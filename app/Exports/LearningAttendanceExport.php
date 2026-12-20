<?php

namespace App\Exports;

use App\Models\LearningActivity;
use App\Models\Training;
use App\Services\LearningAttendance;
use Generator;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromGenerator;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class LearningAttendanceExport extends DefaultValueBinder implements FromGenerator, WithHeadings, WithCustomValueBinder, WithStrictNullComparison, WithStyles
{
    private Collection $columns;

    public function __construct(private Training $training, private LearningActivity $activity)
    {
        $this->columns = app(LearningAttendance::class)->recapColumns($training);
    }

    public function headings(): array
    {
        return ['No.', 'NIP/NIK', 'Nama Peserta', 'Status - '.$this->activity->title, 'Waktu Absensi (WIB)', 'Keterangan',
            ...$this->columns->pluck('label')->all(),
            'Total Hadir', 'Total Izin', 'Total Sakit', 'Tanpa Keterangan', 'Nilai', 'Predikat'];
    }

    public function generator(): Generator
    {
        $number = 0;
        $participants = $this->training->participants()->where('registration_status', 'approved')->orderBy('name')->orderBy('id')->lazy(500);
        foreach ($participants->chunk(500) as $batch) {
            $batch = collect($batch->all());
            $recaps = app(LearningAttendance::class)->recapRows($this->training, $batch, $this->columns);
            $entries = $this->activity->progress()->whereIn('participant_id', $batch->pluck('id'))->get()->keyBy('participant_id');
            foreach ($batch as $participant) {
                $entry = $entries->get($participant->id);
                $recap = $recaps->get($participant->id);
                $statuses = $recap['statuses'];
                yield [++$number, $participant->nip_nik, $participant->name, ucfirst(LearningAttendance::status($entry) ?? 'tanpa keterangan'),
                    $entry?->automatic_completed_at?->format('d/m/Y H:i:s'), $entry?->result['keterangan'] ?? '',
                    ...$statuses->map(fn ($status) => $status ? strtoupper(substr($status, 0, 1)) : '-')->values()->all(),
                    $recap['present'], $statuses->filter(fn ($status) => $status === 'izin')->count(),
                    $statuses->filter(fn ($status) => $status === 'sakit')->count(), $statuses->filter(fn ($status) => $status === null)->count(),
                    $recap['score'], $recap['predicate']];
            }
        }
    }

    public function bindValue(Cell $cell, $value)
    {
        if (is_string($value)) {
            $cell->setValueExplicit($value, DataType::TYPE_STRING);
            return true;
        }
        return parent::bindValue($cell, $value);
    }

    public function styles(Worksheet $sheet): array
    {
        $sheet->freezePane('D2');
        $sheet->setAutoFilter($sheet->calculateWorksheetDimension());
        $sheet->getStyle($sheet->calculateWorksheetDimension())->getAlignment()->setWrapText(true)->setVertical('top');
        foreach (['A' => 8, 'B' => 23, 'C' => 35, 'D' => 24, 'E' => 24, 'F' => 45] as $column => $width) {
            $sheet->getColumnDimension($column)->setWidth($width);
        }
        for ($index = 7; $index <= count($this->headings()); $index++) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($index))->setWidth(21);
        }
        return [1 => ['font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']], 'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => '176548']]]];
    }
}
