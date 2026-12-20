<?php

namespace App\Exports;

use App\Models\LearningActivity;
use App\Models\Training;
use Generator;
use Maatwebsite\Excel\Concerns\FromGenerator;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class CoachingResultsExport extends StringValueBinder implements FromGenerator, WithHeadings, WithCustomValueBinder, WithColumnWidths, WithStyles
{
    public function __construct(private Training $training, private LearningActivity $activity) {}

    public function headings(): array
    {
        $headings = ['No.', 'Nama Coach', 'Nama Peserta'];
        foreach ($this->activity->coaching_dates ?? [] as $index => $date) {
            $headings[] = 'Rangkuman Pertemuan '.($index + 1);
        }

        return $headings;
    }

    public function generator(): Generator
    {
        $coaches = [];
        foreach ($this->activity->projectGroups()->with('grader')->get() as $group) {
            foreach ($group->participant_ids as $id) {
                $coaches[$id] = $group->grader?->name;
            }
        }
        $number = 0;
        $participants = $this->training->participants()->where('registration_status', 'approved')
            ->orderBy('name')->orderBy('id')->lazy(500);
        foreach ($participants->chunk(500) as $batch) {
            $entries = $this->activity->progress()->whereIn('participant_id', $batch->pluck('id'))->get()->keyBy('participant_id');
            foreach ($batch as $participant) {
                $reports = $entries->get($participant->id)?->result['meetings'] ?? [];
                $row = [++$number, $coaches[$participant->id] ?? 'Belum ditetapkan', $participant->name];
                foreach ($this->activity->coaching_dates ?? [] as $index => $date) {
                    $row[] = $reports[$index + 1]['summary'] ?? '';
                }
                yield $row;
            }
        }
    }

    public function columnWidths(): array
    {
        $widths = ['A' => 8, 'B' => 35, 'C' => 35];
        foreach ($this->activity->coaching_dates ?? [] as $index => $date) {
            $widths[Coordinate::stringFromColumnIndex($index + 4)] = 60;
        }

        return $widths;
    }

    public function styles(Worksheet $sheet): array
    {
        $sheet->freezePane('D2');
        $sheet->setAutoFilter($sheet->calculateWorksheetDimension());
        $sheet->getStyle($sheet->calculateWorksheetDimension())->getAlignment()->setWrapText(true)->setVertical('top');

        return [1 => ['font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => '176548']]]];
    }
}
